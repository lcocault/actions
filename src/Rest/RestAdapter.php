<?php

declare(strict_types=1);

namespace Actions\Rest;

use Actions\Application\DatabaseUnavailable;
use Actions\Application\Diagnostic;
use Actions\Application\DomainError;
use Actions\Http\BearerAuthentication;
use Actions\Http\DomainStatus;
use Actions\Http\ErrorBody;
use Actions\Http\HostGuard;
use Actions\Http\PathId;
use Actions\Http\Request;
use Actions\Http\Response;

/** Routage REST (méthode + chemin) et conversion unique des erreurs en réponses HTTP. */
final class RestAdapter
{
    public function __construct(
        private readonly Diagnostic $diagnostic,
        private readonly TaskController $tasks,
        private readonly ProjectController $projects,
        private readonly string $bearerToken = '',
        private readonly array $allowedHosts = [],
        private readonly string $importBearerToken = '',
        private readonly ?ReservedSlotController $reservedSlots = null,
        private readonly ?AgendaController $agenda = null,
    ) {
    }

    public function handle(Request $request): Response
    {
        $authorization = $request->header('authorization');
        $userAuthorized = BearerAuthentication::matches($authorization, $this->bearerToken);
        $importAuthorized = BearerAuthentication::matches($authorization, $this->importBearerToken)
            && self::isReservedSlotOperation($request->method, $request->path);
        if ($request->path !== '/api/v1/health' && !$userAuthorized && !$importAuthorized) {
            return BearerAuthentication::unauthorized();
        }
        if (!HostGuard::allows($request->header('host'), $this->allowedHosts)) {
            return self::error(403, 'host_not_allowed', 'Hôte non autorisé.');
        }

        try {
            return $this->route($request);
        } catch (DomainError $e) {
            $status = DomainStatus::of($e);
            if ($status === null) {
                error_log('rest: code de domaine sans statut : ' . $e->code());

                return self::internalError();
            }

            return Response::json($status, ErrorBody::fromDomain($e));
        } catch (DatabaseUnavailable $e) {
            error_log('rest: base injoignable : ' . ($e->getPrevious()?->getMessage() ?? $e->getMessage()));

            return self::error(503, 'service_unavailable', 'Service indisponible.');
        } catch (\Throwable $e) {
            $state = $e instanceof \PDOException ? ' SQLSTATE ' . (string) ($e->errorInfo[0] ?? $e->getCode()) : '';
            error_log('rest: ' . $e::class . $state . ': ' . $e->getMessage());

            return self::internalError();
        }
    }

    private function route(Request $request): Response
    {
        $path = $request->path;
        $method = $request->method;

        if ($path === '/api/v1/health') {
            if ($method !== 'GET') {
                return self::methodNotAllowed('GET');
            }

            return Response::json(200, $this->diagnostic->health());
        }

        if ($path === '/api/v1/agenda') {
            return $method === 'GET'
                ? ($this->agenda ?? throw new \LogicException('Contrôleur de l’agenda absent.'))->list($request)
                : self::methodNotAllowed('GET');
        }

        if ($path === '/api/v1/reserved-slots') {
            if ($this->reservedSlots === null) {
                throw new \LogicException('Contrôleur des créneaux réservés absent.');
            }

            return match ($method) {
                'GET' => $this->reservedSlots->list($request),
                'PUT' => $this->reservedSlots->upsert($request),
                default => self::methodNotAllowed('GET, PUT'),
            };
        }

        if ($path === '/api/v1/reserved-slots/import') {
            if ($this->reservedSlots === null) {
                throw new \LogicException('Contrôleur des créneaux réservés absent.');
            }

            return $method === 'POST'
                ? $this->reservedSlots->import($request)
                : self::methodNotAllowed('POST');
        }

        if (preg_match('#^/api/v1/reserved-slots/([^/]+)/([^/]+)$#', $path, $m) === 1) {
            if ($this->reservedSlots === null) {
                throw new \LogicException('Contrôleur des créneaux réservés absent.');
            }

            return $method === 'DELETE'
                ? $this->reservedSlots->delete(rawurldecode($m[1]), rawurldecode($m[2]))
                : self::methodNotAllowed('DELETE');
        }

        if ($path === '/api/v1/tasks') {
            return match ($method) {
                'GET' => $this->tasks->list($request),
                'POST' => $this->tasks->create($request),
                default => self::methodNotAllowed('GET, POST'),
            };
        }

        if (preg_match('#^/api/v1/tasks/([^/]+)/schedule$#', $path, $m) === 1) {
            $id = PathId::parse($m[1]);
            if ($id === null) {
                return self::notFound();
            }

            return match ($method) {
                'PUT' => $this->tasks->schedule($id, $request),
                'DELETE' => $this->tasks->unschedule($id),
                default => self::methodNotAllowed('PUT, DELETE'),
            };
        }

        if (preg_match('#^/api/v1/tasks/([^/]+)$#', $path, $m) === 1) {
            $id = PathId::parse($m[1]);
            if ($id === null) {
                return self::notFound();
            }

            return match ($method) {
                'GET' => $this->tasks->get($id),
                'PATCH' => $this->tasks->update($id, $request),
                'DELETE' => $this->tasks->delete($id),
                default => self::methodNotAllowed('GET, PATCH, DELETE'),
            };
        }

        if ($path === '/api/v1/projects') {
            return match ($method) {
                'GET' => $this->projects->list(),
                'POST' => $this->projects->create($request),
                default => self::methodNotAllowed('GET, POST'),
            };
        }

        if (preg_match('#^/api/v1/projects/([^/]+)$#', $path, $m) === 1) {
            $id = PathId::parse($m[1]);
            if ($id === null) {
                return self::notFound();
            }

            return match ($method) {
                'GET' => $this->projects->get($id),
                'PATCH' => $this->projects->update($id, $request),
                'DELETE' => $this->projects->delete($id),
                default => self::methodNotAllowed('GET, PATCH, DELETE'),
            };
        }

        if (preg_match('#^/api/v1/tasks/([^/]+)/required-actions/([^/]+)$#', $path, $m) === 1) {
            $id = PathId::parse($m[1]);
            $requiredId = PathId::parse($m[2]);
            if ($id === null || $requiredId === null) {
                return self::notFound();
            }

            return match ($method) {
                'PUT' => $this->tasks->addRequiredAction($id, $requiredId),
                'DELETE' => $this->tasks->removeRequiredAction($id, $requiredId),
                default => self::methodNotAllowed('PUT, DELETE'),
            };
        }

        return self::notFound();
    }

    private static function notFound(): Response
    {
        return self::error(404, 'not_found', 'Ressource introuvable.');
    }

    private static function methodNotAllowed(string $allow): Response
    {
        return self::error(405, 'method_not_allowed', 'Méthode non autorisée.', ['Allow' => $allow]);
    }

    private static function internalError(): Response
    {
        return self::error(500, 'internal_error', 'Erreur interne.');
    }

    /** @param array<string,string> $headers */
    public static function error(int $status, string $code, string $message, array $headers = []): Response
    {
        return Response::json($status, ErrorBody::of($code, $message), $headers);
    }

    private static function isReservedSlotOperation(string $method, string $path): bool
    {
        return ($path === '/api/v1/reserved-slots' && in_array($method, ['GET', 'PUT'], true))
            || ($path === '/api/v1/reserved-slots/import' && $method === 'POST')
            || (preg_match('#^/api/v1/reserved-slots/[^/]+/[^/]+$#', $path) === 1 && $method === 'DELETE');
    }
}
