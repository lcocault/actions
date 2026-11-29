<?php

declare(strict_types=1);

namespace Actions\Tests\Unit;

use Actions\Portal\View;
use PHPUnit\Framework\TestCase;

final class PortalDensityTest extends TestCase
{
    public function testFiltersOpenOnlyWhenActiveAndRemainSubmittable(): void
    {
        $vars = $this->listVars();
        $view = new View(prefix: '/app');
        $html = $view->render('task_list', $vars);
        self::assertStringContainsString('<details class="filters-panel">', $html);
        self::assertStringContainsString('method="get" action="/app/tasks"', $html);
        self::assertStringContainsString('name="hide_done"', $html);
        self::assertStringContainsString('name="urgency" aria-describedby="h-urgency"', $html);
        self::assertStringContainsString('<p class="hint" id="h-urgency">Ne concerne que les tâches non terminées ayant une date butée.</p>', $html);
        self::assertLessThan(strpos($html, 'id="f-importance"'), strpos($html, 'id="f-project"'));
        self::assertLessThan(strpos($html, 'id="f-no-due-date"'), strpos($html, 'id="f-urgency"'));
        self::assertLessThan(strpos($html, 'type="submit"'), strpos($html, 'id="f-hide-done"'));
        foreach (['hide_done' => true, 'no_due_date' => true, 'project' => 'P & "Q"'] as $name => $value) {
            $active = $vars;
            $active['filters'][$name] = $value;
            $active['isFiltered'] = true;
            $html = $view->render('task_list', $active);
            self::assertStringContainsString('<details class="filters-panel" open>', $html);
            self::assertStringContainsString('Réinitialiser les filtres', $html);
            self::assertLessThan(strpos($html, 'class="filters-reset"'), strpos($html, 'type="submit"'));
            if ($name === 'project') {
                self::assertStringContainsString('P &amp; &quot;Q&quot;', $html);
            }
        }
    }

    public function testListImportanceIsCompactAccessibleAndEscapedWithoutChangingOtherUses(): void
    {
        $view = new View(prefix: '/app');
        $compact = $view->render('importance_badge', ['importance' => 'Majeure', 'compact' => true]);
        self::assertStringContainsString('tabindex="0" role="img" aria-label="Majeure" data-tooltip="Majeure"', $compact);
        self::assertStringContainsString('priority-2', $compact);
        self::assertStringContainsString('aria-hidden="true"', $compact);
        $escaped = $view->render('importance_badge', ['importance' => '"><script>', 'compact' => true]);
        self::assertStringContainsString('aria-label="&quot;&gt;&lt;script&gt;"', $escaped);
        self::assertStringNotContainsString('<script>', $escaped);
        $normal = $view->render('importance_badge', ['importance' => 'Majeure']);
        self::assertStringContainsString('Majeure', $normal);
        self::assertStringNotContainsString('tooltip', $normal);

        $html = $view->render('task_list', $this->listVars());
        self::assertStringContainsString('class="task-list"', $html);
        self::assertStringContainsString('class="task-secondary"', $html);
        self::assertStringContainsString('<summary>Autres informations</summary>', $html);
        self::assertStringContainsString('href="/app/tasks/7">Titre &amp; long</a>', $html);
        self::assertStringContainsString('href="/app/projects/3">P &amp; &quot;Q&quot;</a>', $html);
        self::assertSame(2, substr_count($html, 'class="project-name" tabindex="0"'));
        self::assertStringContainsString('aria-label="Majeure" data-tooltip="Majeure"', $html);
        self::assertStringContainsString('<dt>Périodicité</dt><dd>Aucune</dd>', $html);
    }

    public function testDensityRulesPreserveResponsiveTargetsAndNativeDetails(): void
    {
        $css = (string) file_get_contents(__DIR__ . '/../../public/assets/portal.css');
        self::assertStringContainsString('--font-size-base: .9375rem', $css);
        self::assertStringContainsString('--font-size-small: .8125rem', $css);
        self::assertStringContainsString('--font-size-matrix-effort: .8125rem', $css);
        self::assertStringContainsString('.task-list thead th { position: sticky; top: 0', $css);
        self::assertStringContainsString('.task-secondary { display: block', $css);
        self::assertStringContainsString('.task-list td.title > a { display: inline-block; min-width: 24px; min-height: 24px', $css);
        self::assertStringContainsString('.task-list td.title > a { display: flex; align-items: center; min-height: 44px', $css);
        self::assertStringContainsString('.task-list .project-name { display: block; max-width: 100%; overflow-x: auto; overflow-wrap: normal;', $css);
        self::assertStringContainsString('.task-list { table-layout: fixed; }', $css);
        self::assertStringContainsString('.filters-panel .filters {' . "\n" . '    display: grid;', $css);
        self::assertStringContainsString('.filters-panel .hint { grid-column: 1 / -1; }', $css);
        self::assertStringContainsString('.filters .field { flex: 1 1 100%; }', $css);
        self::assertStringContainsString('grid-template-columns: max-content minmax(0, 1fr) max-content minmax(0, 1fr)', $css);
        self::assertStringNotContainsString('::details-content', $css);
        self::assertStringNotContainsString('td.title a { display: block; min-height: 2.75rem', $css);
    }

    private function listVars(): array
    {
        return [
            'tasks' => [[
                'id' => 7, 'title' => 'Titre & long', 'category' => 'Perso', 'project' => 'P & "Q"',
                'importance' => 'Majeure', 'status' => 'todo', 'due_date' => null, 'recurrence' => null,
            ]],
            'filters' => ['status' => '', 'category' => '', 'project' => '', 'importance' => '', 'urgency' => '', 'no_due_date' => false, 'hide_done' => false],
            'statuses' => [], 'isFiltered' => false, 'today' => '2026-11-29',
            'urgencies' => [], 'projects' => ['P & "Q"'], 'projectIds' => ['P & "Q"' => 3], 'importances' => [],
        ];
    }
}
