<?php

declare(strict_types=1);

namespace Actions\Mcp;

use Actions\Application\ReservedSlotService;

/** Outils MCP des créneaux réservés, tous délégués au cas d'usage commun. */
final class ReservedSlotTools
{
    private const SOURCES = ['gmail', 'outlook'];
    private const CATEGORIES = ['Pro', 'Perso'];

    public function __construct(private readonly ReservedSlotService $slots)
    {
    }

    public function has(string $name): bool
    {
        return in_array($name, ['upsert_reserved_slot', 'import_reserved_slots', 'delete_reserved_slot', 'list_reserved_slots'], true);
    }

    /** @param array<string,mixed> $arguments */
    public function call(string $name, array $arguments): mixed
    {
        switch ($name) {
            case 'upsert_reserved_slot':
                return $this->slots->upsert($arguments);
            case 'import_reserved_slots':
                ToolArguments::rejectUnknownKeys($arguments, ['items']);

                return $this->slots->importBatch($arguments['items'] ?? null);
            case 'delete_reserved_slot':
                ToolArguments::rejectUnknownKeys($arguments, ['source', 'external_id']);
                $this->slots->delete($arguments['source'] ?? null, $arguments['external_id'] ?? null);

                return ['deleted' => true];
            case 'list_reserved_slots':
                ToolArguments::rejectUnknownKeys($arguments, ['starts_at', 'ends_at', 'category']);

                return ['items' => $this->slots->list(
                    $arguments['starts_at'] ?? null,
                    $arguments['ends_at'] ?? null,
                    $arguments['category'] ?? null,
                )];
        }

        throw new \LogicException('Outil inconnu : ' . $name);
    }

    /** @return list<array<string,mixed>> */
    public function definitions(): array
    {
        $source = ['type' => 'string', 'enum' => self::SOURCES, 'description' => 'Fournisseur source : gmail ou outlook.'];
        $externalId = ['type' => 'string', 'maxLength' => 512, 'description' => 'Identifiant stable de l’événement chez le fournisseur.'];
        $title = ['type' => 'string', 'maxLength' => 255, 'description' => 'Titre original non vide de la réunion.'];
        $dateTime = ['type' => 'string', 'format' => 'date-time', 'description' => 'Date-heure RFC 3339 avec décalage explicite; les réponses sont en UTC.'];
        $category = ['type' => 'string', 'enum' => self::CATEGORIES, 'description' => 'Catégorie : gmail correspond à Perso, outlook à Pro.'];
        $slot = [
            'source' => $source,
            'external_id' => $externalId,
            'title' => $title,
            'starts_at' => $dateTime,
            'ends_at' => $dateTime,
            'category' => $category,
        ];
        $slotSchema = [
            'type' => 'object',
            'properties' => $slot,
            'required' => array_keys($slot),
            'additionalProperties' => false,
        ];

        return [
            self::tool(
                'upsert_reserved_slot',
                'Crée ou met à jour une réunion importée en l’identifiant par (source, external_id). Le titre est conservé exactement; la fin doit être après le début; gmail exige Perso et outlook exige Pro. Renvoie result (created ou updated), slot et conflicts. Les conflits avec les tâches scheduled sont toujours une liste vide jusqu’à la livraison de l’issue #20.',
                $slot,
                array_keys($slot),
            ),
            self::tool(
                'import_reserved_slots',
                'Importe plusieurs réunions par upsert, indépendamment : chaque entrée renvoie son index et created, updated ou rejected avec un motif. Les entrées valides sont conservées même si d’autres sont rejetées. Limite : 100 réunions par appel; au-delà, tout l’appel est refusé avec batch_too_large. Chaque succès renvoie conflicts, actuellement vide jusqu’à l’issue #20.',
                ['items' => [
                    'type' => 'array',
                    'maxItems' => ReservedSlotService::MAX_BATCH_SIZE,
                    'items' => $slotSchema,
                    'description' => 'Liste de réunions à importer, 100 au maximum.',
                ]],
                ['items'],
            ),
            self::tool(
                'delete_reserved_slot',
                'Supprime une réunion importée par sa source et son identifiant externe; renvoie {"deleted":true} en cas de succès et reserved_slot_not_found si elle n’existe pas.',
                ['source' => $source, 'external_id' => $externalId],
                ['source', 'external_id'],
                ['destructiveHint' => true],
            ),
            self::tool(
                'list_reserved_slots',
                'Renvoie {items:[...]} avec les réunions qui chevauchent la période [starts_at, ends_at), bornes RFC 3339 avec décalage explicite. category est facultative; gmail correspond à Perso et outlook à Pro. Deux réunions qui se touchent sans se chevaucher ne sont pas incluses.',
                [
                    'starts_at' => $dateTime,
                    'ends_at' => $dateTime,
                    'category' => $category,
                ],
                ['starts_at', 'ends_at'],
                ['readOnlyHint' => true],
            ),
        ];
    }

    /**
     * @param array<string,mixed> $properties
     * @param list<string> $required
     * @param array<string,bool> $annotations
     * @return array<string,mixed>
     */
    private static function tool(string $name, string $description, array $properties, array $required, array $annotations = []): array
    {
        $tool = [
            'name' => $name,
            'description' => $description,
            'inputSchema' => [
                'type' => 'object',
                'properties' => $properties,
                'required' => $required,
                'additionalProperties' => false,
            ],
        ];
        if ($annotations !== []) {
            $tool['annotations'] = $annotations;
        }

        return $tool;
    }
}
