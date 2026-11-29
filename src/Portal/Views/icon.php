<?php
if (!in_array($icon, ['edit', 'delete', 'start', 'finish', 'schedule', 'reset', 'todo', 'progress', 'pro', 'perso'], true)) {
    throw new \InvalidArgumentException('Icône inconnue.');
}
?>
<svg class="icon" aria-hidden="true" focusable="false" width="20" height="20" viewBox="0 0 24 24">
<?php if ($icon === 'edit'): ?>
  <path d="M4 20h4L19 9l-4-4L4 16v4zm13-17 4 4-2 2-4-4 2-2z" fill="currentColor"/>
<?php elseif ($icon === 'delete'): ?>
  <path d="M4 6h16M9 6V3h6v3m3 0-1 15H7L6 6m4 3v9m4-9v9" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
<?php elseif ($icon === 'start'): ?>
  <path d="M6 3v18l14-9z" fill="currentColor"/>
<?php elseif ($icon === 'finish'): ?>
  <path d="M3 12l6 6L21 5" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>
<?php elseif ($icon === 'schedule'): ?>
  <path d="M4 5h16v16H4zM4 9h16M8 3v4m8-4v4M8 13h3v3H8z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
<?php elseif ($icon === 'reset'): ?>
  <path d="M4 5v6h6M5 11a8 8 0 1 1 2 7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
<?php elseif ($icon === 'todo'): ?>
  <circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M9 12h6" stroke="currentColor" stroke-width="2"/>
<?php elseif ($icon === 'progress'): ?>
  <circle cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l4 2" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
<?php elseif ($icon === 'pro'): ?>
  <path d="M3 7h18v13H3zM8 7V4h8v3M3 12h18" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
<?php elseif ($icon === 'perso'): ?>
  <path d="M3 11 12 3l9 8M6 10v10h12V10m-8 10v-6h4v6" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/>
<?php endif; ?>
</svg>
