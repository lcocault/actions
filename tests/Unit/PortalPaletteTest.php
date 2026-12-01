<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use PHPUnit\Framework\TestCase;

final class PortalPaletteTest extends TestCase
{
    public function testDarkPaletteAndAutomaticPaletteMatchAndContrast(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        self::assertSame(1, preg_match('/:root\[data-theme="dark"\]\s*\{([^}]+)\}/s', $css, $dark));
        self::assertSame(1, preg_match('/@media \(prefers-color-scheme: dark\)\s*\{\s*:root\[data-theme="auto"\]\s*\{([^}]+)\}/s', $css, $auto));
        self::assertSame(preg_replace('/\s+/', '', $dark[1]), preg_replace('/\s+/', '', $auto[1]));
        preg_match_all('/--color-([\w-]+):\s*(#[0-9A-F]{6});/i', $dark[1], $matches, PREG_SET_ORDER);
        $colors = [];
        foreach ($matches as $match) {
            $colors[$match[1]] = $match[2];
        }
        $pairs = [
            'text' => ['background', 'surface', 'table-heading'],
            'text-secondary' => ['background', 'surface'],
            'accent' => ['background', 'surface', 'table-heading', 'success-background', 'error-background', 'warning-background'],
            'button-text' => ['button-background', 'danger'],
            'header-text' => ['header-background'],
            'navigation-text-active' => ['navigation-hover'],
            'status-todo-text' => ['status-todo-background'],
            'status-scheduled-text' => ['status-scheduled-background'],
            'status-in-progress-text' => ['status-in-progress-background'],
            'status-done-text' => ['status-done-background'],
            'category-pro-text' => ['category-pro-background'],
            'category-perso-text' => ['category-perso-background'],
            'due-overdue' => ['surface', 'background'],
            'due-today' => ['surface', 'background'],
            'success-text' => ['success-background'],
            'error-text' => ['error-background', 'surface', 'background'],
            'warning-text' => ['warning-background'],
        ];
        foreach ($pairs as $foreground => $backgrounds) {
            foreach ($backgrounds as $background) {
                self::assertGreaterThanOrEqual(4.5, self::contrast($colors[$foreground], $colors[$background]), "$foreground / $background");
            }
        }
        foreach ([
            'field-border' => ['surface', 'background', 'header-background'],
            'danger-border' => ['surface', 'background', 'error-background', 'danger'],
            'warning-border' => ['warning-background'],
            'focus' => ['surface', 'background', 'table-heading', 'success-background', 'error-background', 'warning-background', 'focus-outer'],
            'focus-outer' => ['header-background', 'navigation-hover', 'button-background'],
            'navigation-text-active' => ['header-background', 'navigation-hover'],
            'button-background' => ['surface', 'background'],
            'priority-filled' => ['surface', 'background'],
            'now-line' => ['surface'],
        ] as $foreground => $backgrounds) {
            foreach ($backgrounds as $background) {
                self::assertGreaterThanOrEqual(3.0, self::contrast($colors[$foreground], $colors[$background]), "$foreground / $background");
            }
        }
    }

