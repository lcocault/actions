<h1>Agenda — semaine <?= $e($week) ?></h1>
<p>Du <?= $e($start) ?> au <?= $e($last) ?> (Europe/Paris)</p>
<nav aria-label="Navigation des semaines">
<?php if ($previous !== null): ?>
  <a href="<?= $url('/agenda', ['semaine' => $previous]) ?>">Semaine précédente</a>
<?php endif; ?>
  <a href="<?= $url('/agenda', ['semaine' => $current]) ?>">Aujourd'hui</a>
<?php if ($next !== null): ?>
  <a href="<?= $url('/agenda', ['semaine' => $next]) ?>">Semaine suivante</a>
<?php endif; ?>
</nav>
<?php if ($empty): ?>
<p>Aucun événement cette semaine.</p>
<?php endif; ?>
<?php foreach ($days as $day): ?>
<section>
  <h2><?= $e($day['name']) ?> <?= $e($day['date']) ?></h2>
<?php if ($day['items'] !== []): ?>
  <ul>
<?php foreach ($day['items'] as $item): ?>
    <li>
<?php if ($item['type'] === 'task'): ?>
      <a href="<?= $url('/tasks/' . $item['id']) ?>"><?= $e($item['title']) ?></a> — Tâche <span class="status status-scheduled">Planifiée</span>
<?php else: ?>
      <?= $e($item['title']) ?> — Réunion
<?php endif; ?>
      — <?= $render('category_badge', ['category' => $item['category']]) ?> — du <?= $e($item['display_start']) ?> au <?= $e($item['display_end']) ?>
<?php if ($item['before']): ?> — Commence avant ce jour<?php endif; ?>
<?php if ($item['after']): ?> — Continue après ce jour<?php endif; ?>
<?php if (($item['schedule_overdue'] ?? false)): ?> — Plage dépassée<?php endif; ?>
<?php if (($item['conflict'] ?? false)): ?> — Conflit avec une tâche planifiée<?php endif; ?>
    </li>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php endforeach; ?>
