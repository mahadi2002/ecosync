'use strict';

// EcoSync as an app on the phone or computer (manifest.json, sw.js). Where the browser can install it, the account card
// gets "Install the app" and My account a button. An iPhone has no such button for websites, so it gets the two steps.
(() => {
  navigator.serviceWorker?.register('/sw.js').catch(() => { /* private window: EcoSync works without it */ });

  const installed = window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const apple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  let offer = null; // the browser's own question, kept until somebody presses a button
  let link = null;

  const ready = (run) => { if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run(); };

  function show() {
    const box = document.getElementById('install');
    const on = !installed && (offer !== null || apple);
    if (box) {
      box.hidden = !on;
      document.getElementById('install-button').hidden = offer === null;
      document.getElementById('install-steps').hidden = offer !== null;
    }
    const before = document.getElementById('logout');
    if (on && !link && before) {
      link = document.createElement('button');
      link.type = 'button';
      link.id = 'install-link';
      link.className = 'profile-link';
      link.textContent = 'Install the app';
      link.addEventListener('click', () => { if (offer) ask(); else window.location.assign('account.html#install'); });
      before.before(link);
    }
    if (!on && link) {
      link.remove();
      link = null;
    }
  }

  async function ask() {
    const question = offer;
    if (!question) return;
    offer = null; // the browser answers it once; it sends a new one if the person says no
    await question.prompt();
    show();
  }

  window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault(); // no banner over the page: the button asks
    offer = event;
    ready(show);
  });
  window.addEventListener('appinstalled', () => { offer = null; show(); });
  ready(() => {
    document.getElementById('install-button')?.addEventListener('click', ask);
    show();
    if (window.location.hash === '#install') document.getElementById('install')?.scrollIntoView();
  });
})();
