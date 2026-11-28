<?php

declare(strict_types=1);

namespace Actions\Application;

/** Validation pure des données de créneau réservé; conserve notamment le titre original. */
final class ReservedSlotValidator
{
    private const SOURCES = ['gmail', 'outlook'];
    private const CATEGORIES = ['Pro', 'Perso'];

    /**
     * @param array<string,mixed> $data
     * @return array{source:string,external_id:string,title:string,starts_at:string,ends_at:string,category:string}
     */
    public function validateUpsert(array $data): array
    {
        $fields = ['source', 'external_id', 'title', 'starts_at', 'ends_at', 'category'];
        $this->rejectUnknownFields($data, $fields);
        foreach ($fields as $field) {
            if (!array_key_exists($field, $data)) {
                throw new InvalidReservedSlot($field === 'title' ? 'title_blank' : $field . '_invalid', $field, 'Champ obligatoire.');
            }
        }

        $source = $this->source($data['source']);
        $externalId = $this->text($data['external_id'], 'external_id');
        if (preg_match('/^[\s\p{Z}]*$/u', $externalId) === 1) {
            throw new InvalidReservedSlot('external_id_invalid', 'external_id', 'Identifiant externe invalide.');
        }
        if (mb_strlen($externalId, 'UTF-8') > 512) {
            throw new InvalidReservedSlot('external_id_too_long', 'external_id', 'L’identifiant externe dépasse 512 caractères.');
        }

        $title = $this->text($data['title'], 'title');
        if (preg_match('/^[\s\p{Z}]*$/u', $title) === 1) {
            throw new InvalidReservedSlot('title_blank', 'title', 'Le titre ne peut pas être vide.');
        }
        if (mb_strlen($title, 'UTF-8') > 255) {
            throw new InvalidReservedSlot('title_too_long', 'title', 'Le titre dépasse 255 caractères.');
        }

        $startsAt = $this->dateTime($data['starts_at'], 'starts_at');
        $endsAt = $this->dateTime($data['ends_at'], 'ends_at');
        if (new \DateTimeImmutable($endsAt) <= new \DateTimeImmutable($startsAt)) {
            throw new InvalidReservedSlot('period_invalid', 'ends_at', 'La fin doit être postérieure au début.');
        }

        $category = $this->category($data['category']);
        $expectedCategory = $source === 'gmail' ? 'Perso' : 'Pro';
        if ($category !== $expectedCategory) {
            throw new InvalidReservedSlot('source_category_mismatch', 'category', 'La catégorie ne correspond pas à la source.');
        }

        return [
            'source' => $source,
            'external_id' => $externalId,
            'title' => $title,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'category' => $category,
        ];
    }

    /** @return array{source:string,external_id:string} */
    public function validateIdentity(mixed $source, mixed $externalId): array
    {
        return [
            'source' => $this->source($source),
            'external_id' => $this->externalId($externalId),
        ];
    }

    /** @return array{starts_at:string,ends_at:string,category:?string} */
    public function validatePeriod(mixed $startsAt, mixed $endsAt, mixed $category): array
    {
        $start = $this->dateTime($startsAt, 'starts_at');
        $end = $this->dateTime($endsAt, 'ends_at');
        if (new \DateTimeImmutable($end) <= new \DateTimeImmutable($start)) {
            throw new InvalidReservedSlot('period_invalid', 'ends_at', 'La fin de période doit être postérieure au début.');
        }

        return [
            'starts_at' => $start,
            'ends_at' => $end,
            'category' => $category === null ? null : $this->category($category),
        ];
    }

    /** @param list<string> $allowed */
    private function rejectUnknownFields(array $data, array $allowed): void
    {
        foreach (array_keys($data) as $field) {
            if (!in_array($field, $allowed, true)) {
                throw new InvalidReservedSlot('field_unknown', (string) $field, 'Champ inconnu.');
            }
        }
    }

    private function source(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidReservedSlot('field_type_invalid', 'source', 'Type de valeur incorrect.');
        }
        if (!in_array($value, self::SOURCES, true)) {
            throw new InvalidReservedSlot('source_invalid', 'source', 'La source doit être gmail ou outlook.');
        }

        return $value;
    }

    private function category(mixed $value): string
    {
        if (!is_string($value)) {
            throw new InvalidReservedSlot('field_type_invalid', 'category', 'Type de valeur incorrect.');
        }
        if (!in_array($value, self::CATEGORIES, true)) {
            throw new InvalidReservedSlot('category_invalid', 'category', 'La catégorie doit être Pro ou Perso.');
        }

        return $value;
    }

    private function externalId(mixed $value): string
    {
        $id = $this->text($value, 'external_id');
        if (preg_match('/^[\s\p{Z}]*$/u', $id) === 1 || mb_strlen($id, 'UTF-8') > 512) {
            throw new InvalidReservedSlot('external_id_invalid', 'external_id', 'Identifiant externe invalide.');
        }

        return $id;
    }

    private function text(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidReservedSlot('field_type_invalid', $field, 'Type de valeur incorrect.');
        }
        if (!mb_check_encoding($value, 'UTF-8') || str_contains($value, "\0")) {
            throw new InvalidReservedSlot('text_invalid', $field, 'Texte invalide (UTF-8 sans octet nul attendu).');
        }

        return $value;
    }

    private function dateTime(mixed $value, string $field): string
    {
        if (!is_string($value)) {
            throw new InvalidReservedSlot('field_type_invalid', $field, 'Type de valeur incorrect.');
        }
        if (preg_match(
            '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})(?:\.(\d{1,6}))?(Z|([+-])(\d{2}):(\d{2}))$/D',
            $value,
            $parts,
        ) !== 1
            || (int) $parts[1] < 1
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
            || (int) $parts[4] > 23
            || (int) $parts[5] > 59
            || (int) $parts[6] > 59
            || (isset($parts[10]) && ((int) $parts[10] > 23 || (int) $parts[11] > 59))) {
            throw new InvalidReservedSlot('datetime_invalid', $field, 'Date-heure RFC 3339 avec décalage explicite attendue.');
        }

        try {
            $date = new \DateTimeImmutable($value);
        } catch (\Exception) {
            throw new InvalidReservedSlot('datetime_invalid', $field, 'Date-heure RFC 3339 avec décalage explicite attendue.');
        }

        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.u\Z');
    }
}
