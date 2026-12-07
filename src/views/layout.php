<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="csrf-token" content="<?= h(csrf_token()) ?>">
<title><?= h($title) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Press+Start+2P&family=VT323&display=swap">
<link rel="stylesheet" href="/static/css/style.css">
<link rel="icon" href="/static/img/fish/goldfish.png">
</head>
<body class="<?= h($bodyClass ?? '') ?>">
<?php if ($user): ?>
<header class="topbar">
  <a class="brand" href="/map">Bait & Tackle</a>
  <nav>
    <a href="/map">Map</a>
    <a href="/fishbowl">Fishbowl <span class="pill"><?= (int)$user['fishCount'] ?>/<?= MAX_FISH ?></span></a>
    <a href="/schools">Schools</a>
    <a href="/battle">Battle</a>
    <a href="/history">History</a>
    <a href="/leaderboard">Leaderboard</a>
    <?php if ((int)$user['isAdmin'] === 1): ?><a href="/admin" class="admin-link">Admin</a><?php endif; ?>
    <a href="/account"><?= h($user['displayName']) ?></a>
    <form method="post" action="/logout" class="inline"><?= csrf_field() ?><button class="linkish">Log out</button></form>
  </nav>
</header>
<?php endif; ?>
<main>
<?php foreach ($flashes as [$type, $msg]): ?>
  <div class="flash flash-<?= h($type) ?>"><?= h($msg) ?></div>
<?php endforeach; ?>
<?= $content ?>
</main>
<script src="/static/js/app.js"></script>
</body>
</html>
