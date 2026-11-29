<?php if ($compact ?? false): ?>
<span class="importance-badge icon-badge tooltip" tabindex="0" role="img" aria-label="<?= $e($importance) ?>" data-tooltip="<?= $e($importance) ?>">
  <span class="priority-meter priority-<?= $e(\Actions\Portal\Labels::importanceLevel($importance)) ?>" aria-hidden="true"><span></span><span></span><span></span></span>
</span>
<?php else: ?>
<span class="importance-badge">
  <span class="priority-meter priority-<?= $e(\Actions\Portal\Labels::importanceLevel($importance)) ?>" aria-hidden="true"><span></span><span></span><span></span></span>
  <?= $e($importance) ?>
</span>
<?php endif; ?>