    public function testPrescribedPaletteAndAccessibleContrast(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        preg_match('/^:root \{(.*?)^\}/ms', $css, $root);
        self::assertNotEmpty($root);
        preg_match_all('/--color-([\w-]+):\s*(#[0-9A-F]{6});/i', $root[1], $matches, PREG_SET_ORDER);
        $colors = [];
        foreach ($matches as $match) {
            $colors[$match[1]] = strtoupper($match[2]);
        }
        foreach ([
            'background' => '#F4F0FA', 'surface' => '#FCFAFF', 'border' => '#CFC3E0',
            'field-border' => '#8C7BA8', 'text' => '#241B33', 'text-secondary' => '#5D5370',
            'accent' => '#6B3FA0', 'button-text' => '#FFFFFF', 'header-background' => '#3B1F5C',
            'header-text' => '#F3ECFB', 'navigation-hover' => '#5B3488', 'navigation-text-active' => '#FFFFFF',
            'focus' => '#C026D3', 'focus-outer' => '#FFFFFF',
            'status-todo-background' => '#ECE6F3', 'status-todo-text' => '#4E4560',
            'status-scheduled-background' => '#DDF3F1', 'status-scheduled-text' => '#0F6B66',
            'status-in-progress-background' => '#FDF0D2', 'status-in-progress-text' => '#8A4300',
            'status-done-background' => '#DCF5E3', 'status-done-text' => '#166534',
            'due-overdue' => '#B91C1C', 'due-today' => '#A14A00',
            'category-pro-background' => '#E3E7F0', 'category-pro-text' => '#33415C',
            'category-perso-background' => '#F5E4F0', 'category-perso-text' => '#6B2F5E',
            'priority-filled' => '#6B3FA0',
        ] as $name => $value) {
            self::assertSame($value, $colors[$name] ?? null, $name);
        }

        $pairs = [
            'text' => ['background', 'surface', 'table-heading'],
            'text-secondary' => ['background', 'surface'],
            'accent' => ['background', 'surface', 'table-heading', 'success-background', 'error-background', 'warning-background'],
            'button-text' => ['accent', 'danger'],
            'header-text' => ['header-background'],
            'navigation-text-active' => ['navigation-hover'],
            'status-todo-text' => ['status-todo-background'],
            'status-scheduled-text' => ['status-scheduled-background'],
            'status-in-progress-text' => ['status-in-progress-background'],
            'status-done-text' => ['status-done-background'],
            'category-pro-text' => ['category-pro-background'],
            'category-perso-text' => ['category-perso-background'],
            'due-overdue' => ['surface', 'background'],
            'due-today' => ['surface', 'background'],
            'success-text' => ['success-background'],
            'error-text' => ['error-background', 'surface', 'background'],
            'warning-text' => ['warning-background'],
        ];
        foreach ($pairs as $text => $backgrounds) {
            foreach ($backgrounds as $background) {
                self::assertGreaterThanOrEqual(4.5, self::contrast($colors[$text], $colors[$background]), "$text / $background");
            }
        }
        foreach ([
            'field-border' => ['surface', 'background'],
            'focus' => ['surface', 'background', 'table-heading', 'success-background', 'error-background', 'warning-background'],
            'focus-outer' => ['header-background', 'navigation-hover', 'accent', 'focus'],
            'navigation-text-active' => ['header-background', 'navigation-hover'],
        ] as $foreground => $backgrounds) {
            foreach ($backgrounds as $background) {
                self::assertGreaterThanOrEqual(3.0, self::contrast($colors[$foreground], $colors[$background]), "$foreground / $background");
            }
        }
    }

