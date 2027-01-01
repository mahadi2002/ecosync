'use strict';

// Narrow header (SCRUM-105, AUDIT.md D1): below 1100 px (app.css) the nav, the account and Sign out sit
// behind the menu button, so the header is one row. Wider screens show them all and hide the button.
(() => {
  const button = document.getElementById('menu-toggle');
  const bar = button ? button.closest('.topbar') : null;
  if (!bar) return;

  function set(open) {
    bar.classList.toggle('menu-open', open);
    button.setAttribute('aria-expanded', String(open));
    button.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
  }

  // D-24: while the menu is open the keyboard stays in it: the menu's links and buttons, then the menu button.
  const isOpen = () => bar.classList.contains('menu-open') && button.getClientRects().length > 0; // not on a wide screen
  const stops = () => [...document.getElementById('topbar-menu').querySelectorAll('a[href], button')]
    .filter((node) => !node.disabled && node.getClientRects().length > 0).concat(button);

  button.addEventListener('click', () => {
    const open = !bar.classList.contains('menu-open');
    set(open);
    if (open) stops()[0].focus();
  });
  document.addEventListener('keydown', (event) => {
    if (!isOpen()) return;
    if (event.key === 'Escape') {
      const card = document.getElementById('profile-card');
      if (card && !card.hidden) return; // the first Escape closes the profile, below
      set(false);
      button.focus();
      return;
    }
    if (event.key !== 'Tab' || (!bar.contains(document.activeElement) && document.activeElement !== document.body)) return;
    const list = stops();
    const at = list.indexOf(document.activeElement);
    const step = event.shiftKey ? -1 : 1;
    event.preventDefault();
    list[at === -1 ? 0 : (at + step + list.length) % list.length].focus();
  });
})();

// The profile: whose account this is, once, as an initial and a name. Pressing it shows the role, My account and Sign out.
// Each page's script writes the name to #who, so this follows it.
(() => {
  const $ = (id) => document.getElementById(id);
  const button = $('profile');
  const card = $('profile-card');
  if (!button || !card) return;

  function show(open) {
    card.hidden = !open;
    button.setAttribute('aria-expanded', String(open));
  }
  function fill() {
    const name = $('who').textContent.trim();
    $('avatar').textContent = name.split(/\s+/).slice(0, 2).map((word) => [...word][0] ?? '').join('').toUpperCase();
    $('profile-name').textContent = name;
    button.title = name;
  }
  new MutationObserver(fill).observe($('who'), { childList: true, characterData: true, subtree: true });
  fill();
  button.addEventListener('click', () => show(card.hidden));
  document.addEventListener('click', (event) => {
    if (!card.hidden && !card.contains(event.target) && !button.contains(event.target)) show(false);
  });
  document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || card.hidden) return;
    show(false);
    button.focus();
  });
})();

// On a narrow screen the bar names the page you are on, also after scrolling. Some pages change the name (tabs).
(() => {
  const here = document.getElementById('here');
  const name = document.getElementById('page-name');
  if (!here || !name) return;
  const fill = () => { name.textContent = here.textContent; };
  new MutationObserver(fill).observe(here, { childList: true, characterData: true, subtree: true });
  fill();
})();

// Refresh shows that it works: the arrow turns, then a tick when every request it started has come back. Each page's
// own script does the loading and shows its own error.
(() => {
  const button = document.getElementById('refresh');
  if (!button) return;
  const status = document.createElement('span');
  status.className = 'sr-only';
  status.setAttribute('role', 'status');
  button.after(status);
  const wait = (ms) => new Promise((done) => { window.setTimeout(done, ms); });
  const activity = () => (typeof Api !== 'undefined' && Api.activity ? Api.activity() : { inFlight: 0, failures: 0 });
  let busy = false;
  button.addEventListener('click', async () => {
    if (busy) return;
    busy = true;
    const before = activity().failures;
    button.classList.add('is-loading');
    await wait(400);
    for (let i = 0; i < 150 && activity().inFlight > 0; i += 1) await wait(100); // eslint-disable-line no-await-in-loop
    button.classList.remove('is-loading');
    const ok = activity().failures === before;
    button.classList.toggle('is-done', ok);
    status.textContent = ok ? 'The page is up to date' : '';
    await wait(1500);
    button.classList.remove('is-done');
    status.textContent = '';
    busy = false;
  });
})();
