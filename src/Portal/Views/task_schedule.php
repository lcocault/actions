<section aria-labelledby="h-schedule">
  <h2 id="h-schedule">Planification</h2>
<?php if ($task['status'] === 'scheduled'): ?>
  <p>Plage planifiée : du <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_start_at'])) ?> au <?= $e(\Actions\Portal\Labels::scheduleDateTime($task['scheduled_end_at'])) ?>.</p>
<?php endif; ?>
<?php $scheduleErrors = $scheduleErrors ?? []; $scheduleAuto = $scheduleAuto ?? ''; $scheduleManual = $scheduleManual ?? ''; ?>
<?php if ($scheduleError !== null || $scheduleErrors !== []): ?>
  <div class="error-summary" role="alert">
<?php if ($scheduleError !== null): ?><p><?= $e($scheduleError) ?></p><?php endif; ?>
<?php foreach ($scheduleErrors as $field => $message): ?>
    <p><a href="#f-schedule-<?= $e($field) ?>"><?= $e(str_starts_with($field, 'starts_at') ? 'Début' : 'Fin') ?><?= $e(str_ends_with($field, '_fraction') ? ' — microsecondes' : '') ?> : <?= $e($message) ?></a></p>
<?php endforeach; ?>
  </div>
<?php endif; ?>
<?php if (in_array($task['status'], ['todo', 'scheduled'], true)): ?>
  <form method="post" action="<?= $url('/tasks/' . $task['id'] . '/schedule') ?>" data-schedule data-minutes="<?= $e($task['estimated_minutes'] ?? 60) ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <input type="hidden" name="end_auto" value="<?= $e($scheduleAuto) ?>">
    <input type="hidden" name="end_manual" value="<?= $e($scheduleManual) ?>">
<?php $label = $task['status'] === 'scheduled' ? 'Replanifier' : 'Planifier'; ?>
    <button type="submit" class="icon-action tooltip" aria-label="<?= $e($label) ?>" data-tooltip="<?= $e($label) ?>"><?= $render('icon', ['icon' => 'schedule']) ?></button>
    <p class="hint" id="h-schedule-format">Heures en Europe/Paris. Le champ date-heure n'accepte pas de fraction. Les choix de date ou de quart conservent secondes et microsecondes. Si vous modifiez le début, recalculez ou choisissez la fin. Choisissez les bornes laissées vides.</p>
    <p id="h-schedule-fraction" class="hint">Microsecondes : vide pour zéro, sinon exactement six chiffres, sans point.</p>
    <p class="hint" data-schedule-notice role="status" aria-live="polite"></p>
<?php foreach (['starts_at' => ['start', 'Début'], 'ends_at' => ['end', 'Fin']] as $field => [$part, $boundLabel]): ?>
<?php $validNative = \Actions\Portal\ParisSchedule::validNative($scheduleValues[$field]); ?>
    <div class="field" data-bound="<?= $e($part) ?>">
      <label for="f-schedule-<?= $e($field) ?>"><?= $e($boundLabel) ?> — date et heure</label>
      <input id="f-schedule-<?= $e($field) ?>" name="<?= $e($field) ?>" type="datetime-local" step="any" value="<?= $e($validNative ? $scheduleValues[$field] : '') ?>" aria-describedby="<?= $e('h-schedule-format' . (isset($scheduleErrors[$field]) ? ' error-schedule-' . $field : '')) ?>"<?php if (isset($scheduleErrors[$field])): ?> aria-invalid="true"<?php endif; ?> required>
<?php if (!$validNative && $scheduleValues[$field] !== ''): ?>
      <p>Valeur non reconnue, à corriger : <code><?= $e($scheduleValues[$field]) ?></code></p>
<?php endif; ?>
<?php if (isset($scheduleErrors[$field])): ?><p id="error-schedule-<?= $e($field) ?>"><?= $e($scheduleErrors[$field]) ?></p><?php endif; ?>
      <label for="f-schedule-<?= $e($field) ?>_fraction"><?= $e($boundLabel) ?> — microsecondes (facultatif)</label>
      <input id="f-schedule-<?= $e($field) ?>_fraction" name="<?= $e($field) ?>_fraction" type="text" inputmode="numeric" pattern="[0-9]{6}" value="<?= $e($scheduleValues[$field . '_fraction'] ?? '') ?>" aria-describedby="<?= $e('h-schedule-fraction' . (isset($scheduleErrors[$field . '_fraction']) ? ' error-schedule-' . $field . '_fraction' : '')) ?>"<?php if (isset($scheduleErrors[$field . '_fraction'])): ?> aria-invalid="true"<?php endif; ?>>
<?php if (isset($scheduleErrors[$field . '_fraction'])): ?><p id="error-schedule-<?= $e($field) ?>_fraction"><?= $e($scheduleErrors[$field . '_fraction']) ?></p><?php endif; ?>
      <div class="schedule-picker" hidden></div>
      <div class="actions">
        <button type="submit" name="preview" value="<?= $e($part) ?>_today" formnovalidate>Aujourd’hui (<?= $e($boundLabel) ?>)</button>
        <button type="submit" name="preview" value="<?= $e($part) ?>_tomorrow" formnovalidate>Demain (<?= $e($boundLabel) ?>)</button>
      </div>
    </div>
<?php endforeach; ?>
    <button type="submit" name="preview" value="recalculate" formnovalidate>Recalculer la fin</button>
  </form>
  <script src="<?= $url('/assets/schedule.js') ?>" defer></script>
<?php endif; ?>
</section>
