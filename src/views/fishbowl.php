<?php
$bodyClass = 'underwater';
$qs = fn(array $extra) => h(http_build_query(array_merge($filters, $extra)));
?>
<section class="scene bowl">
  <div class="bowl-top">
    <a href="/map" class="icon-btn close" title="Back to map">&times;</a>
    <button class="icon-btn" id="search-toggle" title="Search" aria-expanded="<?= ($filters['q'] || $filters['rarity']) ? 'true' : 'false' ?>">&#9906;</button>
    <span class="count"><?= $total ?>/<?= MAX_FISH ?></span>
    <h1 class="bowl-title">Fishbowl</h1>
    <form method="post" action="/fishbowl/rest" class="inline">
      <?= csrf_field() ?>
      <button class="btn btn-small" <?= $restWait > 0 ? 'disabled' : '' ?>
        title="Heal every fish to full. Once every <?= REST_COOLDOWN / 60 ?> minutes.">
        <?= $restWait > 0 ? 'Resting… ' . (int)ceil($restWait / 60) . ' min' : 'Rest at the reef' ?></button>
    </form>
    <span class="export" title="Downloads the fish currently shown">Export:
      <a class="btn btn-small" href="/fishbowl/export?<?= $qs(['format' => 'csv']) ?>">CSV</a>
      <a class="btn btn-small" href="/fishbowl/export?<?= $qs(['format' => 'json']) ?>">JSON</a>
    </span>
  </div>

  <form method="get" action="/fishbowl" class="filters bowl-filters" id="bowl-filters"
        <?= ($filters['q'] || $filters['rarity']) ? '' : 'data-collapsed' ?>>
    <input type="search" name="q" value="<?= h($filters['q']) ?>" placeholder="Search name, type or school" maxlength="30" data-livesearch>
    <select name="rarity" data-autosubmit>
      <option value="">Any rarity</option>
      <?php foreach (RARITIES as $r): ?>
        <option <?= $filters['rarity'] === $r ? 'selected' : '' ?>><?= $r ?></option>
      <?php endforeach; ?>
    </select>
    <select name="sort" data-autosubmit>
      <?php foreach (['newest' => 'Catch order', 'name' => 'Name', 'type' => 'Type', 'health' => 'Health'] as $k => $l): ?>
        <option value="<?= $k ?>" <?= $filters['sort'] === $k ? 'selected' : '' ?>>Sort: <?= $l ?></option>
      <?php endforeach; ?>
    </select>
    <select name="dir" data-autosubmit>
      <option value="desc">High → low / newest</option>
      <option value="asc" <?= $filters['dir'] === 'asc' ? 'selected' : '' ?>>Low → high / oldest</option>
    </select>
    <noscript><button class="btn btn-small">Go</button></noscript>
  </form>

  <?php if (!$fish): ?>
    <p class="empty"><?= $total ? 'No fish match that search.' : 'Your bowl is empty. <a href="/map">Go fishing!</a>' ?></p>
  <?php endif; ?>

  <div class="bowl-grid">
    <?php foreach ($fish as $i => $f): ?>
      <div class="bowl-fish bob-<?= $i % 3 ?>">
        <button class="fish-btn" data-pop="pop-<?= (int)$f['fishID'] ?>">
          <span class="fish-label"><?= h($f['nickname']) ?></span>
          <span class="minibar" title="<?= (int)$f['healthScore'] ?>/<?= (int)$f['maxHealth'] ?> HP"><meter min="0" max="<?= (int)$f['maxHealth'] ?>" low="<?= (int)ceil($f['maxHealth'] * 0.35) ?>" high="<?= (int)ceil($f['maxHealth'] * 0.7) ?>" optimum="<?= (int)$f['maxHealth'] ?>" value="<?= (int)$f['healthScore'] ?>"></meter></span>
          <img src="<?= h($f['img']) ?>" alt="<?= h($f['fishType']) ?>" class="sprite size-<?= h(fish_slug($f['fishType'])) ?>">
        </button>
        <div class="fish-pop" id="pop-<?= (int)$f['fishID'] ?>" <?= (int)$f['fishID'] === $openID ? '' : 'hidden' ?>>
          <dl>
            <dt>Type</dt><dd><?= h($f['fishType']) ?></dd>
            <dt>Rarity</dt><dd class="rarity-<?= h(strtolower($f['rarity'])) ?>"><?= h($f['rarity']) ?></dd>
            <dt>Health</dt><dd><?= (int)$f['healthScore'] ?>/<?= (int)$f['maxHealth'] ?></dd>
            <dt>Moves</dt><dd><?= h($f['moves'] ?? '—') ?></dd>
            <dt>School</dt><dd><?= $f['schoolName'] !== null ? h($f['schoolName']) : '<em>none</em>' ?></dd>
          </dl>
          <form method="post" action="/fishbowl/rename" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="fishID" value="<?= (int)$f['fishID'] ?>">
            <input name="nickname" value="<?= h($f['nickname']) ?>" maxlength="30" required aria-label="New name">
            <button class="btn btn-small">Rename</button>
          </form>
          <?php if (isset(COMBINE_RECIPES[$f['fishType']])): $into = COMBINE_RECIPES[$f['fishType']]; ?>
            <div class="combine">
              <strong>Combine 2 → <?= h($into) ?></strong>
              <?php if ($f['combineBlocker'] !== null): ?>
                <p class="note"><?= h($f['combineBlocker']) ?></p>
              <?php elseif (!$f['partners']): ?>
                <p class="note">Needs another <?= h($f['fishType']) ?> at full health that isn't in a school.</p>
              <?php else: ?>
                <form method="post" action="/fishbowl/combine" class="row"
                      data-confirm="Combine <?= h($f['nickname']) ?> with another <?= h($f['fishType']) ?> into a <?= h($into) ?>? Both fish will be used up.">
                  <?= csrf_field() ?>
                  <input type="hidden" name="fishID" value="<?= (int)$f['fishID'] ?>">
                  <select name="partnerID" aria-label="Combine with">
                    <?php foreach ($f['partners'] as $p): ?>
                      <option value="<?= (int)$p['fishID'] ?>"><?= h($p['nickname']) ?> (<?= (int)$p['maxHealth'] ?> HP)</option>
                    <?php endforeach; ?>
                  </select>
                  <button class="btn btn-small">Combine</button>
                </form>
              <?php endif; ?>
            </div>
          <?php endif; ?>
          <form method="post" action="/fishbowl/release" data-confirm="Release <?= h($f['nickname']) ?> back into the ocean? This can't be undone.">
            <?= csrf_field() ?>
            <input type="hidden" name="fishID" value="<?= (int)$f['fishID'] ?>">
            <button class="btn btn-small btn-danger">Release</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
