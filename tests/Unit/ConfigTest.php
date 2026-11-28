<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Infrastructure\Config;
use Actions\Infrastructure\EnvFile;
use Actions\Tests\Support\TestCredentials;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testEnvFileParsing(): void
    {
        $parsed = EnvFile::parse("# commentaire\nA=1\nB=\"deux mots\"\nexport C='x' # note\nD=val # coupé\n\nbad line\n");
        self::assertSame(['A' => '1', 'B' => 'deux mots', 'C' => 'x', 'D' => 'val'], $parsed);
    }

    public function testMissingAuthenticationConfigurationFailsExplicitly(): void
    {
        foreach (['AUTH_BEARER_TOKEN', 'IMPORT_BEARER_TOKEN', 'PORTAL_PASSWORD_HASH', 'PORTAL_LOGIN_RATE_LIMIT_KEY'] as $name) {
            try {
                $env = self::base();
                unset($env[$name]);
                Config::fromArray($env);
                self::fail("Exception attendue pour $name");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($name, $e->getMessage());
            }
        }
    }

    public function testFromArrayAppliesDefaults(): void
    {
        $c = Config::fromArray(self::base());
        self::assertSame('production', $c->appEnv);
        self::assertSame('127.0.0.1', $c->dbHost);
        self::assertSame(5432, $c->dbPort);
        self::assertSame([], $c->mcpAllowedOrigins);
        self::assertSame(['127.0.0.1', 'localhost', '[::1]'], $c->portalAllowedHosts);
        self::assertSame(['127.0.0.1', 'localhost', '[::1]'], $c->mcpAllowedHosts);
        self::assertSame(['127.0.0.1', 'localhost', '[::1]'], $c->restAllowedHosts);
        self::assertSame(TestCredentials::bearerToken(), $c->authBearerToken);
        self::assertSame(TestCredentials::importBearerToken(), $c->importBearerToken);
    }

    public function testInvalidAuthenticationConfigurationFailsWithoutEchoingSecrets(): void
    {
        foreach ([
            ['AUTH_BEARER_TOKEN' => 'short'],
            ['IMPORT_BEARER_TOKEN' => 'short'],
            ['IMPORT_BEARER_TOKEN' => TestCredentials::bearerToken()],
            ['PORTAL_PASSWORD_HASH' => 'not-a-password-hash'],
            ['PORTAL_LOGIN_RATE_LIMIT_KEY' => 'short'],
        ] as $invalid) {
            try {
                Config::fromArray(self::base($invalid));
                self::fail('Exception attendue');
            } catch (\InvalidArgumentException $e) {
                foreach ($invalid as $secret) {
                    self::assertStringNotContainsString($secret, $e->getMessage());
                }
            }
        }
    }

    public function testMcpAllowedHostsAreSplitAndLowercasedAndIndependentOfPortal(): void
    {
        $c = Config::fromArray(self::base(['MCP_ALLOWED_HOSTS' => ' Actions.Local , ,127.0.0.1']));
        self::assertSame(['actions.local', '127.0.0.1'], $c->mcpAllowedHosts);
        self::assertSame(Config::DEFAULT_PORTAL_HOSTS, $c->portalAllowedHosts);
        $c = Config::fromArray(self::base(['PORTAL_ALLOWED_HOSTS' => 'portail.local']));
        self::assertSame(Config::DEFAULT_PORTAL_HOSTS, $c->mcpAllowedHosts);
    }

    public function testRestAllowedHostsAreSplitAndLowercased(): void
    {
        $c = Config::fromArray(self::base(['REST_ALLOWED_HOSTS' => ' Api.Local , ,127.0.0.1']));
        self::assertSame(['api.local', '127.0.0.1'], $c->restAllowedHosts);
    }

    public function testEmptyMcpAllowedHostsFallBackToDefault(): void
    {
        foreach (['', ' , '] as $value) {
            $c = Config::fromArray(self::base(['MCP_ALLOWED_HOSTS' => $value]));
            self::assertSame(Config::DEFAULT_MCP_HOSTS, $c->mcpAllowedHosts);
        }
    }

    public function testPortalAllowedHostsAreSplitAndLowercased(): void
    {
        $c = Config::fromArray(self::base(['PORTAL_ALLOWED_HOSTS' => ' Actions.Local , ,127.0.0.1']));
        self::assertSame(['actions.local', '127.0.0.1'], $c->portalAllowedHosts);
    }

    public function testEmptyPortalAllowedHostsFallBackToDefault(): void
    {
        foreach (['', ' , '] as $value) {
            $c = Config::fromArray(self::base(['PORTAL_ALLOWED_HOSTS' => $value]));
            self::assertSame(Config::DEFAULT_PORTAL_HOSTS, $c->portalAllowedHosts);
        }
    }

    public function testOriginsAreSplit(): void
    {
        $c = Config::fromArray(self::base(['MCP_ALLOWED_ORIGINS' => ' http://a , ,http://b']));
        self::assertSame(['http://a', 'http://b'], $c->mcpAllowedOrigins);
    }

    public function testMissingRequiredVariable(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Config::fromArray(['DB_USER' => 'u']);
    }

    public function testInvalidEnvAndPort(): void
    {
        foreach ([['APP_ENV' => 'prod'], ['DB_PORT' => 'abc'], ['DB_PORT' => '70000']] as $bad) {
            try {
                Config::fromArray($bad + self::base());
                self::fail('Exception attendue');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testEnvironmentTakesPrecedenceOverFile(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents(
            $file,
            "DB_NAME=fichier\nDB_USER=fu\n"
            . "AUTH_BEARER_TOKEN=" . TestCredentials::bearerToken() . "\n"
            . "IMPORT_BEARER_TOKEN=" . TestCredentials::importBearerToken() . "\n"
            . "PORTAL_PASSWORD_HASH=" . TestCredentials::passwordHash() . "\n"
            . "PORTAL_LOGIN_RATE_LIMIT_KEY=" . TestCredentials::rateLimitKey() . "\n",
        );
        try {
            $c = Config::load($file, ['DB_NAME' => 'env']);
            self::assertSame('env', $c->dbName);
            self::assertSame('fu', $c->dbUser);
        } finally {
            unlink($file);
        }
    }

    /** @param array<string,string> $extra @return array<string,string> */
    private static function base(array $extra = []): array
    {
        return [
            'DB_NAME' => 'n',
            'DB_USER' => 'u',
            ...TestCredentials::environment(),
            ...$extra,
        ];
    }

    public function testAppBasePathDefaultsToNoPrefix(): void
    {
        self::assertSame('', Config::fromArray(self::base())->appBasePath);
        self::assertSame('', Config::fromArray(self::base(['APP_BASE_PATH' => '']))->appBasePath);
        self::assertSame('', Config::fromArray(self::base(['APP_BASE_PATH' => '/']))->appBasePath);
        self::assertSame('', (new Config('test', 'h', 1, 'n', 'u', 'p'))->appBasePath);
    }

    public function testAppBasePathIsNormalised(): void
    {
        foreach ([['/actions', '/actions'], ['/actions/', '/actions'], ['/a/b', '/a/b'], ['/A.b_c~d-1', '/A.b_c~d-1']] as [$in, $out]) {
            self::assertSame($out, Config::fromArray(self::base(['APP_BASE_PATH' => $in]))->appBasePath, $in);
        }
    }

    public function testInvalidAppBasePathFailsLoudly(): void
    {
        foreach (['actions', '//x', '/a//b', '/a b', '/a/../b', '/..', '/.', '/a/./b', '/a?x', '/a#b', '/%2e', '/actions//', '/é', "/a\n"] as $bad) {
            try {
                Config::fromArray(self::base(['APP_BASE_PATH' => $bad]));
                self::fail("Exception attendue pour " . json_encode($bad));
            } catch (\InvalidArgumentException $e) {
                self::assertSame('APP_BASE_PATH invalide.', $e->getMessage());
            }
        }
    }
}
