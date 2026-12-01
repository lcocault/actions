'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');

const script = fs.readFileSync(path.join(__dirname, '../../public/assets/schedule.js'), 'utf8');

function fixture({ start = '2026-01-01T10:00', end = '2026-01-01T11:00', manual = '', failed = '', auto = '', original = '', minutes = '60' } = {}) {
    class Element {
        constructor(value = '') {
            this.value = value;
            this.dataset = {};
            this.listeners = {};
            this.options = [];
            this.hidden = true;
            this.textContent = '';
        }
        addEventListener(type, fn) { this.listeners[type] = fn; }
        emit(type, event = {}) { this.listeners[type]?.(event); }
        append() {}
        add(option) { this.options.push(option); }
        querySelectorAll() { return []; }
        closest() { return this.container; }
        focus() { this.focused = true; }
    }
    class Option extends Element {
        constructor(label, value) { super(value); this.label = label; }
    }
    const startInput = new Element(start);
    const endInput = new Element(end);
    const manualInput = new Element(manual);
    const failedInput = new Element(failed);
    const autoInput = new Element(auto);
    const notice = new Element();
    const bounds = ['start', 'end'].map(part => {
        const picker = new Element();
        return { dataset: { bound: part }, querySelector: () => picker };
    });
    startInput.container = bounds[0];
    endInput.container = bounds[1];
    const form = new Element();
    form.dataset = { minutes, originalStart: original };
    const fields = {
        '[name="starts_at"]': startInput,
        '[name="ends_at"]': endInput,
        '[name="end_manual"]': manualInput,
        '[name="recalc_failed"]': failedInput,
        '[name="end_auto"]': autoInput,
        '[data-schedule-notice]': notice,
    };
    form.querySelector = selector => fields[selector];
    form.querySelectorAll = selector => selector === '[data-bound]' ? bounds : [];
    const document = {
        querySelector: selector => selector === '[data-schedule]' ? form : null,
        createElement: () => new Element(),
    };
    vm.runInNewContext(script, { document, Intl, Date, Option, Set, Number, String, Error });
    return { startInput, endInput, manualInput, failedInput, autoInput, notice, form };
}

test('la fin manuelle reste inchangée après un retour serveur', () => {
    const f = fixture({ manual: '1', end: '2026-01-01T12:00' });
    f.startInput.value = '2026-01-01T10:30';
    f.startInput.emit('change');
    assert.equal(f.endInput.value, '2026-01-01T12:00');
    assert.equal(f.manualInput.value, '1');
});

test('un échec DST conserve la fin et bloque la validation jusqu’à correction explicite', () => {
    const f = fixture();
    f.startInput.value = '2026-03-29T02:30';
    f.startInput.emit('change');
    assert.equal(f.endInput.value, '2026-01-01T11:00');
    assert.equal(f.failedInput.value, '1');
    let blocked = false;
    f.form.emit('submit', { submitter: { name: '' }, preventDefault() { blocked = true; } });
    assert.equal(blocked, true);
    assert.equal(f.endInput.focused, true);
    f.endInput.emit('input');
    assert.equal(f.failedInput.value, '');
    assert.equal(f.manualInput.value, '1');
    assert.match(f.notice.textContent, /Fin modifiée manuellement/);
});

test('le début ancien inchangé ne sert pas au calcul local depuis sa minute', () => {
    const f = fixture({ start: '2026-01-01T10:17', end: '2026-01-01T11:23', original: '2026-01-01T10:17' });
    f.startInput.emit('change');
    assert.equal(f.endInput.value, '2026-01-01T11:23');
    assert.equal(f.failedInput.value, '1');
});

test('un recalcul reste signalé après saisie manuelle, même à la minute initiale', () => {
    const f = fixture({ start: '2099-01-01T11:00', end: '2099-01-01T12:00', original: '2099-01-01T11:00', minutes: '30' });
    f.startInput.value = '2099-01-01T11:30';
    f.startInput.emit('change');
    assert.equal(f.endInput.value, '2099-01-01T12:00');
    assert.equal(f.autoInput.value, '1');
    f.endInput.emit('input');
    assert.equal(f.endInput.value, '2099-01-01T12:00');
    assert.equal(f.autoInput.value, '1');
    assert.equal(f.manualInput.value, '1');
});

test('un recalcul échoué conserve le signal précédent', () => {
    const f = fixture({ auto: '1' });
    f.startInput.value = '2026-03-29T02:30';
    f.startInput.emit('change');
    assert.equal(f.autoInput.value, '1');
    assert.equal(f.failedInput.value, '1');
});
