<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Http\DevelopmentAssets;
use PHPUnit\Framework\TestCase;

final class DevelopmentAssetsTest extends TestCase
{
    public function testServesPrefixedCssForGetAndHead(): void
    {
        $assets = __DIR__ . '/../../public/assets';
        $response = DevelopmentAssets::response('GET', '/actions/assets/portal.css', '/actions', $assets);
        self::assertNotNull($response);
        self::assertSame(200, $response->status);
        self::assertSame('text/css; charset=utf-8', $response->headers['Content-Type']);
        self::assertSame(file_get_contents($assets . '/portal.css'), $response->body);
        self::assertStringContainsString('.tooltip:hover::after, .tooltip:focus-visible::after', $response->body);
        self::assertStringContainsString('.icon-badge:focus-visible', $response->body);

        $head = DevelopmentAssets::response('HEAD', '/actions/assets/portal.css', '/actions', $assets);
        self::assertNotNull($head);
        self::assertSame(200, $head->status);
        self::assertSame($response->headers, $head->headers);
        self::assertSame('', $head->body);

        $nested = DevelopmentAssets::response('GET', '/app/actions/assets/portal.css', '/app/actions', $assets);
        self::assertNotNull($nested);
        self::assertSame($response->body, $nested->body);
    }

    public function testRejectsTraversalUnknownFilesAndWrongScope(): void
    {
        $assets = __DIR__ . '/../../public/assets';
        foreach ([
            '/actions/assets/../index.php',
            '/actions/assets/../../README.md',
            '/actions/assets/%2e%2e/index.php',
            '/actions/assets/%2e%2e%2findex.php',
            '/actions/assets/..%2findex.php',
            '/actions/assets/./portal.css',
            '/actions/assets/portal.css/../../index.php',
            '/actions/assets/missing.css',
            '/actions/assets/icons.php',
            '/actions/assets/ICONS-LICENSE.txt',
            '/actions/assets/icons.svg',
            '/actions/assets/PORTAL.css',
            '/actions/assets/%70ortal.css',
            '/actions/assets/portal.css/',
            '/actionsfoo/assets/portal.css',
            '/assets/portal.css',
        ] as $path) {
            self::assertNull(DevelopmentAssets::response('GET', $path, '/actions', $assets), $path);
        }
        self::assertNull(DevelopmentAssets::response('POST', '/actions/assets/portal.css', '/actions', $assets));
        self::assertNull(DevelopmentAssets::response('GET', '/actions/assets/portal.css', '', $assets));
        self::assertNull(DevelopmentAssets::response('GET', '/actions/assets/portal.css', '/actions', __DIR__));
    }

    public function testServesOnlyKnownJavascriptUnderPrefix(): void
    {
        $assets = __DIR__ . '/../../public/assets';
        $get = DevelopmentAssets::response('GET', '/actions/assets/schedule.js', '/actions', $assets);
        self::assertNotNull($get);
        self::assertSame('text/javascript; charset=utf-8', $get->headers['Content-Type']);
        self::assertSame(file_get_contents($assets . '/schedule.js'), $get->body);
        $head = DevelopmentAssets::response('HEAD', '/actions/assets/schedule.js', '/actions', $assets);
        self::assertSame('', $head->body);
        self::assertNull(DevelopmentAssets::response('POST', '/actions/assets/schedule.js', '/actions', $assets));
        self::assertNull(DevelopmentAssets::response('GET', '/actions/assets/%73chedule.js', '/actions', $assets));
    }
}
