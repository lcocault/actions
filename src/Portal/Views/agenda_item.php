<li>
  <span><?= $e($item['number']) ?>.</span>
<?php if ($item['type'] === 'task'): ?>
<?php if ($link ?? true): ?>
  <a href="<?= $url('/tasks/' . $item['id']) ?>"><?= $e($item['title']) ?></a>
<?php else: ?>
  <?= $e($item['title']) ?>
<?php endif; ?> — Tâche <span class="status status-scheduled">Planifiée</span>
<?php else: ?>
  <?= $e($item['title']) ?> — Réunion
<?php endif; ?>
  — <?= $render('category_badge', ['category' => $item['category']]) ?> — du <?= $e($item['display_start']) ?> au <?= $e($item['display_end']) ?>
<?php if ($item['before']): ?> — Commence avant ce jour<?php endif; ?>
<?php if ($item['after']): ?> — Continue après ce jour<?php endif; ?>
<?php if (($details ?? false) && $item['outside_before']): ?> — Avant 07:00<?php endif; ?>
<?php if (($details ?? false) && $item['outside_after']): ?> — Après 21:00<?php endif; ?>
<?php if (($item['schedule_overdue'] ?? false)): ?> — Plage dépassée<?php endif; ?>
<?php if (($item['conflict'] ?? false)): ?> — Conflit avec une tâche planifiée<?php endif; ?>
</li>
