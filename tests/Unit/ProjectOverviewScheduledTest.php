<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Application\ProjectOverviewService;
use Actions\Portal\View;
use PHPUnit\Framework\TestCase;

final class ProjectOverviewScheduledTest extends TestCase
{
    public function testScheduledTasksAreCountedAndShownInProjectSummaryAndMatrix(): void
    {
        $service = (new \ReflectionClass(ProjectOverviewService::class))->newInstanceWithoutConstructor();
        $summarize = new \ReflectionMethod(ProjectOverviewService::class, 'summarize');
        $row = static fn (int $id, string $status, ?string $due): array => [
            'id' => $id, 'title' => 'Tâche ' . $id, 'status' => $status, 'due_date' => $due,
            'importance' => 'Critique', 'estimated_minutes' => null,
        ];
        $overview = $summarize->invoke($service, [
            $row(1, 'todo', '2026-10-19'),
            $row(2, 'scheduled', '2026-10-19'),
            $row(3, 'scheduled', null),
            $row(4, 'in_progress', null),
            $row(5, 'done', '2026-10-19'),
        ], '2026-10-18');

        self::assertSame(['todo' => 1, 'scheduled' => 2, 'in_progress' => 1, 'done' => 1, 'total' => 5], $overview['summary']);
        self::assertSame(2, $overview['matrix']['rows'][0]['cells']['week']['count']);
        self::assertSame(2, $overview['outside']['no_due_date']['count']);
        self::assertSame(1, $overview['outside']['done']['count']);
        $overview += ['project' => ['id' => 1, 'name' => 'Projet', 'category' => 'Pro'], 'today' => '2026-10-18'];
        $html = (new View())->render('project_detail', ['overview' => $overview]);
        foreach ([
            'todo' => ['À faire', 1],
            'scheduled' => ['Planifiée', 2],
            'in_progress' => ['En cours', 1],
            'done' => ['Terminée', 1],
        ] as $status => [$label, $count]) {
            self::assertStringContainsString('<th scope="row"><span class="status status-' . $status . '">' . $label . '</span></th><td>' . $count . '</td>', $html);
        }
        self::assertStringContainsString('<th scope="row">Total</th><td>5</td>', $html);
        self::assertStringContainsString('Actions non terminées ayant une date butée', $html);
    }

    public function testEmptySummaryIncludesScheduledZero(): void
    {
        $service = (new \ReflectionClass(ProjectOverviewService::class))->newInstanceWithoutConstructor();
        $overview = (new \ReflectionMethod(ProjectOverviewService::class, 'summarize'))->invoke($service, [], '2026-10-18');
        self::assertSame(['todo' => 0, 'scheduled' => 0, 'in_progress' => 0, 'done' => 0, 'total' => 0], $overview['summary']);
    }
}
