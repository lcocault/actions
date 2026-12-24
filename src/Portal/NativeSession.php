<?php

declare(strict_types=1);

namespace Actions\Portal;

/** Session PHP native : cookie `actions_session` (HttpOnly, SameSite=Strict, Secure si HTTPS), durée maximale = 10 h. */
final class NativeSession implements Session
{
    private const COOKIE = 'actions_session';
    private const MAX_AGE = 36_000;
    private const IDLE_TIMEOUT = 36_000;

    public function __construct(private readonly bool $secure = false, private readonly string $cookiePath = '/')
    {
    }

    public function csrfToken(): string
    {
        $this->start();
        $token = $_SESSION['csrf'] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $_SESSION['csrf'] = $token;
        }

        return $token;
    }

    public function isAuthenticated(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE[self::COOKIE])) {
            return false;
        }
        $this->start();
        $created = $_SESSION['authenticated_at'] ?? null;
        $activity = $_SESSION['last_activity'] ?? null;
        $now = time();
        if (!is_int($created) || !is_int($activity)
            || $now < $created || $now < $activity
            || $now - $created >= self::MAX_AGE || $now - $activity >= self::IDLE_TIMEOUT) {
            unset($_SESSION['authenticated_at'], $_SESSION['last_activity']);

            return false;
        }
        $_SESSION['last_activity'] = $now;

        return true;
    }

    public function authenticate(): void
    {
        $this->start();
        if (!session_regenerate_id(true)) {
            throw new \RuntimeException('Session indisponible.');
        }
        $now = time();
        unset($_SESSION['schedule_snapshots']);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['authenticated_at'] = $now;
        $_SESSION['last_activity'] = $now;
    }

    public function logout(): void
    {
        $this->start();
        $_SESSION = [];
        $name = session_name();
        session_destroy();
        setcookie($name, '', [
            'expires' => time() - 3600,
            'path' => $this->cookiePath,
            'secure' => $this->secure,
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    }

    public function flash(array $message): void
    {
        $this->start();
        $_SESSION['flash'] = $message;
    }

    public function pullFlash(): ?array
    {
        // Sans cookie de session, aucun message n'est en attente : on évite de créer une session.
        if (session_status() !== PHP_SESSION_ACTIVE && !isset($_COOKIE[self::COOKIE])) {
            return null;
        }
        $this->start();
        $message = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);

        return is_array($message) ? $message : null;
    }

    public function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }

    public function storeScheduleSnapshot(array $snapshot): string
    {
        $this->start();
        $snapshots = $_SESSION['schedule_snapshots'] ?? [];
        $snapshots = array_filter($snapshots, static fn ($s): bool => is_array($s) && ($s['created'] ?? 0) > time() - 1800);
        $snapshots = array_slice($snapshots, -63, null, true);
        $id = bin2hex(random_bytes(32));
        $snapshots[$id] = ['created' => time(), 'snapshot' => $snapshot];
        $_SESSION['schedule_snapshots'] = $snapshots;
        return $id;
    }

    public function scheduleSnapshot(string $id): ?array
    {
        $this->start();
        $entry = $_SESSION['schedule_snapshots'][$id] ?? null;
        return is_array($entry) && ($entry['created'] ?? 0) > time() - 1800 && is_array($entry['snapshot'] ?? null)
            ? $entry['snapshot'] : null;
    }

    private function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name(self::COOKIE);
        if (!session_start($this->options())) {
            throw new \RuntimeException('Session indisponible.');
        }
    }

    /** @return array<string,mixed> */
    public function options(): array
    {
        return [
            'cookie_httponly' => true,
            'cookie_samesite' => 'Strict',
            'cookie_secure' => $this->secure,
            'cookie_path' => $this->cookiePath,
            'cookie_lifetime' => self::MAX_AGE,
            'gc_maxlifetime' => self::MAX_AGE,
            'use_strict_mode' => true,
            'use_only_cookies' => true,
            'cache_limiter' => '', // les en-têtes de cache sont posés par le portail
        ];
    }
}
