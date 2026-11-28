<?php

declare(strict_types=1);

namespace Actions\Infrastructure;

final class Config
{
    public const ENVIRONMENTS = ['local', 'test', 'production'];
    public const DEFAULT_PORTAL_HOSTS = ['127.0.0.1', 'localhost', '[::1]'];
    public const DEFAULT_MCP_HOSTS = ['127.0.0.1', 'localhost', '[::1]'];
    public const DEFAULT_REST_HOSTS = ['127.0.0.1', 'localhost', '[::1]'];

    /**
     * @param list<string> $mcpAllowedOrigins
     * @param list<string> $portalAllowedHosts noms d'hôte (sans port) acceptés dans `Host` par le portail
     * @param list<string> $mcpAllowedHosts noms d'hôte (sans port) acceptés dans `Host` par POST /mcp
     * @param list<string> $restAllowedHosts noms d'hôte (sans port) acceptés dans `Host` par REST
     * @param string $appBasePath préfixe d'URL normalisé : `''` (aucun) ou `/seg[/seg...]` sans barre finale
     */
    public function __construct(
        public readonly string $appEnv,
        public readonly string $dbHost,
        public readonly int $dbPort,
        public readonly string $dbName,
        public readonly string $dbUser,
        public readonly string $dbPassword,
        public readonly array $mcpAllowedOrigins = [],
        public readonly array $portalAllowedHosts = self::DEFAULT_PORTAL_HOSTS,
        public readonly array $mcpAllowedHosts = self::DEFAULT_MCP_HOSTS,
        public readonly string $appBasePath = '',
        public readonly string $authBearerToken = '',
        public readonly string $portalPasswordHash = '',
        public readonly string $portalLoginRateLimitKey = '',
        public readonly array $restAllowedHosts = self::DEFAULT_REST_HOSTS,
        public readonly string $importBearerToken = '',
    ) {
    }

    /** @param array<string,string> $env */
    public static function fromArray(array $env): self
    {
        $appEnv = $env['APP_ENV'] ?? 'production';
        if (!in_array($appEnv, self::ENVIRONMENTS, true)) {
            throw new \InvalidArgumentException('APP_ENV invalide.');
        }
        foreach (['DB_NAME', 'DB_USER'] as $key) {
            if (($env[$key] ?? '') === '') {
                throw new \InvalidArgumentException("Variable de configuration manquante : $key.");
            }
        }
        foreach (['AUTH_BEARER_TOKEN', 'IMPORT_BEARER_TOKEN', 'PORTAL_PASSWORD_HASH', 'PORTAL_LOGIN_RATE_LIMIT_KEY'] as $key) {
            if (($env[$key] ?? '') === '') {
                throw new \InvalidArgumentException("Variable de configuration manquante : $key.");
            }
        }
        if (strlen($env['AUTH_BEARER_TOKEN']) < 32) {
            throw new \InvalidArgumentException('AUTH_BEARER_TOKEN invalide.');
        }
        if (strlen($env['IMPORT_BEARER_TOKEN']) < 32 || hash_equals($env['AUTH_BEARER_TOKEN'], $env['IMPORT_BEARER_TOKEN'])) {
            throw new \InvalidArgumentException('IMPORT_BEARER_TOKEN invalide ou identique à AUTH_BEARER_TOKEN.');
        }
        if ((password_get_info($env['PORTAL_PASSWORD_HASH'])['algoName'] ?? 'unknown') === 'unknown') {
            throw new \InvalidArgumentException('PORTAL_PASSWORD_HASH invalide.');
        }
        if (strlen($env['PORTAL_LOGIN_RATE_LIMIT_KEY']) < 32) {
            throw new \InvalidArgumentException('PORTAL_LOGIN_RATE_LIMIT_KEY invalide.');
        }
        $port = $env['DB_PORT'] ?? '5432';
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new \InvalidArgumentException('DB_PORT invalide.');
        }
        $origins = array_values(array_filter(
            array_map('trim', explode(',', $env['MCP_ALLOWED_ORIGINS'] ?? '')),
            static fn (string $o): bool => $o !== '',
        ));
        // Hôtes du portail : minuscules; variable absente ou vide = défaut (local seulement).
        $hosts = self::hostList($env['PORTAL_ALLOWED_HOSTS'] ?? '');
        $mcpHosts = self::hostList($env['MCP_ALLOWED_HOSTS'] ?? '');
        $restHosts = self::hostList($env['REST_ALLOWED_HOSTS'] ?? '');

        return new self(
            $appEnv,
            ($env['DB_HOST'] ?? '') !== '' ? $env['DB_HOST'] : '127.0.0.1',
            (int) $port,
            $env['DB_NAME'],
            $env['DB_USER'],
            $env['DB_PASSWORD'] ?? '',
            $origins,
            $hosts === [] ? self::DEFAULT_PORTAL_HOSTS : $hosts,
            $mcpHosts === [] ? self::DEFAULT_MCP_HOSTS : $mcpHosts,
            self::basePath($env['APP_BASE_PATH'] ?? ''),
            $env['AUTH_BEARER_TOKEN'],
            $env['PORTAL_PASSWORD_HASH'],
            $env['PORTAL_LOGIN_RATE_LIMIT_KEY'],
            $restHosts === [] ? self::DEFAULT_REST_HOSTS : $restHosts,
            $env['IMPORT_BEARER_TOKEN'],
        );
    }

    /**
     * Normalise `APP_BASE_PATH` : `''` et `/` valent « aucun préfixe »; une barre finale unique est retirée.
     * Seuls les caractères qui ne demandent aucun encodage d'URL sont acceptés (comparable tel quel à REQUEST_URI).
     */
    private static function basePath(string $value): string
    {
        if ($value === '' || $value === '/') {
            return '';
        }
        $path = str_ends_with($value, '/') ? substr($value, 0, -1) : $value;
        if (preg_match('#\A(?:/[A-Za-z0-9._~-]+)+\z#', $path) !== 1
            || in_array('..', explode('/', $path), true) || in_array('.', explode('/', $path), true)) {
            throw new \InvalidArgumentException('APP_BASE_PATH invalide.');
        }

        return $path;
    }

    /** @return list<string> noms en minuscules, sans éléments vides */
    private static function hostList(string $value): array
    {
        return array_values(array_filter(
            array_map(static fn (string $h): string => strtolower(trim($h)), explode(',', $value)),
            static fn (string $h): bool => $h !== '',
        ));
    }

    /**
     * Charge l'environnement : les variables déjà définies priment sur le fichier.
     * Fichier : $file, sinon ACTIONS_ENV_FILE, sinon .env à la racine (facultatif).
     */
    public static function load(?string $file = null, ?array $environment = null): self
    {
        $environment ??= self::processEnvironment();
        $file ??= $environment['ACTIONS_ENV_FILE'] ?? dirname(__DIR__, 2) . '/.env';
        $fromFile = [];
        if (is_file($file) && is_readable($file)) {
            $fromFile = EnvFile::parse((string) file_get_contents($file));
        }

        return self::fromArray($environment + $fromFile);
    }

    /** @return array<string,string> */
    public static function processEnvironment(): array
    {
        $out = [];
        foreach (getenv() as $k => $v) {
            if (is_string($v)) {
                $out[(string) $k] = $v;
            }
        }

        return $out;
    }
}
