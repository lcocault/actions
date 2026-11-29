<?php if ($compact ?? false): ?>
<span class="category-badge category-<?= $e($category === 'Pro' ? 'pro' : 'perso') ?> icon-badge tooltip" tabindex="0" role="img" aria-label="<?= $e($category) ?>" data-tooltip="<?= $e($category) ?>"><?= $render('icon', ['icon' => $category === 'Pro' ? 'pro' : 'perso']) ?></span>
<?php else: ?>
<span class="category-badge category-<?= $e($category === 'Pro' ? 'pro' : 'perso') ?>">
  <span aria-hidden="true"><?= $e($category === 'Pro' ? '▣' : '⌂') ?></span>
  <?= $e($category) ?>
</span>
<?php endif; ?>
