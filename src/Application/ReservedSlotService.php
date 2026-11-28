<?php

declare(strict_types=1);

namespace Actions\Application;

/** Cas d'usage commun des créneaux réservés, sans logique de transport. */
final class ReservedSlotService
{
    public const MAX_BATCH_SIZE = 100;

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

        return $this->repository->transaction(function () use ($slot): array {
            $this->repository->lockScheduling();
            $result = $this->repository->upsert($slot);

            return $result + ['conflicts' => $this->repository->findScheduledTaskConflicts($result['slot'])];
        });
    }

    /**
     * Traite indépendamment chaque entrée valide; les erreurs d'élément ne défont pas les écritures réussies.
     *
     * @return list<array<string,mixed>>
     */
    public function importBatch(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items)) {
            throw new InvalidReservedSlotBatch('batch_invalid', 'Le champ items doit être une liste.', ['field' => 'items']);
        }
        if (count($items) > self::MAX_BATCH_SIZE) {
            throw new InvalidReservedSlotBatch(
                'batch_too_large',
                'Le lot dépasse la limite de 100 éléments.',
                ['max_items' => self::MAX_BATCH_SIZE],
            );
        }

        $results = [];
        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                $results[] = [
                    'index' => $index,
                    'result' => 'rejected',
                    'error' => ['code' => 'item_invalid', 'message' => 'Chaque élément doit être un objet JSON.', 'details' => ['index' => $index]],
                ];
                continue;
            }

            try {
                $upsert = $this->upsert($item);
                $results[] = ['index' => $index] + $upsert;
            } catch (InvalidReservedSlot $e) {
                $error = ['code' => $e->code(), 'message' => $e->getMessage()];
                if ($e->details() !== []) {
                    $error['details'] = $e->details();
                }
                $results[] = ['index' => $index, 'result' => 'rejected', 'error' => $error];
            }
        }

        return $results;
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
