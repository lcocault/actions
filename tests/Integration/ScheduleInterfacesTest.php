<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Bootstrap;
use Actions\Http\Kernel;
use Actions\Http\Request;
use Actions\Http\Response;
use Actions\Tests\Support\TestCredentials;

final class ScheduleInterfacesTest extends DbTestCase
{
    private Kernel $kernel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->kernel = Bootstrap::kernel($this->config);
    }

    private function rest(string $method, string $path, ?array $body = null): Response
    {
        return $this->kernel->handle(new Request($method, $path, TestCredentials::authenticatedHeaders(), $body === null ? '' : json_encode($body, JSON_THROW_ON_ERROR)));
    }

    private function tool(string $name, array $arguments): array
    {
        $body = json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => $arguments]], JSON_THROW_ON_ERROR);
        $response = $this->kernel->handle(new Request('POST', '/mcp', TestCredentials::authenticatedHeaders(['content-type' => 'application/json']), $body));
        self::assertSame(200, $response->status, $response->body);

        return json_decode($response->body, true, 32, JSON_THROW_ON_ERROR)['result'];
    }

    private function task(string $title): array
    {
        $response = $this->rest('POST', '/api/v1/tasks', ['title' => $title, 'project' => 'Divers Pro']);
        self::assertSame(201, $response->status, $response->body);

        return json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
    }

    private function value(array $result, bool $isError = false): array
    {
        self::assertSame($isError, $result['isError']);

        return json_decode($result['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
    }

    public function testSchedulingAndUnschedulingAcrossInterfaces(): void
    {
        $task = $this->task('Planifiée');
        $id = $task['id'];
        self::assertNull($task['scheduled_start_at']);
        self::assertNull($task['scheduled_end_at']);
        self::assertFalse($task['schedule_overdue']);
        $period = ['starts_at' => '2025-01-01T10:00:00+01:00', 'ends_at' => '2025-01-01T11:00:00+01:00'];
        $response = $this->rest('PUT', "/api/v1/tasks/$id/schedule", $period);
        self::assertSame(200, $response->status, $response->body);
        $scheduled = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR);
        self::assertSame('scheduled', $scheduled['status']);
        self::assertStringStartsWith('2025-01-01T09:00:00', $scheduled['scheduled_start_at']);
        self::assertStringEndsWith('Z', $scheduled['scheduled_start_at']);
        self::assertTrue($scheduled['schedule_overdue']);
        self::assertSame($scheduled, json_decode($this->rest('GET', "/api/v1/tasks/$id")->body, true, 32, JSON_THROW_ON_ERROR));
        self::assertSame($scheduled, json_decode($this->rest('GET', '/api/v1/tasks')->body, true, 32, JSON_THROW_ON_ERROR)[0]);
        $period = ['starts_at' => '2025-01-01T12:00:00Z', 'ends_at' => '2025-01-01T13:00:00Z'];
        $rescheduled = $this->value($this->tool('schedule_task', ['id' => $id] + $period));
        self::assertSame('scheduled', $rescheduled['status']);
        self::assertStringStartsWith('2025-01-01T12:00:00', $rescheduled['scheduled_start_at']);
        $unscheduled = $this->value($this->tool('unschedule_task', ['id' => $id]));
        self::assertSame('todo', $unscheduled['status']);
        self::assertNull($unscheduled['scheduled_start_at']);
        self::assertNull($unscheduled['scheduled_end_at']);
        self::assertFalse($unscheduled['schedule_overdue']);
        $this->value($this->tool('schedule_task', ['id' => $id] + $period));
        $response = $this->rest('DELETE', "/api/v1/tasks/$id/schedule");
        self::assertSame(200, $response->status, $response->body);
        self::assertSame('todo', json_decode($response->body, true, 32, JSON_THROW_ON_ERROR)['status']);
    }

    public function testErrorParityForInvalidMissingConflictAndDependency(): void
    {
        $task = $this->task('Première');
        $other = $this->task('Seconde');
        $period = ['starts_at' => '2026-01-01T10:00:00Z', 'ends_at' => '2026-01-01T11:00:00Z'];
        $this->rest('PUT', "/api/v1/tasks/{$task['id']}/schedule", $period);
        $cases = [
            [$other['id'], $period, 409, 'schedule_conflict'],
            [$other['id'], ['starts_at' => 'invalide', 'ends_at' => $period['ends_at']], 422, 'datetime_invalid'],
            [999999, $period, 404, 'task_not_found'],
        ];
        foreach ($cases as [$id, $input, $status, $code]) {
            $rest = $this->rest('PUT', "/api/v1/tasks/$id/schedule", $input);
            $mcp = $this->tool('schedule_task', ['id' => $id] + $input);
            self::assertSame($status, $rest->status, $rest->body);
            self::assertSame($rest->body, $mcp['content'][0]['text']);
            $error = $this->value($mcp, true)['error'];
            self::assertSame($code, $error['code']);
            if ($code === 'schedule_conflict') {
                self::assertSame('task', $error['details']['conflicts'][0]['type']);
                self::assertSame($task['id'], $error['details']['conflicts'][0]['id']);
                foreach (['title', 'starts_at', 'ends_at'] as $key) {
                    self::assertArrayHasKey($key, $error['details']['conflicts'][0]);
                }
            }
        }
        $dependent = $this->task('Dépendante');
        $prerequisite = $this->task('Prérequis');
        $this->rest('PUT', "/api/v1/tasks/{$dependent['id']}/required-actions/{$prerequisite['id']}");
        $freePeriod = ['starts_at' => '2026-01-01T12:00:00Z', 'ends_at' => '2026-01-01T13:00:00Z'];
        $rest = $this->rest('PUT', "/api/v1/tasks/{$dependent['id']}/schedule", $freePeriod);
        $mcp = $this->tool('schedule_task', ['id' => $dependent['id']] + $freePeriod);
        self::assertSame(409, $rest->status, $rest->body);
        self::assertSame($rest->body, $mcp['content'][0]['text']);
        $error = $this->value($mcp, true)['error'];
        self::assertSame('schedule_dependency_conflict', $error['code']);
        self::assertSame('task', $error['details']['dependencies'][0]['type']);
        self::assertSame($prerequisite['id'], $error['details']['dependencies'][0]['id']);

        $status = $this->rest('PATCH', "/api/v1/tasks/{$dependent['id']}", ['status' => 'scheduled']);
        self::assertSame(422, $status->status, $status->body);
        $mcp = $this->tool('change_task_status', ['id' => $dependent['id'], 'status' => 'scheduled']);
        self::assertSame($status->body, $mcp['content'][0]['text']);
        self::assertSame('schedule_required', $this->value($mcp, true)['error']['code']);
    }

    public function testReservedSlotReportsScheduledConflictsOnBothInterfaces(): void
    {
        $task = $this->task('Occupée');
        $period = ['starts_at' => '2026-02-01T10:00:00Z', 'ends_at' => '2026-02-01T11:00:00Z'];
        $scheduled = $this->rest('PUT', "/api/v1/tasks/{$task['id']}/schedule", $period);
        self::assertSame(200, $scheduled->status, $scheduled->body);
        $slot = ['source' => 'gmail', 'external_id' => 'meeting', 'title' => 'Réunion', 'category' => 'Perso'] + $period;
        $response = $this->rest('PUT', '/api/v1/reserved-slots', $slot);
        self::assertSame(201, $response->status, $response->body);
        $conflicts = json_decode($response->body, true, 32, JSON_THROW_ON_ERROR)['conflicts'];
        self::assertSame([$task['id']], array_column($conflicts, 'id'));
        $slot['external_id'] = 'mcp-meeting';
        $value = $this->value($this->tool('upsert_reserved_slot', $slot));
        self::assertSame([$task['id']], array_column($value['conflicts'], 'id'));
        self::assertSame('scheduled', json_decode($this->rest('GET', "/api/v1/tasks/{$task['id']}")->body, true, 32, JSON_THROW_ON_ERROR)['status']);
    }
}
