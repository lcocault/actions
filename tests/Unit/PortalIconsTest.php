<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\View;
use PHPUnit\Framework\TestCase;

final class PortalIconsTest extends TestCase
{
    public function testListBadgesHaveAccessibleNamesAndFocusableTooltips(): void
    {
        $view = new View(prefix: '/app');
        foreach (['todo' => 'À faire', 'scheduled' => 'Planifiée', 'in_progress' => 'En cours', 'done' => 'Terminée'] as $status => $label) {
            $html = $view->render('status_badge', ['status' => $status]);
            self::assertStringContainsString('tabindex="0" role="img" aria-label="' . $label . '" data-tooltip="' . $label . '"', $html);
            self::assertStringContainsString('aria-hidden="true" focusable="false"', $html);
            self::assertStringContainsString('viewBox="0 0 24 24"', $html);
            self::assertStringNotContainsString('<use', $html);
        }
        foreach (['Pro', 'Perso'] as $category) {
            $html = $view->render('category_badge', ['category' => $category, 'compact' => true]);
            self::assertStringContainsString('tabindex="0" role="img" aria-label="' . $category . '" data-tooltip="' . $category . '"', $html);
            self::assertStringContainsString('aria-hidden="true"', $html);
        }
    }

    public function testProjectActionsPreserveContextAndEscapeIt(): void
    {
        $html = (new View(prefix: '/app'))->render('project_list', [
            'projects' => [[
                'id' => 3, 'name' => 'A & "B"', 'category' => 'Pro', 'done_count' => 2,
                'non_done_count' => 3, 'estimated_minutes' => 90,
            ]],
        ]);
        self::assertSame(1, preg_match('#<td>2</td>\s*<td>3</td>\s*<td>1h30</td>#', $html));
        foreach (['Modifier' => 'edit', 'Supprimer' => 'delete'] as $label => $action) {
            self::assertStringContainsString('href="/app/projects/3/' . $action . '" aria-label="' . $label . ' le projet A &amp; &quot;B&quot;" data-tooltip="' . $label . '"', $html);
        }
        self::assertStringContainsString('button danger icon-action tooltip', $html);
        self::assertStringContainsString('d="M4 6h16M9 6V3h6v3m3 0-1 15H7L6 6m4 3v9m4-9v9"', $html);
        self::assertStringNotContainsString('/app/assets/icons.svg', $html);

        $withoutEstimate = (new View())->render('project_list', [
            'projects' => [[
                'id' => 4, 'name' => 'Vide', 'category' => 'Pro', 'done_count' => 0,
                'non_done_count' => 0, 'estimated_minutes' => null,
            ]],
        ]);
        self::assertSame(1, preg_match('#<td>0</td>\s*<td>0</td>\s*<td>Non renseignée</td>#', $withoutEstimate));
    }

    public function testTaskListRendersBothStatusAndCategoryWithoutChangingLinks(): void
    {
        $html = (new View(prefix: '/app'))->render('task_list', [
            'tasks' => [[
                'id' => 7, 'title' => 'T & X', 'category' => 'Perso', 'project' => 'P',
                'importance' => 'Majeure', 'status' => 'scheduled', 'due_date' => null, 'recurrence' => null,
                'scheduled_start_at' => '2026-11-29T10:00:00Z', 'scheduled_end_at' => '2026-11-29T11:00:00Z',
            ]],
            'filters' => ['status' => '', 'category' => '', 'project' => '', 'importance' => '', 'urgency' => '', 'no_due_date' => false, 'hide_done' => false],
            'statuses' => [], 'isFiltered' => false, 'today' => '2026-11-29',
            'urgencies' => [], 'projects' => [], 'projectIds' => ['P' => 3], 'importances' => [],
        ]);
        self::assertStringContainsString('href="/app/tasks/7">T &amp; X</a>', $html);
        self::assertStringContainsString('href="/app/projects/3">P</a>', $html);
        self::assertSame(2, substr_count($html, 'aria-label="Planifiée" data-tooltip="Planifiée"'));
        self::assertStringContainsString('aria-label="Perso" data-tooltip="Perso"', $html);
        self::assertStringContainsString('Du ', $html);
    }

