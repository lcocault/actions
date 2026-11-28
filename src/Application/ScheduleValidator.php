<?php

declare(strict_types=1);

namespace Actions\Application;

final class ScheduleValidator
{
    /** @return array{starts_at:string,ends_at:string} */
    public function period(mixed $startsAt, mixed $endsAt): array
    {
        $start = $this->dateTime($startsAt, 'starts_at');
        $end = $this->dateTime($endsAt, 'ends_at');
        if ($end <= $start) {
            throw new InvalidTask('period_invalid', 'ends_at', 'La fin doit être postérieure au début après arrondi à la microseconde.');
        }

        return ['starts_at' => $start, 'ends_at' => $end];
    }

    private function dateTime(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidTask('field_type_invalid', $field, 'Type de valeur incorrect.');
        }
        if (preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d+))?(Z|([+-])(\d{2}):(\d{2}))$/D',
            $value,
            $parts,
        ) !== 1
            || (int) $parts[1] < 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || (int) $parts[4] > 23 || (int) $parts[5] > 59 || (int) $parts[6] > 59
            || (isset($parts[10]) && ((int) $parts[10] > 23 || (int) $parts[11] > 59))) {
            throw new InvalidTask('datetime_invalid', $field, 'Date-heure RFC 3339 avec décalage explicite attendue.');
        }

        // PostgreSQL stocke les microsecondes : arrondi au plus proche, demi-microseconde vers le haut.
        $fraction = $parts[7];
        $micros = str_pad(substr($fraction, 0, 6), 6, '0');
        $input = sprintf('%s-%s-%sT%s:%s:%s.%s%s', $parts[1], $parts[2], $parts[3], $parts[4], $parts[5], $parts[6], $micros, $parts[8]);
        try {
            $date = (new \DateTimeImmutable($input))->setTimezone(new \DateTimeZone('UTC'));
            if (strlen($fraction) > 6 && $fraction[6] >= '5') {
                $date = $date->modify('+1 microsecond');
            }
        } catch (\Exception) {
            throw new InvalidTask('datetime_invalid', $field, 'Date-heure RFC 3339 avec décalage explicite attendue.');
        }
        $year = (int) $date->format('Y');
        if ($year < 1 || $year > 9999) {
            throw new InvalidTask('datetime_invalid', $field, 'La date UTC doit être comprise entre les années 0001 et 9999.');
        }

        return $date->format('Y-m-d\TH:i:s.u\Z');
    }
}
