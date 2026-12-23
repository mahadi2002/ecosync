'use strict';

// Narrow header (SCRUM-105, AUDIT.md D1): below 1270 px (app.css) the nav, the name and the Refresh and Log out buttons sit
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

  button.addEventListener('click', () => set(!bar.classList.contains('menu-open')));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && bar.classList.contains('menu-open')) {
      set(false);
      button.focus();
    }
  });
})();
