<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Application\TaskStatus;
use PHPUnit\Framework\TestCase;

final class TaskStatusTest extends TestCase
{
    /** @return iterable<string,array{TaskStatus,TaskStatus,bool}> */
    public static function pairs(): iterable
    {
        $allowed = ['todo>in_progress', 'todo>scheduled', 'scheduled>scheduled', 'scheduled>todo', 'scheduled>in_progress', 'scheduled>done', 'in_progress>done', 'in_progress>todo', 'done>todo'];
        foreach (TaskStatus::cases() as $from) {
            foreach (TaskStatus::cases() as $to) {
                yield $from->value . '>' . $to->value => [$from, $to, in_array($from->value . '>' . $to->value, $allowed, true)];
            }
        }
    }

    public function testTransitionTable(): void
    {
        foreach (self::pairs() as [$from, $to, $allowed]) {
            self::assertSame($allowed, $from->canTransitionTo($to));
        }
    }

    public function testCodes(): void
    {
        self::assertSame(['todo', 'scheduled', 'in_progress', 'done'], TaskStatus::codes());
        self::assertNull(TaskStatus::tryFrom('Done'));
    }
}
