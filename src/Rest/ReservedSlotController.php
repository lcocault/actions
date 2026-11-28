<?php

declare(strict_types=1);

namespace Actions\Rest;

use Actions\Application\InvalidReservedSlotBatch;
use Actions\Application\ReservedSlotService;
use Actions\Http\JsonObject;
use Actions\Http\Request;
use Actions\Http\Response;

/** Traduit les routes REST des créneaux réservés en appels au cas d'usage commun. */
final class ReservedSlotController
{
    public function __construct(private readonly ReservedSlotService $slots)
    {
    }

    public function upsert(Request $request): Response
    {
        $data = JsonBody::object($request);
        if ($data === null) {
            return JsonBody::invalid();
        }

        $result = $this->slots->upsert($data);
        $status = $result['result'] === 'created' ? 201 : 200;

        return Response::json($status, $result);
    }

    public function import(Request $request): Response
    {
        try {
            $body = json_decode($request->body, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return JsonBody::invalid();
        }
        if (!$body instanceof \stdClass) {
            return JsonBody::invalid();
        }
        foreach (array_keys(get_object_vars($body)) as $key) {
            if ($key !== 'items') {
                throw new InvalidReservedSlotBatch('field_unknown', 'Champ inconnu.', ['field' => (string) $key]);
            }
        }
        $items = $body->items ?? null;
        if (is_array($items)) {
            $items = JsonObject::toArray($items);
        }

        return Response::json(200, ['results' => $this->slots->importBatch($items)]);
    }

    public function delete(string $source, string $externalId): Response
    {
        $this->slots->delete($source, $externalId);

        return new Response(204);
    }

    public function list(Request $request): Response
    {
        return Response::json(200, [
            'items' => $this->slots->list(
                $request->query['starts_at'] ?? null,
                $request->query['ends_at'] ?? null,
                $request->query['category'] ?? null,
            ),
        ]);
    }
}
