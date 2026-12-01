<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\View;
use PHPUnit\Framework\TestCase;

final class ScheduleViewTest extends TestCase
{
    public function testRendersPrecisionErrorsAndEscapedRejectedValue(): void
    {
        $html = (new View(prefix: '/app'))->render('task_schedule', [
            'task' => ['id' => 3, 'status' => 'todo', 'estimated_minutes' => 17],
            'csrf' => 'csrf', 'scheduleError' => null,
            'scheduleValues' => ['starts_at' => '<script>', 'ends_at' => '2026-01-01T10:32'],
            'scheduleErrors' => ['starts_at' => 'Date invalide'],
            'scheduleForm' => 'form-id',
        ]);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('href="#f-schedule-starts_at"', $html);
        self::assertStringContainsString('aria-describedby="h-schedule-format error-schedule-starts_at" aria-invalid="true"', $html);
        self::assertStringContainsString('<p class="hint" id="h-schedule-format">Heures de Paris, par quart d’heure ; la fin proposée est arrondie au quart supérieur.</p>', $html);
        self::assertSame(1, substr_count($html, 'id="h-schedule-format"'));
        self::assertStringContainsString('aria-describedby="h-schedule-format" required', $html);
        self::assertStringContainsString('&lt;script&gt;</code>', $html);
        self::assertStringNotContainsString('value="&lt;script&gt;"', $html);
        self::assertStringNotContainsString('microsecondes', $html);
        self::assertSame(2, substr_count($html, 'step="900"'));
        self::assertSame(2, substr_count($html, 'min="0001-01-01T00:00"'));
        self::assertStringNotContainsString('_fraction', $html);
        self::assertLessThan(strpos($html, 'aria-label="Planifier"'), strpos($html, 'name="ends_at"'));
        self::assertStringContainsString('src="/app/assets/schedule.js"', $html);
        self::assertStringContainsString('data-minutes="30"', $html);
        self::assertLessThan(strpos($html, 'name="preview"'), strpos($html, 'aria-label="Planifier"'));
        self::assertStringContainsString('formnovalidate', $html);
        self::assertStringContainsString('name="end_auto" value=""', $html);
        self::assertStringNotContainsString('Saisir la fin manuellement', $html);
        self::assertSame(3, substr_count($html, 'name="preview"'));
    }
}
