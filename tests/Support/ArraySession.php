<?php

declare(strict_types=1);

namespace Actions\Tests\Support;

use Actions\Portal\Session;

/** Session en mémoire pour les tests (ni en-tête ni cookie). */
final class ArraySession implements Session
{
    private ?string $token = null;
    /** @var ?array<string,mixed> */
    private ?array $flash = null;
    private ?int $authenticatedAt;
    private ?int $lastActivity;
    private array $scheduleSnapshots = [];

    /** Test fixture represents an authenticated visitor by default; auth tests can pass false. */
    public function __construct(bool $authenticated = true, private readonly ?\Closure $clock = null)
    {
        $now = $this->now();
        $this->authenticatedAt = $authenticated ? $now : null;
        $this->lastActivity = $authenticated ? $now : null;
    }

    public function csrfToken(): string
    {
        return $this->token ??= bin2hex(random_bytes(32));
    }

    public function isAuthenticated(): bool
    {
        $now = $this->now();
        if ($this->authenticatedAt === null || $this->lastActivity === null
            || $now < $this->authenticatedAt || $now < $this->lastActivity
            || $now - $this->authenticatedAt >= 36_000 || $now - $this->lastActivity >= 36_000) {
            $this->authenticatedAt = null;
            $this->lastActivity = null;

            return false;
        }
        $this->lastActivity = $now;

        return true;
    }

    public function authenticate(): void
    {
        $this->scheduleSnapshots = [];
        $this->token = bin2hex(random_bytes(32));
        $this->authenticatedAt = $this->now();
        $this->lastActivity = $this->authenticatedAt;
    }

    public function logout(): void
    {
        $this->scheduleSnapshots = [];
        $this->authenticatedAt = null;
        $this->lastActivity = null;
        $this->token = null;
    }

    public function flash(array $message): void
    {
        $this->flash = $message;
    }

    public function pullFlash(): ?array
    {
        $m = $this->flash;
        $this->flash = null;

        return $m;
    }

    public function close(): void
    {
    }

    public function storeScheduleSnapshot(array $snapshot): string
    {
        $this->scheduleSnapshots = array_filter($this->scheduleSnapshots, fn ($s): bool => $s['created'] > $this->now() - 1800);
        $this->scheduleSnapshots = array_slice($this->scheduleSnapshots, -63, null, true);
        $id = bin2hex(random_bytes(32));
        $this->scheduleSnapshots[$id] = ['created' => $this->now(), 'snapshot' => $snapshot];
        return $id;
    }

    public function scheduleSnapshot(string $id): ?array
    {
        $entry = $this->scheduleSnapshots[$id] ?? null;
        return $entry !== null && $entry['created'] > $this->now() - 1800 ? $entry['snapshot'] : null;
    }

    private function now(): int
    {
        return $this->clock === null ? time() : ($this->clock)();
    }
}
