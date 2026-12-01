<?php

declare(strict_types=1);

namespace Actions\Portal;

use Actions\Http\PathId;

final class Theme
{
    public static function preference(mixed $value): string
    {
        return is_string($value) && in_array($value, ['auto', 'light', 'dark'], true) ? $value : 'auto';
    }

    /** Valide un retour relatif au portail et reconstruit sa requête sans recopier d'entrée brute. */
    public static function returnPath(mixed $value): ?string
    {
        if (!is_string($value) || strlen($value) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\#]/', $value)) {
            return null;
        }
        [$path, $query] = array_pad(explode('?', $value, 2), 2, '');
        if (str_contains($path, '%') || str_starts_with($path, '//')) {
            return null;
        }
        $known = in_array($path, ['/login', '/tasks', '/tasks/new', '/projects', '/projects/new', '/matrix', '/agenda'], true);
        if (!$known && preg_match('#^/(tasks|projects)/([^/]+)(?:/(edit|delete|reopen))?$#D', $path, $m)) {
            $known = PathId::parse($m[2]) !== null && !(($m[3] ?? '') === 'reopen' && $m[1] !== 'tasks');
        }
        if (!$known || strlen($query) > 2048 || preg_match('/%(?![0-9a-fA-F]{2})/', $query)
            || preg_match('/[\x00-\x1f\x7f]/', urldecode($query))
            || substr_count($query, '&') >= 64) {
            return null;
        }
        foreach (explode('&', $query) as $parameter) {
            $key = urldecode(explode('=', $parameter, 2)[0]);
            if (substr_count($key, '[') > 4 || substr_count($key, ']') > 4) {
                return null;
            }
        }
        $params = [];
        parse_str($query, $params);
        if (!self::validParams($params, 0)) {
            return null;
        }
        $encoded = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
        return $path . ($encoded === '' ? '' : '?' . $encoded);
    }

    private static function validParams(array $params, int $depth): bool
    {
        if ($depth > 4 || count($params) > 64) {
            return false;
        }
        foreach ($params as $key => $value) {
            if (preg_match('/[\x00-\x1f\x7f]/', (string) $key)
                || (is_array($value) ? !self::validParams($value, $depth + 1) : !is_string($value) || preg_match('/[\x00-\x1f\x7f]/', $value))) {
                return false;
            }
        }
        return true;
    }
}
