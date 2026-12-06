// Fishing: cast -> the server spawns fish that swim across the scene -> the hook
// (fixed in the middle) follows the mouse up and down -> click while the hook
// touches a fish to catch that fish.
(function () {
  const scene = document.getElementById('fishing');
  const btn = document.getElementById('cast-btn');
  const line = document.getElementById('line');
  const hook = document.getElementById('hook');
  const bite = document.getElementById('bite');
  const status = document.getElementById('status');
  const modal = document.getElementById('catch-modal');

  const MAX_SWIMMERS = 5;
  const AIM_MSG = 'Move the hook onto a fish, then click!';
  let state = 'idle';     // idle | casting | fishing | reeling
  let swimmers = [];      // { id, el, x, y, w, dir, speed }
  let hooked = null;      // swimmer the hook is touching right now
  let spawnTimer = null;
  let castGen = 0;        // bumps on every reset so stale timers / requests do nothing
  let lastFrame = 0;

  const slug = type => type.toLowerCase().replace(/ /g, '-');

  // ---------------------------------------------------------------- swimmers
  // anywhere = start somewhere on screen (the first few fish of a cast);
  // otherwise swim in from the left or right edge.
  function addSwimmer(f, anywhere) {
    const el = document.createElement('img');
    el.className = 'swimmer size-' + slug(f.type);
    el.src = f.img;
    el.alt = '';
    scene.appendChild(el);
    const W = scene.clientWidth, H = scene.clientHeight;
    const w = el.offsetWidth;   // set by the size-* class, so known before the image loads
    const dir = Math.random() < 0.5 ? 1 : -1;
    const s = {
      id: f.id, el, w, dir,
      speed: 60 + Math.random() * 90,          // px per second
      y: H * (0.28 + Math.random() * 0.45),    // keep clear of the top bar and status line
      x: anywhere ? Math.random() * Math.max(W - w, 0) : (dir === 1 ? -w : W),
    };
    swimmers.push(s);
    place(s);
  }

  function place(s) {
    // Sprites face right; mirror the ones swimming left.
    s.el.style.transform = `translate(${s.x}px, ${s.y}px)` + (s.dir < 0 ? ' scaleX(-1)' : '');
  }

  function scheduleSpawn(gen) {
    spawnTimer = setTimeout(async () => {
      if (gen !== castGen) return;
      if (swimmers.length < MAX_SWIMMERS) {
        const r = await FG.post('/api/spawn');
        if (gen !== castGen) return;
        if (r.error) return reset(r.error);
        addSwimmer(r.fish, false);
      }
      scheduleSpawn(gen);
    }, 1200 + Math.random() * 1600);
  }

  // ---------------------------------------------------------------- hook
  function overlaps(a, b) {
    return a.left < b.right && a.right > b.left && a.top < b.bottom && a.bottom > b.top;
  }

  // Sprites have empty space around the fish, so shrink their box a bit.
  function hitbox(el) {
    const r = el.getBoundingClientRect();
    const dx = r.width * 0.15, dy = r.height * 0.2;
    return { left: r.left + dx, right: r.right - dx, top: r.top + dy, bottom: r.bottom - dy };
  }

  function checkHook() {
    const h = hook.getBoundingClientRect();
    const touching = swimmers.find(s => overlaps(h, hitbox(s.el))) || null;
    if (touching === hooked) return;
    if (hooked) hooked.el.classList.remove('hooked');
    hooked = touching;
    if (hooked) hooked.el.classList.add('hooked');
    bite.classList.toggle('show', !!hooked);
    status.textContent = hooked ? 'Something\'s on the hook! Click to reel it in!' : AIM_MSG;
  }

  scene.addEventListener('pointermove', e => {
    if (state !== 'fishing') return;
    const y = e.clientY - scene.getBoundingClientRect().top;
    // Line length puts the hook right at the pointer, kept below the top bar and above the status line.
    const len = Math.min(Math.max(y - 14, 70), scene.clientHeight - 80);
    line.classList.add('follow');
    line.style.height = len + 'px';
  });

  // ---------------------------------------------------------------- loop
  function frame(t) {
    if (state === 'idle') return;
    const dt = Math.min((t - lastFrame) / 1000, 0.1);   // clamp after a hidden tab
    lastFrame = t;
    const W = scene.clientWidth;
    swimmers = swimmers.filter(s => {
      // While reeling, the hooked fish holds still.
      if (state === 'fishing' || s !== hooked) s.x += s.dir * s.speed * dt;
      place(s);
      const gone = s.dir === 1 ? s.x > W + 10 : s.x < -s.w - 10;
      if (gone) s.el.remove();
      return !gone;
    });
    if (state === 'fishing') checkHook();
    requestAnimationFrame(frame);
  }

  // ---------------------------------------------------------------- actions
  function reset(msg) {
    castGen++;
    state = 'idle';
    clearTimeout(spawnTimer);
    swimmers.forEach(s => s.el.remove());
    swimmers = [];
    hooked = null;
    scene.classList.remove('casting');
    line.classList.remove('follow', 'down');
    line.style.height = '';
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
    const gen = castGen;
    state = 'fishing';
    scene.classList.add('casting');
    line.classList.add('down');
    btn.disabled = false;
    btn.textContent = 'Pull line up';
    status.textContent = AIM_MSG;
    r.fish.forEach(f => addSwimmer(f, true));
    lastFrame = performance.now();
    requestAnimationFrame(frame);
    scheduleSpawn(gen);
  }

  async function reel(s) {
    state = 'reeling';
    btn.disabled = true;
    status.textContent = 'Reeling in…';
    const r = await FG.post('/api/catch', { id: s.id });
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
      f.rarity + ' · ' + f.healthScore + ' HP · Moves: ' + f.moves.join(', ') + ' · Bowl ' + f.count + '/10' +
      (f.unlocked && f.unlocked.length ? ' · New fish unlocked: ' + f.unlocked.join(', ') + '!' : '');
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
    else if (state === 'fishing') reset('Line pulled up. Cast again?');
  });
  // Clicking in the water reels in whatever is on the hook.
  scene.addEventListener('click', e => {
    if (state !== 'fishing' || e.target.closest('.scene-top')) return;
    if (hooked) reel(hooked);
    else status.textContent = 'Nothing on the hook. Line it up with a fish first!';
  });
})();
