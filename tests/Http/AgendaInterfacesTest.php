<?php

declare(strict_types=1);

namespace Actions\Tests\Http;

use Actions\Tests\Support\TestCredentials;

final class AgendaInterfacesTest extends HttpTestCase
{
    public function testRestAndMcpAgendaRequireTheUserBearerToken(): void
    {
        foreach ([null, 'Bearer ' . TestCredentials::importBearerToken()] as $authorization) {
            self::assertSame(401, $this->call('GET', '/api/v1/agenda', ['authorization' => $authorization])->status);
            $response = $this->mcp([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => 'list_agenda', 'arguments' => ['starts_at' => '2026-01-01T00:00:00Z', 'ends_at' => '2026-01-02T00:00:00Z']],
            ], ['authorization' => $authorization]);
            self::assertSame(401, $response->status);
        }
    }

    public function testImportTokenDoesNotDiscoverAgenda(): void
    {
        $response = $this->mcp([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'tools/list',
        ], ['authorization' => 'Bearer ' . TestCredentials::importBearerToken()]);
        self::assertSame(200, $response->status);
        $tools = $this->decode($response)['result']['tools'];
        self::assertNotContains('list_agenda', array_column($tools, 'name'));
    }

    public function testRestAgendaAllowsOnlyGet(): void
    {
        $response = $this->call('POST', '/api/v1/agenda');
        self::assertSame(405, $response->status);
        self::assertSame('GET', $response->headers['Allow']);
    }
}
