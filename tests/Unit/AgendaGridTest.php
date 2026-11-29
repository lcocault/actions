<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\AgendaGrid;
use Actions\Portal\AgendaWeek;
use Actions\Portal\View;
use Actions\Portal\AgendaPages;
use Actions\Portal\Renderer;
use Actions\Application\AgendaRepository;
use Actions\Application\AgendaService;
use Actions\Http\Request;
use Actions\Tests\Support\ArraySession;
use PHPUnit\Framework\TestCase;

final class AgendaGridTest extends TestCase
{
    private function item(string $title, string $start, string $end, int $id = 1): array
    {
        return ['id' => $id, 'type' => 'task', 'title' => $title, 'category' => 'Pro',
            'starts_at' => $start, 'ends_at' => $end, 'schedule_overdue' => true];
    }

    public function testHalfOpenBoundariesMicrosecondsAndMultiday(): void
    {
        $items = [
            $this->item('avant', '2026-03-23T05:00:00Z', '2026-03-23T06:00:00Z'),
            $this->item('court', '2026-03-23T06:00:00Z', '2026-03-23T06:00:00.000001Z', 2),
            $this->item('traverse', '2026-03-23T05:59:00Z', '2026-03-23T20:01:00Z', 3),
            $this->item('après', '2026-03-23T20:00:00Z', '2026-03-23T21:00:00Z', 4),
            $this->item('minuit', '2026-03-23T22:00:00Z', '2026-03-23T23:00:00Z', 5),
            $this->item('deux jours', '2026-03-23T22:30:00Z', '2026-03-24T00:00:00Z', 6),
        ];
        $days = (new AgendaGrid())->days(new AgendaWeek('2026-W13'), $items, new \DateTimeImmutable('2026-03-23T06:30:00Z'));
        self::assertSame(['avant', 'traverse'], array_column($days[0]['early'], 'title'));
        self::assertSame(['traverse', 'après', 'minuit', 'deux jours'], array_column($days[0]['late'], 'title'));
        self::assertCount(2, $days[0]['blocks']);
        self::assertEqualsWithDelta(1 / 60000000, $days[0]['blocks'][0]['height'], 1e-14);
        self::assertSame(['deux jours'], array_column($days[1]['items'], 'title'));
        self::assertTrue($days[0]['items'][5]['after']);
        self::assertFalse($days[0]['items'][4]['after']);
        self::assertTrue($days[1]['items'][0]['before']);
        self::assertSame('inside', $days[0]['now']['position']);
        self::assertSame(30.0, $days[0]['now']['y']);
        self::assertNull($days[1]['now']);
    }

    public function testOverlapGroupsReuseColumnsAndPreserveDurations(): void
    {
        $items = [
            $this->item('a', '2026-03-23T07:00:00Z', '2026-03-23T08:00:00Z'),
            $this->item('b', '2026-03-23T07:30:00Z', '2026-03-23T08:30:00Z', 2),
            $this->item('c', '2026-03-23T08:00:00Z', '2026-03-23T09:00:00Z', 3),
            $this->item('d', '2026-03-23T09:00:00Z', '2026-03-23T09:30:00Z', 4),
        ];
        $blocks = (new AgendaGrid())->days(new AgendaWeek('2026-W13'), $items, new \DateTimeImmutable('2020-01-01'))[0]['blocks'];
        self::assertEquals([130, 215, 130, 130], array_column($blocks, 'x'));
        self::assertEquals([85, 85, 85, 170], array_column($blocks, 'width'));
        self::assertSame([60.0, 90.0, 120.0, 180.0], array_column($blocks, 'y'));
        self::assertSame([60.0, 60.0, 60.0, 30.0], array_column($blocks, 'height'));
    }

