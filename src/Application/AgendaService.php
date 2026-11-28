<?php

declare(strict_types=1);

namespace Actions\Application;

final class AgendaService
{
    public const MAX_PERIOD_DAYS = 31;

    public function __construct(private readonly AgendaRepository $repository)
    {
    }

    /** @return list<array<string,mixed>> */
    public function list(mixed $startsAt, mixed $endsAt, mixed $category = null): array
    {
        foreach (['starts_at' => $startsAt, 'ends_at' => $endsAt] as $field => $value) {
            if (!is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})\z/D', $value) !== 1) {
                continue;
            }
            try {
                $year = (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'))->format('Y');
                if (preg_match('/\A\d{4}\z/D', $year) !== 1 || $year === '0000') {
                    throw new InvalidReservedSlot('datetime_invalid', $field, 'Date-heure hors limites.');
                }
            } catch (\DateMalformedStringException) {
                // La validation commune produit le message de format.
            }
        }
        $period = (new ReservedSlotValidator())->validatePeriod($startsAt, $endsAt, $category);
        foreach (['starts_at', 'ends_at'] as $field) {
            if (preg_match('/^\d{4}-/', $period[$field]) !== 1 || str_starts_with($period[$field], '0000-')) {
                throw new InvalidReservedSlot('datetime_invalid', $field, 'Date-heure hors limites.');
            }
        }
        $latestEnd = (new \DateTimeImmutable($period['starts_at']))->modify('+' . self::MAX_PERIOD_DAYS . ' days');
        if (new \DateTimeImmutable($period['ends_at']) > $latestEnd) {
            throw new InvalidReservedSlot(
                'period_too_long',
                'ends_at',
                'La période ne peut pas dépasser ' . self::MAX_PERIOD_DAYS . ' jours.',
            );
        }

        return $this->repository->findOverlapping($period);
    }
}
