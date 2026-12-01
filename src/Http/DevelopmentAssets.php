<?php

declare(strict_types=1);

namespace Actions\Http;

/** Service des assets connus sous préfixe, uniquement pour le serveur PHP de développement. */
final class DevelopmentAssets
{
    public static function response(string $method, string $path, string $prefix, string $directory): ?Response
    {
        $files = ['portal.css' => 'text/css', 'schedule.js' => 'text/javascript'];
        $name = substr($path, strlen($prefix . '/assets/'));
        if ($prefix === '' || !in_array($method, ['GET', 'HEAD'], true)
            || !isset($files[$name]) || $path !== $prefix . '/assets/' . $name) {
            return null;
        }

        $root = realpath($directory);
        $file = realpath($directory . '/' . $name);
        if ($root === false || $file === false
            || dirname($file) !== $root
            || !is_file($file) || !is_readable($file)) {
            return null;
        }

        $body = $method === 'HEAD' ? '' : file_get_contents($file);
        if ($body === false) {
            return null;
        }

        return new Response(200, ['Content-Type' => $files[$name] . '; charset=utf-8'], $body);
    }
}
