<section class="panel narrow">
  <h2><?= h($user['displayName']) ?></h2>
  <p><?= (int)$user['fishCount'] ?>/<?= MAX_FISH ?> fish · <?= (int)$wins ?> battle wins</p>

  <h3>Change username</h3>
  <form method="post" action="/account/name" class="stack">
    <?= csrf_field() ?>
    <input name="displayName" value="<?= h($user['displayName']) ?>" maxlength="20" required pattern="[A-Za-z0-9_ ]{3,20}">
    <button class="btn">Save</button>
  </form>

  <h3>Change password</h3>
  <form method="post" action="/account/password" class="stack">
    <?= csrf_field() ?>
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password <input type="password" name="password" minlength="8" maxlength="72" required autocomplete="new-password"></label>
    <label>New password again <input type="password" name="password2" minlength="8" maxlength="72" required autocomplete="new-password"></label>
    <button class="btn">Change password</button>
  </form>

  <h3 class="danger-title">Delete account</h3>
  <p>Releases all your fish and disbands your schools. Your opponents keep their battle records.</p>
  <form method="post" action="/account/delete" class="stack" data-confirm="Delete your account and every fish? This can't be undone.">
    <?= csrf_field() ?>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-danger">Delete my account</button>
  </form>
</section>
