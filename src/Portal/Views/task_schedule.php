<section aria-labelledby="h-schedule">
  <h2 id="h-schedule">Planification</h2>
<?php if ($task['status'] === 'scheduled'): ?>
  <p>Plage planifiée : du <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_start_at'])) ?> au <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_end_at'])) ?>.</p>
<?php endif; ?>
<?php if ($scheduleError !== null): ?>
  <div class="error-summary" role="alert"><p><?= $e($scheduleError) ?></p></div>
<?php endif; ?>
<?php if (in_array($task['status'], ['todo', 'scheduled'], true)): ?>
  <form method="post" action="<?= $url('/tasks/' . $task['id'] . '/schedule') ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <p class="hint" id="h-schedule-format">Saisissez les heures locales Europe/Paris au format RFC 3339 avec décalage UTC explicite (ex. 2026-10-25T02:30:00+02:00). Le décalage distingue les heures ambiguës.</p>
    <div class="field">
      <label for="f-schedule-start">Début</label>
      <input id="f-schedule-start" name="starts_at" type="text" value="<?= $e($scheduleValues['starts_at']) ?>" aria-describedby="h-schedule-format" required>
    </div>
    <div class="field">
      <label for="f-schedule-end">Fin</label>
      <input id="f-schedule-end" name="ends_at" type="text" value="<?= $e($scheduleValues['ends_at']) ?>" aria-describedby="h-schedule-format" required>
    </div>
<?php $label = $task['status'] === 'scheduled' ? 'Replanifier' : 'Planifier'; ?>
    <button type="submit" class="icon-action tooltip" aria-label="<?= $e($label) ?>" data-tooltip="<?= $e($label) ?>"><?= $render('icon', ['icon' => 'schedule']) ?></button>
  </form>
<?php endif; ?>
</section>
