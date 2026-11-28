<?php

declare(strict_types=1);

namespace Actions\Tests\Http;

use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Infrastructure\Config;
use Actions\Portal\NativeSession;
use Actions\Tests\Support\ArraySession;
use Actions\Tests\Support\TestCredentials;

final class AuthenticationTest extends HttpTestCase
{
    public function testRestRequiresValidBearerButKeepsHealthPublic(): void
    {
        foreach ([null, 'Basic abc', 'invalid-token'] as $authorization) {
            $r = $this->call('GET', '/api/v1/tasks', ['authorization' => $authorization]);
            self::assertSame(401, $r->status);
            self::assertSame('Bearer', $r->headers['WWW-Authenticate']);
            self::assertSame('unauthorized', $this->decode($r)['error']['code']);
            self::assertStringNotContainsString('invalid-token', $r->body);
        }

        self::assertSame(503, $this->call('GET', '/api/v1/tasks')->status);
        self::assertSame(503, $this->call('GET', '/api/v1/health', ['authorization' => null])->status);
    }

    public function testMcpRequiresValidBearer(): void
    {
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        foreach ([null, 'invalid-token'] as $authorization) {
            $r = $this->mcp($message, ['Authorization' => $authorization]);
            self::assertSame(401, $r->status);
            self::assertSame('Bearer', $r->headers['WWW-Authenticate']);
            self::assertStringNotContainsString('invalid', $r->body);
        }

        self::assertSame(200, $this->mcp($message)->status);
    }

    public function testImportBearerIsRestrictedToReservedSlotOperations(): void
    {
        $importHeaders = ['Authorization' => 'Bearer ' . TestCredentials::importBearerToken()];
        self::assertSame(503, $this->call(
            'PUT',
            '/api/v1/reserved-slots',
            $importHeaders,
            json_encode($this->slotInput(), JSON_THROW_ON_ERROR),
        )->status);
        self::assertSame(401, $this->call('GET', '/api/v1/tasks', $importHeaders)->status);

        $list = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'];
        $tools = $this->decode($this->mcp($list, $importHeaders))['result']['tools'];
        self::assertSame(
            ['upsert_reserved_slot', 'import_reserved_slots', 'delete_reserved_slot', 'list_reserved_slots'],
            array_column($tools, 'name'),
        );
        $taskTool = ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => 'list_tasks']];
        self::assertSame(401, $this->mcp($taskTool, $importHeaders)->status);
        $slotTool = [
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => ['name' => 'list_reserved_slots', 'arguments' => [
                'starts_at' => '2026-01-01T10:00:00Z',
                'ends_at' => '2026-01-01T11:00:00Z',
            ]],
        ];
        self::assertSame(200, $this->mcp($slotTool, $importHeaders)->status);
    }

    public function testReservedSlotRoutesRequireAValidBearer(): void
    {
        foreach ([null, 'invalid-import-token'] as $authorization) {
            $r = $this->call('GET', '/api/v1/reserved-slots', ['Authorization' => $authorization]);
            self::assertSame(401, $r->status);
            self::assertSame('unauthorized', $this->decode($r)['error']['code']);
        }
        self::assertSame(503, $this->call(
            'PUT',
            '/api/v1/reserved-slots',
            [],
            json_encode($this->slotInput(), JSON_THROW_ON_ERROR),
        )->status);

        $tool = ['jsonrpc' => '2.0', 'id' => 4, 'method' => 'tools/call', 'params' => ['name' => 'list_reserved_slots']];
        $withoutToken = $this->call(
            'POST',
            '/mcp',
            ['authorization' => null, 'host' => '127.0.0.1:8080', 'content-type' => 'application/json'],
            json_encode($tool, JSON_THROW_ON_ERROR),
        );
        self::assertSame(401, $withoutToken->status);
        foreach (['invalid-import-token'] as $authorization) {
            $r = $this->mcp($tool, ['Authorization' => $authorization]);
            self::assertSame(401, $r->status);
        }
    }

    public function testPortalRedirectsUnauthenticatedVisitorsAndProtectsLoginWithCsrf(): void
    {
        $session = new ArraySession(false);
        $kernel = Bootstrap::kernel($this->config(), $session);
        $host = ['host' => '127.0.0.1:8080'];

        $protected = $kernel->handle(new Request('GET', '/tasks', $host));
        self::assertSame(302, $protected->status);
        self::assertSame('/login', $protected->headers['Location']);

        $login = $kernel->handle(new Request('GET', '/login', $host));
        self::assertSame(200, $login->status);
        self::assertSame(1, preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $login->body, $matches));
        self::assertSame('password', self::inputName($login->body));

        $post = $kernel->handle(new Request('POST', '/login', $host, '', [], ['password' => 'test-portal-password']));
        self::assertSame(403, $post->status);
    }

    public function testExpiredPortalSessionCannotReachBusinessPages(): void
    {
        $now = 1_800_000_000;
        $session = new ArraySession(true, static function () use (&$now): int {
            return $now;
        });
        $kernel = Bootstrap::kernel($this->config(), $session);
        $now += 1_800;

        $response = $kernel->handle(new Request('GET', '/tasks', ['host' => '127.0.0.1:8080']));
        self::assertSame(302, $response->status);
        self::assertSame('/login', $response->headers['Location']);
    }

    public function testPortalSessionExpiresAtAbsoluteLimitDespiteRecentActivity(): void
    {
        $now = 1_800_000_000;
        $session = new ArraySession(true, static function () use (&$now): int {
            return $now;
        });
        $kernel = Bootstrap::kernel($this->config(), $session);
        for ($elapsed = 1_700; $elapsed < 28_800; $elapsed += 1_700) {
            $now = 1_800_000_000 + $elapsed;
            self::assertSame(200, $kernel->handle(new Request('GET', '/tasks', ['host' => '127.0.0.1:8080']))->status);
        }
        $now = 1_800_000_000 + 28_800;

        $response = $kernel->handle(new Request('GET', '/tasks', ['host' => '127.0.0.1:8080']));
        self::assertSame(302, $response->status);
        self::assertSame('/login', $response->headers['Location']);
    }

    public function testNativeSessionCookieHasSecurityFlagsAndExpiration(): void
    {
        $options = (new NativeSession(true, '/actions'))->options();
        self::assertTrue($options['cookie_httponly']);
        self::assertTrue($options['cookie_secure']);
        self::assertSame('Strict', $options['cookie_samesite']);
        self::assertSame(28_800, $options['cookie_lifetime']);
        self::assertSame(28_800, $options['gc_maxlifetime']);
    }

    private function config(): Config
    {
        return new Config(
            'test',
            '127.0.0.1',
            1,
            'test_db',
            'test_user',
            '',
            authBearerToken: TestCredentials::bearerToken(),
            importBearerToken: TestCredentials::importBearerToken(),
            portalPasswordHash: TestCredentials::passwordHash(),
            portalLoginRateLimitKey: TestCredentials::rateLimitKey(),
        );
    }

    /** @return array<string,string> */
    private function slotInput(): array
    {
        return [
            'source' => 'gmail',
            'external_id' => 'event-1',
            'title' => 'Réunion',
            'starts_at' => '2026-01-01T10:00:00Z',
            'ends_at' => '2026-01-01T11:00:00Z',
            'category' => 'Perso',
        ];
    }

    private static function inputName(string $html): string
    {
        preg_match('/<input id="password" name="([^"]+)"/', $html, $matches);

        return $matches[1] ?? '';
    }
}
