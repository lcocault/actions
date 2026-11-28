<?php

declare(strict_types=1);

namespace Actions\Application;

final class ScheduleDependencyConflict extends DomainError
{
    /** @param list<array<string,mixed>> $dependencies */
    public function __construct(int $taskId, array $dependencies)
    {
        $first = $dependencies[0];
        $period = $first['starts_at'] === null
            ? 'non planifié'
            : $first['starts_at'] . ' — ' . $first['ends_at'];
        parent::__construct(
            'schedule_dependency_conflict',
            sprintf('La planification est incompatible avec « %s » (%s).', $first['title'], $period),
            ['task_id' => $taskId, 'dependencies' => $dependencies],
        );
    }
}
