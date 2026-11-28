<?php

declare(strict_types=1);

namespace Actions\Http;

final class BearerAuthentication
{
    public static function matches(?string $authorization, string $expected): bool
    {
        if ($authorization === null || preg_match('/\ABearer ([^\s]+)\z/i', $authorization, $matches) !== 1) {
            return false;
        }

        return hash_equals($expected, $matches[1]);
    }

    public static function unauthorized(): Response
    {
        return Response::json(
            401,
            ['error' => ['code' => 'unauthorized', 'message' => 'Authentification requise.']],
            ['WWW-Authenticate' => 'Bearer'],
        );
    }
}
