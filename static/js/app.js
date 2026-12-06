// Shared page behaviour. No inline scripts (the CSP forbids them).
window.FG = {
  csrf: document.querySelector('meta[name="csrf-token"]').content,
  async post(url, body) {
    const res = await fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': FG.csrf },
      body: JSON.stringify(body || {}),
      credentials: 'same-origin',
    });
    let data = {};
    try { data = await res.json(); } catch (e) { data = { error: 'Unexpected server response.' }; }
    if (!res.ok && !data.error) data.error = 'Request failed (' + res.status + ').';
    return data;
  },
};

// Dropdowns that re-run the search as soon as they change.
document.querySelectorAll('[data-autosubmit]').forEach(el =>
  el.addEventListener('change', () => el.form.submit()));

// Search boxes that re-run the query after the player stops typing.
document.querySelectorAll('[data-livesearch]').forEach(el => {
  let t;
  el.addEventListener('input', () => {
    clearTimeout(t);
    t = setTimeout(() => el.form.submit(), 450);
  });
  if (el.value) { el.focus(); el.setSelectionRange(el.value.length, el.value.length); }
});

// Ask before destructive actions.
document.querySelectorAll('form[data-confirm]').forEach(f =>
  f.addEventListener('submit', e => { if (!confirm(f.dataset.confirm)) e.preventDefault(); }));

// Locked map spots.
document.querySelectorAll('.spot.locked').forEach(a =>
  a.addEventListener('click', e => { e.preventDefault(); alert(a.dataset.locked); }));

// Fishbowl: click a fish to open its info card.
// The scene clips overflow, so keep the card inside it: slide it sideways at the
// ends of a row, and open it above the fish when there's no room below (lower rows).
function placePop(pop) {
  pop.classList.remove('above');
  pop.style.removeProperty('--pop-shift');
  pop.style.removeProperty('--pop-shift-y');
  const bounds = pop.closest('.scene')?.getBoundingClientRect();
  if (!bounds) return;
  const margin = 8;
  let r = pop.getBoundingClientRect();

  if (r.bottom > bounds.bottom - margin) {
    const fishTop = pop.parentElement.getBoundingClientRect().top;
    if (fishTop - r.height >= bounds.top + margin) {
      pop.classList.add('above');
    } else {
      // Fits neither above nor below: slide it up as far as the top edge allows.
      const up = Math.min(r.bottom - (bounds.bottom - margin), r.top - (bounds.top + margin));
      if (up > 0) pop.style.setProperty('--pop-shift-y', `${-up}px`);
    }
    r = pop.getBoundingClientRect();
  }

  let shift = 0;
  if (r.left < bounds.left + margin) shift = bounds.left + margin - r.left;
  else if (r.right > bounds.right - margin) shift = bounds.right - margin - r.right;
  if (shift) pop.style.setProperty('--pop-shift', `${shift}px`);
}
document.querySelectorAll('.fish-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    const pop = document.getElementById(btn.dataset.pop);
    const wasOpen = !pop.hidden;
    document.querySelectorAll('.fish-pop').forEach(p => (p.hidden = true));
    pop.hidden = wasOpen;
    if (!pop.hidden) placePop(pop);
  });
});
// A card the server opened (e.g. the new fish after combining) still needs placing.
// Place it again once the sprites have loaded, since they change the row layout.
const placeOpenPops = () => document.querySelectorAll('.fish-pop:not([hidden])').forEach(placePop);
placeOpenPops();
window.addEventListener('load', placeOpenPops);
window.addEventListener('resize', placeOpenPops);
document.addEventListener('keydown', e => {
  if (e.key === 'Escape') document.querySelectorAll('.fish-pop').forEach(p => (p.hidden = true));
});

// Fishbowl: magnifying glass shows / hides the search bar.
const toggle = document.getElementById('search-toggle');
const filters = document.getElementById('bowl-filters');
if (toggle && filters) {
  toggle.addEventListener('click', () => {
    const collapsed = filters.hasAttribute('data-collapsed');
    filters.toggleAttribute('data-collapsed');
    toggle.setAttribute('aria-expanded', collapsed ? 'true' : 'false');
    if (collapsed) filters.querySelector('input').focus();
  });
}

// New school: at most N fish can be ticked.
document.querySelectorAll('.pick-fish').forEach(fs => {
  const max = +fs.dataset.max;
  const boxes = [...fs.querySelectorAll('input[type=checkbox]')];
  const update = () => {
    const n = boxes.filter(b => b.checked).length;
    boxes.forEach(b => (b.disabled = !b.checked && n >= max));
  };
  boxes.forEach(b => b.addEventListener('change', update));
});
