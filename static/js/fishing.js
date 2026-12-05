// Fishing: cast -> wait for the bite the server scheduled -> click in time.
(function () {
  const scene = document.getElementById('fishing');
  const btn = document.getElementById('cast-btn');
  const line = document.getElementById('line');
  const bite = document.getElementById('bite');
  const status = document.getElementById('status');
  const modal = document.getElementById('catch-modal');
  let state = 'idle', biteTimer = null, escapeTimer = null;

  function reset(msg) {
    state = 'idle';
    clearTimeout(biteTimer); clearTimeout(escapeTimer);
    line.classList.remove('down', 'biting');
    bite.classList.remove('show');
    btn.textContent = 'Click to Fish!';
    btn.disabled = false;
    if (msg) status.textContent = msg;
  }

  async function cast() {
    state = 'casting';
    btn.disabled = true;
    status.textContent = 'Casting…';
    const r = await FG.post('/api/cast', { territory: scene.dataset.territory });
    if (r.error) return reset(r.error);
    state = 'waiting';
    line.classList.add('down');
    btn.disabled = false;
    btn.textContent = 'Reel in!';
    status.textContent = 'Waiting for a bite…';
    biteTimer = setTimeout(() => {
      state = 'bite';
      line.classList.add('biting');
      bite.classList.add('show');
      status.textContent = 'Something bit! Reel in NOW!';
      escapeTimer = setTimeout(() => { if (state === 'bite') reel(); }, 2400);
    }, r.biteIn * 1000);
  }

  async function reel() {
    clearTimeout(biteTimer); clearTimeout(escapeTimer);
    btn.disabled = true;
    state = 'reeling';
    const r = await FG.post('/api/catch');
    if (r.error) return reset(r.error);
    if (r.missed) return reset(r.missed);
    reset('Nice catch! Cast again?');
    showCatch(r.fish);
  }

  function showCatch(f) {
    document.getElementById('catch-title').textContent = 'You caught a ' + f.fishType + '!';
    document.getElementById('catch-img').src = f.img;
    document.getElementById('catch-img').alt = f.fishType;
    document.getElementById('catch-info').textContent =
      f.rarity + ' · ' + f.healthScore + ' HP · Moves: ' + f.moves.join(', ') + ' · Bowl ' + f.count + '/10';
    document.getElementById('catch-id').value = f.fishID;
    const name = document.getElementById('catch-name');
    name.value = f.nickname;
    modal.hidden = false;
    name.select();
    const pill = document.querySelector('.topbar .pill');
    if (pill) pill.textContent = f.count + '/10';
  }

  document.getElementById('catch-close').addEventListener('click', () => { modal.hidden = true; });
  btn.addEventListener('click', () => {
    if (state === 'idle') cast();
    else if (state === 'waiting' || state === 'bite') reel();
  });
})();
