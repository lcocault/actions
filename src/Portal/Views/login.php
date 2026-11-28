<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Connexion — Actions</title>
<link rel="stylesheet" href="<?= $url('/assets/portal.css') ?>">
</head>
<body>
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
