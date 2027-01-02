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

  // The cord's three lengths, from short to long.
  var CHOICES = ['light', 'system', 'dark'];
  var NAMES = ['Light', 'System', 'Dark'];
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
    if (event.key === KEY && saved()) { choice = saved(); apply(); tell(); }
  });

  // The switch is a window blind (see app.css). One pull is one step, however long it is: Light, System, Dark, and round to
  // Light again; pushing up goes back. Where the page turns dark, a blind comes down over it, and it goes up again for light.
  // A tap is a pull too, a click on a name picks it, the arrow keys work like on any slider.
  var still = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : null;
  var blind = null;
  var turn = 0; // a new move ends the one that is still running

  function dark(of) { return of === 'system' ? Boolean(device && device.matches) : of === 'dark'; }
  function isDark() { return root.getAttribute('data-theme') === 'dark'; }
  function paint(theme) {
    if (root.getAttribute('data-theme') === theme) return;
    root.setAttribute('data-theme', theme);
    document.dispatchEvent(new Event('themechange'));
  }
  function wait(ms) { return new Promise(function (done) { setTimeout(done, ms); }); }
  function drawn() { return new Promise(function (done) { requestAnimationFrame(function () { requestAnimationFrame(done); }); }); }

  // at: 0 is up, 1 is down. The blind hangs from the header, or from the top of a page without one.
  function put(at, ms, seen) {
    var slats = blind.firstChild;
    slats.style.transition = ms ? 'transform ' + ms + 'ms cubic-bezier(.4,0,.2,1), opacity ' + ms + 'ms' : 'none';
    slats.style.transform = 'translateY(' + (at - 1) * 100 + '%)';
    slats.style.opacity = seen === false ? '0' : '1';
  }
  function hang(button) {
    if (blind) blind.remove();
    var head = button.closest('header');
    var day = document.getElementById('day');
    var top = Math.max(0, head ? head.getBoundingClientRect().bottom : 0, day && day.offsetHeight ? day.getBoundingClientRect().bottom : 0);
    blind = document.createElement('div');
    blind.className = head && head.classList.contains('topbar') ? 'blind' : 'blind is-whole';
    blind.setAttribute('aria-hidden', 'true');
    blind.style.top = top + 'px';
    blind.appendChild(document.createElement('div'));
    document.body.appendChild(blind);
    if (blind.classList.contains('is-whole')) (head || button).classList.add('over-blind');
    root.classList.add('blind-moving');
  }
  function unhang() {
    if (blind) blind.remove();
    blind = null;
    root.classList.remove('blind-moving');
  }

  // Runs the blind to the chosen theme; from: where the hand let go of it (undefined: it was not out).
  async function run(button, from) {
    var mine = (turn += 1);
    var night = dark(choice);
    if ((still && still.matches) || (from === undefined && night === isDark())) { unhang(); apply(); return; }
    if (from === undefined) {
      hang(button);
      put(night ? 0 : 1, 0, night);
      await drawn();
      if (mine !== turn) return;
      if (!night) { // it is down already, only open: close it, then let it go up
        put(1, 160);
        await wait(170);
        if (mine !== turn) return;
      }
    }
    if (night) {
      put(1, 180 + 320 * (1 - (from || 0)));
      await wait(190 + 320 * (1 - (from || 0)));
      if (mine !== turn) return;
      apply();
      await drawn();
      if (mine !== turn) return;
      put(1, 320, false);
      await wait(330);
    } else {
      apply();
      await drawn();
      if (mine !== turn) return;
      var up = from === undefined ? 1 : from;
      put(0, 180 + 320 * up);
      await wait(190 + 320 * up);
    }
    if (mine === turn) { unhang(); apply(); }
  }

  function choose(button, at, from) {
    choice = CHOICES[at];
    save();
    root.setAttribute('data-theme-choice', choice); // the cord goes first, the blind follows
    tell();
    run(button, from);
  }

  var stops = null;
  function tell() {
    var at = CHOICES.indexOf(choice);
    document.querySelectorAll('.theme-toggle').forEach(function (button) {
      button.setAttribute('aria-valuenow', String(at));
      button.setAttribute('aria-valuetext', NAMES[at]);
    });
    mark(at);
  }
  function mark(at) {
    if (stops) Array.prototype.forEach.call(stops.children, function (stop, i) { stop.classList.toggle('is-on', i === at); });
  }
  function hideStops() { if (stops) stops.remove(); stops = null; }
  // For the eye only: the slider itself says the same to a screen reader.
  function showStops(button) {
    if (stops) return;
    stops = document.createElement('div');
    stops.className = 'cord-stops';
    stops.setAttribute('aria-hidden', 'true');
    NAMES.forEach(function (name, i) {
      var stop = document.createElement('span');
      stop.textContent = name;
      stop.addEventListener('pointerdown', function (event) { event.preventDefault(); choose(button, i); }); // the cord keeps the focus
      stops.appendChild(stop);
    });
    stops.addEventListener('pointerleave', function (event) { if (!button.contains(event.relatedTarget)) hideStops(); });
    document.body.appendChild(stops);
    var box = button.getBoundingClientRect();
    stops.style.top = Math.max(4, box.top) + 'px';
    stops.style.left = Math.max(4, box.left - stops.offsetWidth) + 'px';
    mark(CHOICES.indexOf(choice));
  }

  var PULL = 150; // px of pull that bring the blind all the way
  var STEP = 24; // px of pull that count as one
  function cord(button) {
    var hold = null;
    var dragged = false;
    var timer = 0;
    button.setAttribute('role', 'slider');
    button.setAttribute('aria-orientation', 'vertical');
    button.setAttribute('aria-valuemin', '0');
    button.setAttribute('aria-valuemax', '2');
    button.addEventListener('pointerdown', function (event) {
      if (event.button !== 0) return;
      dragged = false;
      hold = { y: event.clientY, from: CHOICES.indexOf(choice), to: CHOICES.indexOf(choice), base: isDark() ? 1 : 0, at: undefined, cord: parseFloat(getComputedStyle(button).getPropertyValue('--cord')) };
      try { button.setPointerCapture(event.pointerId); } catch (error) { /* the pointer is gone already */ }
      clearTimeout(timer);
      showStops(button);
    });
    button.addEventListener('pointermove', function (event) {
      if (!hold) return;
      var by = event.clientY - hold.y;
      if (!dragged && Math.abs(by) < 5) return;
      if (!dragged) {
        dragged = true;
        turn += 1;
        unhang(); // a blind that was still on its way
        apply();
        hold.base = isDark() ? 1 : 0;
        button.classList.add('is-pulled');
      }
      button.style.setProperty('--pull', Math.max(0, Math.min(90, hold.cord + by)) + 'px');
      hold.to = by >= STEP ? (hold.from + 1) % 3 : by <= -STEP ? Math.max(0, hold.from - 1) : hold.from;
      mark(hold.to);
      if (still && still.matches) return;
      var goal = dark(CHOICES[hold.to]) ? 1 : 0;
      if (goal !== hold.base && !blind) { // the page will turn: the blind follows the hand
        hang(button);
        paint('light'); // what is behind the blind, until it is down for good
      }
      if (!blind) return;
      hold.at = hold.base + (goal - hold.base) * Math.min(1, Math.abs(by) / PULL);
      put(hold.at, 0);
    });
    function letGo() {
      if (!hold) return;
      var to = hold.to;
      var at = hold.at;
      hold = null;
      timer = setTimeout(hideStops, 1400);
      if (!dragged) return;
      button.classList.remove('is-pulled');
      button.style.removeProperty('--pull');
      choose(button, to, at);
    }
    button.addEventListener('pointerup', letGo);
    button.addEventListener('pointercancel', letGo);
    button.addEventListener('click', function () {
      if (dragged) { dragged = false; return; } // the end of a pull, not a tap
      choose(button, (CHOICES.indexOf(choice) + 1) % 3);
    });
    button.addEventListener('keydown', function (event) {
      var now = CHOICES.indexOf(choice);
      var to = { ArrowDown: now + 1, ArrowRight: now + 1, ArrowUp: now - 1, ArrowLeft: now - 1, Home: 0, End: 2 }[event.key];
      if (to === undefined) return;
      event.preventDefault();
      to = Math.max(0, Math.min(2, to));
      if (to !== now) choose(button, to);
    });
    button.addEventListener('pointerenter', function (event) { if (event.pointerType === 'mouse') { clearTimeout(timer); showStops(button); } });
    button.addEventListener('pointerleave', function (event) { if (!hold && event.pointerType === 'mouse' && !(stops && stops.contains(event.relatedTarget))) hideStops(); });
    button.addEventListener('focus', function () { if (button.matches(':focus-visible')) showStops(button); });
    button.addEventListener('blur', hideStops);
  }

  document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.theme-toggle').forEach(cord);
    tell();
  });
  window.addEventListener('resize', hideStops);
  window.addEventListener('scroll', hideStops, { passive: true });
})();
// A User has no Rules or Planner page (api.js remembers it): hide the links before the first paint.
try { document.documentElement.classList.toggle('not-operator', localStorage.getItem('ecosync-not-operator') === '1'); } catch { /* storage blocked */ }
// Account managers have no places, so no day under the menu: the same, before the first paint.
try { if (localStorage.getItem('ecosync-team') === '1') document.documentElement.classList.add('is-team'); } catch { /* storage blocked */ }
