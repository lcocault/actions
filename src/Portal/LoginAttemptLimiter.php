<?php

declare(strict_types=1);

namespace Actions\Portal;

/** Au plus cinq tentatives en quinze minutes par adresse cliente, sans conserver l’adresse en clair. */
final class LoginAttemptLimiter
{
    private const MAX_ATTEMPTS = 5;

    /** @param \Closure():\PDO $connect */
    public function __construct(
        private readonly \Closure $connect,
        private readonly string $key,
    ) {
    }

    public function begin(?string $clientIp): bool
    {
        $ip = $clientIp !== null && filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : 'unknown';
        $fingerprint = hash_hmac('sha256', $ip, $this->key);
        $pdo = ($this->connect)();
        $pdo->exec("DELETE FROM portal_login_attempts WHERE window_started_at < now() - interval '1 day'");
        $statement = $pdo->prepare(
            "INSERT INTO portal_login_attempts AS stored (client_hash, attempts, window_started_at) "
            . "VALUES (:client_hash, 1, now()) "
            . "ON CONFLICT (client_hash) DO UPDATE SET "
            . "attempts = CASE WHEN stored.window_started_at <= now() - interval '15 minutes' "
            . "THEN 1 ELSE stored.attempts + 1 END, "
            . "window_started_at = CASE WHEN stored.window_started_at <= now() - interval '15 minutes' "
            . "THEN now() ELSE stored.window_started_at END "
            . "RETURNING attempts",
        );
        $statement->execute(['client_hash' => $fingerprint]);

        return (int) $statement->fetchColumn() <= self::MAX_ATTEMPTS;
    }

    public function clear(?string $clientIp): void
    {
        $ip = $clientIp !== null && filter_var($clientIp, FILTER_VALIDATE_IP) !== false ? $clientIp : 'unknown';
        $statement = ($this->connect)()->prepare('DELETE FROM portal_login_attempts WHERE client_hash = ?');
        $statement->execute([hash_hmac('sha256', $ip, $this->key)]);
    }
}