    public function testTransitionsKeepFormsTargetsAndNames(): void
    {
        $transitions = [
            ['label' => 'Démarrer', 'target' => 'in_progress', 'unschedule' => false, 'reopenPage' => false],
            ['label' => 'Terminer', 'target' => 'done', 'unschedule' => false, 'reopenPage' => false],
            ['label' => 'Remettre à faire', 'target' => 'todo', 'unschedule' => true, 'reopenPage' => false],
            ['label' => 'Rouvrir', 'target' => 'todo', 'unschedule' => false, 'reopenPage' => true],
        ];
        $html = (new View(prefix: '/app'))->render('task_status', [
            'task' => ['id' => 7, 'status' => 'scheduled', 'completed_at' => null],
            'stateError' => null, 'transitions' => $transitions, 'csrf' => 'x"&',
        ]);
        foreach ($transitions as $transition) {
            $label = $transition['label'];
            self::assertStringContainsString('aria-label="' . $label . '" data-tooltip="' . $label . '"', $html);
        }
        foreach (['/status', '/unschedule', '/reopen'] as $path) {
            self::assertStringContainsString('/app/tasks/7' . $path, $html);
        }
        self::assertStringContainsString('name="_csrf" value="x&quot;&amp;"', $html);
        self::assertStringContainsString('name="status" value="in_progress"', $html);
        self::assertStringContainsString('name="status" value="done"', $html);
    }

    public function testConfirmationAndSchedulingActionsKeepLabelsAndForms(): void
    {
        $view = new View(prefix: '/app');
        $pages = [
            ['task_delete', ['task' => ['id' => 7, 'title' => 'T'], 'dependents' => [], 'csrf' => 'token'], '/app/tasks/7/delete', 'Supprimer définitivement', 'M4 6h16'],
            ['project_delete', ['project' => ['id' => 3, 'name' => 'P', 'task_count' => 0], 'blockedBy' => null, 'csrf' => 'token'], '/app/projects/3/delete', 'Supprimer définitivement', 'M4 6h16'],
            ['task_reopen', ['task' => ['id' => 7, 'title' => 'T'], 'csrf' => 'token'], '/app/tasks/7/status', 'Rouvrir quand même', 'M4 5v6h6'],
        ];
        foreach ($pages as [$template, $vars, $action, $label, $icon]) {
            $html = $view->render($template, $vars);
            self::assertStringContainsString('method="post" action="' . $action . '"', $html);
            self::assertStringContainsString('aria-label="' . $label . '" data-tooltip="' . $label . '"', $html);
            self::assertStringContainsString($icon, $html);
            self::assertStringContainsString('name="_csrf" value="token"', $html);
            self::assertStringContainsString('Annuler', $html);
        }
        foreach (['todo' => 'Planifier', 'scheduled' => 'Replanifier'] as $status => $label) {
            $html = $view->render('task_schedule', [
                'task' => ['id' => 7, 'status' => $status, 'scheduled_start_at' => '2026-11-29T10:00:00Z', 'scheduled_end_at' => '2026-11-29T11:00:00Z'],
                'scheduleError' => null, 'scheduleValues' => ['starts_at' => '', 'ends_at' => ''], 'csrf' => 'token',
            ]);
            self::assertStringContainsString('method="post" action="/app/tasks/7/schedule"', $html);
            self::assertStringContainsString('aria-label="' . $label . '" data-tooltip="' . $label . '"', $html);
        }
    }

    public function testIconsAndTooltipRulesAreLocal(): void
    {
        $view = new View(prefix: '/actions');
        foreach ([
            'edit' => 'M4 20h4', 'delete' => 'M4 6h16', 'start' => 'M6 3v18',
            'finish' => 'M3 12l6 6', 'schedule' => 'M4 5h16', 'reset' => 'M4 5v6h6',
            'todo' => 'M9 12h6', 'progress' => 'M12 7v5', 'pro' => 'M3 7h18', 'perso' => 'M3 11 12 3',
        ] as $icon => $geometry) {
            $html = $view->render('icon', ['icon' => $icon]);
            self::assertStringContainsString('aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24"', $html);
            self::assertStringContainsString($geometry, $html);
            self::assertStringNotContainsString('<use', $html);
            self::assertStringNotContainsString('href=', $html);
        }
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        self::assertStringContainsString('.tooltip:hover::after, .tooltip:focus-visible::after', $css);
        self::assertStringContainsString('max-width: calc(100vw - 2rem)', $css);
        self::assertStringContainsString('.icon-badge:focus-visible', $css);
        self::assertStringContainsString('min-width: 2.75rem; min-height: 2.75rem', $css);
    }

    public function testUnknownIconIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        (new View())->render('icon', ['icon' => 'edit" onload="alert(1)']);
    }
}
