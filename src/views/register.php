<?php $bodyClass = 'ocean'; ?>
<section class="title-screen">
  <h1 class="logo">Bait & Tackle</h1>
  <form method="post" action="/register" class="panel login-panel">
    <?= csrf_field() ?>
    <div class="panel-title">New player</div>
    <label>Username <input name="displayName" maxlength="20" required pattern="[A-Za-z0-9_ ]{3,20}" autocomplete="username"
      title="3–20 letters, numbers, spaces or underscores"></label>
    <label>Password <input name="password" type="password" minlength="8" maxlength="72" required autocomplete="new-password"></label>
    <label>Password again <input name="password2" type="password" minlength="8" maxlength="72" required autocomplete="new-password"></label>
    <button class="btn">Start fishing</button>
    <a class="small-link" href="/login">I already have an account</a>
  </form>
</section>
