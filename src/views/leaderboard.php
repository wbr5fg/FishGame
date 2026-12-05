<section class="panel">
  <h2>Leaderboard</h2>
  <p class="sortbar">Sort by:
    <?php foreach (['wins' => 'Wins', 'fish' => 'Fish caught', 'name' => 'Name'] as $k => $label): ?>
      <a href="/leaderboard?sort=<?= $k ?>" class="<?= $sort === $k ? 'active' : '' ?>"><?= $label ?></a>
    <?php endforeach; ?>
  </p>
  <table class="table">
    <thead><tr><th>#</th><th>Player</th><th>Wins</th><th>Losses</th><th>Fish</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $i => $r): ?>
      <tr class="<?= $r['displayName'] === $user['displayName'] ? 'me' : '' ?>">
        <td><?= $i + 1 ?></td><td><?= h($r['displayName']) ?></td>
        <td><?= (int)$r['wins'] ?></td><td><?= (int)$r['losses'] ?></td><td><?= (int)$r['fishCount'] ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
