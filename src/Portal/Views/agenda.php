<h1>Agenda — semaine <?= $e($week) ?></h1>
<p>Du <?= $e($start) ?> au <?= $e($last) ?> (Europe/Paris)</p>
<?php $navigation = $category === '' ? [] : ['category' => $category]; ?>
<nav aria-label="Navigation des semaines">
<?php if ($previous !== null): ?>
  <a href="<?= $url('/agenda', ['semaine' => $previous] + $navigation) ?>">Semaine précédente</a>
<?php endif; ?>
  <a href="<?= $url('/agenda', ['semaine' => $current] + $navigation) ?>">Aujourd'hui</a>
<?php if ($next !== null): ?>
  <a href="<?= $url('/agenda', ['semaine' => $next] + $navigation) ?>">Semaine suivante</a>
<?php endif; ?>
</nav>
<form class="filters" method="get" action="<?= $url('/agenda') ?>">
  <input type="hidden" name="semaine" value="<?= $e($week) ?>">
  <div class="field"><label for="agenda-category">Catégorie</label>
    <select id="agenda-category" name="category">
      <option value=""<?php if ($category === ''): ?> selected<?php endif; ?>>Toutes</option>
      <option value="Pro"<?php if ($category === 'Pro'): ?> selected<?php endif; ?>>Pro</option>
      <option value="Perso"<?php if ($category === 'Perso'): ?> selected<?php endif; ?>>Perso</option>
    </select>
  </div>
  <button type="submit">Filtrer</button>
</form>
<?php if ($empty): ?>
<p><?= $e($category === '' ? 'Aucun événement cette semaine.' : 'Aucun événement ne correspond à cette catégorie cette semaine.') ?></p>
<?php endif; ?>
<div class="agenda-grid-scroll">
  <div class="agenda-grid">
<?php foreach ($days as $index => $day): ?>
    <div class="agenda-column">
      <div class="agenda-heading">
        <h2><?= $e($day['name']) ?> <?= $e($day['date']) ?></h2>
        <a href="#agenda-day-<?= $e($index) ?>">Voir la liste du <?= $e($day['name']) ?> <?= $e($day['date']) ?></a>
      </div>
      <div class="agenda-outside agenda-before" aria-hidden="true">
        <h3>Avant 07:00</h3>
<?php if ($day['now'] !== null && $day['now']['position'] === 'before'): ?>
        <p>Heure actuelle avant 07:00 : <?= $e($day['now']['label']) ?></p>
<?php endif; ?>
<?php if ($day['early'] !== []): ?>
        <ul><?php foreach ($day['early'] as $item): ?><?= $render('agenda_item', ['item' => $item, 'link' => false]) ?><?php endforeach; ?></ul>
<?php endif; ?>
      </div>
      <svg class="agenda-axis" width="100%" height="<?= $e($day['height'] + 14) ?>" aria-hidden="true" focusable="false">
        <g transform="translate(0 7)">
<?php foreach ($day['ticks'] as $tick): ?>
        <line class="agenda-tick" x1="32%" y1="<?= $e($tick['y']) ?>" x2="100%" y2="<?= $e($tick['y']) ?>"/>
        <text class="agenda-tick-label" x="0" y="<?= $e($tick['y'] + 4) ?>"><?= $e($tick['label']) ?></text>
<?php endforeach; ?>
<?php foreach ($day['blocks'] as $block): ?>
        <rect class="agenda-block" x="<?= $e($block['x']) ?>%" y="<?= $e($block['y']) ?>" width="<?= $e($block['width']) ?>%" height="<?= $e($block['height']) ?>"/>
<?php if ($block['height'] >= 16): ?>
        <foreignObject x="<?= $e($block['x']) ?>%" y="<?= $e($block['y']) ?>" width="<?= $e($block['width']) ?>%" height="<?= $e($block['height']) ?>">
          <div xmlns="http://www.w3.org/1999/xhtml" class="agenda-block-container"><div class="agenda-block-label"><?php if ($block['item']['schedule_overdue'] ?? false): ?><span class="agenda-block-signal">Retard</span><?php endif; ?><?php if ($block['item']['conflict'] ?? false): ?><span class="agenda-block-signal">Conflit</span><?php endif; ?><span class="agenda-block-signal"><?= $e($block['item']['category']) ?></span><span class="agenda-block-time"><?= $e($block['item']['compact_start']) ?>–<wbr/><?= $e($block['item']['compact_end']) ?></span><br/><?php if ($block['item']['before']): ?>← <?php endif; ?><?= $e($block['item']['title']) ?><?php if ($block['item']['after']): ?> →<?php endif; ?></div></div>
        </foreignObject>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($day['now'] !== null && $day['now']['position'] === 'inside'): ?>
        <line class="agenda-now-halo" x1="32%" y1="<?= $e($day['now']['y']) ?>" x2="100%" y2="<?= $e($day['now']['y']) ?>"/>
        <line class="agenda-now-line" x1="32%" y1="<?= $e($day['now']['y']) ?>" x2="100%" y2="<?= $e($day['now']['y']) ?>"/>
<?php endif; ?>
        </g>
      </svg>
      <div class="agenda-outside agenda-after" aria-hidden="true">
        <h3>Après 21:00</h3>
<?php if ($day['now'] !== null && $day['now']['position'] === 'after'): ?>
        <p>Heure actuelle après 21:00 : <?= $e($day['now']['label']) ?></p>
<?php endif; ?>
<?php if ($day['late'] !== []): ?>
        <ul><?php foreach ($day['late'] as $item): ?><?= $render('agenda_item', ['item' => $item, 'link' => false]) ?><?php endforeach; ?></ul>
<?php endif; ?>
      </div>
    </div>
<?php endforeach; ?>
  </div>
</div>
<div class="agenda-details">
<?php foreach ($days as $index => $day): ?>
<section id="agenda-day-<?= $e($index) ?>">
  <h2><?= $e($day['name']) ?> <?= $e($day['date']) ?></h2>
<?php if ($day['now'] !== null): ?>
  <p>Heure actuelle : <?= $e($day['now']['label']) ?><?= $e($day['now']['position'] === 'before' ? ' — avant 07:00' : ($day['now']['position'] === 'after' ? ' — après 21:00' : '')) ?></p>
<?php endif; ?>
<?php if ($day['items'] !== []): ?>
  <ul>
<?php foreach ($day['items'] as $item): ?>
    <?= $render('agenda_item', ['item' => $item, 'details' => true]) ?>
<?php endforeach; ?>
  </ul>
<?php endif; ?>
</section>
<?php endforeach; ?>
</div>
