<section class="panel">
  <h2>Battle history</h2>
  <form method="get" action="/history" class="filters">
    <label>Show
      <select name="result" data-autosubmit>
        <option value="">All battles</option>
        <option value="win" <?= $result === 'win' ? 'selected' : '' ?>>Wins</option>
        <option value="loss" <?= $result === 'loss' ? 'selected' : '' ?>>Losses</option>
      </select></label>
    <label>Order
      <select name="sort" data-autosubmit>
        <option value="desc">Newest first</option>
        <option value="asc" <?= $sort === 'asc' ? 'selected' : '' ?>>Oldest first</option>
      </select></label>
    <noscript><button class="btn">Apply</button></noscript>
  </form>
  <?php if (!$rows): ?>
    <p>No battles yet. <a href="/battle">Pick a fight!</a></p>
  <?php else: ?>
  <table class="table">
    <thead><tr><th>When</th><th>Result</th><th>Your school</th><th>Opponent</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r):
      $won = (int)$r['winnerUser'] === $uid;
      $mySchool = $won ? $r['winnerSchoolName'] : $r['loserSchoolName'];
      $opp = $won ? $r['loserName'] : $r['winnerName'];
      $oppSchool = $won ? $r['loserSchoolName'] : $r['winnerSchoolName'];
    ?>
      <tr>
        <td><?= h(local_time($r['battledAt'])) ?></td>
        <td class="<?= $won ? 'win' : 'loss' ?>"><?= $won ? 'WIN' : 'LOSS' ?></td>
        <td><?= $mySchool !== null ? h($mySchool) : '<em>disbanded</em>' ?></td>
        <td><?= $opp !== null ? h($opp) : '<em>deleted player</em>' ?>
            <?= $oppSchool !== null ? '— ' . h($oppSchool) : '' ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</section>
