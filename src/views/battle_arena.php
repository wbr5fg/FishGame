<?php $bodyClass = 'underwater'; ?>
<section class="arena" id="arena" data-state="<?= h(json_encode($state)) ?>">
  <aside class="side side-me">
    <div class="side-name" id="me-player"></div>
    <div class="avatar">P1</div>
    <div class="side-school" id="me-school"></div>
    <div class="roster" id="me-roster"></div>
  </aside>

  <div class="field">
    <div class="turn" id="turn">Turn 1</div>
    <div class="fighter foe" id="foe-fighter">
      <div class="hpbox"><span class="fname" id="foe-name"></span><div class="hpbar"><div id="foe-hp"></div></div><span class="hpnum" id="foe-hpnum"></span><span class="shield" id="foe-shield"></span></div>
      <img id="foe-img" alt="" class="flip">
    </div>
    <div class="fighter me" id="me-fighter">
      <div class="hpbox"><span class="fname" id="me-name"></span><div class="hpbar"><div id="me-hp"></div></div><span class="hpnum" id="me-hpnum"></span><span class="shield" id="me-shield"></span></div>
      <img id="me-img" alt="">
    </div>
  </div>

  <aside class="side side-foe">
    <div class="side-name" id="foe-player"></div>
    <div class="avatar">P2</div>
    <div class="side-school" id="foe-school"></div>
    <div class="roster" id="foe-roster"></div>
  </aside>

  <div class="actions">
    <div class="log" id="log" aria-live="polite"></div>
    <div class="prompt" id="prompt"></div>
    <div class="buttons" id="buttons"></div>
    <div class="after" id="after" hidden>
      <form method="post" action="/battle/finish"><?= csrf_field() ?><button class="btn">See battle history</button></form>
      <a class="btn btn-grey" href="/battle" id="again">Battle again</a>
    </div>
    <form method="post" action="/battle/forfeit" id="forfeit" data-confirm="Run away? It counts as a loss.">
      <?= csrf_field() ?><button class="linkish">Run away</button>
    </form>
  </div>
</section>
<script src="/static/js/battle.js"></script>
