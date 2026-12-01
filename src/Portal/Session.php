<?php

declare(strict_types=1);

namespace Actions\Portal;

/**
 * Session minimale du portail : jeton CSRF et un message flash. Aucun compte.
 *
 * Message flash : {type: success|error, text: string, link?: {label: string, path: string}}.
 */
interface Session
{
    public function csrfToken(): string;

    public function isAuthenticated(): bool;

    public function authenticate(): void;

    public function logout(): void;

    /** @param array<string,mixed> $message */
    public function flash(array $message): void;

    /** @return ?array<string,mixed> lu et supprimé */
    public function pullFlash(): ?array;

    /** @param array<string,mixed> $snapshot */
    public function storeScheduleSnapshot(array $snapshot): string;

    /** @return ?array<string,mixed> */
    public function scheduleSnapshot(string $id): ?array;

    public function close(): void;
}
