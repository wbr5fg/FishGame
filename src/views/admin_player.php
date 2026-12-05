<section class="panel">
  <p><a href="/admin">&larr; All players</a></p>
  <h2><?= h($player['displayName']) ?> <small>#<?= (int)$player['userID'] ?></small></h2>
  <p><?= (int)$player['fishCount'] ?>/<?= MAX_FISH ?> fish<?= (int)$player['isAdmin'] === 1 ? ' · admin' : '' ?></p>
  <?php if (!$player['fish']): ?>
    <p>No fish.</p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th></th><th>Name</th><th>Type</th><th>Rarity</th><th>HP</th><th>School</th></tr></thead>
    <tbody>
    <?php foreach ($player['fish'] as $f): ?>
      <tr>
        <td><img src="<?= h(fish_img($f['fishType'])) ?>" alt="" class="table-fish"></td>
        <td><?= h($f['nickname']) ?></td>
        <td><?= h($f['fishType']) ?></td>
        <td class="rarity-<?= h(strtolower(rarity_of($f['fishType']))) ?>"><?= h(rarity_of($f['fishType'])) ?></td>
        <td><?= (int)$f['healthScore'] ?>/<?= (int)$f['maxHealth'] ?></td>
        <td><?= $f['schoolName'] !== null ? h($f['schoolName']) : '—' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
