<?php

declare(strict_types=1);

namespace Actions\Tests\Http;

use Actions\Tests\Support\TestCredentials;

final class ScheduleInterfacesTest extends HttpTestCase
{
    public function testRoutesAndStrictBody(): void
    {
        $path = '/api/v1/tasks/1/schedule';
        $method = $this->call('GET', $path);
        self::assertSame(405, $method->status);
        self::assertSame('PUT, DELETE', $method->headers['Allow']);
        self::assertSame(404, $this->call('PUT', '/api/v1/tasks/0/schedule')->status);
        foreach (['', '[]', 'null', '{'] as $body) {
            $response = $this->call('PUT', $path, [], $body);
            self::assertSame(400, $response->status);
            self::assertSame('invalid_json', $this->decode($response)['error']['code']);
        }
        $response = $this->call('PUT', $path, [], '{"starts_at":"x","ends_at":"y","extra":1}');
        self::assertSame(422, $response->status);
        self::assertSame(['code' => 'field_unknown', 'message' => 'Champ inconnu.', 'details' => ['field' => 'extra']], $this->decode($response)['error']);
    }

    public function testMcpSchemasAndArgumentGuards(): void
    {
        $tools = [];
        foreach ($this->decode($this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']))['result']['tools'] as $tool) {
            $tools[$tool['name']] = $tool;
        }
        foreach (['schedule_task' => ['id', 'starts_at', 'ends_at'], 'unschedule_task' => ['id']] as $name => $required) {
            $schema = $tools[$name]['inputSchema'];
            self::assertSame($required, $schema['required']);
            self::assertSame($required, array_keys($schema['properties']));
            self::assertFalse($schema['additionalProperties']);
            self::assertSame('integer', $schema['properties']['id']['type']);
        }
        foreach (['starts_at', 'ends_at'] as $field) {
            self::assertSame('date-time', $tools['schedule_task']['inputSchema']['properties'][$field]['format']);
            self::assertStringContainsString('décalage explicite', $tools['schedule_task']['inputSchema']['properties'][$field]['description']);
        }
        foreach (['schedule_task', 'unschedule_task'] as $name) {
            $rpc = $this->decode($this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => ['id' => 0]]]));
            self::assertTrue($rpc['result']['isError']);
            $error = json_decode($rpc['result']['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
            self::assertSame('argument_invalid', $error['error']['code']);
            $rpc = $this->decode($this->mcp(['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => ['id' => 1, 'extra' => 1]]]));
            self::assertTrue($rpc['result']['isError']);
            $error = json_decode($rpc['result']['content'][0]['text'], true, 32, JSON_THROW_ON_ERROR);
            self::assertSame('field_unknown', $error['error']['code']);
        }
        foreach (['upsert_reserved_slot', 'import_reserved_slots'] as $name) {
            self::assertStringContainsString('tâches planifiées', $tools[$name]['description']);
            self::assertStringNotContainsString('issue #20', $tools[$name]['description']);
        }
    }

    public function testScheduleRequiresUserBearer(): void
    {
        foreach ([null, 'Bearer ' . TestCredentials::importBearerToken()] as $authorization) {
            $headers = ['Authorization' => $authorization];
            self::assertSame(401, $this->call('PUT', '/api/v1/tasks/1/schedule', $headers, '{}')->status);
            self::assertSame(401, $this->call('DELETE', '/api/v1/tasks/1/schedule', $headers)->status);
            foreach (['schedule_task', 'unschedule_task'] as $name) {
                $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => $name, 'arguments' => ['id' => 1]]];
                self::assertSame(401, $this->mcp($message, $headers)->status);
            }
        }
    }
}
