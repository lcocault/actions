<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Tests\Support\ArraySession;

final class PortalScheduleReviewTest extends DbTestCase
{
    private $kernel;
    private $session;
    private $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->session = new ArraySession();
        $this->kernel = Bootstrap::kernel($this->config, $this->session);
        $this->service = Bootstrap::taskService($this->config);
    }

    private function task(): array
    {
        return $this->service->create(['title' => 'Tâche', 'project' => 'Divers Pro', 'estimated_minutes' => 17]);
    }

    private function form(int $id): string
    {
        $r = $this->kernel->handle(new Request('GET', '/tasks/' . $id, ['host' => '127.0.0.1:8080']));
        self::assertSame(200, $r->status, $r->body);
        self::assertSame(1, preg_match('/name="schedule_form" value="([a-f0-9]{64})"/', $r->body, $m));
        return $m[1];
    }

    private function post(int $id, array $values)
    {
        return $this->kernel->handle(new Request('POST', '/tasks/' . $id . '/schedule', ['host' => '127.0.0.1:8080'], '', [], $values + ['_csrf' => $this->session->csrfToken()]));
    }

    public function testInvalidPreviewShowsStartErrorWithoutWriting(): void
    {
        $task = $this->task();
        $token = $this->form($task['id']);
        $before = $this->service->get($task['id']);
        foreach ([
            ['preview' => 'recalculate', 'starts_at' => 'invalide'],
            ['preview' => 'recalculate', 'starts_at' => []],
            ['preview' => 'start_today', 'starts_at' => '2026-02-30T02:30'],
            ['preview' => 'recalculate', 'starts_at' => '2026-03-29T02:30'],
        ] as $invalid) {
            $r = $this->post($task['id'], $invalid + [
                'schedule_form' => $token, 'starts_at' => '2099-01-01T11:00',
                'ends_at' => '2099-01-01T12:00', 'end_manual' => '1',
            ]);
            self::assertSame(422, $r->status, $r->body);
            self::assertStringContainsString('href="#f-schedule-starts_at"', $r->body);
            self::assertStringContainsString('id="error-schedule-starts_at"', $r->body);
            self::assertStringContainsString('name="end_manual" value="1"', $r->body);
            if ($invalid['preview'] === 'recalculate') {
                self::assertStringContainsString('name="recalc_failed" value="1"', $r->body);
            }
            self::assertSame($before, $this->service->get($task['id']));
        }
        $r = $this->post($task['id'], [
            'preview' => 'recalculate', 'schedule_form' => $token, 'starts_at' => '2026-10-25T01:45',
            'ends_at' => '2099-01-01T12:00', 'end_manual' => '1',
        ]);
        self::assertSame(422, $r->status, $r->body);
        self::assertStringContainsString('href="#f-schedule-ends_at"', $r->body);
        self::assertStringContainsString('name="recalc_failed" value="1"', $r->body);
        self::assertSame($before, $this->service->get($task['id']));
    }

    public function testEmptyDefaultsStillProvideSnapshotAndAllowCorrection(): void
    {
        $this->kernel = Bootstrap::kernel($this->config, $this->session, now: static fn (): \DateTimeImmutable => new \DateTimeImmutable('9999-12-31T22:59:59Z'));
        $task = $this->task();
        $page = $this->kernel->handle(new Request('GET', '/tasks/' . $task['id'], ['host' => '127.0.0.1:8080']));
        self::assertSame(200, $page->status, $page->body);
        self::assertSame(1, preg_match('/name="schedule_form" value="([a-f0-9]{64})"/', $page->body, $m));
        self::assertSame(1, preg_match('/name="starts_at"[^>]*value=""/', $page->body));
        self::assertSame(1, preg_match('/name="ends_at"[^>]*value=""/', $page->body));
        $values = ['schedule_form' => $m[1], 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00', 'end_manual' => '1'];
        $before = $this->service->get($task['id']);
        $r = $this->post($task['id'], ['preview' => 'start_tomorrow'] + $values);
        self::assertSame(422, $r->status, $r->body);
        self::assertStringContainsString('href="#f-schedule-starts_at"', $r->body);
        self::assertStringContainsString('Date hors limites : choisissez une autre date.', $r->body);
        self::assertSame($before, $this->service->get($task['id']));
        $r = $this->post($task['id'], $values);
        self::assertSame(303, $r->status, $r->body);
        self::assertSame('2099-01-01T10:00:00.000000Z', $this->service->get($task['id'])['scheduled_start_at']);
    }

    public function testManualFlagSurvivesRefusalsAndPreviewsWithoutInfluencingValidation(): void
    {
        $task = $this->task();
        $values = ['schedule_form' => $this->form($task['id']), 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00', 'end_manual' => '1'];
        $before = $this->service->get($task['id']);
        foreach ([
            ['preview' => 'recalculate'], ['preview' => 'start_today'],
            ['preview' => 'invalide'], ['starts_at' => '2099-01-01T11:17'],
            ['ends_at' => '2099-01-01T10:00'],
        ] as $change) {
            $r = $this->post($task['id'], $change + $values);
            self::assertContains($r->status, [200, 422], $r->body);
            self::assertStringContainsString('name="end_manual" value="1"', $r->body);
            self::assertSame($before, $this->service->get($task['id']));
        }
        $r = $this->post($task['id'], ['preview' => 'recalculate', 'recalc_failed' => '1'] + $values);
        self::assertSame(200, $r->status, $r->body);
        self::assertStringContainsString('name="recalc_failed" value=""', $r->body);
        self::assertStringContainsString('name="end_manual" value="1"', $r->body);
        $r = $this->post($task['id'], ['schedule_form' => '', 'end_manual' => '1'] + $values);
        self::assertSame(422, $r->status, $r->body);
        self::assertStringContainsString('name="end_manual" value="1"', $r->body);
        self::assertStringContainsString('name="schedule_form" value=""', $r->body);
        self::assertStringContainsString('>Rouvrir la tâche</a>', $r->body);
        self::assertSame(422, $this->post($task['id'], ['schedule_form' => ''] + $values)->status);
        self::assertSame($before, $this->service->get($task['id']));
        self::assertSame(303, $this->post($task['id'], ['schedule_form' => $this->form($task['id']), 'recalc_failed' => '1'] + $values)->status);
    }

    public function testExactIndependentPreservationAndForgedFields(): void
    {
        $t = $this->task();
        $this->service->schedule($t['id'], '2099-01-01T10:17:12.123456Z', '2099-01-01T11:23:34.654321Z');
        $token = $this->form($t['id']);
        $r = $this->post($t['id'], ['schedule_form' => $token, 'starts_at' => '2099-01-01T11:17', 'ends_at' => '2099-01-01T12:23', 'starts_at_fraction' => '999999', 'unchanged' => '1']);
        self::assertSame(303, $r->status, $r->body);
        $saved = $this->service->get($t['id']);
        self::assertSame('2099-01-01T10:17:12.123456Z', $saved['scheduled_start_at']);
        self::assertSame('2099-01-01T11:23:34.654321Z', $saved['scheduled_end_at']);
        $token = $this->form($t['id']);
        $r = $this->post($t['id'], ['schedule_form' => $token, 'starts_at' => '2099-01-01T11:30', 'ends_at' => '2099-01-01T12:23']);
        self::assertSame(303, $r->status, $r->body);
        $saved = $this->service->get($t['id']);
        self::assertSame('2099-01-01T10:30:00.000000Z', $saved['scheduled_start_at']);
        self::assertSame('2099-01-01T11:23:34.654321Z', $saved['scheduled_end_at']);
        $this->service->schedule($t['id'], '2099-01-01T10:17:12.123456Z', '2099-01-01T11:23:34.654321Z');
        $token = $this->form($t['id']);
        $r = $this->post($t['id'], ['schedule_form' => $token, 'starts_at' => '2099-01-01T11:17', 'ends_at' => '2099-01-01T12:30']);
        self::assertSame(303, $r->status, $r->body);
        $saved = $this->service->get($t['id']);
        self::assertSame('2099-01-01T10:17:12.123456Z', $saved['scheduled_start_at']);
        self::assertSame('2099-01-01T11:30:00.000000Z', $saved['scheduled_end_at']);
    }

    public function testRecalculatedEndIsVerifiedAndManualEndPreservesPrecision(): void
    {
        $task = $this->task();
        $id = $task['id'];
        $oldStart = '2099-01-01T10:00:00Z';
        $oldEnd = '2099-01-01T11:00:34.654321Z';
        $this->service->schedule($id, $oldStart, $oldEnd);
        $before = $this->service->get($id);
        $values = ['schedule_form' => $this->form($id), 'starts_at' => '2099-01-01T11:30', 'ends_at' => '2099-01-01T12:00'];

        $preview = $this->post($id, ['preview' => 'recalculate'] + $values);
        self::assertSame(200, $preview->status, $preview->body);
        self::assertStringContainsString('name="end_auto" value="1"', $preview->body);
        self::assertStringContainsString('name="ends_at" type="datetime-local" min="0001-01-01T00:00" step="900" value="2099-01-01T12:00"', $preview->body);
        self::assertSame($before, $this->service->get($id));
        $manual = $this->post($id, ['ends_at' => '2099-01-01T12:15', 'end_auto' => '1'] + $values);
        self::assertSame(303, $manual->status, $manual->body);
        self::assertSame('2099-01-01T11:15:00.000000Z', $this->service->get($id)['scheduled_end_at']);
        $this->service->schedule($id, $oldStart, $oldEnd);
        $values['schedule_form'] = $this->form($id);
        self::assertSame(303, $this->post($id, $values)->status);
        self::assertSame('2099-01-01T11:00:34.654321Z', $this->service->get($id)['scheduled_end_at']);

        foreach (['client', 'serveur'] as $path) {
            $this->service->schedule($id, $oldStart, $oldEnd);
            $values['schedule_form'] = $this->form($id);
            if ($path === 'serveur') {
                self::assertSame(200, $this->post($id, ['preview' => 'recalculate'] + $values)->status);
            }
            $response = $this->post($id, ['end_auto' => '1', 'end_manual' => '1'] + $values);
            self::assertSame(303, $response->status, $response->body);
            self::assertSame('2099-01-01T11:00:00.000000Z', $this->service->get($id)['scheduled_end_at']);
        }
    }

    public function testForgedAutomaticSignalCannotBypassValidationOrSnapshotLock(): void
    {
        $task = $this->task();
        $id = $task['id'];
        $this->service->schedule($id, '2099-01-01T10:00:12.123456Z', '2099-01-01T11:00:34.654321Z');
        $before = $this->service->get($id);
        $values = ['schedule_form' => $this->form($id), 'starts_at' => '2099-01-01T11:30', 'ends_at' => '2099-01-01T12:00', 'end_auto' => '1'];
        foreach ([
            ['ends_at' => '2099-01-01T12:17'],
            ['ends_at' => '2099-01-01T12:00:34'],
            ['ends_at' => '2099-01-01T12:00:00.123456'],
            ['ends_at' => []],
            ['starts_at' => '2026-03-29T02:30'],
            ['starts_at' => '2026-10-25T01:45', 'ends_at' => '2026-10-25T02:15'],
        ] as $invalid) {
            $r = $this->post($id, $invalid + $values);
            self::assertSame(422, $r->status, $r->body);
            self::assertStringContainsString('name="end_auto" value="1"', $r->body);
            self::assertSame($before, $this->service->get($id));
        }
        $r = $this->post($id, ['preview' => 'recalculate', 'starts_at' => '2026-03-29T02:30'] + $values);
        self::assertSame(422, $r->status, $r->body);
        self::assertStringContainsString('name="end_auto" value="1"', $r->body);
        self::assertStringContainsString('value="2099-01-01T12:00"', $r->body);
        self::assertSame($before, $this->service->get($id));
        $this->service->update($id, ['estimated_minutes' => 45]);
        $changed = $this->service->get($id);
        $r = $this->post($id, $values);
        self::assertSame(409, $r->status, $r->body);
        self::assertSame($changed, $this->service->get($id));
    }

    public function testAutomaticSignalUsesSnapshotDurationAndElapsedTimeAcrossDst(): void
    {
        $task = $this->task();
        $id = $task['id'];
        $this->service->update($id, ['estimated_minutes' => null]);
        $values = ['schedule_form' => $this->form($id), 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00', 'end_auto' => '1'];
        $r = $this->post($id, $values);
        self::assertSame(303, $r->status, $r->body);
        self::assertSame('2099-01-01T11:00:00.000000Z', $this->service->get($id)['scheduled_end_at']);
        $this->service->unschedule($id);
        $this->service->update($id, ['estimated_minutes' => 17]);
        $values = ['schedule_form' => $this->form($id), 'starts_at' => '2026-03-29T01:45', 'ends_at' => '2026-03-29T03:15', 'end_auto' => '1'];
        $preview = $this->post($id, ['preview' => 'recalculate'] + $values);
        self::assertSame(200, $preview->status, $preview->body);
        self::assertStringContainsString('value="2026-03-29T03:15"', $preview->body);
        $r = $this->post($id, $values);
        self::assertSame(303, $r->status, $r->body);
        $saved = $this->service->get($id);
        self::assertSame('2026-03-29T00:45:00.000000Z', $saved['scheduled_start_at']);
        self::assertSame('2026-03-29T01:15:00.000000Z', $saved['scheduled_end_at']);
    }

    public function testAutomaticSignalPreservesOldOffQuarterEndWhenDifferentFromCalculation(): void
    {
        $task = $this->task();
        $this->service->schedule($task['id'], '2099-01-01T10:00:00Z', '2099-01-01T11:17:34.654321Z');
        $before = $this->service->get($task['id']);
        $r = $this->post($task['id'], [
            'schedule_form' => $this->form($task['id']), 'starts_at' => '2099-01-01T11:45',
            'ends_at' => '2099-01-01T12:17', 'end_auto' => '1',
        ]);
        self::assertSame(303, $r->status, $r->body);
        self::assertSame($before['scheduled_end_at'], $this->service->get($task['id'])['scheduled_end_at']);
    }

    public function testImpossibleAutomaticCalculationDoesNotInvalidateManualEnd(): void
    {
        $task = $this->task();
        $id = $task['id'];
        $this->service->schedule($id, '2099-01-01T10:00:12.123456Z', '2099-01-01T11:00:34.654321Z');
        $r = $this->post($id, [
            'schedule_form' => $this->form($id), 'starts_at' => '2099-01-01T11:00',
            'ends_at' => '2099-01-01T12:15', 'end_auto' => '1',
        ]);
        self::assertSame(303, $r->status, $r->body);
        $saved = $this->service->get($id);
        self::assertSame('2099-01-01T10:00:12.123456Z', $saved['scheduled_start_at']);
        self::assertSame('2099-01-01T11:15:00.000000Z', $saved['scheduled_end_at']);

        $r = $this->post($id, [
            'schedule_form' => $this->form($id), 'starts_at' => '2026-10-25T01:45',
            'ends_at' => '2026-10-25T03:15', 'end_auto' => '1',
        ]);
        self::assertSame(303, $r->status, $r->body);
        self::assertSame('2026-10-25T02:15:00.000000Z', $this->service->get($id)['scheduled_end_at']);
    }

    public function testInvalidValuesSnapshotsAndPreviewsNeverWrite(): void
    {
        $t = $this->task();
        $other = $this->task();
        $token = $this->form($t['id']);
        $before = $this->service->get($t['id']);
        $valid = ['schedule_form' => $token, 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00'];
        foreach ([
            ['starts_at' => '2099-01-01T11:17', 'starts_at_fraction' => '999999', 'unchanged' => '1'], ['starts_at' => '2099-01-01T11:00:01'],
            ['starts_at' => '2099-01-01T11:00:00.123456'], ['starts_at' => []],
            ['starts_at' => '2026-03-29T02:30'], ['starts_at' => '2026-10-25T02:30'],
            ['schedule_form' => ''], ['schedule_form' => $this->form($other['id'])],
        ] as $invalid) {
            $r = $this->post($t['id'], $invalid + $valid);
            self::assertSame(422, $r->status, $r->body);
            self::assertSame($before, $this->service->get($t['id']));
        }
        $r = $this->post($t['id'], ['preview' => 'recalculate'] + $valid);
        self::assertSame(200, $r->status, $r->body);
        self::assertStringContainsString('value="2099-01-01T11:30"', $r->body);
        self::assertSame($before, $this->service->get($t['id']));
        foreach (['start_today', 'start_tomorrow'] as $action) {
            $r = $this->post($t['id'], ['preview' => $action] + $valid);
            self::assertSame(200, $r->status, $r->body);
            self::assertStringContainsString('value="2099-01-01T12:00"', $r->body);
            self::assertSame($before, $this->service->get($t['id']));
        }
    }

    public function testChangedSnapshotFieldsRejectUnderLock(): void
    {
        foreach (['status', 'estimated_minutes', 'scheduled_start_at', 'scheduled_end_at'] as $field) {
            $t = $this->task();
            $this->service->schedule($t['id'], '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
            $token = $this->form($t['id']);
            if ($field === 'status') {
                $this->service->unschedule($t['id']);
            } elseif ($field === 'estimated_minutes') {
                $this->service->update($t['id'], ['estimated_minutes' => 25]);
            } elseif ($field === 'scheduled_start_at') {
                $this->service->schedule($t['id'], '2099-01-01T09:45:00Z', '2099-01-01T11:00:00Z');
            } else {
                $this->service->schedule($t['id'], '2099-01-01T10:00:00Z', '2099-01-01T11:15:00Z');
            }
            $before = $this->service->get($t['id']);
            $r = $this->post($t['id'], ['schedule_form' => $token, 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00']);
            self::assertSame(409, $r->status, $r->body);
            self::assertSame($before, $this->service->get($t['id']));
            if ($before['status'] === 'scheduled') {
                $this->service->unschedule($t['id']);
            }
        }
    }

    public function testExpiredAndOtherSessionSnapshotsAreRejected(): void
    {
        $time = 1000;
        $session = new ArraySession(true, static function () use (&$time): int { return $time; });
        $kernel = Bootstrap::kernel($this->config, $session);
        $t = $this->task();
        $page = $kernel->handle(new Request('GET', '/tasks/' . $t['id'], ['host' => '127.0.0.1:8080']));
        preg_match('/name="schedule_form" value="([a-f0-9]{64})"/', $page->body, $m);
        $values = ['schedule_form' => $m[1], 'starts_at' => '2099-01-01T11:00', 'ends_at' => '2099-01-01T12:00'];
        $before = $this->service->get($t['id']);
        self::assertSame(422, $this->post($t['id'], $values)->status);
        $time += 900;
        $kernel->handle(new Request('GET', '/tasks', ['host' => '127.0.0.1:8080']));
        $time += 901;
        $r = $kernel->handle(new Request('POST', '/tasks/' . $t['id'] . '/schedule', ['host' => '127.0.0.1:8080'], '', [], $values + ['_csrf' => $session->csrfToken()]));
        self::assertSame(422, $r->status, $r->body);
        self::assertStringContainsString('name="schedule_form" value=""', $r->body);
        self::assertStringContainsString('>Rouvrir la tâche</a>', $r->body);
        $again = $kernel->handle(new Request('POST', '/tasks/' . $t['id'] . '/schedule', ['host' => '127.0.0.1:8080'], '', [], ['schedule_form' => ''] + $values + ['_csrf' => $session->csrfToken()]));
        self::assertSame(422, $again->status, $again->body);
        self::assertSame($before, $this->service->get($t['id']));
    }

    public function testConcurrentUpdateDuringRowLockIsDetected(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open indisponible');
        }
        $task = $this->task();
        $snapshot = $this->service->get($task['id']);
        $this->pdo->beginTransaction();
        $lock = $this->pdo->prepare('SELECT id FROM tasks WHERE id = ? FOR UPDATE');
        $lock->execute([$task['id']]);
        $code = <<<'PHP'
spl_autoload_register(function($class) {
    if (str_starts_with($class, 'Actions\\Tests\\')) $file = getcwd().'/tests/'.str_replace('\\','/',substr($class,14)).'.php';
    elseif (str_starts_with($class, 'Actions\\')) $file = getcwd().'/src/'.str_replace('\\','/',substr($class,8)).'.php';
    else return;
    if (is_file($file)) require $file;
});
$env = Actions\Infrastructure\Config::processEnvironment() + Actions\Tests\Support\TestCredentials::environment();
$env['DB_NAME'] = 'actions_test';
$env['APP_ENV'] = 'test';
$service = Actions\Bootstrap::taskService(Actions\Infrastructure\Config::fromArray($env));
$snapshot = json_decode(fgets(STDIN), true, 512, JSON_THROW_ON_ERROR);
echo "ready\n"; flush();
try {
    $service->scheduleFromSnapshot($snapshot['id'], '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z', $snapshot);
    echo "saved\n";
} catch (Actions\Application\ScheduleSnapshotConflict) {
    echo "conflict\n";
}
PHP;
        $process = proc_open([PHP_BINARY, '-r', $code], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2));
        self::assertIsResource($process);
        fwrite($pipes[0], json_encode($snapshot, JSON_THROW_ON_ERROR) . "\n");
        fclose($pipes[0]);
        self::assertSame("ready\n", fgets($pipes[1]));
        $read = [$pipes[1]];
        $write = null;
        $except = null;
        self::assertSame(0, stream_select($read, $write, $except, 0, 200000), 'Le service doit attendre le verrou de ligne.');
        $update = $this->pdo->prepare('UPDATE tasks SET estimated_minutes = 45 WHERE id = ?');
        $update->execute([$task['id']]);
        $this->pdo->commit();
        self::assertSame("conflict\n", fgets($pipes[1]));
        fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        self::assertSame(0, proc_close($process), $errors);
        self::assertSame('todo', $this->service->get($task['id'])['status']);
        self::assertSame(45, $this->service->get($task['id'])['estimated_minutes']);
    }

    public function testBusinessRefusalsKeepTheirMessagesAndTimestamp(): void
    {
        $first = $this->task();
        $second = $this->task();
        $this->service->schedule($first['id'], '2099-01-01T10:00:00Z', '2099-01-01T11:00:00Z');
        $before = $this->service->get($second['id']);
        $r = $this->post($second['id'], ['schedule_form' => $this->form($second['id']), 'starts_at' => '2099-01-01T11:30', 'ends_at' => '2099-01-01T12:30']);
        self::assertSame(409, $r->status, $r->body);
        self::assertStringContainsString('La plage chevauche « Tâche » (2099-01-01T10:00:00.000000Z — 2099-01-01T11:00:00.000000Z).', $r->body);
        self::assertSame($before, $this->service->get($second['id']));
        $required = $this->task();
        $this->service->addRequiredAction($second['id'], $required['id']);
        $before = $this->service->get($second['id']);
        $r = $this->post($second['id'], ['schedule_form' => $this->form($second['id']), 'starts_at' => '2099-01-02T11:00', 'ends_at' => '2099-01-02T12:00']);
        self::assertSame(409, $r->status, $r->body);
        self::assertStringContainsString('La planification est incompatible avec « Tâche » (non planifié).', $r->body);
        self::assertSame($before, $this->service->get($second['id']));
    }
}
