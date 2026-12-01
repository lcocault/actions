<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\ParisSchedule;
use PHPUnit\Framework\TestCase;

final class ParisScheduleTest extends TestCase
{
    public function testPortalInputsPreserveOnlyUnchangedAndRejectAmbiguity(): void
    {
        self::assertSame('2026-01-01T09:17:42.123456Z', ParisSchedule::input('2026-01-01T10:17', '2026-01-01T09:17:42.123456Z')->format('Y-m-d\TH:i:s.u\Z'));
        self::assertSame('2026-01-01T09:30:00.000000Z', ParisSchedule::input('2026-01-01T10:30:00', '2026-01-01T09:17:42.123456Z')->format('Y-m-d\TH:i:s.u\Z'));
        foreach (['2026-01-01T10:17', '2026-01-01T10:30:01', '2026-01-01T10:30:00.000000', '2026-03-29T02:30', '2026-10-25T02:30'] as $value) {
            try {
                ParisSchedule::input($value, null);
                self::fail('Saisie acceptée : ' . $value);
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }

        }
        try {
            ParisSchedule::input('2026-10-25T02:30', '2026-10-25T00:30:12.123456Z');
            self::fail('Heure ambiguë acceptée');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(ParisSchedule::INVALID, $e->getMessage());
        }
    }

    public function testElapsedEndRejectsAmbiguousAndNonQuarterResults(): void
    {
        self::assertSame('2026-03-29T03:30', ParisSchedule::calculatedEnd(ParisSchedule::input('2026-03-29T01:30', null), 60));
        self::assertSame('2026-10-25T03:00', ParisSchedule::calculatedEnd(ParisSchedule::input('2026-10-25T01:30', null), 150));
        foreach ([
            [ParisSchedule::input('2026-10-25T01:30', null), 60],
            [ParisSchedule::input('2026-01-01T10:17', '2026-01-01T09:17:42.123456Z'), 30],
        ] as [$start, $duration]) {
            try {
                ParisSchedule::calculatedEnd($start, $duration);
                self::fail('Fin invalide acceptée');
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testStrictConversionAndPrecision(): void
    {
        foreach ([
            ['2026-01-01T10:15', '', '2026-01-01T09:15:00.000000Z'],
            ['2026-07-01T10:15:42', '123456', '2026-07-01T08:15:42.123456Z'],
            ['2024-02-29T10:00', '000001', '2024-02-29T09:00:00.000001Z'],
            ['2026-03-29T01:59:59', '999999', '2026-03-29T00:59:59.999999Z'],
            ['2026-03-29T03:00', '', '2026-03-29T01:00:00.000000Z'],
            ['2026-10-25T01:59:59', '999999', '2026-10-24T23:59:59.999999Z'],
            ['2026-10-25T03:00', '', '2026-10-25T02:00:00.000000Z'],
            ['1900-01-01T12:00', '', '1900-01-01T11:50:39.000000Z'],
            ['0001-01-01T00:09:21', '', '0001-01-01T00:00:00.000000Z'],
            ['9999-12-31T23:59', '', '9999-12-31T22:59:00.000000Z'],
            ['2026-01-01T10:00', '120000', '2026-01-01T09:00:00.120000Z'],
        ] as [$native, $fraction, $utc]) {
            $date = ParisSchedule::resolve($native, $fraction);
            self::assertSame($utc, $date->format('Y-m-d\TH:i:s.u\Z'));
            self::assertSame(['native' => $native, 'fraction' => $fraction], ParisSchedule::local($date));
        }
        self::assertSame('000000', ParisSchedule::resolve('2026-01-01T10:00', '000000')->format('u'));
    }

    public function testRejectsInvalidDatesGapsOverlapsAndBounds(): void
    {
        foreach ([
            ['2026-03-29T02:30', ''], ['2026-10-25T02:30', ''], ['2024-02-30T12:00', ''],
            ['2026-01-01T10:00Z', ''], ['2026-01-01T10:00:00.123', ''], ['0001-01-01T00:00', ''],
            [[], ''], ['0000-01-01T00:00', ''], ['2026-01-01T10:00', '123'], ['2026-01-01T10:00', '1234567'],
            ['2026-01-01T10:00', '１２３４５６'], ['2026-01-01T10:00', []], ['2026-01-01T10:00', null],
        ] as [$value, $fraction]) {
            try {
                ParisSchedule::resolve($value, $fraction);
                self::fail('Saisie acceptée : ' . json_encode([$value, $fraction]));
            } catch (\InvalidArgumentException $e) {
                self::assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testDefaultsAndElapsedDurationAcrossDst(): void
    {
        self::assertSame(['starts_at' => '2026-01-01T10:30', 'starts_at_fraction' => '', 'ends_at' => '2026-01-01T11:00', 'ends_at_fraction' => ''], ParisSchedule::defaults(new \DateTimeImmutable('2026-01-01T09:15:00Z'), 17));
        self::assertSame(60, ParisSchedule::duration(null));
        self::assertSame(15, ParisSchedule::duration(15));
        self::assertSame(30, ParisSchedule::duration(17));
        self::assertSame(['starts_at' => '2026-01-02T00:00', 'starts_at_fraction' => '', 'ends_at' => '2026-01-02T01:00', 'ends_at_fraction' => ''], ParisSchedule::defaults(new \DateTimeImmutable('2026-01-01T22:59:59Z'), 60));
        self::assertSame(['native' => '2026-03-29T03:30', 'fraction' => '000001'], ParisSchedule::end('2026-03-29T01:30', '000001', 60));
        self::assertSame(['native' => '2026-10-25T02:30', 'fraction' => ''], ParisSchedule::end('2026-10-25T01:30', '', 60));
        self::assertSame(['native' => '2026-10-25T03:00', 'fraction' => '000001'], ParisSchedule::end('2026-10-25T01:30', '000001', 150));
        self::assertSame(['starts_at' => '2026-03-29T02:00', 'starts_at_fraction' => '', 'ends_at' => '', 'ends_at_fraction' => ''], ParisSchedule::defaults(new \DateTimeImmutable('2026-03-29T00:59:00Z'), 60));
        self::assertSame(['starts_at' => '', 'starts_at_fraction' => '', 'ends_at' => '', 'ends_at_fraction' => ''], ParisSchedule::defaults(new \DateTimeImmutable('9999-12-31T22:59:59Z'), 60));
        self::assertSame(['native' => '', 'fraction' => ''], ParisSchedule::end('9999-12-31T23:30', '', 60));
    }
}
