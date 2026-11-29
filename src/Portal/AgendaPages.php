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
        private readonly \Closure $now,
    ) {
    }

    public function show(Request $request): Response
    {
        $now = ($this->now)()->setTimezone(new \DateTimeZone('Europe/Paris'));
        $current = AgendaWeek::key($now);
        try {
            $week = new AgendaWeek(array_key_exists('semaine', $request->query) ? $request->query['semaine'] : $current);
        } catch (\InvalidArgumentException) {
            return $this->renderer->error(422, 'Semaine invalide', 'Indiquez une semaine ISO valide au format AAAA-Www.');
        }
        $category = array_key_exists('category', $request->query) ? $request->query['category'] : '';
        if (!is_string($category) || !in_array($category, ['', 'Pro', 'Perso'], true)) {
            return $this->renderer->error(422, 'Catégorie invalide', 'Choisissez Toutes, Pro ou Perso.');
        }
        $items = $this->agenda->list(AgendaWeek::utc($week->start), AgendaWeek::utc($week->end), $category === '' ? null : $category);

        return $this->renderer->page(200, 'Agenda', 'agenda', [
            'week' => AgendaWeek::key($week->start), 'days' => (new AgendaGrid())->days($week, $items, $now),
            'empty' => $items === [], 'category' => $category,
            'previous' => $week->adjacent(-7), 'next' => $week->adjacent(7), 'current' => $current,
            'start' => $week->start->format('d/m/Y'), 'last' => $week->end->modify('-1 day')->format('d/m/Y'),
        ]);
    }
}
