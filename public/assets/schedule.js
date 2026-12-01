(() => {
    'use strict';
    const form = document.querySelector('[data-schedule]');
    if (!form || typeof Intl === 'undefined' || !Intl.DateTimeFormat) return;
    const start = form.querySelector('[name="starts_at"]');
    const end = form.querySelector('[name="ends_at"]');
    const startFraction = form.querySelector('[name="starts_at_fraction"]');
    const endFraction = form.querySelector('[name="ends_at_fraction"]');
    const auto = form.querySelector('[name="end_auto"]');
    const manual = form.querySelector('[name="end_manual"]');
    const notice = form.querySelector('[data-schedule-notice]');
    const bounds = [...form.querySelectorAll('[data-bound]')];
    if (!start || !end || !startFraction || !endFraction || !auto || !manual || !notice || bounds.length !== 2) return;

    let formatter;
    try {
        formatter = new Intl.DateTimeFormat('en-GB-u-ca-gregory-nu-latn', {
            timeZone: 'Europe/Paris', year: 'numeric', month: '2-digit', day: '2-digit',
            hour: '2-digit', minute: '2-digit', second: '2-digit', era: 'short', hourCycle: 'h23'
        });
        formatter.formatToParts(new Date());
    } catch (_) { return; }
    const pad = (n, length = 2) => String(n).padStart(length, '0');
    function components(ms) {
        const out = {};
        formatter.formatToParts(new Date(ms)).forEach(p => { if (p.type !== 'literal') out[p.type] = p.value; });
        if (out.era === 'BC') out.year = 1 - Number(out.year);
        return out;
    }
    function utc(year, month, day, hour, minute, second) {
        const d = new Date(0);
        d.setUTCFullYear(year, month - 1, day);
        d.setUTCHours(hour, minute, second, 0);
        return d.getTime();
    }
    function parse(value) {
        const m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/.exec(value);
        if (!m || +m[1] < 1 || +m[4] > 23 || +m[5] > 59 || +(m[6] || 0) > 59) return null;
        const time = utc(+m[1], +m[2], +m[3], +m[4], +m[5], +(m[6] || 0));
        const d = new Date(time);
        if (d.getUTCFullYear() !== +m[1] || d.getUTCMonth() + 1 !== +m[2] || d.getUTCDate() !== +m[3]) return null;
        return { time, fields: m.slice(1, 6).map(Number).concat(+(m[6] || 0)) };
    }
    const validFraction = value => value === '' || /^[0-9]{6}$/.test(value);
    function resolve(value) {
        const civil = parse(value);
        if (!civil) return null;
        const offsets = new Set();
        for (let h = -48; h <= 48; h += 3) {
            const sample = civil.time + h * 3600000;
            const p = components(sample);
            offsets.add(utc(+p.year, +p.month, +p.day, +p.hour, +p.minute, +p.second) - sample);
        }
        const candidates = [...offsets].map(offset => civil.time - offset).filter(t => {
            const p = components(t);
            return [+p.year, +p.month, +p.day, +p.hour, +p.minute, +p.second].every((v, i) => v === civil.fields[i]);
        });
        if (candidates.length !== 1 || new Date(candidates[0]).getUTCFullYear() < 1 || new Date(candidates[0]).getUTCFullYear() > 9999) return null;
        return candidates[0];
    }
    function local(time) {
        if (new Date(time).getUTCFullYear() < 1 || new Date(time).getUTCFullYear() > 9999) return '';
        const p = components(time);
        if (+p.year < 1 || +p.year > 9999) return '';
        return `${pad(p.year, 4)}-${p.month}-${p.day}T${p.hour}:${p.minute}${p.second === '00' ? '' : ':' + p.second}`;
    }
    const pickers = new Map();
    let changedEnd = manual.value === '1';
    function sync(input) {
        const picker = pickers.get(input);
        const m = /^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})(?::(\d{2}))?$/.exec(input.value);
        picker.date.value = m ? m[1] : '';
        const fraction = input === start ? startFraction.value : endFraction.value;
        const value = m ? m[2] + (m[3] ? ':' + m[3] : '') : '';
        picker.time.querySelectorAll('[data-extra]').forEach(option => option.remove());
        if (value && (fraction !== '' || ![...picker.time.options].some(option => option.value === value))) {
            const option = new Option(value + (fraction ? '.' + fraction : ''), value);
            option.dataset.extra = '1';
            picker.time.add(option);
            option.selected = true;
        } else {
            picker.time.value = value;
        }
    }
    function recalculate() {
        try {
            const instant = resolve(start.value);
            if (instant === null || !validFraction(startFraction.value)) throw new Error();
            const value = local(instant + Number(form.dataset.minutes) * 60000);
            if (!value) throw new Error();
            end.value = value;
            endFraction.value = startFraction.value;
            auto.value = '1';
            sync(end);
            notice.textContent = resolve(value) === null
                ? "La fin calculée n'existe pas ou est ambiguë à Paris. Choisissez une autre heure."
                : 'Fin recalculée en durée écoulée exacte.';
        } catch (_) {
            auto.value = '1';
            notice.textContent = 'Début invalide ou calcul impossible : corrigez-le ou utilisez la prévisualisation serveur. La fin est inchangée.';
        }
    }
    function changed(input) {
        if (input === end || input === endFraction) {
            changedEnd = true;
            manual.value = '1';
            auto.value = '';
        } else if (!changedEnd) recalculate();
    }
    function apply(input, fraction, newDate, newTime) {
        const parsed = parse(input.value);
        if (!parsed || !validFraction(fraction.value)) {
            notice.textContent = "Choix non appliqué : corrigez d'abord la date, l'heure et les microsecondes de cette borne.";
            sync(input);
            return;
        }
        const current = input.value;
        const date = newDate || current.slice(0, 10);
        const time = newTime || current.slice(11, 16);
        const seconds = current.length > 16 ? current.slice(16) : '';
        const next = `${date}T${time}${seconds}`;
        if (!parse(next)) {
            notice.textContent = 'Choix non appliqué : corrigez la date ou l’heure.';
            sync(input);
            return;
        }
        input.value = next;
        sync(input);
        notice.textContent = 'Choix appliqué ; secondes et microsecondes conservées.';
        changed(input);
    }
    bounds.forEach(container => {
        const isStart = container.dataset.bound === 'start';
        const input = isStart ? start : end;
        const fraction = isStart ? startFraction : endFraction;
        const picker = container.querySelector('.schedule-picker');
        if (!picker) return;
        const label = isStart ? 'Début' : 'Fin';
        const dateLabel = document.createElement('label');
        dateLabel.textContent = `Choisir une date — ${label}`;
        const date = document.createElement('input');
        date.type = 'date';
        dateLabel.append(date);
        const timeLabel = document.createElement('label');
        timeLabel.textContent = `Choisir une heure — ${label}`;
        const time = document.createElement('select');
        time.add(new Option('Choisissez une heure', ''));
        for (let minutes = 0; minutes < 1440; minutes += 15) {
            const value = `${pad(Math.floor(minutes / 60))}:${pad(minutes % 60)}`;
            time.add(new Option(value, value));
        }
        timeLabel.append(time);
        picker.append(dateLabel, timeLabel);
        pickers.set(input, { date, time });
        sync(input);
        date.addEventListener('change', () => {
            if (!date.value) { notice.textContent = 'Choix non appliqué : choisissez une date.'; sync(input); return; }
            apply(input, fraction, date.value, '');
        });
        time.addEventListener('change', () => {
            if (!time.value) { notice.textContent = 'Choix non appliqué : choisissez une heure.'; sync(input); return; }
            apply(input, fraction, '', time.value.slice(0, 5));
        });
        input.addEventListener('change', () => { sync(input); changed(input); });
        fraction.addEventListener('input', () => { sync(input); changed(fraction); });
        container.querySelectorAll('button[name="preview"]').forEach(button => button.addEventListener('click', event => {
            try {
                const p = components(Date.now());
                const d = new Date(utc(+p.year, +p.month, +p.day + (button.value.endsWith('tomorrow') ? 1 : 0), 0, 0, 0));
                const dateValue = `${pad(d.getUTCFullYear(), 4)}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
                if (!/^\d{4}-/.test(dateValue)) throw new Error();
                event.preventDefault();
                apply(input, fraction, dateValue, '');
            } catch (_) {
                notice.textContent = 'Conversion indisponible : la prévisualisation serveur est utilisée.';
            }
        }));
    });
    if (pickers.size !== 2) return;
    pickers.forEach((_, input) => { input.closest('[data-bound]').querySelector('.schedule-picker').hidden = false; });
})();
