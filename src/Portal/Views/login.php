<!doctype html>
<html lang="fr" data-theme="<?= $e($theme ?? 'auto') ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connexion — Actions</title>
<link rel="stylesheet" href="<?= $url('/assets/portal.css') ?>">
</head>
<body>
<header class="site">
  <a class="brand" href="<?= $url('/login') ?>">Actions</a>
  <?= $render('theme_form', ['csrf' => $csrf, 'theme' => $theme ?? 'auto', 'returnPath' => $returnPath ?? '']) ?>
</header>
<main id="contenu">
  <h1>Connexion</h1>
<?php if ($message !== ''): ?>
  <p role="alert"><?= $e($message) ?></p>
<?php endif; ?>
  <form method="post" action="<?= $url('/login') ?>">
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
    <label for="password">Mot de passe</label>
    <input id="password" name="password" type="password" autocomplete="current-password" required>
    <button type="submit">Se connecter</button>
  </form>
</main>
</body>
</html>
