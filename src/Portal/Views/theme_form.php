<form method="post" class="theme-form" action="<?= $url('/theme') ?>">
  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
  <input type="hidden" name="return" value="<?= $e($returnPath) ?>">
  <label for="theme">Thème</label>
  <select id="theme" name="theme">
    <option value="auto"<?php if ($theme === 'auto'): ?> selected<?php endif; ?>>Automatique</option>
    <option value="light"<?php if ($theme === 'light'): ?> selected<?php endif; ?>>Clair</option>
    <option value="dark"<?php if ($theme === 'dark'): ?> selected<?php endif; ?>>Sombre</option>
  </select>
  <button type="submit">Appliquer</button>
</form>
