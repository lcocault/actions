<?php

declare(strict_types=1);

namespace Actions\Portal;

use Actions\Application\AgendaService;
use Actions\Http\Request;
use Actions\Http\Response;

final class AgendaPages
{
    public function __construct(
        private readonly AgendaService $agenda,
        private readonly Renderer $renderer,
        private readonly \Closure $today,
    ) {
    }

    public function show(Request $request): Response
    {
        $today = new \DateTimeImmutable(($this->today)(), new \DateTimeZone('Europe/Paris'));
        $current = AgendaWeek::key($today);
        try {
            $week = new AgendaWeek(array_key_exists('semaine', $request->query) ? $request->query['semaine'] : $current);
        } catch (\InvalidArgumentException) {
            return $this->renderer->error(422, 'Semaine invalide', 'Indiquez une semaine ISO valide au format AAAA-Www.');
        }
        $items = $this->agenda->list(AgendaWeek::utc($week->start), AgendaWeek::utc($week->end));
        $zone = new \DateTimeZone('Europe/Paris');
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $start = $week->start->modify('+' . $i . ' days');
            $end = $start->modify('+1 day');
            $entries = [];
            foreach ($items as $item) {
                $from = new \DateTimeImmutable($item['starts_at']);
                $to = new \DateTimeImmutable($item['ends_at']);
                if ($from >= $end || $to <= $start) {
                    continue;
                }
                $item['display_start'] = self::display($from->setTimezone($zone));
                $item['display_end'] = self::display($to->setTimezone($zone));
                $item['before'] = $from < $start;
                $item['after'] = $to > $end;
                $entries[] = $item;
            }
            $days[] = ['date' => $start->format('d/m/Y'), 'name' => ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi', 'Dimanche'][$i], 'items' => $entries];
        }

        return $this->renderer->page(200, 'Agenda', 'agenda', [
            'week' => AgendaWeek::key($week->start), 'days' => $days, 'empty' => $items === [],
            'previous' => $week->adjacent(-7), 'next' => $week->adjacent(7), 'current' => $current,
            'start' => $week->start->format('d/m/Y'), 'last' => $week->end->modify('-1 day')->format('d/m/Y'),
        ]);
    }

    private static function display(\DateTimeImmutable $date): string
    {
        $offset = $date->getOffset();
        $absolute = abs($offset);
        $suffix = sprintf('UTC%s%02d:%02d', $offset < 0 ? '-' : '+', intdiv($absolute, 3600), intdiv($absolute % 3600, 60));
        if ($absolute % 60 !== 0) {
            $suffix .= sprintf(':%02d', $absolute % 60);
        }
        return $date->format('d/m/Y H:i:s.u') . ' ' . $suffix;
    }
}