    public function testExactWindowEdgesAndNowOnAnotherWeek(): void
    {
        $grid = new AgendaGrid();
        $items = [
            $this->item('fenêtre', '2026-03-23T06:00:00Z', '2026-03-23T20:00:00Z'),
        ];
        $week = new AgendaWeek('2026-W13');
        $day = $grid->days($week, $items, new \DateTimeImmutable('2026-03-23T06:00:00Z'))[0];
        self::assertSame([], $day['early']);
        self::assertSame([], $day['late']);
        self::assertSame(0.0, $day['blocks'][0]['y']);
        self::assertSame(840.0, $day['blocks'][0]['height']);
        self::assertSame('inside', $day['now']['position']);
        self::assertSame('after', $grid->days($week, $items, new \DateTimeImmutable('2026-03-23T20:00:00Z'))[0]['now']['position']);
        self::assertNull($grid->days($week, $items, new \DateTimeImmutable('2026-03-30T12:00:00Z'))[0]['now']);
    }

    public function testDstDaysAndRealOffsetBounds(): void
    {
        $grid = new AgendaGrid();
        $spring = $grid->days(new AgendaWeek('2026-W13'), [
            $this->item('printemps', '2026-03-29T00:30:00Z', '2026-03-29T01:30:00Z'),
        ], new \DateTimeImmutable('2026-03-29T04:30:00Z'))[6];
        self::assertStringContainsString('01:30:00.000000 UTC+01:00', $spring['early'][0]['display_start']);
        self::assertStringContainsString('03:30:00.000000 UTC+02:00', $spring['early'][0]['display_end']);
        self::assertSame(840.0, $spring['height']);
        self::assertSame('before', $spring['now']['position']);
        self::assertSame(3600, (new \DateTimeImmutable('2026-03-29T01:30:00Z'))->getTimestamp() - (new \DateTimeImmutable('2026-03-29T00:30:00Z'))->getTimestamp());
        $springWeek = new AgendaWeek('2026-W13');
        self::assertSame(23 * 3600, $springWeek->end->getTimestamp() - $springWeek->end->modify('-1 day')->getTimestamp());
        $autumn = $grid->days(new AgendaWeek('2026-W43'), [
            $this->item('automne', '2026-10-25T00:30:00Z', '2026-10-25T01:30:00Z'),
        ], new \DateTimeImmutable('2026-10-25T20:00:00Z'))[6];
        self::assertStringContainsString('02:30:00.000000 UTC+02:00', $autumn['early'][0]['display_start']);
        self::assertStringContainsString('02:30:00.000000 UTC+01:00', $autumn['early'][0]['display_end']);
        self::assertSame(840.0, $autumn['height']);
        self::assertSame('after', $autumn['now']['position']);
        $autumnWeek = new AgendaWeek('2026-W43');
        self::assertSame(25 * 3600, $autumnWeek->end->getTimestamp() - $autumnWeek->end->modify('-1 day')->getTimestamp());
    }

