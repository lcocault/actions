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
<?php foreach ($days as $day): ?>
    <div class="agenda-column">
      <h2><?= $e($day['name']) ?> <?= $e($day['date']) ?></h2>
      <div class="agenda-outside agenda-before" aria-hidden="true">
        <h3>Avant 07:00</h3>
<?php if ($day['now'] !== null && $day['now']['position'] === 'before'): ?>
        <p>Heure actuelle avant 07:00 : <?= $e($day['now']['label']) ?></p>
<?php endif; ?>
<?php if ($day['early'] !== []): ?>
        <ul><?php foreach ($day['early'] as $item): ?><?= $render('agenda_item', ['item' => $item, 'link' => false]) ?><?php endforeach; ?></ul>
<?php endif; ?>
      </div>
      <svg class="agenda-axis" viewBox="0 0 <?= $e($day['width']) ?> <?= $e($day['height'] + 22) ?>" width="<?= $e($day['width']) ?>" height="<?= $e($day['height'] + 22) ?>" aria-hidden="true" focusable="false">
        <g transform="translate(0 22)">
<?php foreach ($day['ticks'] as $tick): ?>
        <line class="agenda-tick" x1="130" y1="<?= $e($tick['y']) ?>" x2="300" y2="<?= $e($tick['y']) ?>"/>
        <text class="agenda-tick-label" x="0" y="<?= $e(min($tick['y'] + 13, $day['height'])) ?>"><?= $e($tick['label']) ?></text>
<?php endforeach; ?>
<?php foreach ($day['blocks'] as $block): ?>
        <rect class="agenda-block" x="<?= $e($block['x']) ?>" y="<?= $e($block['y']) ?>" width="<?= $e($block['width']) ?>" height="<?= $e($block['height']) ?>"/>
<?php if ($block['height'] >= 16 && $block['width'] >= 25): ?>
        <foreignObject x="<?= $e($block['x']) ?>" y="<?= $e($block['y']) ?>" width="<?= $e($block['width']) ?>" height="<?= $e($block['height']) ?>">
          <div xmlns="http://www.w3.org/1999/xhtml" class="agenda-block-label"><?= $e($block['item']['number']) ?>. <?= $e($block['item']['title']) ?> — <?= $e($block['item']['display_start']) ?> — <?= $e($block['item']['category']) ?></div>
        </foreignObject>
<?php endif; ?>
<?php endforeach; ?>
<?php if ($day['now'] !== null && $day['now']['position'] === 'inside'): ?>
        <line class="agenda-now-line" x1="130" y1="<?= $e($day['now']['y']) ?>" x2="300" y2="<?= $e($day['now']['y']) ?>"/>
<?php endif; ?>
        </g>
<?php foreach ($day['blocks'] as $index => $block): ?>
<?php
    $x1 = 144 + 56 * $index;
    $x2 = $block['x'] + $block['width'] / 2;
    $y2 = $block['y'] + 22 + $block['height'] / 2;
    $path = 'M ' . $x1 . ' 18 Q ' . $x1 . ' ' . ((18 + $y2) / 2) . ' ' . $x2 . ' ' . $y2;
?>
        <path class="agenda-leader-halo" d="<?= $e($path) ?>"/>
        <path class="agenda-leader" d="<?= $e($path) ?>"/>
        <text class="agenda-marker" x="<?= $e(140 + 56 * $index) ?>" y="14"><?= $e($block['item']['number']) ?></text>
<?php endforeach; ?>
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
<?php foreach ($days as $day): ?>
<section>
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
