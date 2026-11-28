<?php

declare(strict_types=1);

namespace Actions\Rest;

use Actions\Application\AgendaService;
use Actions\Http\Request;
use Actions\Http\Response;

/** Traduit la lecture REST de l’agenda en appel au cas d’usage commun. */
final class AgendaController
{
    public function __construct(private readonly AgendaService $agenda)
    {
    }

    public function list(Request $request): Response
    {
        return Response::json(200, [
            'items' => $this->agenda->list(
                $request->query['starts_at'] ?? null,
                $request->query['ends_at'] ?? null,
                $request->query['category'] ?? null,
            ),
        ]);
    }
}
