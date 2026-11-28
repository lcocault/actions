<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Application\DomainError;
use Actions\Application\ReservedSlotService;
use Actions\Application\ScheduleConflict;
use Actions\Application\ScheduleDependencyConflict;
use Actions\Application\TaskRepository;
use Actions\Application\TaskService;
use Actions\Bootstrap;
use Actions\Infrastructure\Database;

final class TaskSchedulingTest extends DbTestCase
{
    private TaskService $tasks;
    private ReservedSlotService $slots;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->tasks = Bootstrap::taskService($this->config);
        $this->slots = Bootstrap::reservedSlotService($this->config);
    }

    private function task(string $title): int
    {
        return $this->tasks->create(['title' => $title, 'project' => 'Divers Pro'])['id'];
    }

    private function refused(string $code, callable $work): DomainError
    {
        try {
            $work();
        } catch (DomainError $e) {
            self::assertSame($code, $e->code());
            return $e;
        }
        self::fail('Erreur attendue : ' . $code);
    }

    public function testValidationTransitionsAndMicrosecondPrecision(): void
    {
        $id = $this->task('T');
        $this->refused('schedule_required', fn () => $this->tasks->changeStatus($id, 'scheduled'));
        foreach (['2026-01-01T10:00:00', '2026-02-30T10:00:00Z', '0001-01-01T00:00:00+01:00', '9999-12-31T23:00:00-02:00'] as $date) {
            $this->refused('datetime_invalid', fn () => $this->tasks->schedule($id, $date, '2026-01-01T11:00:00Z'));
        }
        $this->refused('field_type_invalid', fn () => $this->tasks->schedule($id, null, '2026-01-01T11:00:00Z'));
        $this->refused('period_invalid', fn () => $this->tasks->schedule($id, '2026-01-01T11:00:00Z', '2026-01-01T11:00:00Z'));
        $this->refused('period_invalid', fn () => $this->tasks->schedule($id, '2026-01-01T11:00:00.0000001Z', '2026-01-01T11:00:00.0000004Z'));
        $rounded = $this->tasks->schedule($id, '2020-01-01T09:00:00.1234567Z', '2020-01-01T09:00:00.1234579Z');
        self::assertSame('2020-01-01T09:00:00.123457Z', $rounded['scheduled_start_at']);
        self::assertSame('2020-01-01T09:00:00.123458Z', $rounded['scheduled_end_at']);
        $task = $this->tasks->schedule($id, '2020-01-01T12:00:00.123456+02:00', '2020-01-01T12:30:00.654321+02:00');
        self::assertSame('2020-01-01T10:00:00.123456Z', $task['scheduled_start_at']);
        self::assertSame('2020-01-01T10:30:00.654321Z', $task['scheduled_end_at']);
        self::assertTrue($task['schedule_overdue']);
        $task = $this->tasks->schedule($id, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        self::assertFalse($task['schedule_overdue']);
        self::assertNull($this->tasks->unschedule($id)['scheduled_start_at']);
        $this->refused('status_transition_invalid', fn () => $this->tasks->unschedule($id));
        $this->tasks->schedule($id, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        $started = $this->tasks->changeStatus($id, 'in_progress')['task'];
        self::assertNull($started['scheduled_start_at']);
        self::assertNull($started['scheduled_end_at']);
        $this->tasks->changeStatus($id, 'todo');
        $this->tasks->schedule($id, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        $done = $this->tasks->changeStatus($id, 'done')['task'];
        self::assertNull($done['scheduled_start_at']);
        self::assertNotNull($done['completed_at']);
        $this->refused('status_transition_invalid', fn () => $this->tasks->schedule($id, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z'));
    }

    public function testConflictsAndImportAcrossCategoriesWithAdjacentBoundaries(): void
    {
        $a = $this->task('A');
        $b = $this->task('B');
        $this->tasks->schedule($a, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        $this->tasks->schedule($b, '2099-01-01T11:00:00Z', '2099-01-01T12:00:00Z');
        $slot = $this->slots->upsert([
            'source' => 'gmail', 'external_id' => 'x', 'title' => 'Réunion',
            'starts_at' => '2099-01-01T10:30:00Z', 'ends_at' => '2099-01-01T11:30:00Z', 'category' => 'Perso',
        ]);
        self::assertSame([$a, $b], array_column($slot['conflicts'], 'id'));
        $c = $this->task('C');
        $error = $this->refused('schedule_conflict', fn () => $this->tasks->schedule($c, '2099-01-01T10:45:00Z', '2099-01-01T11:15:00Z'));
        self::assertInstanceOf(ScheduleConflict::class, $error);
        self::assertStringContainsString('A', $error->getMessage());
        self::assertStringContainsString('2099-01-01T10:00:00.000000Z', $error->getMessage());
        self::assertSame(['task', 'reserved_slot', 'task'], array_column($error->details()['conflicts'], 'type'));
        self::assertSame(['id', 'title', 'starts_at', 'ends_at'], array_keys($slot['conflicts'][0]));
        self::assertSame(['type', 'id', 'title', 'starts_at', 'ends_at'], array_keys($error->details()['conflicts'][0]));
        self::assertSame('todo', $this->tasks->get($c)['status']);
        $this->tasks->schedule($c, '2099-01-01T12:00:00Z', '2099-01-01T13:00:00Z');
    }

    public function testDependenciesAndRollbackAfterChangesAndLinkCreation(): void
    {
        $required = $this->task('Prérequis');
        $dependent = $this->task('Dépendante');
        $this->tasks->addRequiredAction($dependent, $required);
        $error = $this->refused('schedule_dependency_conflict', fn () => $this->tasks->schedule($dependent, '2099-01-01T11:00:00Z', '2099-01-01T12:00:00Z'));
        self::assertInstanceOf(ScheduleDependencyConflict::class, $error);
        self::assertSame('task', $error->details()['dependencies'][0]['type']);
        self::assertStringContainsString('Prérequis', $error->getMessage());
        self::assertStringContainsString('non planifié', $error->getMessage());
        self::assertSame('todo', $this->tasks->get($dependent)['status']);
        $this->tasks->schedule($required, '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        $this->tasks->schedule($dependent, '2099-01-01T11:00:00Z', '2099-01-01T12:00:00Z');
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->unschedule($required));
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->changeStatus($required, 'todo'));
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->schedule($required, '2099-01-01T12:00:00Z', '2099-01-01T13:00:00Z'));
        self::assertSame('scheduled', $this->tasks->get($required)['status']);
        $this->tasks->changeStatus($required, 'in_progress');
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->changeStatus($required, 'todo'));
        self::assertSame('in_progress', $this->tasks->get($required)['status']);
        $this->tasks->changeStatus($required, 'done');
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->changeStatus($required, 'todo'));
        self::assertSame('done', $this->tasks->get($required)['status']);
        $other = $this->task('Autre');
        $this->refused('schedule_dependency_conflict', fn () => $this->tasks->addRequiredAction($dependent, $other));
        self::assertSame([$required], array_column($this->tasks->get($dependent)['required_actions'], 'id'));
        $this->tasks->schedule($other, '2099-01-01T12:00:00Z', '2099-01-01T13:00:00Z');
        $error = $this->refused('schedule_dependency_conflict', fn () => $this->tasks->addRequiredAction($dependent, $other));
        self::assertStringContainsString('2099-01-01T12:00:00.000000Z', $error->getMessage());
        self::assertSame([$required], array_column($this->tasks->get($dependent)['required_actions'], 'id'));
        $this->tasks->unschedule($dependent);
        $this->tasks->changeStatus($required, 'todo');
    }

    public function testOverdueAtExactTransactionTimeAndSharedAdvisoryLock(): void
    {
        $id = $this->task('Égalité');
        $connect = fn (): \PDO => $this->pdo;
        $repo = new TaskRepository($connect);
        $this->pdo->beginTransaction();
        try {
            $this->pdo->exec("UPDATE tasks SET status = 'scheduled', scheduled_start_at = now() - interval '1 second', scheduled_end_at = now() WHERE id = $id");
            self::assertTrue($repo->find($id)['schedule_overdue']);
        } finally {
            $this->pdo->rollBack();
        }
        $other = Database::connect($this->config);
        $repo->transaction(function () use ($repo, $other): void {
            $repo->lockScheduling();
            $value = $other->query("SELECT pg_try_advisory_xact_lock(hashtext('actions.task_dependencies'))")->fetchColumn();
            self::assertContains($value, [false, 'f', 0, '0']);
        });
    }

    public function testMigrationPreservesRowsAndEnforcesSchedulingInvariants(): void
    {
        $this->dropSchema();
        foreach (glob(self::MIGRATIONS . '/000[1-7]_*.sql') ?: [] as $path) {
            $this->pdo->exec((string) file_get_contents($path));
        }
        $project = $this->projectId('Divers Pro');
        $this->pdo->exec("INSERT INTO tasks (title, project_id, status, completed_at, description, estimated_minutes) VALUES"
            . " ('Avant todo', $project, 'todo', NULL, 'un', 5),"
            . " ('Avant in_progress', $project, 'in_progress', NULL, 'deux', 10),"
            . " ('Avant done', $project, 'done', now(), 'trois', 15)");
        $before = $this->pdo->query('SELECT * FROM tasks ORDER BY id')->fetchAll();
        $this->pdo->exec((string) file_get_contents(self::MIGRATIONS . '/0008_task_scheduling.sql'));
        $rows = $this->pdo->query('SELECT * FROM tasks ORDER BY id')->fetchAll();
        self::assertSame(['todo', 'in_progress', 'done'], array_column($rows, 'status'));
        foreach ($rows as &$row) {
            self::assertNull($row['scheduled_start_at']);
            self::assertNull($row['scheduled_end_at']);
            unset($row['scheduled_start_at'], $row['scheduled_end_at']);
        }
        unset($row);
        self::assertSame($before, $rows);
        foreach ([
            "status = 'scheduled'",
            "status = 'scheduled', scheduled_start_at = now(), scheduled_end_at = now()",
            "status = 'todo', scheduled_start_at = now(), scheduled_end_at = now() + interval '1 second'",
            "status = 'scheduled', scheduled_start_at = now(), scheduled_end_at = NULL",
        ] as $update) {
            try {
                $this->pdo->exec("UPDATE tasks SET $update WHERE status = 'todo'");
                self::fail('Contrainte de planification attendue : ' . $update);
            } catch (\PDOException $e) {
                self::assertSame('23514', $e->getCode());
            }
        }
    }
}
