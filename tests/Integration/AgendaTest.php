<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Application\AgendaRepository;
use Actions\Application\AgendaService;
use Actions\Application\InvalidReservedSlot;
use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Http\Response;
use Actions\Infrastructure\Config;
use Actions\Tests\Support\ArraySession;
use Actions\Tests\Support\TestCredentials;

final class AgendaTest extends DbTestCase
{
    private AgendaService $agenda;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->agenda = new AgendaService(new AgendaRepository(fn (): \PDO => $this->pdo));
    }

    private function task(string $title, string $start, string $end, string $project = 'Divers Pro'): int
    {
        $stmt = $this->pdo->prepare("INSERT INTO tasks (title, project_id, status, scheduled_start_at, scheduled_end_at) VALUES (?, ?, 'scheduled', ?, ?) RETURNING id");
        $stmt->execute([$title, $this->projectId($project), $start, $end]);
        return (int) $stmt->fetchColumn();
    }

    private function slot(string $title, string $start, string $end, string $source = 'gmail'): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO reserved_slots (title, source, external_id, category, starts_at, ends_at) VALUES (?, ?, ?, ?, ?, ?) RETURNING id');
        $stmt->execute([$title, $source, $title, $source === 'gmail' ? 'Perso' : 'Pro', $start, $end]);
        return (int) $stmt->fetchColumn();
    }

    public function testPeriodCategoryBoundariesConflictAndNoMutation(): void
    {
        $this->task('Avant', '2020-01-01T08:00:00Z', '2020-01-01T09:00:00Z');
        $this->task('Pro', '2020-01-01T09:00:00Z', '2020-01-01T10:00:00Z');
        $this->task('Perso', '2020-01-01T10:00:00Z', '2020-01-01T11:00:00Z', 'Divers Perso');
        $this->task('Après', '2020-01-01T12:00:00Z', '2020-01-01T13:00:00Z');
        $this->slot('Limite avant', '2020-01-01T08:00:00Z', '2020-01-01T09:00:00Z');
        $id = $this->slot('Conflit hors fenêtre', '2020-01-01T08:30:00Z', '2020-01-01T09:30:00Z');
        $this->slot('Adjacente', '2020-01-01T11:00:00Z', '2020-01-01T12:00:00Z');
        $this->slot('Limite après', '2020-01-01T12:00:00Z', '2020-01-01T13:00:00Z');
        $this->slot('Pro réunion', '2020-01-01T11:00:00Z', '2020-01-01T11:30:00Z', 'outlook');
        $all = $this->agenda->list('2020-01-01T09:00:00Z', '2020-01-01T12:00:00Z');
        self::assertSame(['Conflit hors fenêtre', 'Pro', 'Perso', 'Adjacente', 'Pro réunion'], array_column($all, 'title'));
        self::assertTrue($all[0]['conflict']);
        self::assertTrue($all[1]['schedule_overdue']);
        self::assertFalse($all[3]['conflict']);
        self::assertFalse($all[4]['conflict']);
        self::assertSame('2020-01-01T08:30:00.000000Z', $all[0]['starts_at']);
        self::assertSame(['Pro', 'Pro réunion'], array_column($this->agenda->list('2020-01-01T09:00:00Z', '2020-01-01T12:00:00Z', 'Pro'), 'title'));
        $perso = $this->agenda->list('2020-01-01T09:00:00Z', '2020-01-01T12:00:00Z', 'Perso');
        self::assertSame(['Conflit hors fenêtre', 'Perso', 'Adjacente'], array_column($perso, 'title'));
        self::assertTrue($perso[0]['conflict'], 'Le filtre ne masque pas un conflit Pro.');
        $this->pdo->prepare('DELETE FROM reserved_slots WHERE id = ?')->execute([$id]);
        self::assertSame('scheduled', $this->pdo->query("SELECT status FROM tasks WHERE title = 'Pro'")->fetchColumn());
        $this->pdo->exec("UPDATE tasks SET status = 'todo', scheduled_start_at = NULL, scheduled_end_at = NULL WHERE title = 'Perso'");
        self::assertFalse($this->agenda->list('2020-01-01T09:00:00Z', '2020-01-01T12:00:00Z', 'Pro')[1]['conflict']);
    }

    public function testConflictEntireSlotOutsideWindowAndDisappears(): void
    {
        $this->task('Extérieure', '2026-03-01T08:00:00Z', '2026-03-01T09:00:00Z');
        $this->slot('Longue', '2026-03-01T08:30:00Z', '2026-03-01T12:00:00Z');
        $read = fn (): array => $this->agenda->list('2026-03-01T10:00:00Z', '2026-03-01T11:00:00Z', 'Perso');
        self::assertTrue($read()[0]['conflict']);
        $this->pdo->exec("UPDATE tasks SET status = 'todo', scheduled_start_at = NULL, scheduled_end_at = NULL");
        self::assertFalse($read()[0]['conflict']);
    }

    public function testStrictReadValidation(): void
    {
        self::assertSame([], $this->agenda->list('2026-01-01T00:00:00Z', '2026-02-01T00:00:00Z'));
        foreach ([
            ['2026-01-01T00:00:00', '2026-01-02T00:00:00Z', null],
            ["\0", '2026-01-02T00:00:00Z', null],
            ['2026-01-01T00:00:00Z', '2026-01-01T00:00:00Z', null],
            ['2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z', ''],
            ['2026-01-01T00:00:00Z', '2026-01-02T00:00:00Z', []],
            ['0001-01-01T00:00:00+01:00', '0001-01-02T00:00:00Z', null],
            ['9999-12-30T00:00:00Z', '9999-12-31T23:59:59-01:00', null],
            ['2026-01-01T00:00:00Z', '2026-02-01T00:00:00.000001Z', null],
        ] as $args) {
            try {
                $this->agenda->list(...$args);
                self::fail('Lecture invalide acceptée.');
            } catch (InvalidReservedSlot) {
                self::assertTrue(true);
            }
        }
    }

    public function testRestAndMcpUseTheSameConsolidatedAgenda(): void
    {
        $this->task('Tâche planifiée', '2026-04-01T09:00:00Z', '2026-04-01T10:00:00Z');
        $this->slot('Réunion', '2026-04-01T09:30:00Z', '2026-04-01T10:30:00Z');
        $kernel = Bootstrap::kernel($this->config);
        $period = ['starts_at' => '2026-04-01T09:00:00Z', 'ends_at' => '2026-04-01T11:00:00Z'];
        $rest = $kernel->handle(new Request(
            'GET',
            '/api/v1/agenda',
            TestCredentials::authenticatedHeaders(),
            query: $period,
        ));
        self::assertSame(200, $rest->status, $rest->body);
        $restItems = json_decode($rest->body, true, 32, JSON_THROW_ON_ERROR)['items'];
        self::assertSame(['Tâche planifiée', 'Réunion'], array_column($restItems, 'title'));
        self::assertTrue($restItems[1]['conflict']);

        $mcpRequest = fn (array $arguments): Response => $kernel->handle(new Request(
            'POST',
            '/mcp',
            TestCredentials::authenticatedHeaders(['content-type' => 'application/json']),
            json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => 'list_agenda', 'arguments' => $arguments],
            ], JSON_THROW_ON_ERROR),
        ));
        $mcp = $mcpRequest($period);
        self::assertSame(200, $mcp->status, $mcp->body);
        $result = json_decode($mcp->body, true, 32, JSON_THROW_ON_ERROR)['result'];
        self::assertFalse($result['isError']);
        $mcpItems = json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR)['items'];
        self::assertSame($restItems, $mcpItems);

        $filteredPeriod = $period + ['category' => 'Perso'];
        $filteredRest = $kernel->handle(new Request(
            'GET',
            '/api/v1/agenda',
            TestCredentials::authenticatedHeaders(),
            query: $filteredPeriod,
        ));
        self::assertSame(200, $filteredRest->status, $filteredRest->body);
        $filteredRestItems = json_decode($filteredRest->body, true, 32, JSON_THROW_ON_ERROR)['items'];
        self::assertSame(['Réunion'], array_column($filteredRestItems, 'title'));
        self::assertTrue($filteredRestItems[0]['conflict'], 'Le filtre de catégorie ne masque pas un conflit avec une tâche Pro.');
        $filteredMcp = $mcpRequest($filteredPeriod);
        $filteredResult = json_decode($filteredMcp->body, true, 32, JSON_THROW_ON_ERROR)['result'];
        self::assertFalse($filteredResult['isError']);
        self::assertSame(
            $filteredRestItems,
            json_decode($filteredResult['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR)['items'],
        );
    }

    public function testPortalDaysEscapingSignalsNavigationAndSecurity(): void
    {
        $id = $this->task('<script>tâche</script>', '2020-01-06T22:00:00Z', '2020-01-07T23:00:00Z');
        $this->slot('<script>réunion</script>', '2020-01-06T22:30:00Z', '2020-01-07T00:30:00Z');
        $config = new Config('test', $this->config->dbHost, $this->config->dbPort, $this->config->dbName, $this->config->dbUser, $this->config->dbPassword, appBasePath: '/app');
        $kernel = Bootstrap::kernel($config, new ArraySession(), static fn (): string => '2020-01-08', static fn (): \DateTimeImmutable => new \DateTimeImmutable('2020-01-08T12:00:00Z'));
        $get = fn (array $query = []) => $kernel->handle(new Request('GET', '/app/agenda', ['host' => 'localhost'], query: $query));
        $page = $get(['semaine' => '2020-W02']);
        self::assertSame(200, $page->status);
        self::assertStringContainsString('aria-current="page">Agenda</a>', $page->body);
        self::assertStringContainsString('Semaine précédente', $page->body);
        self::assertStringContainsString('/app/agenda?semaine=2020-W01', $page->body);
        self::assertStringContainsString('/app/agenda?semaine=2020-W03', $page->body);
        self::assertStringContainsString('/app/agenda?semaine=2020-W02">Aujourd', $page->body);
        self::assertStringContainsString('category-pro', $page->body);
        self::assertStringContainsString('category-perso', $page->body);
        self::assertStringContainsString('status-scheduled">Planifiée</span>', $page->body);
        self::assertStringContainsString('/app/tasks/' . $id, $page->body);
        self::assertGreaterThanOrEqual(2, substr_count($page->body, '&lt;script&gt;tâche&lt;/script&gt;'));
        self::assertGreaterThanOrEqual(2, substr_count($page->body, '&lt;script&gt;réunion&lt;/script&gt;'));
        self::assertStringNotContainsString('<script>', $page->body);
        self::assertStringContainsString('Plage dépassée', $page->body);
        self::assertStringContainsString('Conflit avec une tâche planifiée', $page->body);
        self::assertStringContainsString('Continue après ce jour', $page->body);
        self::assertStringContainsString('Commence avant ce jour', $page->body);
        self::assertSame(14, substr_count($page->body, '<h2>'));
        self::assertStringContainsString('Aucun événement cette semaine.', $get(['semaine' => '2021-W01'])->body);
        self::assertStringContainsString('2020-W02', $get()->body);
        foreach (['', 'Pro', 'Perso'] as $category) {
            $filtered = $get(['semaine' => '2020-W02', 'category' => $category]);
            self::assertSame(200, $filtered->status);
            if ($category !== '') {
                self::assertStringContainsString('/app/agenda?semaine=2020-W01&amp;category=' . $category, $filtered->body);
            }
        }
        $perso = $get(['semaine' => '2020-W02', 'category' => 'Perso']);
        self::assertStringContainsString('Conflit avec une tâche planifiée', $perso->body);
        self::assertStringNotContainsString('&lt;script&gt;tâche&lt;/script&gt;', $perso->body);
        self::assertStringContainsString('Aucun événement ne correspond à cette catégorie', $get(['semaine' => '2021-W01', 'category' => 'Pro'])->body);
        foreach (['pro', 'Other', []] as $category) {
            self::assertSame(422, $get(['category' => $category])->status);
        }
        foreach (['', '2021-W53', '2020-W00', '2020-W2', '0000-W01', '9999-W52', []] as $bad) {
            self::assertSame(422, $get(['semaine' => $bad])->status);
        }
        self::assertSame(200, $get(['semaine' => '2020-W53'])->status);
        self::assertSame(200, $get(['semaine' => '0001-W02'])->status);
        $lastWeek = $get(['semaine' => '9999-W51']);
        self::assertSame(200, $lastWeek->status);
        self::assertStringNotContainsString('Semaine suivante', $lastWeek->body);
        self::assertSame(403, $kernel->handle(new Request('GET', '/app/agenda', ['host' => 'evil.example']))->status);
        $post = $kernel->handle(new Request('POST', '/app/agenda', ['host' => 'localhost']));
        self::assertSame(405, $post->status);
        self::assertSame('GET', $post->headers['Allow']);
        $guest = Bootstrap::kernel($config, new ArraySession(false))->handle(new Request('GET', '/app/agenda', ['host' => 'localhost']));
        self::assertSame(302, $guest->status);
        self::assertSame('/app/login', $guest->headers['Location']);
    }

    public function testDstRenderingAndHalfOpenMidnight(): void
    {
        $this->slot('Minuit', '2026-03-28T22:00:00Z', '2026-03-28T23:00:00Z');
        $this->slot('Printemps', '2026-03-29T00:30:00Z', '2026-03-29T01:30:00Z');
        $this->slot('Automne', '2026-10-25T00:30:00Z', '2026-10-25T01:30:00Z');
        $kernel = Bootstrap::kernel($this->config, new ArraySession());
        $get = fn (string $week) => $kernel->handle(new Request('GET', '/agenda', ['host' => 'localhost'], query: ['semaine' => $week]));
        $spring = $get('2026-W13')->body;
        self::assertStringContainsString('Minuit', $spring);
        self::assertStringContainsString('29/03/2026 01:30:00.000000 UTC+01:00', $spring);
        self::assertStringContainsString('29/03/2026 03:30:00.000000 UTC+02:00', $spring);
        $fall = $get('2026-W43')->body;
        self::assertStringContainsString('25/10/2026 02:30:00.000000 UTC+02:00', $fall);
        self::assertStringContainsString('25/10/2026 02:30:00.000000 UTC+01:00', $fall);
    }

    public function testDatabaseFailureIsGeneric(): void
    {
        $config = new Config('test', '127.0.0.1', 1, 'secret_db', 'secret_user', 'secret_password');
        $response = Bootstrap::kernel($config, new ArraySession())->handle(
            new Request('GET', '/agenda', ['host' => 'localhost'], query: ['semaine' => '2026-W13']),
        );
        self::assertSame(503, $response->status);
        self::assertStringNotContainsString('secret_', $response->body);
    }

    public function testOrderingAndWeekBoundary(): void
    {
        $this->task('Tâche', '2026-01-04T22:00:00Z', '2026-01-05T01:00:00Z');
        $this->slot('Réunion', '2026-01-04T22:00:00Z', '2026-01-05T01:00:00Z');
        $items = $this->agenda->list('2026-01-04T23:00:00Z', '2026-01-05T00:00:00Z');
        self::assertSame(['reserved_slot', 'task'], array_column($items, 'type'));
        $kernel = Bootstrap::kernel($this->config, new ArraySession());
        foreach (['2026-W01', '2026-W02'] as $week) {
            $response = $kernel->handle(new Request('GET', '/agenda', ['host' => 'localhost'], query: ['semaine' => $week]));
            self::assertSame(200, $response->status);
            self::assertStringContainsString('Tâche', $response->body);
            self::assertStringContainsString('Réunion', $response->body);
        }
    }

    public function testNonIsoDateStyleKeepsUtcMicrosecondsAndChronologicalOrdering(): void
    {
        $this->task('Avant', '2026-03-31T23:59:59.999999Z', '2026-04-01T00:00:00.000001Z');
        $this->slot('Même instant', '2026-04-01T00:00:00.000001Z', '2026-04-01T00:00:00.123456Z');
        $this->task('Même instant tâche', '2026-04-01T00:00:00.000001Z', '2026-04-01T00:00:00.654321Z');
        $this->pdo->exec("SET DateStyle TO 'SQL, DMY'");
        $this->pdo->exec("SET TIME ZONE 'Pacific/Auckland'");
        try {
            self::assertSame('SQL, DMY', $this->pdo->query('SHOW DateStyle')->fetchColumn());
            $items = $this->agenda->list('2026-03-31T23:00:00Z', '2026-04-01T01:00:00Z');
            self::assertSame(['Avant', 'Même instant', 'Même instant tâche'], array_column($items, 'title'));
            self::assertSame(['task', 'reserved_slot', 'task'], array_column($items, 'type'));
            self::assertSame([
                '2026-03-31T23:59:59.999999Z',
                '2026-04-01T00:00:00.000001Z',
                '2026-04-01T00:00:00.000001Z',
            ], array_column($items, 'starts_at'));
            self::assertSame([
                '2026-04-01T00:00:00.000001Z',
                '2026-04-01T00:00:00.123456Z',
                '2026-04-01T00:00:00.654321Z',
            ], array_column($items, 'ends_at'));
            self::assertTrue($items[1]['conflict']);
        } finally {
            $this->pdo->exec('RESET DateStyle');
            $this->pdo->exec('RESET TIME ZONE');
        }
    }
}
