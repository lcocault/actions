<?php

declare(strict_types=1);

namespace Actions\Tests\Integration;

use Actions\Bootstrap;
use Actions\Http\Request;
use Actions\Http\Response;
use Actions\Infrastructure\Config;
use Actions\Tests\Support\ArraySession;
use Actions\Tests\Support\TestCredentials;

final class PortalAuthenticationTest extends DbTestCase
{
    private \Actions\Http\Kernel $kernel;
    private ArraySession $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->migrateFresh();
        $this->session = new ArraySession(false);
        $config = new Config(
            'test',
            $this->config->dbHost,
            $this->config->dbPort,
            $this->config->dbName,
            $this->config->dbUser,
            $this->config->dbPassword,
            authBearerToken: TestCredentials::bearerToken(),
            portalPasswordHash: TestCredentials::passwordHash(),
            portalLoginRateLimitKey: TestCredentials::rateLimitKey(),
        );
        $this->kernel = Bootstrap::kernel($config, $this->session);
    }

    public function testWrongPasswordsAreLimitedWithoutStoringClientAddress(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->login('wrong-password', '192.0.2.10');
            self::assertSame(401, $response->status, $response->body);
            self::assertStringNotContainsString('wrong-password', $response->body);
        }

        $limited = $this->login('test-portal-password', '192.0.2.10');
        self::assertSame(429, $limited->status);
        self::assertStringNotContainsString('test-portal-password', $limited->body);

        $rows = $this->pdo->query('SELECT client_hash FROM portal_login_attempts')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(1, $rows);
        self::assertSame(hash_hmac('sha256', '192.0.2.10', TestCredentials::rateLimitKey()), $rows[0]);
    }

    public function testSuccessfulLoginClearsAttemptsAndLogoutRequiresCsrf(): void
    {
        self::assertSame(401, $this->login('wrong-password', '192.0.2.20')->status);
        $csrf = $this->csrfToken();
        $response = $this->post('/login', ['password' => 'test-portal-password', '_csrf' => $csrf], '192.0.2.20');
        self::assertSame(303, $response->status);
        self::assertSame('/tasks', $response->headers['Location']);
        self::assertTrue($this->session->isAuthenticated());
        self::assertSame(0, (int) $this->pdo->query('SELECT count(*) FROM portal_login_attempts')->fetchColumn());

        $logout = $this->post('/logout', ['_csrf' => $this->session->csrfToken()], '192.0.2.20');
        self::assertSame(303, $logout->status);
        self::assertSame('/login', $logout->headers['Location']);
        self::assertFalse($this->session->isAuthenticated());
    }

    public function testLoginCsrfCheckRunsBeforeRateLimiter(): void
    {
        $response = $this->post('/login', ['password' => 'wrong-password'], '192.0.2.30');
        self::assertSame(403, $response->status);
        self::assertSame(0, (int) $this->pdo->query('SELECT count(*) FROM portal_login_attempts')->fetchColumn());
    }

    private function login(string $password, string $ip): Response
    {
        return $this->post('/login', ['password' => $password, '_csrf' => $this->csrfToken()], $ip);
    }

    private function csrfToken(): string
    {
        $page = $this->kernel->handle(new Request('GET', '/login', ['host' => '127.0.0.1:8080']));
        self::assertSame(200, $page->status);
        self::assertSame(1, preg_match('/name="_csrf" value="([0-9a-f]{64})"/', $page->body, $matches));

        return $matches[1];
    }

    /** @param array<string,string> $form */
    private function post(string $path, array $form, string $ip): Response
    {
        return $this->kernel->handle(new Request(
            'POST',
            $path,
            ['host' => '127.0.0.1:8080', 'origin' => 'http://127.0.0.1:8080'],
            '',
            [],
            $form,
            $ip,
        ));
    }
}
