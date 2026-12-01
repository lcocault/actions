<?php

declare(strict_types=1);

namespace Actions\Portal;

use Actions\Http\Response;

/** Construit les réponses HTML du portail (page, erreur, redirection) à partir des gabarits et de la session. */
final class Renderer
{
    private string $theme = 'auto';
    private string $returnPath = '';
    private bool $showTheme = true;
    public function __construct(
        private readonly View $view,
        private readonly Session $session,
    ) {
    }

    public function context(string $theme, string $returnPath, bool $showTheme): void
    {
        $this->theme = $theme;
        $this->returnPath = $returnPath;
        $this->showTheme = $showTheme;
    }

    /** @param array<string,mixed> $vars */
    public function page(int $status, string $title, string $template, array $vars = []): Response
    {
        $content = $this->view->render($template, $vars);
        $authenticated = $this->showTheme && $this->session->isAuthenticated();
        $activeNavigation = match (true) {
            $template === 'agenda' => 'agenda',
            $template === 'global_matrix' => 'matrix',
            str_starts_with($template, 'task_') => 'tasks',
            str_starts_with($template, 'project_') => 'projects',
            default => '',
        };
        $html = $this->view->render('layout', [
            'title' => $title,
            'flash' => $this->showTheme ? $this->session->pullFlash() : null,
            'csrf' => $this->showTheme ? $this->csrf() : '',
            'authenticated' => $authenticated,
            'theme' => $this->theme,
            'returnPath' => $this->returnPath,
            'showTheme' => $this->showTheme,
            'activeNavigation' => $activeNavigation,
            'content' => $content,
        ]);

        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], $html);
    }

    public function error(int $status, string $heading, string $message): Response
    {
        return $this->page($status, $heading, 'error', ['heading' => $heading, 'message' => $message]);
    }

    public function login(int $status = 200, string $message = ''): Response
    {
        return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], $this->view->render('login', [
            'csrf' => $this->csrf(),
            'message' => $message,
            'theme' => $this->theme,
            'returnPath' => $this->returnPath,
        ]));
    }

    /** Redirection après écriture (Post/Redirect/Get). */
    public function redirect(string $path, int $status = 303): Response
    {
        return new Response($status, ['Location' => $this->view->path($path)]);
    }

    public function csrf(): string
    {
        return $this->session->csrfToken();
    }

    public function storeScheduleSnapshot(array $snapshot): string
    {
        return $this->session->storeScheduleSnapshot($snapshot);
    }

    public function scheduleSnapshot(string $id): ?array
    {
        return $this->session->scheduleSnapshot($id);
    }

    /** @param array<string,mixed> $message */
    public function flash(array $message): void
    {
        $this->session->flash($message);
    }
}
