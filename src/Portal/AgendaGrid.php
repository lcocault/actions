<?php

declare(strict_types=1);

namespace Actions\Portal;

/** Présentation des intervalles semi-ouverts sur un axe de minutes écoulées. */
final class AgendaGrid
{
    private \DateTimeZone $zone;

    public function __construct()
    {
        $this->zone = new \DateTimeZone('Europe/Paris');
    }

    /** @param list<array<string,mixed>> $items
     *  @return list<array<string,mixed>>
     */
    public function days(AgendaWeek $week, array $items, \DateTimeImmutable $now): array
    {
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $day = $week->start->modify('+' . $i . ' days');
            $end = $day->modify('+1 day');
            $windowStart = $this->boundary($day, '07:00', false);
            $windowEnd = $this->boundary($day, '21:00', true);
            $entries = $visible = $early = $late = [];
            foreach ($items as $item) {
                $from = new \DateTimeImmutable($item['starts_at']);
                $to = new \DateTimeImmutable($item['ends_at']);
                $segmentStart = max($from, $day);
                $segmentEnd = min($to, $end);
                if ($segmentStart >= $segmentEnd) {
                    continue;
                }
                $item['display_start'] = self::display($from->setTimezone($this->zone));
                $item['display_end'] = self::display($to->setTimezone($this->zone));
                $item['compact_start'] = $from->setTimezone($this->zone)->format('H:i');
                $item['compact_end'] = $to->setTimezone($this->zone)->format('H:i');
                $item['before'] = $from < $day;
                $item['after'] = $to > $end;
                $item['outside_before'] = $segmentStart < $windowStart;
                $item['outside_after'] = $segmentEnd > $windowEnd;
                $entries[] = $item;
                if ($item['outside_before']) {
                    $early[] = $item;
                }
                if ($item['outside_after']) {
                    $late[] = $item;
                }
                $a = max($segmentStart, $windowStart);
                $b = min($segmentEnd, $windowEnd);
                if ($a < $b) {
                    $visible[] = ['item' => $item, 'start' => $a, 'end' => $b];
                }
            }
            $blocks = $this->blocks($visible, $windowStart);
            $marker = null;
            if ($now >= $day && $now < $end) {
                $marker = [
                    'label' => self::display($now->setTimezone($this->zone)),
                    'position' => $now < $windowStart ? 'before' : ($now >= $windowEnd ? 'after' : 'inside'),
                    'y' => self::minutes($windowStart, $now),
                ];
            }
            $days[] = [
                'date' => $day->format('d/m/Y'), 'name' => ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][$i],
                'items' => $entries, 'early' => $early, 'late' => $late, 'blocks' => $blocks,
                'height' => self::minutes($windowStart, $windowEnd),
                'ticks' => $this->ticks($day, $windowStart, $windowEnd), 'now' => $marker,
            ];
        }
        return $days;
    }

    /** @return list<\DateTimeImmutable> */
    private function candidates(\DateTimeImmutable $day, string $time): array
    {
        $local = $day->format('Y-m-d') . ' ' . $time . ':00';
        $naive = new \DateTimeImmutable($local, new \DateTimeZone('UTC'));
        $stamp = $naive->getTimestamp();
        $transitions = $this->zone->getTransitions($stamp - 172800, $stamp + 172800);
        $offsets = array_unique(array_column($transitions, 'offset'));
        $result = [];
        foreach ($offsets as $offset) {
            $candidate = (new \DateTimeImmutable('@' . ($stamp - $offset)))->setTimezone($this->zone);
            if ($candidate->format('Y-m-d H:i:s') === $local) {
                $result[] = $candidate;
            }
        }
        usort($result, static fn ($a, $b): int => $a <=> $b);
        return $result;
    }

    private function boundary(\DateTimeImmutable $day, string $time, bool $last): \DateTimeImmutable
    {
        $candidates = $this->candidates($day, $time);
        if ($candidates !== []) {
            return $last ? $candidates[count($candidates) - 1] : $candidates[0];
        }
        $naive = new \DateTimeImmutable($day->format('Y-m-d') . ' ' . $time . ':00', new \DateTimeZone('UTC'));
        $stamp = $naive->getTimestamp();
        $transitions = $this->zone->getTransitions($stamp - 172800, $stamp + 172800);
        $previous = $transitions[0]['offset'];
        foreach (array_slice($transitions, 1) as $transition) {
            $at = $transition['ts'];
            if ($transition['offset'] > $previous && $stamp >= $at + $previous && $stamp < $at + $transition['offset']) {
                return (new \DateTimeImmutable('@' . $at))->setTimezone($this->zone);
            }
            $previous = $transition['offset'];
        }
        throw new \LogicException('Borne locale non résolue.');
    }

    private function ticks(\DateTimeImmutable $day, \DateTimeImmutable $start, \DateTimeImmutable $end): array
    {
        $ticks = [];
        for ($minutes = 0; $minutes < 1440; $minutes += 30) {
            $time = sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
            $candidates = $this->candidates($day, $time);
            foreach ($candidates as $instant) {
                if ($instant < $start || $instant > $end) {
                    continue;
                }
                $ticks[] = ['y' => self::minutes($start, $instant), 'label' => $time . (count($candidates) > 1 ? ' ' . self::offset($instant) : '')];
            }
        }
        usort($ticks, static fn ($a, $b): int => $a['y'] <=> $b['y']);
        return $ticks;
    }

    private function blocks(array $visible, \DateTimeImmutable $windowStart): array
    {
        usort($visible, static fn ($a, $b): int => ($a['start'] <=> $b['start']) ?: ($a['end'] <=> $b['end'])
            ?: strcmp($a['item']['type'], $b['item']['type']) ?: ($a['item']['id'] <=> $b['item']['id']));
        $groups = [];
        $group = [];
        $ends = [];
        foreach ($visible as $entry) {
            foreach ($ends as $column => $end) {
                if ($end <= $entry['start']) {
                    unset($ends[$column]);
                }
            }
            if ($ends === [] && $group !== []) {
                $groups[] = $group;
                $group = [];
            }
            $column = 0;
            while (isset($ends[$column])) {
                $column++;
            }
            $ends[$column] = $entry['end'];
            $entry['column'] = $column;
            $group[] = $entry;
        }
        if ($group !== []) {
            $groups[] = $group;
        }
        $blocks = [];
        foreach ($groups as $group) {
            $columns = max(array_column($group, 'column')) + 1;
            foreach ($group as $entry) {
                $blocks[] = [
                    'item' => $entry['item'], 'x' => 32 + 68 * $entry['column'] / $columns,
                    'width' => 68 / $columns, 'y' => self::minutes($windowStart, $entry['start']),
                    'height' => self::minutes($entry['start'], $entry['end']),
                ];
            }
        }
        return $blocks;
    }

    private static function minutes(\DateTimeImmutable $a, \DateTimeImmutable $b): float
    {
        return (($b->getTimestamp() - $a->getTimestamp()) + ((int) $b->format('u') - (int) $a->format('u')) / 1000000) / 60;
    }

    private static function offset(\DateTimeImmutable $date): string
    {
        $offset = $date->getOffset();
        $absolute = abs($offset);
        return sprintf('UTC%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv($absolute, 3600), intdiv($absolute % 3600, 60))
            . ($absolute % 60 === 0 ? '' : sprintf(':%02d', $absolute % 60));
    }

    public static function display(\DateTimeImmutable $date): string
    {
        return $date->format('d/m/Y H:i:s.u') . ' ' . self::offset($date);
    }
}
