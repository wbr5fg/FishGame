<section class="panel">
  <h2>Your schools</h2>
  <p class="hint">A school is a team of 1–<?= MAX_SCHOOL_FISH ?> fish you take into battle. Each fish can be in one school.</p>

  <?php if (!$schools): ?><p>You have no schools yet. Make one below.</p><?php endif; ?>

  <div class="school-list">
  <?php foreach ($schools as $s): $sid = (int)$s['schoolID']; ?>
    <article class="school-card">
      <header>
        <form method="post" action="/schools/rename" class="row">
          <?= csrf_field() ?>
          <input type="hidden" name="schoolID" value="<?= $sid ?>">
          <input name="schoolName" value="<?= h($s['schoolName']) ?>" maxlength="30" required aria-label="School name" class="school-name">
          <button class="btn btn-small">Rename</button>
        </form>
        <span class="record"><?= (int)$s['wins'] ?>W – <?= (int)$s['losses'] ?>L</span>
      </header>
      <ul class="school-fish">
        <?php foreach ($s['fish'] as $f): ?>
          <li>
            <img src="<?= h(fish_img($f['fishType'])) ?>" alt="">
            <span><?= h($f['nickname']) ?> <small><?= h($f['fishType']) ?> · <?= (int)$f['healthScore'] ?>/<?= (int)$f['maxHealth'] ?> HP</small></span>
            <form method="post" action="/schools/remove">
              <?= csrf_field() ?>
              <input type="hidden" name="schoolID" value="<?= $sid ?>">
              <input type="hidden" name="fishID" value="<?= (int)$f['fishID'] ?>">
              <button class="btn btn-small btn-grey" title="Remove from school">Remove</button>
            </form>
          </li>
        <?php endforeach; ?>
      </ul>
      <footer class="row">
        <?php if (count($s['fish']) < MAX_SCHOOL_FISH && $free): ?>
          <form method="post" action="/schools/add" class="row">
            <?= csrf_field() ?>
            <input type="hidden" name="schoolID" value="<?= $sid ?>">
            <select name="fishID" aria-label="Fish to add">
              <?php foreach ($free as $f): ?>
                <option value="<?= (int)$f['fishID'] ?>"><?= h($f['nickname']) ?> (<?= h($f['fishType']) ?>)</option>
              <?php endforeach; ?>
            </select>
            <button class="btn btn-small">Add</button>
          </form>
        <?php endif; ?>
        <form method="post" action="/schools/delete" data-confirm="Disband <?= h($s['schoolName']) ?>? Its fish stay in your fishbowl.">
          <?= csrf_field() ?>
          <input type="hidden" name="schoolID" value="<?= $sid ?>">
          <button class="btn btn-small btn-danger">Disband</button>
        </form>
      </footer>
    </article>
  <?php endforeach; ?>
  </div>

  <h3>New school</h3>
  <?php if (!$free): ?>
    <p class="hint">All your fish are already in schools. <a href="/map">Catch more</a> or remove one from a school.</p>
  <?php else: ?>
  <form method="post" action="/schools/create" class="stack">
    <?= csrf_field() ?>
    <label>Name <input name="schoolName" maxlength="30" required placeholder="e.g. Reef Rascals"></label>
    <fieldset class="pick-fish" data-max="<?= MAX_SCHOOL_FISH ?>">
      <legend>Pick 1–<?= MAX_SCHOOL_FISH ?> fish</legend>
      <?php foreach ($free as $f): ?>
        <label class="fish-check">
          <input type="checkbox" name="fish[]" value="<?= (int)$f['fishID'] ?>">
          <img src="<?= h(fish_img($f['fishType'])) ?>" alt="">
          <?= h($f['nickname']) ?> <small><?= h($f['fishType']) ?> · <?= (int)$f['healthScore'] ?>/<?= (int)$f['maxHealth'] ?> HP</small>
        </label>
      <?php endforeach; ?>
    </fieldset>
    <button class="btn">Create school</button>
  </form>
  <?php endif; ?>
</section>
