<?php
$bodyClass = 'night';
$spots = [
    'siren-sea'       => [110, 140, '#7fd3ff'],
    'giant-clam-cove' => [300, 125, '#ffd6f0'],
    'narwhal-narrows' => [305, 265, '#e6f7ff'],
    'big-squid-beach' => [185, 320, '#ffe7a3'],
];
$islands = [[200, 200, 46, 34], [135, 255, 30, 20], [255, 170, 20, 14], [90, 200, 12, 9], [245, 300, 16, 11],
            [320, 190, 10, 8], [160, 95, 22, 15], [240, 80, 12, 9], [70, 270, 9, 7], [330, 330, 9, 7]];
?>
<section class="map-wrap">
  <div class="panel map-panel">
    <div class="map-header">
      <span class="tag">World Map</span>
      <span class="wins"><?= (int)$wins ?> battle win<?= $wins == 1 ? '' : 's' ?></span>
    </div>
    <svg class="world" viewBox="0 0 400 400" role="img" aria-label="World map of fishing spots">
      <rect width="400" height="400" fill="#0b0b1e"/>
      <?php for ($i = 0; $i < 40; $i++): $x = ($i * 97) % 400; $y = ($i * 61) % 400; ?>
        <rect x="<?= $x ?>" y="<?= $y ?>" width="2" height="2" fill="#cfd8ff" opacity=".6"/>
      <?php endfor; ?>
      <circle cx="200" cy="200" r="188" fill="#1f6fd1"/>
      <circle cx="200" cy="200" r="180" fill="#2b8ae8"/>
      <circle cx="200" cy="200" r="150" fill="none" stroke="#4aa3f0" stroke-width="2" stroke-dasharray="6 10"/>
      <?php foreach ($islands as [$x, $y, $rx, $ry]): ?>
        <ellipse cx="<?= $x ?>" cy="<?= $y + 3 ?>" rx="<?= $rx + 4 ?>" ry="<?= $ry + 4 ?>" fill="#e9d9a6"/>
        <ellipse cx="<?= $x ?>" cy="<?= $y ?>" rx="<?= $rx ?>" ry="<?= $ry ?>" fill="#4caf50"/>
        <?php if ($rx > 20): ?>
          <polygon points="<?= $x - 14 ?>,<?= $y + 6 ?> <?= $x ?>,<?= $y - 20 ?> <?= $x + 14 ?>,<?= $y + 6 ?>" fill="#9e9e9e"/>
          <polygon points="<?= $x - 5 ?>,<?= $y - 11 ?> <?= $x ?>,<?= $y - 20 ?> <?= $x + 5 ?>,<?= $y - 11 ?>" fill="#fff"/>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php foreach (TERRITORIES as $slug => $t):
        [$x, $y, $glow] = $spots[$slug];
        $open = $wins >= $t['wins']; ?>
        <a href="<?= $open ? '/fish?t=' . h($slug) : '#' ?>" class="spot <?= $open ? 'open' : 'locked' ?>"
           <?= $open ? '' : 'data-locked="Win ' . (int)$t['wins'] . ' battles to unlock ' . h($t['name']) . '"' ?>>
          <circle cx="<?= $x ?>" cy="<?= $y ?>" r="20" fill="<?= $open ? $glow : '#555' ?>" opacity=".35" class="ring"/>
          <circle cx="<?= $x ?>" cy="<?= $y ?>" r="11" fill="<?= $open ? $glow : '#777' ?>" stroke="#10324f" stroke-width="3"/>
          <text x="<?= $x ?>" y="<?= $y + 4 ?>" text-anchor="middle" class="spot-icon"><?= $open ? '~' : '#' ?></text>
          <text x="<?= $x ?>" y="<?= $y + 36 ?>" text-anchor="middle" class="spot-label"><?= h($t['name']) ?></text>
          <?php if (!$open): ?>
            <text x="<?= $x ?>" y="<?= $y + 48 ?>" text-anchor="middle" class="spot-lock">Win <?= (int)$t['wins'] ?></text>
          <?php endif; ?>
        </a>
      <?php endforeach; ?>
    </svg>
    <p class="hint">Pick a fishing spot. Win battles to unlock rarer waters.</p>
  </div>
  <aside class="panel map-legend">
    <?php $allMain = $progress >= count(CATCH_ORDER); $next = next_catch($progress); ?>
    <h3>Fish caught: <?= (int)$progress ?>/<?= count(CATCH_ORDER) ?></h3>
    <div class="catch-progress">
      <?php foreach (CATCH_ORDER as $i => $type): ?>
        <img src="<?= h(fish_img($type)) ?>" alt="<?= h($type) ?>" title="<?= h($type) ?><?= $i < $progress ? ' (caught)' : ($i === $progress ? ' (catch next)' : ' (locked)') ?>"
             class="<?= $i < $progress ? 'caught' : ($i === $progress ? 'next' : 'locked') ?>">
      <?php endforeach; ?>
    </div>
    <p class="hint small"><?= $next !== null
        ? 'Catch them in order. Next up: <b>' . h($next) . '</b>. Special fish unlock after all ' . count(CATCH_ORDER) . '.'
        : 'You\'ve caught every normal fish. Special fish can bite now!' ?></p>
    <h3>Fishing spots</h3>
    <ul>
      <?php foreach (TERRITORIES as $slug => $t): $open = $wins >= $t['wins']; ?>
        <li class="<?= $open ? '' : 'muted' ?>">
          <?php if ($open): ?><a href="/fish?t=<?= h($slug) ?>"><?= h($t['name']) ?></a>
          <?php else: ?><?= h($t['name']) ?> <span class="lock">(win <?= (int)$t['wins'] ?>)</span><?php endif; ?>
          <div class="pool special-line">
            <img src="<?= h(fish_img($t['special'])) ?>" alt="">
            <span>Special: <b><?= h($t['special']) ?></b>
              <small>(<?= $allMain ? number_format(territory_odds($slug, $progress)[$t['special']], 1) . '%' : 'locked' ?>)</small></span>
          </div>
        </li>
      <?php endforeach; ?>
    </ul>
    <p class="hint small">Normal fish live everywhere. Moby Dick can surface anywhere… very rarely
      (<?= $allMain ? number_format(territory_odds('big-squid-beach', $progress)['Moby Dick'], 1) . '%' : 'locked until you\'ve caught every normal fish' ?>).</p>
  </aside>
</section>
