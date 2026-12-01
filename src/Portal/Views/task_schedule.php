<section aria-labelledby="h-schedule">
  <h2 id="h-schedule">Planification</h2>
<?php if ($task['status'] === 'scheduled'): ?>
  <p>Plage planifiée : du <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_start_at'])) ?> au <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_end_at'])) ?>.</p>
<?php endif; ?>
<?php $scheduleErrors = $scheduleErrors ?? []; ?>
<?php if ($scheduleError !== null || $scheduleErrors !== []): ?>
  <div class="error-summary" role="alert">
<?php if ($scheduleError !== null): ?><p><?= $e($scheduleError) ?></p><?php endif; ?>
<?php if ($scheduleNeedsReload ?? false): ?><p><a href="<?= $url('/tasks/' . $task['id']) ?>">Rouvrir la tâche</a></p><?php endif; ?>
<?php foreach ($scheduleErrors as $field => $message): ?>
    <p><a href="#f-schedule-<?= $e($field) ?>"><?= $e($field === 'starts_at' ? 'Début' : 'Fin') ?> : <?= $e($message) ?></a></p>
<?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if (in_array($task['status'], ['todo', 'scheduled'], true)): ?>
<?php $originalStart = $task['status'] === 'scheduled' ? substr(\Actions\Portal\ParisSchedule::local(new \DateTimeImmutable($task['scheduled_start_at']))['native'], 0, 16) : ''; ?>
  <form method="post" action="<?= $url('/tasks/' . $task['id'] . '/schedule') ?>" data-schedule data-original-start="<?= $e($originalStart) ?>" data-minutes="<?= $e(\Actions\Portal\ParisSchedule::duration($task['estimated_minutes'])) ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="schedule_form" value="<?= $e($scheduleForm ?? '') ?>">
    <input type="hidden" name="end_manual" value="<?= $e($scheduleManual ?? '') ?>">
    <input type="hidden" name="recalc_failed" value="<?= $e($scheduleFailed ?? '') ?>">
    <input type="hidden" name="end_auto" value="<?= $e($scheduleAuto ?? '') ?>">
    <p class="hint" id="h-schedule-format">Heures de Paris, par quart d’heure ; la fin proposée est arrondie au quart supérieur.</p>
    <p class="hint" data-schedule-notice role="status" aria-live="polite"></p>
<?php foreach (['starts_at' => ['start', 'Début'], 'ends_at' => ['end', 'Fin']] as $field => [$part, $boundLabel]): ?>
<?php try { \Actions\Portal\ParisSchedule::minute($scheduleValues[$field]); $validNative = true; } catch (\InvalidArgumentException) { $validNative = false; } ?>
    <div class="field" data-bound="<?= $e($part) ?>">
      <label for="f-schedule-<?= $e($field) ?>"><?= $e($boundLabel) ?> — date et heure</label>
      <input id="f-schedule-<?= $e($field) ?>" name="<?= $e($field) ?>" type="datetime-local" min="0001-01-01T00:00" step="900" value="<?= $e($validNative ? $scheduleValues[$field] : '') ?>" aria-describedby="<?= $e('h-schedule-format' . (isset($scheduleErrors[$field]) ? ' error-schedule-' . $field : '')) ?>"<?php if (isset($scheduleErrors[$field])): ?> aria-invalid="true"<?php endif; ?> required>
<?php if (!$validNative && $scheduleValues[$field] !== ''): ?>
      <p>Valeur non reconnue, à corriger : <code><?= $e($scheduleValues[$field]) ?></code></p>
<?php endif; ?>
<?php if (isset($scheduleErrors[$field])): ?><p id="error-schedule-<?= $e($field) ?>"><?= $e($scheduleErrors[$field]) ?></p><?php endif; ?>
      <div class="schedule-picker" hidden></div>
    </div>
<?php endforeach; ?>
<?php $label = $task['status'] === 'scheduled' ? 'Replanifier' : 'Planifier'; ?>
    <button type="submit" formnovalidate class="icon-action tooltip" aria-label="<?= $e($label) ?>" data-tooltip="<?= $e($label) ?>"><?= $render('icon', ['icon' => 'schedule']) ?></button>
    <div class="actions">
      <button type="submit" name="preview" value="start_today" formnovalidate>Aujourd’hui</button>
      <button type="submit" name="preview" value="start_tomorrow" formnovalidate>Demain</button>
      <button type="submit" name="preview" value="recalculate" formnovalidate>Recalculer la fin</button>
    </div>
  </form>
  <script src="<?= $url('/assets/schedule.js') ?>" defer></script>
<?php endif; ?>
</section>
