<?php $bodyClass = 'ocean'; ?>
<section class="scene fishing" id="fishing" data-territory="<?= h($slug) ?>">
  <div class="scene-top">
    <a href="/map" class="btn btn-small">&larr; Map</a>
    <span class="scene-name"><?= h($territory['name']) ?>
      <small>Home of the <?= h($territory['special']) ?></small></span>
    <button class="btn" id="cast-btn">Click to Fish!</button>
  </div>
  <div class="line" id="line"><div class="hook" id="hook"></div><div class="bite" id="bite">!</div></div>
  <?php foreach (['Goldfish', 'Catfish', $territory['special'], 'Barracuda'] as $i => $ft): ?>
    <img class="swimmer swim-<?= $i ?> size-<?= h(fish_slug($ft)) ?>" src="<?= h(fish_img($ft)) ?>" alt="">
  <?php endforeach; ?>
  <div class="status" id="status" aria-live="polite">Cast your line and wait for a bite…</div>
</section>

<div class="modal" id="catch-modal" hidden>
  <div class="panel modal-card">
    <h2 id="catch-title">You caught a fish!</h2>
    <img id="catch-img" src="" alt="" class="catch-img">
    <p id="catch-info"></p>
    <form method="post" action="/fishbowl/rename" class="stack">
      <?= csrf_field() ?>
      <input type="hidden" name="fishID" id="catch-id">
      <label>Give it a name <input name="nickname" id="catch-name" maxlength="30" required></label>
      <div class="row">
        <button class="btn">Save name</button>
        <button type="button" class="btn btn-grey" id="catch-close">Keep fishing</button>
      </div>
    </form>
  </div>
</div>
<script src="/static/js/fishing.js"></script>
