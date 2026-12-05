// Battle arena: renders the server's battle state and sends the chosen move.
(function () {
  const arena = document.getElementById('arena');
  let state = JSON.parse(arena.dataset.state);
  let busy = false;
  const $ = id => document.getElementById(id);

  function roster(el, side) {
    el.innerHTML = '';
    side.fish.forEach((f, i) => {
      const img = document.createElement('img');
      img.src = f.img;
      img.alt = f.name;
      img.title = f.name + ' (' + f.hp + '/' + f.maxHp + ')';
      if (f.hp <= 0) img.className = 'fainted';
      if (i === side.active) img.classList.add('current');
      el.appendChild(img);
    });
  }

  function fighter(prefix, side) {
    const f = side.fish[side.active];
    $(prefix + '-name').textContent = f.name;
    $(prefix + '-img').src = f.img;
    $(prefix + '-img').alt = f.type;
    $(prefix + '-img').classList.toggle('fainted', f.hp <= 0);
    const pct = Math.max(0, Math.round((f.hp / f.maxHp) * 100));
    const bar = $(prefix + '-hp');
    bar.style.width = pct + '%';
    bar.className = pct > 50 ? 'hi' : pct > 20 ? 'mid' : 'lo';
    $(prefix + '-hpnum').textContent = f.hp + '/' + f.maxHp;
    $(prefix + '-shield').textContent = f.shield ? '🛡' + f.shield : '';
  }

  function render() {
    $('turn').textContent = state.over ? 'Battle over' : 'Turn ' + state.turn;
    $('me-player').textContent = 'You';
    $('foe-player').textContent = state.foe.player;
    $('me-school').textContent = state.me.schoolName;
    $('foe-school').textContent = state.foe.schoolName;
    roster($('me-roster'), state.me);
    roster($('foe-roster'), state.foe);
    fighter('me', state.me);
    fighter('foe', state.foe);

    const log = $('log');
    log.innerHTML = '';
    state.log.forEach(line => {
      const p = document.createElement('p');
      p.textContent = line;
      log.appendChild(p);
    });

    const buttons = $('buttons');
    buttons.innerHTML = '';
    if (state.over) {
      $('prompt').textContent = state.won ? '🏆 Victory!' : 'Defeated…';
      $('after').hidden = false;
      $('forfeit').hidden = true;
      return;
    }
    const me = state.me.fish[state.me.active];
    $('prompt').textContent = 'What will ' + me.name + ' do?';
    me.moves.forEach(m => {
      const b = document.createElement('button');
      b.className = 'move';
      b.innerHTML = '';
      b.appendChild(document.createTextNode(m.name));
      const s = document.createElement('small');
      s.textContent = (m.attack ? 'ATK ' + m.attack : '') + (m.attack && m.defense ? ' · ' : '') + (m.defense ? 'DEF ' + m.defense : '');
      b.appendChild(s);
      b.addEventListener('click', () => act(m.name));
      buttons.appendChild(b);
    });
    const heal = document.createElement('button');
    heal.className = 'move heal';
    heal.textContent = me.healUsed ? 'Heal (used)' : 'Heal';
    heal.disabled = me.healUsed;
    heal.addEventListener('click', () => act('heal'));
    buttons.appendChild(heal);
  }

  async function act(action) {
    if (busy) return;
    busy = true;
    document.querySelectorAll('.move').forEach(b => (b.disabled = true));
    $('me-fighter').classList.add('lunge');
    const r = await FG.post('/api/battle/turn', { action });
    $('me-fighter').classList.remove('lunge');
    busy = false;
    if (r.error) {
      const p = document.createElement('p');
      p.className = 'err';
      p.textContent = r.error;
      $('log').appendChild(p);
      document.querySelectorAll('.move').forEach(b => (b.disabled = false));
      return;
    }
    state = r.state;
    $('foe-fighter').classList.add('hit');
    setTimeout(() => $('foe-fighter').classList.remove('hit'), 300);
    render();
  }

  render();
})();
