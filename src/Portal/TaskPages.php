<?php

declare(strict_types=1);

namespace Actions\Portal;

use Actions\Application\DomainError;
use Actions\Application\InvalidTask;
use Actions\Application\ProjectService;
use Actions\Application\TaskIsRequired;
use Actions\Application\TaskNotFound;
use Actions\Application\TaskService;
use Actions\Application\TaskStatus;
use Actions\Application\TaskUrgencyFilter;
use Actions\Application\TaskValidator;
use Actions\Http\DomainStatus;
use Actions\Http\PathId;
use Actions\Http\Request;
use Actions\Http\Response;

/**
 * Pages de tâches (B1) : un cas d'usage de TaskService par méthode. Traduction formulaire -> cas d'usage
 * -> page; aucune règle métier. Les exceptions non traitées ici (TaskNotFound, base indisponible...)
 * remontent à PortalAdapter, qui les convertit en page d'erreur.
 */
final class TaskPages
{
    /** Champ de la validation -> champ du formulaire. */
    private const FORM_FIELD = [
        'title' => 'title',
        'due_date' => 'due_date',
        'estimated_minutes' => 'estimated_minutes',
        'description' => 'description',
        'project' => 'project',
        'conclusions' => 'conclusions',
        'importance' => 'importance',
        'recurrence' => 'recurrence',
        'recurrence.interval' => 'recurrence',
        'recurrence.unit' => 'recurrence',
    ];
    /** Champ du formulaire -> identifiant du contrôle à atteindre depuis le résumé d'erreurs. */
    private const ANCHOR = [
        'title' => 'f-title',
        'due_date' => 'f-due_date',
        'estimated_minutes' => 'f-estimated_minutes',
        'description' => 'f-description',
        'project' => 'f-project',
        'conclusions' => 'f-conclusions',
        'importance' => 'f-importance',
        'recurrence' => 'f-recurrence_interval',
    ];

    public function __construct(
        private readonly TaskService $tasks,
        private readonly ProjectService $projects,
        private readonly Renderer $renderer,
        private readonly \Closure $today,
        private readonly \Closure $now,
    ) {
    }

    public function list(Request $request): Response
    {
        $hideDone = $request->query['hide_done'] ?? (array_key_exists('status', $request->query) ? '' : '1');
        $filters = ['status' => '', 'category' => '', 'project' => '', 'importance' => '', 'urgency' => '', 'no_due_date' => ($request->query['no_due_date'] ?? '') === '1', 'hide_done' => $hideDone === '1'];
        $urgency = $request->query['urgency'] ?? '';
        $criteria = [];
        foreach (['status', 'category', 'project', 'importance'] as $name) {
            $value = $request->query[$name] ?? '';
            if ($value === '') { // « Tous » : filtre absent (REST, lui, refuse la valeur vide)
                continue;
            }
            $criteria[$name] = $value;
            $filters[$name] = is_string($value) ? $value : '';
        }
        $projects = $this->projects->list(); // nom -> identifiant (liens vers la vue projet) et liste du filtre
        try {
            $tasks = $this->tasks->list($criteria);
        } catch (InvalidTask $e) {
            return $this->renderer->error(DomainStatus::of($e) ?? 422, 'Filtre invalide', Messages::for($e));
        }
        $today = ($this->today)();
        try { // filtre propre au portail (E1), même règle que la matrice de la vue projet
            $tasks = TaskUrgencyFilter::apply($tasks, $urgency === '' ? null : $urgency, $filters['no_due_date'], $today);
        } catch (InvalidTask $e) {
            return $this->renderer->error(DomainStatus::of($e) ?? 422, 'Filtre invalide', Messages::for($e));
        }
        $filters['urgency'] = is_string($urgency) ? $urgency : '';
        if ($filters['hide_done']) { // présentation seulement : aucune règle métier, TaskService inchangé
            $tasks = array_values(array_filter($tasks, static fn (array $t): bool => $t['status'] !== 'done'));
        }

        return $this->renderer->page(200, 'Tâches', 'task_list', [
            'tasks' => $tasks,
            'filters' => $filters,
            'statuses' => Labels::statuses(),
            'isFiltered' => $filters['status'] !== '' || $filters['category'] !== '' || $filters['project'] !== '' || $filters['importance'] !== '' || $filters['urgency'] !== '' || $filters['no_due_date'] || $filters['hide_done'],
            'today' => $today,
            'urgencies' => Labels::urgencies(),
            'projects' => array_column($projects, 'name'),
            'projectIds' => array_column($projects, 'id', 'name'),
            'importances' => TaskValidator::IMPORTANCES,
        ]);
    }

