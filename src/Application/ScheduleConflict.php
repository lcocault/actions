<?php

declare(strict_types=1);

namespace Actions\Application;

final class ScheduleConflict extends DomainError
{
    /** @param list<array<string,mixed>> $conflicts */
    public function __construct(array $conflicts)
    {
        $first = $conflicts[0];
        parent::__construct(
            'schedule_conflict',
            sprintf('La plage chevauche « %s » (%s — %s).', $first['title'], $first['starts_at'], $first['ends_at']),
            ['conflicts' => $conflicts],
        );
    }
}
