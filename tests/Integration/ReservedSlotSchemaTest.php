<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Infrastructure\Migrator;

/** Contraintes propres à reserved_slots et innocuité de sa migration additive. */
final class ReservedSlotSchemaTest extends DbTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
    }

    public function testSourceAndCategoryMustMatch(): void
    {
        $this->assertViolation('23514', null, fn () => $this->insert([
            'source' => 'unknown',
        ]));
        $this->assertViolation('23514', 'reserved_slots_category_matches_source', fn () => $this->insert([
            'source' => 'gmail',
            'category' => 'Pro',
        ]));
    }

    public function testEndMustBeAfterStart(): void
    {
        $this->assertViolation('23514', 'reserved_slots_period_valid', fn () => $this->insert([
            'starts_at' => '2026-01-01 10:00:00+00',
            'ends_at' => '2026-01-01 10:00:00+00',
        ]));
    }

    public function testIdentityIsUniquePerSource(): void
    {
        $this->insert();
        $this->assertViolation('23505', 'reserved_slots_source_external_id_key', fn () => $this->insert());
        $this->insert(['source' => 'outlook', 'category' => 'Pro']);
        self::assertSame(2, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());
    }

    public function testTitleAndExternalIdAreNonBlankAndLengthBounded(): void
    {
        foreach ([
            [['title' => ' '], 'reserved_slots_title_valid'],
            [['title' => "\t\n"], 'reserved_slots_title_valid'],
            [['title' => str_repeat('é', 256)], 'reserved_slots_title_valid'],
            [['external_id' => ' '], 'reserved_slots_identity_valid'],
            [['external_id' => "\t\n"], 'reserved_slots_identity_valid'],
            [['external_id' => str_repeat('é', 513)], 'reserved_slots_identity_valid'],
        ] as [$overrides, $constraint]) {
            $this->assertViolation('23514', $constraint, fn () => $this->insert($overrides));
        }
    }

    public function testMigrationAddsTableWithoutChangingExistingTasks(): void
    {
        $this->dropSchema();
        self::assertSame(
            ['0001_tasks_and_dependencies', '0002_task_status', '0003_task_project_conclusions', '0004_projects', '0005_task_importance', '0006_portal_login_attempts'],
            $this->migrateTo('0006_portal_login_attempts'),
        );
        $this->pdo->exec("INSERT INTO tasks (title, project_id) SELECT 'Existing task', id FROM projects WHERE name = 'Divers Pro'");

        self::assertSame(['0007_reserved_slots', '0008_task_scheduling'], (new Migrator($this->pdo, self::MIGRATIONS))->migrate());
        self::assertSame('Existing task', $this->pdo->query('SELECT title FROM tasks')->fetchColumn());
        self::assertSame('todo', $this->pdo->query('SELECT status FROM tasks')->fetchColumn());
        self::assertSame(0, (int) $this->pdo->query('SELECT count(*) FROM reserved_slots')->fetchColumn());
    }

    /** @param array<string,string> $overrides */
    private function insert(array $overrides = []): void
    {
        $values = $overrides + [
            'source' => 'gmail',
            'external_id' => 'event-1',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01 10:00:00+00',
            'ends_at' => '2026-01-01 11:00:00+00',
            'category' => 'Perso',
        ];
        $this->pdo->prepare(
            'INSERT INTO reserved_slots (source, external_id, title, starts_at, ends_at, category)'
            . ' VALUES (:source, :external_id, :title, :starts_at, :ends_at, :category)',
        )->execute($values);
    }

    private function assertViolation(string $sqlstate, ?string $constraint, callable $operation): void
    {
        try {
            $operation();
        } catch (\PDOException $error) {
            self::assertSame($sqlstate, $error->errorInfo[0] ?? null, $error->getMessage());
            if ($constraint !== null) {
                self::assertStringContainsString($constraint, $error->getMessage());
            }

            return;
        }
        self::fail("Violation $sqlstate / $constraint attendue.");
    }
}