    public function show(int $id): Response
    {
        return $this->detail($this->tasks->get($id));
    }

    /**
     * Page de détail; en cas de refus d'une action, rendue avec le statut de l'erreur (la tâche est inchangée).
     *
     * @param array<string,mixed> $task
     * @param ?array{message:string,items:list<array{id:int,title:string,status:string}>} $stateError
     * @param array{starts_at?:string,ends_at?:string} $scheduleValues
     */
    private function detail(
        array $task,
        int $status = 200,
        ?array $stateError = null,
        ?string $requiredError = null,
        string $requiredInput = '',
        ?string $scheduleError = null,
        array $scheduleValues = [],
        array $scheduleErrors = [],
        string $scheduleAuto = '',
        string $scheduleManual = '',
    ): Response
    {
        // Task.required_actions ne porte que {id, title} : l'état des actions requises et la liste des
        // candidats viennent d'un seul list().
        $all = $this->tasks->list();
        $statusById = [];
        foreach ($all as $other) {
            $statusById[$other['id']] = $other['status'];
        }
        $transitions = [];
        foreach (TaskStatus::from($task['status'])->allowedTargets() as $target) {
            if ($target->value === 'scheduled') {
                continue; // La planification utilise une interface dédiée, absente du portail.
            }
            $transitions[] = [
                'target' => $target->value,
                'label' => Labels::transition($task['status'], $target->value),
                'reopenPage' => $task['status'] === 'done' && $task['recurrence'] !== null, // PW9 : avertissement
                'unschedule' => $task['status'] === 'scheduled' && $target->value === 'todo',
            ];
        }

        if ($scheduleValues === []) {
            if ($task['status'] === 'scheduled') {
                $start = ParisSchedule::local(new \DateTimeImmutable($task['scheduled_start_at']));
                $end = ParisSchedule::local(new \DateTimeImmutable($task['scheduled_end_at']));
                $scheduleValues = ['starts_at' => $start['native'], 'starts_at_fraction' => $start['fraction'], 'ends_at' => $end['native'], 'ends_at_fraction' => $end['fraction']];
            } else {
                $scheduleValues = ParisSchedule::defaults(($this->now)(), $task['estimated_minutes'] ?? 60);
            }
            foreach (['starts_at', 'ends_at'] as $field) {
                if ($scheduleValues[$field] !== '') {
                    try {
                        ParisSchedule::resolve($scheduleValues[$field], $scheduleValues[$field . '_fraction']);
                    } catch (\InvalidArgumentException $e) {
                        $scheduleErrors[$field] = $e->getMessage();
                    }
                }
            }
        }

        return $this->renderer->page($status, $task['title'], 'task_detail', [
            'task' => $task,
            'today' => ($this->today)(),
            'projectId' => array_column($this->projects->list(), 'id', 'name')[$task['project']] ?? null,
            'statusById' => $statusById,
            'candidates' => $all,
            'transitions' => $transitions,
            'stateError' => $stateError,
            'requiredError' => $requiredError,
            'requiredInput' => $requiredInput,
            'scheduleError' => $scheduleError,
            'scheduleValues' => $scheduleValues,
            'scheduleErrors' => $scheduleErrors,
            'scheduleAuto' => $scheduleAuto,
            'scheduleManual' => $scheduleManual,
            'csrf' => $this->renderer->csrf(),
        ]);
    }

