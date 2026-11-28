<?php

declare(strict_types=1);

namespace Actions\Tests\Support;

final class TestCredentials
{
    public static function bearerToken(): string
    {
        return str_repeat('t', 48);
    }

    public static function importBearerToken(): string
    {
        return str_repeat('i', 48);
    }

    public static function rateLimitKey(): string
    {
        return str_repeat('k', 48);
    }

    public static function passwordHash(): string
    {
        static $hash = null;
        $hash ??= password_hash('test-portal-password', PASSWORD_BCRYPT, ['cost' => 4]);

        return $hash;
    }

    /** @return array<string,string> */
    public static function environment(): array
    {
        return [
            'AUTH_BEARER_TOKEN' => self::bearerToken(),
            'IMPORT_BEARER_TOKEN' => self::importBearerToken(),
            'PORTAL_PASSWORD_HASH' => self::passwordHash(),
            'PORTAL_LOGIN_RATE_LIMIT_KEY' => self::rateLimitKey(),
        ];
    }

    /** @param array<string,string> $headers @return array<string,string> */
    public static function authenticatedHeaders(array $headers = []): array
    {
        return array_change_key_case($headers) + [
            'authorization' => 'Bearer ' . self::bearerToken(),
            'host' => '127.0.0.1:8080',
        ];
    }
}
