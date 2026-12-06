<?php $bodyClass = 'ocean'; ?>
<section class="title-screen">
  <h1 class="logo">Bait & Tackle</h1>
  <form method="post" action="/login" class="panel login-panel">
    <?= csrf_field() ?>
    <div class="panel-title">Login</div>
    <label>Username <input name="displayName" maxlength="20" required autocomplete="username" autofocus></label>
    <label>Password <input name="password" type="password" maxlength="72" required autocomplete="current-password"></label>
    <button class="btn">Play!</button>
    <a class="small-link" href="/register">Create new user</a>
  </form>
</section>