    public function addRequiredAction(int $id, Request $request): Response
    {
        $task = $this->tasks->get($id);
        $raw = $request->form['required_id'] ?? '';
        $requiredId = is_string($raw) ? PathId::parse($raw) : null;
        if ($requiredId === null) { // erreur de forme du formulaire, pas une règle métier
            return $this->detail($task, 422, null, 'Choisissez une tâche.', is_string($raw) ? $raw : '');
        }
        // Information de présentation seulement : l'ajout d'un lien existant est un succès idempotent.
        $already = in_array($requiredId, array_column($task['required_actions'], 'id'), true);
        try {
            $this->tasks->addRequiredAction($id, $requiredId);
        } catch (TaskNotFound $e) {
            throw $e; // supprimée entre-temps : page 404
        } catch (DomainError $e) {
            return $this->detail($task, DomainStatus::of($e) ?? 500, null, Messages::for($e), (string) $requiredId);
        }
        $this->renderer->flash(['type' => 'success', 'text' => $already ? 'Cette action requise était déjà présente.' : 'Action requise ajoutée.']);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function removeRequiredAction(int $id, int $requiredId): Response
    {
        $this->tasks->removeRequiredAction($id, $requiredId);
        $this->renderer->flash(['type' => 'success', 'text' => 'Action requise retirée.']);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function changeStatus(int $id, Request $request): Response
    {
        $task = $this->tasks->get($id);
        try {
            $result = $this->tasks->changeStatus($id, $request->form['status'] ?? null);
        } catch (TaskNotFound $e) {
            throw $e;
        } catch (DomainError $e) {
            $items = [];
            if ($e->code() === 'required_actions_not_done') {
                /** @var list<array{id:int,title:string,status:string}> $items */
                $items = $e->details()['required_actions'] ?? [];
            }

            return $this->detail($task, DomainStatus::of($e) ?? 500, ['message' => Messages::for($e), 'items' => $items]);
        }
        $flash = ['type' => 'success', 'text' => match ([$task['status'], $result['task']['status']]) {
            ['todo', 'in_progress'], ['scheduled', 'in_progress'] => 'Tâche démarrée.',
            ['in_progress', 'done'], ['scheduled', 'done'] => 'Tâche terminée.',
            ['done', 'todo'] => 'Tâche rouverte.',
            default => 'Tâche remise à faire.',
        }];
        $next = $result['next_occurrence'];
        if ($next !== null) {
            $flash['text'] .= ' Prochaine occurrence : « ' . $next['title'] . ' », échéance ' . Labels::date($next['due_date']) . '.';
            $flash['link'] = ['label' => 'Voir la prochaine occurrence', 'path' => '/tasks/' . $next['id']];
        }
        $this->renderer->flash($flash);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function schedule(int $id, Request $request): Response
    {
        $task = $this->tasks->get($id);
        $values = [];
        $types = [];
        foreach (['starts_at', 'starts_at_fraction', 'ends_at', 'ends_at_fraction'] as $field) {
            $raw = array_key_exists($field, $request->form) ? $request->form[$field] : (str_ends_with($field, '_fraction') ? '' : null);
            $types[$field] = is_string($raw);
            $values[$field] = is_string($raw) ? $raw : '';
        }
        $auto = ($request->form['end_auto'] ?? '') === '1' ? '1' : '';
        $manual = ($request->form['end_manual'] ?? '') === '1' ? '1' : '';
        $action = $request->form['preview'] ?? '';
        $errors = [];
        if (array_key_exists('preview', $request->form) && (!is_string($action) || !in_array($action, ['start_today', 'start_tomorrow', 'end_today', 'end_tomorrow', 'recalculate'], true))) {
            return $this->detail($task, 422, scheduleError: 'Action de prévisualisation invalide.', scheduleValues: $values, scheduleAuto: $auto, scheduleManual: $manual);
        }
        if (is_string($action) && in_array($action, ['start_today', 'start_tomorrow', 'end_today', 'end_tomorrow', 'recalculate'], true)) {
            $field = str_starts_with($action, 'end_') ? 'ends_at' : 'starts_at';
            if (!$types[$field] || !ParisSchedule::validNative($values[$field])) {
                $errors[$field] = ParisSchedule::FORMAT;
            }
            if (!$types[$field . '_fraction'] || !ParisSchedule::validFraction($values[$field . '_fraction'])) {
                $errors[$field . '_fraction'] = ParisSchedule::FRACTION;
            }
            if ($errors === [] && $action === 'recalculate') {
                try {
                    $end = ParisSchedule::end($values['starts_at'], $values['starts_at_fraction'], $task['estimated_minutes'] ?? 60);
                    $values['ends_at'] = $end['native'];
                    $values['ends_at_fraction'] = $end['fraction'];
                    if ($end['native'] === '') {
                        $errors['ends_at'] = 'Fin hors limites : choisissez une autre heure.';
                    } else {
                        try {
                            ParisSchedule::resolve($end['native'], $end['fraction']);
                        } catch (\InvalidArgumentException $e) {
                            $errors['ends_at'] = $e->getMessage();
                        }
                    }
                    $manual = '';
                    $auto = '';
                } catch (\InvalidArgumentException $e) {
                    $errors['starts_at'] = $e->getMessage();
                }
            } elseif ($errors === []) {
                $date = ($this->now)()->setTimezone(new \DateTimeZone('Europe/Paris'));
                if (str_ends_with($action, 'tomorrow')) {
                    $date = $date->modify('+1 day');
                }
                if ((int) $date->format('Y') > 9999) {
                    $errors[$field] = 'Date hors limites : choisissez une autre date.';
                } else {
                    $values[$field] = $date->format('Y-m-d') . substr($values[$field], 10);
                    if ($field === 'ends_at') {
                        $manual = '1';
                    }
                    $auto = '';
                }
            }
            return $this->detail($task, $errors === [] ? 200 : 422, scheduleValues: $values, scheduleErrors: $errors, scheduleAuto: $auto, scheduleManual: $manual);
        }
        $instants = [];
        foreach (['starts_at', 'ends_at'] as $field) {
            if (!$types[$field] || !ParisSchedule::validNative($values[$field])) {
                $errors[$field] = ParisSchedule::FORMAT;
            }
            if (!$types[$field . '_fraction'] || !ParisSchedule::validFraction($values[$field . '_fraction'])) {
                $errors[$field . '_fraction'] = ParisSchedule::FRACTION;
            }
            if (!isset($errors[$field]) && !isset($errors[$field . '_fraction'])) {
                try {
                    $instants[$field] = ParisSchedule::resolve($values[$field], $values[$field . '_fraction']);
                } catch (\InvalidArgumentException $e) {
                    $errors[$field] = $e->getMessage();
                }
            }
        }
        if ($errors === [] && $auto === '1') {
            try {
                $expected = ParisSchedule::end($values['starts_at'], $values['starts_at_fraction'], $task['estimated_minutes'] ?? 60);
                if ($expected['native'] === '' || ParisSchedule::resolve($expected['native'], $expected['fraction']) != $instants['ends_at']) {
                    $errors['ends_at'] = 'La fin calculée ne correspond plus au début. Corrigez-la ou utilisez « Recalculer la fin ».';
                }
            } catch (\InvalidArgumentException) {
                $errors['ends_at'] = 'La fin calculée est invalide. Corrigez-la ou utilisez « Recalculer la fin ».';
            }
        }
        if ($errors !== []) {
            return $this->detail($task, 422, scheduleValues: $values, scheduleErrors: $errors, scheduleAuto: $auto, scheduleManual: $manual);
        }
        try {
            $this->tasks->schedule($id, $instants['starts_at']->format('Y-m-d\TH:i:s.u\Z'), $instants['ends_at']->format('Y-m-d\TH:i:s.u\Z'));
        } catch (TaskNotFound $e) {
            throw $e;
        } catch (DomainError $e) {
            $message = Messages::for($e);
            if ($e->code() === 'period_invalid') {
                return $this->detail($task, DomainStatus::of($e) ?? 422, scheduleValues: $values, scheduleErrors: ['ends_at' => $message], scheduleAuto: $auto, scheduleManual: $manual);
            }
            return $this->detail($task, DomainStatus::of($e) ?? 500, scheduleError: $message, scheduleValues: $values, scheduleAuto: $auto, scheduleManual: $manual);
        }
        $this->renderer->flash(['type' => 'success', 'text' => 'Tâche planifiée.']);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function unschedule(int $id): Response
    {
        $task = $this->tasks->get($id);
        try {
            $this->tasks->unschedule($id);
        } catch (TaskNotFound $e) {
            throw $e;
        } catch (DomainError $e) {
            return $this->detail($task, DomainStatus::of($e) ?? 500, scheduleError: Messages::for($e));
        }
        $this->renderer->flash(['type' => 'success', 'text' => 'Planification supprimée. Tâche remise à faire.']);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function reopenConfirm(int $id): Response
    {
        $task = $this->tasks->get($id);
        if ($task['status'] !== 'done' || $task['recurrence'] === null) {
            return $this->renderer->redirect('/tasks/' . $id);
        }

        return $this->renderer->page(200, 'Rouvrir la tâche', 'task_reopen', ['task' => $task, 'csrf' => $this->renderer->csrf()]);
    }

    public function newForm(): Response
    {
        return $this->form(200, 'Nouvelle tâche', '/tasks', 'Créer la tâche', '/tasks', TaskForm::emptyValues());
    }

    public function create(Request $request): Response
    {
        try {
            $task = $this->tasks->create(TaskForm::toInput($request->form));
        } catch (InvalidTask $e) {
            return $this->form(
                DomainStatus::of($e) ?? 422,
                'Nouvelle tâche',
                '/tasks',
                'Créer la tâche',
                '/tasks',
                TaskForm::valuesFromForm($request->form),
                $e,
            );
        }
        $this->renderer->flash(['type' => 'success', 'text' => 'Tâche créée.']);

        return $this->renderer->redirect('/tasks/' . $task['id']);
    }

    public function editForm(int $id): Response
    {
        $task = $this->tasks->get($id);

        return $this->form(
            200,
            'Modifier la tâche',
            '/tasks/' . $id,
            'Enregistrer',
            '/tasks/' . $id,
            TaskForm::valuesFromTask($task),
        );
    }

    public function update(int $id, Request $request): Response
    {
        try {
            $this->tasks->update($id, TaskForm::toInput($request->form));
        } catch (InvalidTask $e) {
            return $this->form(
                DomainStatus::of($e) ?? 422,
                'Modifier la tâche',
                '/tasks/' . $id,
                'Enregistrer',
                '/tasks/' . $id,
                TaskForm::valuesFromForm($request->form),
                $e,
            );
        }
        $this->renderer->flash(['type' => 'success', 'text' => 'Tâche enregistrée.']);

        return $this->renderer->redirect('/tasks/' . $id);
    }

    public function deleteConfirm(int $id): Response
    {
        return $this->confirmation(200, $this->tasks->get($id), []);
    }

    public function delete(int $id): Response
    {
        $task = $this->tasks->get($id); // 404 si inconnue; le titre sert au message
        try {
            $this->tasks->delete($id);
        } catch (TaskIsRequired $e) {
            /** @var list<array{id:int,title:string}> $dependents */
            $dependents = $e->details()['dependents'] ?? [];

            return $this->confirmation(DomainStatus::of($e) ?? 409, $task, $dependents);
        }
        $this->renderer->flash(['type' => 'success', 'text' => 'Tâche « ' . $task['title'] . ' » supprimée.']);

        return $this->renderer->redirect('/tasks');
    }

    /**
     * @param array<string,mixed> $task
     * @param list<array{id:int,title:string}> $dependents
     */
    private function confirmation(int $status, array $task, array $dependents): Response
    {
        return $this->renderer->page($status, 'Supprimer la tâche', 'task_delete', [
            'task' => $task,
            'dependents' => $dependents,
            'csrf' => $this->renderer->csrf(),
        ]);
    }

    /** @param array<string,string> $values */
    private function form(int $status, string $heading, string $action, string $submit, string $cancel, array $values, ?InvalidTask $error = null): Response
    {
        $summary = [];
        $errors = [];
        if ($error !== null) {
            $message = Messages::for($error);
            $field = self::FORM_FIELD[(string) ($error->details()['field'] ?? '')] ?? null;
            $summary[] = ['message' => $message, 'anchor' => $field === null ? null : self::ANCHOR[$field]];
            if ($field !== null) {
                $errors[$field][] = $message;
            }
            if ($error->code() === 'recurrence_requires_due_date') { // sous la date butée et sous la périodicité
                $errors['due_date'][] = $message;
                $summary[0]['anchor'] = self::ANCHOR['due_date'];
            }
        }

        return $this->renderer->page($status, $heading, 'task_form', [
            'heading' => $heading,
            'action' => $action,
            'submit' => $submit,
            'cancel' => $cancel,
            'values' => $values,
            'summary' => $summary,
            'errors' => $errors,
            'units' => Labels::formUnits(),
            'projects' => array_column($this->projects->list(), 'name'),
            'importances' => TaskValidator::IMPORTANCES,
            'csrf' => $this->renderer->csrf(),
        ]);
    }
}
