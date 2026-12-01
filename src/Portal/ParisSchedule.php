<?php

declare(strict_types=1);

namespace Actions\Portal;

/** Conversion stricte des couples civils du portail en instants UTC. */
final class ParisSchedule
{
    public const INVALID = "Cette heure n'existe pas ou est ambiguë à Paris. Choisissez une autre heure.";
    public const FORMAT = 'Saisissez une date et une heure valides à Paris, sans fraction ni décalage.';
    public const FRACTION = 'Saisissez exactement six chiffres pour les microsecondes, ou laissez ce champ vide.';

    public static function duration(?int $minutes): int
    {
        return $minutes === null ? 60 : intdiv($minutes + 14, 15) * 15;
    }

    public static function minute(mixed $value): string
    {
        if (!is_string($value) || !self::validNative($value) || (strlen($value) > 16 && substr($value, 16) !== ':00')) {
            throw new \InvalidArgumentException(self::FORMAT);
        }
        return substr($value, 0, 16);
    }

    public static function input(mixed $value, ?string $original): \DateTimeImmutable
    {
        $minute = self::minute($value);
        $resolved = self::resolve($minute, '');
        if ($original !== null) {
            $instant = new \DateTimeImmutable($original);
            $local = self::local($instant);
            if (substr($local['native'], 0, 16) === $minute) {
                if (self::resolve($local['native'], $local['fraction']) != $instant) {
                    throw new \InvalidArgumentException(self::INVALID);
                }
                return $instant->setTimezone(new \DateTimeZone('UTC'));
            }
        }
        if ((int) substr($minute, 14, 2) % 15 !== 0) {
            throw new \InvalidArgumentException('Choisissez un quart d’heure exact.');
        }
        return $resolved;
    }

    public static function calculatedEnd(\DateTimeImmutable $start, int $minutes): string
    {
        $instant = $start->modify('+' . $minutes . ' minutes');
        $local = self::local($instant);
        if ($local['native'] === '' || strlen($local['native']) !== 16 || $local['fraction'] !== ''
            || (int) substr($local['native'], 14, 2) % 15 !== 0
            || self::resolve($local['native'], '') != $instant) {
            throw new \InvalidArgumentException('Fin calculée invalide ou ambiguë : choisissez une autre heure.');
        }
        return $local['native'];
    }

    public static function validNative(mixed $value): bool
    {
        if (!is_string($value) || preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})(?::(\d{2}))?$/D', $value, $m) !== 1) {
            return false;
        }
        return (int) $m[1] >= 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1])
            && (int) $m[4] <= 23 && (int) $m[5] <= 59 && (int) ($m[6] ?? 0) <= 59;
    }

    public static function validFraction(mixed $value): bool
    {
        return is_string($value) && ($value === '' || preg_match('/^[0-9]{6}$/D', $value) === 1);
    }

    public static function resolve(mixed $native, mixed $fraction): \DateTimeImmutable
    {
        if (!self::validNative($native)) {
            throw new \InvalidArgumentException(self::FORMAT);
        }
        if (!self::validFraction($fraction)) {
            throw new \InvalidArgumentException(self::FRACTION);
        }
        $canonical = $native . (strlen($native) === 16 ? ':00' : '') . '.' . ($fraction === '' ? '000000' : $fraction);
        $civil = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s.u', $canonical, new \DateTimeZone('UTC'));
        if ($civil === false || $civil->format('Y-m-d\TH:i:s.u') !== $canonical) {
            throw new \InvalidArgumentException(self::FORMAT);
        }
        $zone = new \DateTimeZone('Europe/Paris');
        $t = $civil->getTimestamp();
        $offsets = array_unique(array_column($zone->getTransitions($t - 172800, $t + 172800), 'offset'));
        $candidates = [];
        foreach ($offsets as $offset) {
            $candidate = $civil->modify(sprintf('%+d seconds', -$offset));
            if ($candidate->setTimezone($zone)->format('Y-m-d\TH:i:s.u') === $canonical) {
                $candidates[$candidate->format('U.u')] = $candidate;
            }
        }
        if (count($candidates) !== 1) {
            throw new \InvalidArgumentException(self::INVALID);
        }
        $instant = reset($candidates);
        if ((int) $instant->format('Y') < 1 || (int) $instant->format('Y') > 9999) {
            throw new \InvalidArgumentException(self::FORMAT);
        }
        return $instant;
    }

    /** @return array{native:string,fraction:string} */
    public static function local(\DateTimeImmutable $instant): array
    {
        $date = $instant->setTimezone(new \DateTimeZone('Europe/Paris'));
        if ((int) $date->format('Y') < 1 || (int) $date->format('Y') > 9999) {
            return ['native' => '', 'fraction' => ''];
        }
        return [
            'native' => $date->format($date->format('s') === '00' ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s'),
            'fraction' => $date->format('u') === '000000' ? '' : $date->format('u'),
        ];
    }

    /** @return array{native:string,fraction:string} */
    public static function end(string $native, string $fraction, int $minutes): array
    {
        $date = self::resolve($native, $fraction)->modify('+' . $minutes . ' minutes');
        return (int) $date->format('Y') > 9999 ? ['native' => '', 'fraction' => ''] : self::local($date);
    }

    /** @return array{starts_at:string,starts_at_fraction:string,ends_at:string,ends_at_fraction:string} */
    public static function defaults(\DateTimeImmutable $now, int $minutes): array
    {
        $minutes = self::duration($minutes);
        $local = $now->setTimezone(new \DateTimeZone('Europe/Paris'));
        $civil = \DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $local->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
        $civil = $civil->setTime((int) $civil->format('H'), intdiv((int) $civil->format('i'), 15) * 15)->modify('+15 minutes');
        $year = (int) $civil->format('Y');
        $start = $year < 1 || $year > 9999 ? '' : $civil->format('Y-m-d\TH:i');
        $end = ['native' => '', 'fraction' => ''];
        try {
            $end = self::end($start, '', $minutes);
        } catch (\InvalidArgumentException) {
        }
        return ['starts_at' => $start, 'starts_at_fraction' => '', 'ends_at' => $end['native'], 'ends_at_fraction' => $end['fraction']];
    }
}
