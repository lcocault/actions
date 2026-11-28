<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Application\InvalidTask;
use Actions\Application\ScheduleValidator;
use PHPUnit\Framework\TestCase;

final class ScheduleValidatorTest extends TestCase
{
    public function testRoundingAndUtcBoundaries(): void
    {
        $validator = new ScheduleValidator();
        self::assertSame(
            ['starts_at' => '2025-12-31T23:59:59.999999Z', 'ends_at' => '2026-01-01T00:00:00.000000Z'],
            $validator->period('2025-12-31T23:59:59.9999989Z', '2025-12-31T23:59:59.9999995Z'),
        );
        self::assertSame(
            ['starts_at' => '0001-01-01T00:00:00.000000Z', 'ends_at' => '0001-01-01T00:00:00.000001Z'],
            $validator->period('0001-01-01T00:00:00Z', '0001-01-01T00:00:00.0000005Z'),
        );
        foreach ([
            ['0001-01-01T00:00:00+01:00', '2026-01-01T00:00:00Z', 'starts_at'],
            ['2026-01-01T00:00:00Z', '9999-12-31T23:00:00-02:00', 'ends_at'],
            ['2026-01-01T00:00:00Z', '9999-12-31T23:59:59.9999995Z', 'ends_at'],
        ] as [$start, $end, $field]) {
            try {
                $validator->period($start, $end);
                self::fail('Date hors plage attendue.');
            } catch (InvalidTask $e) {
                self::assertSame('datetime_invalid', $e->code());
                self::assertSame($field, $e->details()['field']);
            }
        }
    }

    public function testRoundingDoesNotSilentlyAcceptACollapsedInterval(): void
    {
        try {
            (new ScheduleValidator())->period('2026-01-01T00:00:00.0000001Z', '2026-01-01T00:00:00.0000004Z');
            self::fail('Plage annulée par arrondi.');
        } catch (InvalidTask $e) {
            self::assertSame('period_invalid', $e->code());
        }
    }
}
