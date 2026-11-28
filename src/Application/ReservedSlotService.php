<?php

declare(strict_types=1);

namespace Actions\Application;

/** Cas d'usage commun des créneaux réservés, sans interface de transport dans cette tranche. */
final class ReservedSlotService
{
    public function __construct(
        private readonly ReservedSlotRepository $repository,
        private readonly ReservedSlotValidator $validator = new ReservedSlotValidator(),
    ) {
    }

    /**
     * Upsert idempotent par (source, external_id); created_at est conservé lors d'une mise à jour.
     *
     * @param array<string,mixed> $data
     * @return array<string,mixed>
     */
    public function upsert(array $data): array
    {
        $slot = $this->validator->validateUpsert($data);
        return $this->repository->upsert($slot);
    }

    /** Supprime un créneau existant; l'absence est une erreur de domaine. */
    public function delete(mixed $source, mixed $externalId): void
    {
        $identity = $this->validator->validateIdentity($source, $externalId);
        if (!$this->repository->delete($identity['source'], $identity['external_id'])) {
            throw new ReservedSlotNotFound();
        }
    }

    /**
     * Liste les créneaux chevauchant la période, éventuellement limités à une catégorie.
     *
     * @return list<array<string,mixed>>
     */
    public function list(mixed $startsAt, mixed $endsAt, mixed $category = null): array
    {
        return $this->repository->findOverlapping(
            $this->validator->validatePeriod($startsAt, $endsAt, $category),
        );
    }
}
