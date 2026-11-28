<?php

declare(strict_types=1);

namespace Actions\Application;

/** Entrée de créneau réservé invalide. Détails : field. */
final class InvalidReservedSlot extends DomainError
{
    public function __construct(string $code, string $field, string $message)
    {
        parent::__construct($code, $message, ['field' => $field]);
    }
}
