<?php

declare(strict_types=1);

namespace Actions\Http;

use Actions\Application\DomainError;
use Actions\Application\InvalidProject;
use Actions\Application\InvalidReservedSlot;
use Actions\Application\InvalidReservedSlotBatch;
use Actions\Application\InvalidTask;

/** Table unique code d'erreur de domaine -> statut HTTP, partagée par REST et portail. */
final class DomainStatus
{
    /** Statut HTTP par code d'erreur de domaine; un code absent de la table est une erreur interne. */
    private const BY_CODE = [
        'task_not_found' => 404,
        'required_task_not_found' => 422,
        'dependency_self' => 422,
        'dependency_cycle' => 409,
        'task_is_required' => 409,
        'status_transition_invalid' => 409,
        'required_actions_not_done' => 409,
        'next_due_date_out_of_range' => 409,
        'schedule_conflict' => 409,
        'schedule_dependency_conflict' => 409,
        'project_not_found' => 404,
        'project_name_taken' => 409,
        'project_in_use' => 409,
        'reserved_slot_not_found' => 404,
        'batch_invalid' => 422,
        'batch_too_large' => 422,
    ];

    /** Les codes de validation forment une famille ouverte : statut par classe (422, tâches et projets), puis par table; null = inconnu. */
    public static function of(DomainError $e): ?int
    {
        return $e instanceof InvalidTask || $e instanceof InvalidProject || $e instanceof InvalidReservedSlot || $e instanceof InvalidReservedSlotBatch
            ? 422
            : (self::BY_CODE[$e->code()] ?? null);
    }
}
