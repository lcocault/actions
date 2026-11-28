<?php

declare(strict_types=1);

namespace Actions\Application;

/** Aucun créneau ne correspond à la source et à l'identifiant externe. */
final class ReservedSlotNotFound extends DomainError
{
    public function __construct()
    {
        parent::__construct('reserved_slot_not_found', 'Créneau réservé introuvable.');
    }
}
