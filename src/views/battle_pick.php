<section class="panel">
  <h2>Battle</h2>
  <p class="warn">Careful: wounds last after the battle, and a fish that reaches 0 HP <b>dies</b>.
    Rest your fish in the <a href="/fishbowl">fishbowl</a> first. The school you challenge fights back but isn't hurt.</p>
  <?php if (!$mine): ?>
    <p>You need a school to battle. <a href="/schools">Make one</a>.</p>
  <?php else: ?>
  <form method="get" action="/battle" class="filters">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="Search rival player or school" maxlength="30" data-livesearch>
    <select name="sort" data-autosubmit>
      <option value="power">Weakest first</option>
      <option value="size" <?= $sort === 'size' ? 'selected' : '' ?>>Biggest school first</option>
      <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Player name</option>
    </select>
    <noscript><button class="btn btn-small">Search</button></noscript>
  </form>

  <form method="post" action="/battle/start" class="battle-pick">
    <?= csrf_field() ?>
    <div>
      <h3>1. Your school</h3>
      <?php foreach ($mine as $i => $s): ?>
        <label class="choice">
          <input type="radio" name="mySchool" value="<?= (int)$s['schoolID'] ?>" <?= $i === 0 ? 'checked' : '' ?> required>
          <span class="choice-body">
            <b><?= h($s['schoolName']) ?></b> <small><?= (int)$s['wins'] ?>W–<?= (int)$s['losses'] ?>L</small>
            <span class="mini-fish"><?php foreach ($s['fish'] as $f): ?><img src="<?= h(fish_img($f['fishType'])) ?>" alt="<?= h($f['fishType']) ?>" title="<?= h($f['nickname']) ?>"><?php endforeach; ?></span>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <div>
      <h3>2. Rival school</h3>
      <?php if (!$rivals): ?><p class="hint">No rival schools match.</p><?php endif; ?>
      <?php foreach ($rivals as $i => $r): ?>
        <label class="choice">
          <input type="radio" name="rival" value="<?= (int)$r['userID'] ?>:<?= (int)$r['schoolID'] ?>" <?= $i === 0 ? 'checked' : '' ?> required>
          <span class="choice-body">
            <b><?= h($r['displayName']) ?></b> — <?= h($r['schoolName']) ?>
            <small><?= (int)$r['size'] ?> fish · <?= (int)$r['power'] ?> total HP</small>
            <span class="mini-fish"><?php foreach (explode('|', $r['types']) as $t): ?><img src="<?= h(fish_img($t)) ?>" alt="<?= h($t) ?>"><?php endforeach; ?></span>
          </span>
        </label>
      <?php endforeach; ?>
    </div>
    <?php if ($rivals): ?><button class="btn btn-big">Fight!</button><?php endif; ?>
  </form>
  <?php endif; ?>
</section>
