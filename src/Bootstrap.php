<?php

declare(strict_types=1);

namespace Actions;

use Actions\Application\Diagnostic;
use Actions\Application\AgendaRepository;
use Actions\Application\AgendaService;
use Actions\Application\ProjectOverviewService;
use Actions\Application\ProjectRepository;
use Actions\Application\ProjectService;
use Actions\Application\ReservedSlotRepository;
use Actions\Application\ReservedSlotService;
use Actions\Application\TaskRepository;
use Actions\Application\TaskService;
use Actions\Http\Kernel;
use Actions\Infrastructure\Config;
use Actions\Infrastructure\Database;
use Actions\Mcp\McpAdapter;
use Actions\Portal\LoginAttemptLimiter;
use Actions\Portal\NativeSession;
use Actions\Portal\PortalAdapter;
use Actions\Portal\Session;
use Actions\Rest\AgendaController;
use Actions\Rest\ProjectController;
use Actions\Rest\ReservedSlotController;
use Actions\Rest\RestAdapter;
use Actions\Rest\TaskController;

final class Bootstrap
{
    /**
     * Connexion paresseuse partagée : les dépôts de tâches et de projets d'un même graphe de services
     * écrivent dans la même transaction (résolution du nom de projet puis écriture de la tâche).
     *
     * @return \Closure():\PDO
     */
    private static function connection(Config $config): \Closure
    {
        $pdo = null;

        return static function () use ($config, &$pdo): \PDO {
            return $pdo ??= Database::connect($config);
        };
    }

    /** Cas d'usage des tâches (REST, MCP et portail l'utilisent). */
    public static function taskService(Config $config): TaskService
    {
        $connect = self::connection($config);

        return new TaskService(new TaskRepository($connect), new ProjectRepository($connect));
    }

    /** Cas d'usage des projets (REST, MCP et portail l'utilisent). */
    public static function projectService(Config $config): ProjectService
    {
        return new ProjectService(new ProjectRepository(self::connection($config)));
    }

    /** Cas d'usage des créneaux réservés, prêt à être partagé par les futurs adaptateurs. */
    public static function reservedSlotService(Config $config): ReservedSlotService
    {
        return new ReservedSlotService(new ReservedSlotRepository(self::connection($config)));
    }

    /** Vues matricielles (projet et globale). $today : jour de référence AAAA-MM-JJ, injectable (défaut : jour courant en Europe/Paris). */
    public static function projectOverviewService(Config $config, ?\Closure $today = null): ProjectOverviewService
    {
        $connect = self::connection($config);

        return new ProjectOverviewService(new ProjectRepository($connect), new TaskRepository($connect), $today);
    }

    /**
     * $session : NativeSession par défaut (les tests passent une session en mémoire).
     * $today : jour de référence des vues matricielles, fixé par les tests.
     * $now : instant de référence de l'agenda, fixé par les tests.
     *
     * @param ?\Closure():string $today
     * @param ?\Closure():\DateTimeImmutable $now
     */
    public static function kernel(Config $config, ?Session $session = null, ?\Closure $today = null, ?\Closure $now = null): Kernel
    {
        $diagnostic = new Diagnostic(static fn (): \PDO => Database::connect($config));
        $tasks = self::taskService($config);
        $projects = self::projectService($config);
        $today ??= ProjectOverviewService::parisToday(); // un seul jour de référence pour la vue projet et le filtre d'urgence
        $overview = self::projectOverviewService($config, $today);
        $basePath = $config->appBasePath;
        $https = ($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off';
        $connect = self::connection($config);
        $reservedSlots = new ReservedSlotService(new ReservedSlotRepository($connect));
        $agenda = new AgendaService(new AgendaRepository($connect));

        return new Kernel(
            new PortalAdapter(
                $tasks,
                $projects,
                $overview,
                $session ?? new NativeSession($https, $basePath !== '' ? $basePath : '/'),
                $config->portalAllowedHosts,
                basePath: $basePath,
                today: $today,
                loginAttempts: new LoginAttemptLimiter($connect, $config->portalLoginRateLimitKey),
                portalPasswordHash: $config->portalPasswordHash,
                agenda: $agenda,
                now: $now,
                secure: $https,
            ),
            new RestAdapter(
                $diagnostic,
                new TaskController($tasks, $basePath),
                new ProjectController($projects, $basePath),
                $config->authBearerToken,
                $config->restAllowedHosts,
                $config->importBearerToken,
                new ReservedSlotController($reservedSlots),
                new AgendaController($agenda),
            ),
            new McpAdapter(
                $diagnostic,
                $tasks,
                $projects,
                $config->mcpAllowedOrigins,
                $config->mcpAllowedHosts,
                $config->authBearerToken,
                $config->importBearerToken,
                $reservedSlots,
                $agenda,
            ),
            $basePath,
        );
    }
}
