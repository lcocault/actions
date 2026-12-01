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
            'scheduleValues' => ['starts_at' => '<script>', 'starts_at_fraction' => '123', 'ends_at' => '2026-01-01T10:32:12', 'ends_at_fraction' => '123450'],
            'scheduleErrors' => ['starts_at' => 'Date invalide', 'starts_at_fraction' => 'Fraction invalide'],
        ]);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('href="#f-schedule-starts_at_fraction"', $html);
        self::assertStringContainsString('aria-describedby="h-schedule-fraction error-schedule-starts_at_fraction" aria-invalid="true"', $html);
        self::assertStringContainsString('&lt;script&gt;</code>', $html);
        self::assertStringNotContainsString('value="&lt;script&gt;"', $html);
        self::assertStringContainsString('value="123450"', $html);
        self::assertStringContainsString('src="/app/assets/schedule.js"', $html);
        self::assertLessThan(strpos($html, 'name="preview"'), strpos($html, 'aria-label="Planifier"'));
        self::assertStringContainsString('formnovalidate', $html);
    }
}
