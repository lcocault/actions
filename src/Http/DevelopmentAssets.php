<?php

declare(strict_types=1);

namespace Actions\Http;

/** Service de la feuille de style préfixée, uniquement pour le serveur PHP de développement. */
final class DevelopmentAssets
{
    public static function response(string $method, string $path, string $prefix, string $directory): ?Response
    {
        if ($prefix === '' || !in_array($method, ['GET', 'HEAD'], true)
            || $path !== $prefix . '/assets/portal.css') {
            return null;
        }

        $root = realpath($directory);
        $file = realpath($directory . '/portal.css');
        if ($root === false || $file === false
            || dirname($file) !== $root
            || !is_file($file) || !is_readable($file)) {
            return null;
        }

        $body = $method === 'HEAD' ? '' : file_get_contents($file);
        if ($body === false) {
            return null;
        }

        return new Response(200, ['Content-Type' => 'text/css; charset=utf-8'], $body);
    }
}