    public function testStylesCoverControlsAndDarkNavigationFocus(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        self::assertSame(1, preg_match('/header\.site\s*\{[^}]*background:\s*var\(--color-header-background\)/s', $css));
        self::assertSame(1, preg_match('/header\.site nav a\s*\{[^}]*color:\s*var\(--color-header-text\)/s', $css));
        self::assertSame(1, preg_match('/header\.site nav a\[aria-current="page"\]\s*\{[^}]*background:\s*var\(--color-navigation-hover\);[^}]*color:\s*var\(--color-navigation-text-active\)/s', $css));
        self::assertSame(1, preg_match('/header\.site a:focus-visible, header\.site button:focus-visible, header\.site select:focus-visible, \.skip:focus-visible\s*\{[^}]*box-shadow:[^;]*var\(--color-focus\);[^}]*outline:[^;]*var\(--color-focus-outer\);[^}]*outline-offset:\s*var\(--border-width-focus\)/s', $css));
        self::assertSame(1, preg_match('/\.skip:focus\s*\{\s*left:\s*var\(--space-2\);\s*top:\s*var\(--space-2\)/', $css));
        self::assertSame(1, preg_match('/header\.site nav a\[aria-current="page"\]\s*\{[^}]*box-shadow:\s*inset 0 0 0 var\(--border-width-strong\) var\(--color-navigation-text-active\)/s', $css));
        self::assertSame(1, preg_match('/header\.site nav a\[aria-current="page"\]:focus-visible\s*\{[^}]*box-shadow:\s*inset 0 0 0 var\(--border-width-strong\) var\(--color-navigation-text-active\),\s*0 0 0 var\(--border-width-focus\) var\(--color-focus\)/s', $css));
        self::assertSame(1, preg_match('/button, \.button\s*\{[^}]*background:\s*var\(--color-button-background\); color:\s*var\(--color-button-text\)/s', $css));
        self::assertSame(1, preg_match('/header\.site button\s*\{[^}]*border-color:\s*var\(--color-button-text\)/s', $css));
        self::assertSame(1, preg_match('/\.button\.danger, button\.danger\s*\{[^}]*color:\s*var\(--color-button-text\)/s', $css));
        self::assertSame(1, preg_match('/a\s*\{\s*color:\s*var\(--color-accent\)/', $css));
        self::assertSame(1, preg_match('/\.error-summary a\s*\{\s*color:\s*var\(--color-error-text\)/', $css));
        foreach ([
            'status-todo' => 'status-todo', 'status-scheduled' => 'status-scheduled',
            'status-in_progress' => 'status-in-progress', 'status-done' => 'status-done',
            'category-pro' => 'category-pro', 'category-perso' => 'category-perso',
            'flash-success' => 'success', 'flash-error' => 'error',
        ] as $class => $token) {
            $pattern = '/\.' . preg_quote($class, '/') . '\s*\{\s*background:\s*var\(--color-' . $token
                . '-background\);\s*color:\s*var\(--color-' . $token . '-text\)/';
            self::assertSame(1, preg_match($pattern, $css), $class);
        }
        self::assertSame(1, preg_match('/\.due-date-overdue\s*\{\s*color:\s*var\(--color-due-overdue\)/', $css));
        self::assertSame(1, preg_match('/\.due-date-today\s*\{\s*color:\s*var\(--color-due-today\)/', $css));
        self::assertSame(1, preg_match('/\.priority-3 span:nth-child\(-n\+3\)\s*\{\s*background:\s*var\(--color-priority-filled\)/', $css));
        foreach (['text', 'password', 'number', 'date', 'datetime-local'] as $type) {
            self::assertSame(1, preg_match('/input\[type=' . $type . '\][^{]*\{[^}]*border:[^;]*var\(--color-field-border\)/s', $css));
            self::assertSame(1, preg_match('/input\[type=' . $type . '\][^{]*\{[^}]*font-size:\s*max\(var\(--font-size-base\), var\(--font-size-touch-min\)\)/s', $css));
        }
        self::assertSame(0, preg_match('/#[\da-f]{3,8}\b|\b(?:rgb|hsl)a?\s*\(/i', preg_replace('/--color-[\w-]+:\s*#[0-9a-f]{6};/i', '', $css)));
        foreach (glob(__DIR__ . '/../../src/Portal/Views/*.php') ?: [] as $file) {
            self::assertSame(0, preg_match('/(?:#[\da-f]{3,8}\b|\b(?:rgb|hsl)a?\s*\(|\bstyle\s*=)/i', (string) file_get_contents($file)), basename($file));
        }
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $color): float {
            $result = 0.0;
            foreach ([0.2126, 0.7152, 0.0722] as $i => $weight) {
                $channel = hexdec(substr($color, 1 + 2 * $i, 2)) / 255;
                $result += $weight * ($channel <= 0.04045 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4);
            }
            return $result;
        };
        $x = $luminance($a);
        $y = $luminance($b);
        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
