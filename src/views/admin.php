<section class="panel">
  <h2>Admin · Players</h2>
  <p class="hint">Moderation tools. Admins can reset offensive usernames and remove players. Game data (fish stats, battles, moves) can't be edited from here.</p>
  <form method="get" action="/admin" class="filters">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search username" maxlength="20" data-livesearch>
    <select name="sort" data-autosubmit>
      <?php foreach (['name' => 'Name', 'fish' => 'Most fish', 'wins' => 'Most wins', 'newest' => 'Newest'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>>Sort: <?= $l ?></option>
      <?php endforeach; ?>
    </select>
  </form>
  <table class="table">
    <thead><tr><th>ID</th><th>Player</th><th>Fish</th><th>Schools</th><th>W–L</th><th>Actions</th></tr></thead>
    <tbody>
    <?php foreach ($players as $p): ?>
      <tr>
        <td><?= (int)$p['userID'] ?></td>
        <td><a href="/admin/player?id=<?= (int)$p['userID'] ?>"><?= h($p['displayName']) ?></a>
          <?= (int)$p['isAdmin'] === 1 ? '<span class="pill">admin</span>' : '' ?></td>
        <td><?= (int)$p['fishCount'] ?></td>
        <td><?= (int)$p['schools'] ?></td>
        <td><?= (int)$p['wins'] ?>–<?= (int)$p['losses'] ?></td>
        <td><div class="row">
          <?php if ((int)$p['isAdmin'] === 0): ?>
          <form method="post" action="/admin/rename" data-confirm="Reset <?= h($p['displayName']) ?>'s username to Player<?= (int)$p['userID'] ?>?">
            <?= csrf_field() ?><input type="hidden" name="userID" value="<?= (int)$p['userID'] ?>">
            <button class="btn btn-small">Reset name</button>
          </form>
          <form method="post" action="/admin/delete" data-confirm="Delete <?= h($p['displayName']) ?> and all their fish? This can't be undone.">
            <?= csrf_field() ?><input type="hidden" name="userID" value="<?= (int)$p['userID'] ?>">
            <button class="btn btn-small btn-danger">Delete</button>
          </form>
          <?php endif; ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