    public function testRenderedResponsiveDetailsEscapingAndNumericSvg(): void
    {
        $days = (new AgendaGrid())->days(new AgendaWeek('2026-W13'), [
            $this->item('<script>x</script>', '2026-03-23T06:00:00Z', '2026-03-23T06:30:00Z'),
        ], new \DateTimeImmutable('2026-03-23T06:15:00Z'));
        $html = (new View(prefix: '/app'))->render('agenda', [
            'week' => '2026-W13', 'start' => '23/03/2026', 'last' => '29/03/2026',
            'previous' => '2026-W12', 'next' => '2026-W14', 'current' => '2026-W13',
            'category' => 'Pro', 'empty' => false, 'days' => $days,
        ]);
        self::assertStringContainsString('/app/agenda?semaine=2026-W12&amp;category=Pro', $html);
        self::assertStringContainsString('name="category"', $html);
        self::assertStringContainsString('&lt;script&gt;x&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('style=', $html);
        self::assertStringContainsString('class="agenda-now-line"', $html);
        self::assertStringContainsString('/app/tasks/1', $html);
        self::assertStringContainsString('class="agenda-details"', $html);
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        self::assertStringContainsString('@media (max-width: 39.999rem)', $css);
        self::assertStringContainsString('.agenda-grid-scroll { display: none; }', $css);
    }

    public function testOverlappingLeadersAreDistinctAndDrawnAboveBlocks(): void
    {
        $days = (new AgendaGrid())->days(new AgendaWeek('2026-W13'), [
            $this->item('premier', '2026-03-23T07:00:00Z', '2026-03-23T08:00:00Z'),
            $this->item('second', '2026-03-23T07:00:00Z', '2026-03-23T08:00:00Z', 2),
            $this->item('micro', '2026-03-23T07:00:00Z', '2026-03-23T07:00:00.000001Z', 3),
        ], new \DateTimeImmutable('2020-01-01'));
        $html = (new View())->render('agenda', [
            'week' => '2026-W13', 'start' => '23/03/2026', 'last' => '29/03/2026',
            'previous' => null, 'next' => null, 'current' => '2026-W13',
            'category' => '', 'empty' => false, 'days' => $days,
        ]);
        $svg = substr($html, strpos($html, '<svg'), strpos($html, '</svg>') - strpos($html, '<svg'));
        self::assertGreaterThan(strrpos($svg, 'class="agenda-block"'), strpos($svg, 'class="agenda-leader"'));
        preg_match_all('/<path class="agenda-leader" d="([^"]+)"/', $svg, $matches);
        self::assertCount(3, $matches[1]);
        foreach ($days[0]['blocks'] as $index => $block) {
            $x1 = 144 + 56 * $index;
            $x2 = $block['x'] + $block['width'] / 2;
            $y2 = $block['y'] + 22 + $block['height'] / 2;
            self::assertSame('M ' . $x1 . ' 18 Q ' . $x1 . ' ' . ((18 + $y2) / 2) . ' ' . $x2 . ' ' . $y2, $matches[1][$index]);
            self::assertStringContainsString('>' . $block['item']['number'] . '</text>', $svg);
        }
        self::assertCount(3, array_unique($matches[1]));
    }

    public function testOutsideListsAreVisualOnlyAndDetailsKeepSignalsAndOneLink(): void
    {
        $days = (new AgendaGrid())->days(new AgendaWeek('2026-W13'), [
            $this->item('toute la journée', '2026-03-23T05:00:00Z', '2026-03-23T21:00:00Z'),
            $this->item('avant', '2026-03-23T04:00:00Z', '2026-03-23T05:00:00Z', 2),
        ], new \DateTimeImmutable('2026-03-23T05:30:00Z'));
        $html = (new View())->render('agenda', [
            'week' => '2026-W13', 'start' => '23/03/2026', 'last' => '29/03/2026',
            'previous' => null, 'next' => null, 'current' => '2026-W13',
            'category' => '', 'empty' => false, 'days' => $days,
        ]);
        $grid = substr($html, 0, strpos($html, '<div class="agenda-details">'));
        $details = substr($html, strpos($html, '<div class="agenda-details">'));
        self::assertStringContainsString('class="agenda-outside agenda-before" aria-hidden="true"', $grid);
        self::assertStringContainsString('class="agenda-outside agenda-after" aria-hidden="true"', $grid);
        self::assertStringNotContainsString('/tasks/', $grid);
        self::assertSame(1, substr_count($details, 'href="/tasks/1"'));
        self::assertSame(1, substr_count($details, 'href="/tasks/2"'));
        self::assertStringContainsString('Avant 07:00', $details);
        self::assertStringContainsString('Après 21:00', $details);
        self::assertStringContainsString('Plage dépassée', $details);
        self::assertStringContainsString('Heure actuelle :', $details);
        self::assertSame(3, substr_count($grid, 'toute la journée'));
    }

    public function testInvalidCategoriesAreRejectedBeforeDatabaseAccess(): void
    {
        $pages = new AgendaPages(
            new AgendaService(new AgendaRepository(static function (): \PDO { throw new \RuntimeException('unexpected database access'); })),
            new Renderer(new View(), new ArraySession()),
            static fn (): \DateTimeImmutable => new \DateTimeImmutable('2026-03-23T12:00:00Z'),
        );
        foreach (['pro', 'Other', [], null] as $category) {
            $response = $pages->show(new Request('GET', '/agenda', [], query: ['category' => $category]));
            self::assertSame(422, $response->status);
            self::assertStringContainsString('Catégorie invalide', $response->body);
        }
    }
}
