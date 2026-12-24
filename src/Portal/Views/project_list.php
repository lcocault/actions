<h1>Projets</h1>

<p class="actions">
  <a class="button" href="<?= $url('/projects/new') ?>">Nouveau projet</a>
</p>

<?php if ($projects === []): ?>
<p class="empty">Aucun projet.</p>
<?php else: ?>
<table>
  <caption class="visually-hidden">Liste des projets</caption>
  <thead>
    <tr>
      <th scope="col">Projet</th>
      <th scope="col">Catégorie</th>
      <th scope="col">Tâches terminées</th>
      <th scope="col">Tâches non terminées</th>
      <th scope="col">Estimation restante</th>
      <th scope="col">Actions</th>
    </tr>
  </thead>
  <tbody>
<?php foreach ($projects as $project): ?>
    <tr>
      <td><a href="<?= $url('/projects/' . $project['id']) ?>"><?= $e($project['name']) ?></a></td>
      <td><?= $render('category_badge', ['category' => $project['category'], 'compact' => true]) ?></td>
      <td><?= $e($project['done_count']) ?></td>
      <td><?= $e($project['non_done_count']) ?></td>
      <td><?= $e($project['estimated_minutes'] === null ? 'Non renseignée' : \Actions\Portal\Labels::durationCompact($project['estimated_minutes'])) ?></td>
      <td>
        <a class="button icon-action tooltip" href="<?= $url('/projects/' . $project['id'] . '/edit') ?>" aria-label="<?= $e('Modifier le projet ' . $project['name']) ?>" data-tooltip="Modifier"><?= $render('icon', ['icon' => 'edit']) ?></a>
        <a class="button danger icon-action tooltip" href="<?= $url('/projects/' . $project['id'] . '/delete') ?>" aria-label="<?= $e('Supprimer le projet ' . $project['name']) ?>" data-tooltip="Supprimer"><?= $render('icon', ['icon' => 'delete']) ?></a>
      </td>
    </tr>
<?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
