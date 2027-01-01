// System, light and dark theme (SCRUM-95). Runs synchronously in <head> so the page never flashes.
// Choice order: the saved choice (localStorage 'ecosync-theme': system, light or dark), then the page default
// (data-default-theme="dark" on the Eco Board), then System, which follows the device.
(function () {
  'use strict';

  var KEY = 'ecosync-theme';
  var root = document.documentElement;

  // The report pages' first link, known from the last page in this tab (report-parts.js).
  try {
    root.toggleAttribute('data-own-reports', sessionStorage.getItem('ecosync-own-reports') === '1');
  } catch (error) {
    // Storage blocked: the page sets it once the account is known.
  }

  // In the order they hang on the wire: day, half day and half night, night.
  var SCREEN = '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>';
  var CHOICES = [
    ['light', 'Light', '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>'],
    ['system', 'System', SCREEN],
    ['dark', 'Dark', '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>']
  ];
  var device = window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null;
  var choice = saved() || (root.getAttribute('data-default-theme') === 'dark' ? 'dark' : 'system');

  function saved() {
    try {
      var value = localStorage.getItem(KEY);
      return value === 'light' || value === 'dark' || value === 'system' ? value : null;
    } catch (error) {
      return null; // private mode or storage blocked
    }
  }

  function save() {
    try {
      localStorage.setItem(KEY, choice);
    } catch (error) {
      // Not saved: the choice lasts for this page only.
    }
  }

  // Shows the chosen theme; System follows the device, also when the device changes at sunset.
  function apply() {
    var before = root.getAttribute('data-theme');
    var theme = choice === 'system' ? (device && device.matches ? 'dark' : 'light') : choice;
    root.setAttribute('data-theme', theme);
    root.setAttribute('data-theme-choice', choice);
    if (before !== theme && document.readyState !== 'loading') document.dispatchEvent(new Event('themechange'));
  }

  apply();
  if (device && device.addEventListener) device.addEventListener('change', apply);
  // Chosen in another tab.
  window.addEventListener('storage', function (event) {
    if (event.key === KEY && saved()) { choice = saved(); apply(); label(); }
  });

  function icon(paths) {
    return '<svg class="i-stroke" width="20" height="20" viewBox="0 0 24 24" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + paths + '</svg>';
  }

  function label() {
    var now = CHOICES.filter(function (c) { return c[0] === choice; })[0];
    document.querySelectorAll('.theme-toggle').forEach(function (button) {
      button.setAttribute('aria-label', 'Theme: ' + now[1]);
      button.title = 'Theme: ' + now[1];
    });
  }

  var menu = null;
  var opener = null;
  var closing = 0;
  var still = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;

  function close(focusBack) {
    clearTimeout(closing);
    if (!menu) return;
    focusBack = focusBack && menu.contains(document.activeElement);
    menu.remove();
    menu = null;
    opener.setAttribute('aria-expanded', 'false');
    if (focusBack) opener.focus();
  }

  function items() { return Array.prototype.slice.call(menu.querySelectorAll('button')); }

  // Marks the chosen lamp and lets the current run down the wire as far as that lamp.
  function light() {
    items().forEach(function (item, i) {
      var on = CHOICES[i][0] === choice;
      item.setAttribute('aria-checked', String(on));
      if (on) menu.style.setProperty('--lit', item.offsetTop + 30 + 'px');
    });
  }

  // The new theme opens as a circle from the chosen lamp, where the browser can do that.
  function spread(lamp) {
    var dark = choice === 'system' ? Boolean(device && device.matches) : choice === 'dark';
    if (!document.startViewTransition || (still && still.matches) || (dark ? 'dark' : 'light') === root.getAttribute('data-theme')) { apply(); return; }
    var box = lamp.getBoundingClientRect();
    var x = box.left + box.width / 2;
    var y = box.top + box.height / 2;
    var far = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));
    root.classList.add('theme-turn');
    var turn = document.startViewTransition(apply);
    turn.ready.then(function () {
      root.animate({ clipPath: ['circle(22px at ' + x + 'px ' + y + 'px)', 'circle(' + far + 'px at ' + x + 'px ' + y + 'px)'] },
        { duration: 480, easing: 'ease-in-out', pseudoElement: '::view-transition-new(root)' });
    }).catch(function () { /* skipped: the theme is set all the same */ });
    turn.finished.finally(function () { root.classList.remove('theme-turn'); });
  }

  function open(button) {
    opener = button;
    menu = document.createElement('div');
    menu.className = 'theme-menu';
    menu.setAttribute('role', 'menu');
    menu.setAttribute('aria-label', 'Theme');
    menu.innerHTML = '<span class="theme-wire" aria-hidden="true"></span><span class="theme-wire is-live" aria-hidden="true"></span>';
    CHOICES.forEach(function (c) {
      var item = document.createElement('button');
      item.type = 'button';
      item.setAttribute('role', 'menuitemradio');
      item.tabIndex = -1;
      // Fixed text from CHOICES. System's screen is drawn twice: one half for the day, one for the night.
      item.innerHTML = '<span class="theme-lamp is-' + c[0] + '">' + icon(c[2]) + (c[2] === SCREEN ? icon(c[2]) : '') + '</span><span class="theme-name">' + c[1] + '</span>';
      item.addEventListener('click', function () {
        choice = c[0];
        save();
        spread(item.firstChild);
        label();
        light();
        clearTimeout(closing);
        closing = setTimeout(function () { close(true); }, 1100); // time to see the lamp light up, or to try another
      });
      menu.appendChild(item);
    });
    document.body.appendChild(menu);
    var box = button.getBoundingClientRect();
    menu.style.top = box.bottom + 8 + 'px';
    menu.style.left = Math.max(2, Math.min(box.left + (box.width - menu.offsetWidth) / 2, root.clientWidth - menu.offsetWidth - 2)) + 'px';
    light();
    button.setAttribute('aria-expanded', 'true');
    menu.querySelector('[aria-checked="true"]').focus();
  }

  document.addEventListener('keydown', function (event) {
    if (!menu) return;
    var list = items();
    var at = list.indexOf(document.activeElement);
    var to = { ArrowDown: at + 1, ArrowUp: at - 1 + list.length, Home: 0, End: list.length - 1 }[event.key];
    if (event.key === 'Escape') { event.preventDefault(); close(true); }
    else if (event.key === 'Tab') close(true);
    else if (to !== undefined) { event.preventDefault(); list[to % list.length].focus(); }
  });
  document.addEventListener('click', function (event) {
    if (menu && !menu.contains(event.target) && !opener.contains(event.target)) close(false);
  });
  window.addEventListener('resize', function () { close(false); });
  window.addEventListener('scroll', function () { close(false); }, { passive: true });

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.theme-toggle').forEach(function (button) {
      button.insertAdjacentHTML('beforeend', icon(SCREEN).replace('i-stroke', 'i-stroke i-system'));
      button.addEventListener('click', function () { if (menu) close(true); else open(button); });
    });
    label();
  });
})();
// A User has no Rules or Planner page (api.js remembers it): hide the links before the first paint.
try { document.documentElement.classList.toggle('not-operator', localStorage.getItem('ecosync-not-operator') === '1'); } catch { /* storage blocked */ }
