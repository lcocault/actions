<!doctype html>
<html lang="fr" data-theme="<?= $e($theme ?? 'auto') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($title) ?> — Actions</title>
<link rel="stylesheet" href="<?= $url('/assets/portal.css') ?>">
</head>
<body>
<a class="skip" href="#contenu">Aller au contenu</a>
<header class="site">
  <a class="brand" href="<?= $url('/tasks') ?>">Actions</a>
  <nav aria-label="Navigation principale">
    <a href="<?= $url('/tasks') ?>"<?php if ($activeNavigation === 'tasks'): ?> aria-current="page"<?php endif; ?>>Tâches</a>
    <a href="<?= $url('/agenda') ?>"<?php if ($activeNavigation === 'agenda'): ?> aria-current="page"<?php endif; ?>>Agenda</a>
    <a href="<?= $url('/tasks', ['status' => 'in_progress']) ?>">Tâches en cours</a>
    <a href="<?= $url('/tasks/new') ?>">Nouvelle tâche</a>
    <a href="<?= $url('/projects') ?>"<?php if ($activeNavigation === 'projects'): ?> aria-current="page"<?php endif; ?>>Projets</a>
    <a href="<?= $url('/matrix') ?>"<?php if ($activeNavigation === 'matrix'): ?> aria-current="page"<?php endif; ?>>Matrice globale</a>
<?php if ($authenticated): ?>
    <form method="post" action="<?= $url('/logout') ?>">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <button type="submit">Déconnexion</button>
    </form>
<?php endif; ?>
  </nav>
  <?php if ($showTheme ?? false): ?>
    <?= $render('theme_form', ['csrf' => $csrf, 'theme' => $theme, 'returnPath' => $returnPath]) ?>
  <?php endif; ?>
  </header>
<main id="contenu">
<?php if ($flash !== null): ?>
  <div class="flash flash-<?= $e($flash['type']) ?>" role="<?= $e($flash['type'] === 'error' ? 'alert' : 'status') ?>">
    <?= $e($flash['text']) ?>
<?php if (isset($flash['link'])): ?>
    <a href="<?= $url($flash['link']['path']) ?>"><?= $e($flash['link']['label']) ?></a>
<?php endif; ?>
  </div>
<?php endif; ?>
<?= $content ?>
</main>
</body>
</html>
