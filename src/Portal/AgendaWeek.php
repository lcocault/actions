<?php

declare(strict_types=1);

namespace Actions\Portal;

/** Calcul en jours civils parisiens, jamais en multiples de 24 heures. */
final class AgendaWeek
{
    public readonly \DateTimeImmutable $start;
    public readonly \DateTimeImmutable $end;

    public function __construct(mixed $value)
    {
        if (!is_string($value) || preg_match('/\A(\d{4})-W(\d{2})\z/D', $value, $m) !== 1
            || (int) $m[1] < 1 || (int) $m[2] < 1 || (int) $m[2] > 53) {
            throw new \InvalidArgumentException('Semaine ISO invalide.');
        }
        $zone = new \DateTimeZone('Europe/Paris');
        $start = (new \DateTimeImmutable('2000-01-03 00:00:00', $zone))->setISODate((int) $m[1], (int) $m[2], 1);
        $end = $start->modify('+7 days');
        $utc = new \DateTimeZone('UTC');
        if (self::key($start) !== $value
            || !self::representable($start->setTimezone($utc)) || !self::representable($end->setTimezone($utc))) {
            throw new \InvalidArgumentException('Semaine ISO hors limites ou inexistante.');
        }
        $this->start = $start;
        $this->end = $end;
    }

    public function adjacent(int $days): ?string
    {
        $week = self::key($this->start->modify(($days > 0 ? '+' : '') . $days . ' days'));
        try {
            new self($week);
            return $week;
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    public static function utc(\DateTimeImmutable $date): string
    {
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }

    public static function key(\DateTimeImmutable $date): string
    {
        return sprintf('%04d-W%s', (int) $date->format('o'), $date->format('W'));
    }

    private static function representable(\DateTimeImmutable $date): bool
    {
        $year = $date->format('Y');
        return preg_match('/\A\d{4}\z/D', $year) === 1 && $year !== '0000';
    }
}
