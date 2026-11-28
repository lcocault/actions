<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\AgendaWeek;
use PHPUnit\Framework\TestCase;

final class AgendaWeekTest extends TestCase
{
    public function testIsoWeekAndClockChanges(): void
    {
        $spring = new AgendaWeek('2026-W13');
        $autumn = new AgendaWeek('2026-W43');
        self::assertSame(167 * 3600, $spring->end->getTimestamp() - $spring->start->getTimestamp());
        self::assertSame(169 * 3600, $autumn->end->getTimestamp() - $autumn->start->getTimestamp());
        self::assertSame('2020-W53', (new AgendaWeek('2021-W01'))->adjacent(-7));
        self::assertSame('2021-W01', (new AgendaWeek('2020-W53'))->adjacent(7));
        self::assertNull((new AgendaWeek('0001-W02'))->adjacent(-7));
        self::assertNull((new AgendaWeek('9999-W51'))->adjacent(7));
    }
}
