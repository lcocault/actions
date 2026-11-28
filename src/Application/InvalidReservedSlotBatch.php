<?php

declare(strict_types=1);

namespace Actions\Application;

/** Requête d'import en lot invalide dans son ensemble. */
final class InvalidReservedSlotBatch extends DomainError
{
    /** @param array<string,mixed> $details */
    public function __construct(string $code, string $message, array $details = [])
    {
        parent::__construct($code, $message, $details);
    }
}
