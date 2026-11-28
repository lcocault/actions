<?php
$dueDateClass = match (true) {
    $date < $today => 'due-date-overdue',
    $date === $today => 'due-date-today',
    default => '',
};
$dueDateLabel = match ($dueDateClass) {
    'due-date-overdue' => ' — En retard',
    'due-date-today' => ' — Aujourd’hui',
    default => '',
};
?>
<span class="due-date <?= $e($dueDateClass) ?>"><?= $e(\Actions\Portal\Labels::date($date)) ?><?= $e($dueDateLabel) ?></span>
