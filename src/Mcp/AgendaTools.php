<?php

declare(strict_types=1);

namespace Actions\Mcp;

use Actions\Application\AgendaService;

/** Outils MCP de lecture de l’agenda consolidé, délégués au cas d’usage commun. */
final class AgendaTools
{
    public function __construct(private readonly AgendaService $agenda)
    {
    }

    public function has(string $name): bool
    {
        return $name === 'list_agenda';
    }

    /** @param array<string,mixed> $arguments
     *  @return array{items:list<array<string,mixed>>}
     */
    public function call(string $name, array $arguments): array
    {
        if ($name !== 'list_agenda') {
            throw new \LogicException('Outil inconnu : ' . $name);
        }
        ToolArguments::rejectUnknownKeys($arguments, ['starts_at', 'ends_at', 'category']);

        return ['items' => $this->agenda->list(
            $arguments['starts_at'] ?? null,
            $arguments['ends_at'] ?? null,
            $arguments['category'] ?? null,
        )];
    }

    /** @return list<array<string,mixed>> */
    public function definitions(): array
    {
        return [[
            'name' => 'list_agenda',
            'description' => 'Renvoie les réunions importées et les tâches planifiées qui chevauchent la période [starts_at, ends_at), triées chronologiquement. La période doit durer au plus ' . AgendaService::MAX_PERIOD_DAYS . ' jours. category est facultative (Pro ou Perso) et filtre les deux types. Chaque élément contient type (task ou reserved_slot), id, title, category, starts_at, ends_at et un indicateur schedule_overdue (tâche) ou conflict (réunion). Les dates sont en UTC; les réunions en conflit incluent aussi les tâches hors période et de toute catégorie.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'starts_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Début inclus, RFC 3339 avec décalage explicite.'],
                    'ends_at' => ['type' => 'string', 'format' => 'date-time', 'description' => 'Fin exclue, après starts_at et au plus ' . AgendaService::MAX_PERIOD_DAYS . ' jours après le début.'],
                    'category' => ['type' => 'string', 'enum' => ['Pro', 'Perso'], 'description' => 'Filtre facultatif appliqué aux tâches et aux réunions.'],
                ],
                'required' => ['starts_at', 'ends_at'],
                'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true],
        ]];
    }
}
