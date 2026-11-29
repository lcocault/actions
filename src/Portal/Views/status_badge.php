<?php
$label = \Actions\Portal\Labels::status($status);
$icon = ['todo' => 'todo', 'scheduled' => 'schedule', 'in_progress' => 'progress', 'done' => 'finish'][$status];
?>
<span class="status status-<?= $e($status) ?> icon-badge tooltip" tabindex="0" role="img" aria-label="<?= $e($label) ?>" data-tooltip="<?= $e($label) ?>"><?= $render('icon', ['icon' => $icon]) ?></span>
