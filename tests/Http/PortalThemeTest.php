<?php

declare(strict_types=1);

namespace Actions\Tests\Http;

use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Infrastructure\Config;
use Actions\Tests\Support\ArraySession;
use Actions\Tests\Support\TestCredentials;

final class PortalThemeTest extends HttpTestCase
{
    public function testThemeRouteAndGuards(): void
    {
        $session = new ArraySession(false);
        $config = new Config('test', '127.0.0.1', 1, 'db', 'user', 'pwd', [], appBasePath: '/app',
            authBearerToken: TestCredentials::bearerToken(), importBearerToken: TestCredentials::importBearerToken(),
            portalPasswordHash: TestCredentials::passwordHash(), portalLoginRateLimitKey: TestCredentials::rateLimitKey());
        $kernel = Bootstrap::kernel($config, $session);
        $host = ['host' => '127.0.0.1:8080'];
        $get = static fn (mixed $cookie): Request => new Request('GET', '/app/login', $host, cookies: ['actions_theme' => $cookie]);
        foreach (['auto', 'light', 'dark', ['dark'], 'bad'] as $cookie) {
            $response = $kernel->handle($get($cookie));
            $selected = in_array($cookie, ['auto', 'light', 'dark'], true) ? $cookie : 'auto';
            self::assertStringContainsString('data-theme="' . $selected . '"', $response->body);
            self::assertStringContainsString('value="' . $selected . '" selected', $response->body);
            self::assertArrayNotHasKey('Set-Cookie', $response->headers);
        }
        $method = $kernel->handle(new Request('GET', '/app/theme', $host));
        self::assertSame(405, $method->status);
        self::assertSame('POST', $method->headers['Allow']);
        $token = $session->csrfToken();
        foreach ([null, ['dark'], 'DARK', 'invalid'] as $value) {
            $response = $kernel->handle(new Request('POST', '/app/theme', $host, form: ['_csrf' => $token, 'theme' => $value]));
            self::assertSame(422, $response->status);
            self::assertArrayNotHasKey('Set-Cookie', $response->headers);
        }
        foreach ([['host' => 'evil.example'], $host + ['origin' => 'https://evil.example']] as $headers) {
            $response = $kernel->handle(new Request('POST', '/app/theme', $headers, form: ['_csrf' => $token, 'theme' => 'dark']));
            self::assertSame(403, $response->status);
            self::assertArrayNotHasKey('Set-Cookie', $response->headers);
        }
        $badCsrf = $kernel->handle(new Request('POST', '/app/theme', $host, form: ['_csrf' => 'bad', 'theme' => 'dark']));
        self::assertSame(403, $badCsrf->status);
        self::assertArrayNotHasKey('Set-Cookie', $badCsrf->headers);
        foreach (['auto', 'light', 'dark'] as $value) {
            $response = $kernel->handle(new Request('POST', '/app/theme', $host, form: [
                '_csrf' => $token, 'theme' => $value, 'return' => '/tasks?sort=title&status=todo',
            ]));
            self::assertSame(303, $response->status);
            self::assertSame('/app/tasks?sort=title&status=todo', $response->headers['Location']);
            self::assertStringContainsString('actions_theme=' . $value . '; Expires=', $response->headers['Set-Cookie']);
            self::assertStringContainsString('Max-Age=31536000; Path=/app; HttpOnly; SameSite=Strict', $response->headers['Set-Cookie']);
        }
        $session->authenticate();
        $fallback = $kernel->handle(new Request('POST', '/app/theme', $host, form: [
            '_csrf' => $session->csrfToken(), 'theme' => 'dark', 'return' => '//evil.example',
        ]));
        self::assertSame('/app/tasks', $fallback->headers['Location']);
    }

    public function testUnsafeReturnsAreRejected(): void
    {
        foreach (['//evil', 'https://evil', '/tasks/../login', '/tasks/%31', '/tasks\\x', "/tasks\r\nX: y",
            '/tasks?x=%0d%0aevil', '/tasks#x', '/logout', '/projects/1/reopen', '/tasks/0', '/app/tasks',
            '/tasks?' . str_repeat('a', 2049), '/tasks?x[a][b][c][d][e]=1'] as $value) {
            self::assertNull(\Actions\Portal\Theme::returnPath($value), $value);
        }
        foreach (['/login', '/tasks/1/edit', '/tasks/1/reopen', '/projects/2/delete', '/agenda?week=2026-12-01',
            '/tasks?sort=title&filter%5Bstatus%5D=todo'] as $value) {
            self::assertSame($value, \Actions\Portal\Theme::returnPath($value));
        }

    }

    public function testHttpsCookieUsesRootPathAndSecure(): void
    {
        $previous = $_SERVER['HTTPS'] ?? null;
        $_SERVER['HTTPS'] = 'on';
        try {
            $config = new Config('test', '127.0.0.1', 1, 'db', 'user', 'pwd', [],
                authBearerToken: TestCredentials::bearerToken(), importBearerToken: TestCredentials::importBearerToken(),
                portalPasswordHash: TestCredentials::passwordHash(), portalLoginRateLimitKey: TestCredentials::rateLimitKey());
            $session = new ArraySession(false);
            $response = Bootstrap::kernel($config, $session)->handle(new Request('POST', '/theme', ['host' => '127.0.0.1'], form: [
                '_csrf' => $session->csrfToken(), 'theme' => 'dark',
            ]));
            self::assertSame('/login', $response->headers['Location']);
            self::assertStringContainsString('Path=/; HttpOnly; SameSite=Strict; Secure', $response->headers['Set-Cookie']);
            self::assertStringNotContainsString('Domain=', $response->headers['Set-Cookie']);
        } finally {
            if ($previous === null) {
                unset($_SERVER['HTTPS']);
            } else {
                $_SERVER['HTTPS'] = $previous;
            }
        }
    }
}
