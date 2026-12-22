// Motion for every page (22 Dec 2026). Runs synchronously in <head>, after theme.js, so the page never
// shows motion the visitor has turned off.
//
//   - A "Pause animations" button beside every theme toggle. The choice is saved ('ecosync-motion') and
//     honoured on every page; with no choice saved it follows the device's reduced-motion setting.
//     html.motion-off switches every animation and transition off (app.css), WCAG 2.2.2.
//   - Loops start after the page has loaded (html.motion-ready) and run only while seen: an element marked
//     data-motion-loop gets .is-offscreen when it leaves the screen, and html.page-hidden is set while the tab
//     is hidden; both pause animations (app.css).
//   - Scroll reveal: .reveal blocks that start below the fold wait (.reveal-wait) and rise in once when
//     they come into view. Without this script, or in print, they are simply there.
//   - EcoMotion.countTo(): a number counts to its value (first show) or from the old one (an update).
//   - EcoMotion.busy(): the thin progress bar at the top of the page while data loads.
// Everything animates transform and opacity only, and text is set with textContent.
(function () {
  'use strict';

  var KEY = 'ecosync-motion';
  var root = document.documentElement;
  var reduce = window.matchMedia ? window.matchMedia('(prefers-reduced-motion: reduce)') : { matches: false };

  function saved() {
    try {
      var value = localStorage.getItem(KEY);
      return value === 'on' || value === 'off' ? value : null;
    } catch (error) {
      return null;
    }
  }

  function enabled() {
    var choice = saved();
    return choice ? choice === 'on' : !reduce.matches;
  }

  function apply() {
    var on = enabled();
    root.classList.toggle('motion-off', !on);
    // The visitor turned motion on although the device asks for less: app.css lets it run then.
    root.classList.toggle('motion-on', on && reduce.matches);
  }
  apply();

  document.addEventListener('visibilitychange', function () {
    root.classList.toggle('page-hidden', document.hidden);
  });

  // ---------- Pause / play button ----------
  var SVG = 'http://www.w3.org/2000/svg';
  function icon(cls, d) {
    var svg = document.createElementNS(SVG, 'svg');
    svg.setAttribute('class', 'i-stroke ' + cls);
    svg.setAttribute('width', '20');
    svg.setAttribute('height', '20');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    var path = document.createElementNS(SVG, 'path');
    path.setAttribute('d', d);
    svg.appendChild(path);
    return svg;
  }

  function syncButtons() {
    var on = enabled();
    document.querySelectorAll('.motion-toggle').forEach(function (button) {
      button.setAttribute('aria-pressed', on ? 'false' : 'true');
      button.setAttribute('aria-label', on ? 'Pause animations' : 'Play animations');
      button.title = on ? 'Pause animations' : 'Play animations';
    });
  }

  // Pages that load first in a visitor's eye (landing page, Eco Board) carry the button in their markup, so
  // the header never re-lays out; on the other pages it is added here.
  function addButtons() {
    document.querySelectorAll('.theme-toggle').forEach(function (theme) {
      if (theme.previousElementSibling && theme.previousElementSibling.classList.contains('motion-toggle')) return;
      var button = document.createElement('button');
      button.type = 'button';
      button.className = 'icon-btn motion-toggle';
      button.appendChild(icon('i-pause', 'M9 6v12M15 6v12'));
      button.appendChild(icon('i-play', 'M8 5.5v13l10.5-6.5z'));
      theme.parentNode.insertBefore(button, theme);
    });
    document.querySelectorAll('.motion-toggle').forEach(function (button) {
      if (button.dataset.bound) return;
      button.dataset.bound = '1';
      button.addEventListener('click', function () {
        try {
          localStorage.setItem(KEY, enabled() ? 'off' : 'on');
        } catch (error) {
          // not saved: lasts for this page
          root.classList.toggle('motion-off');
        }
        apply();
        syncButtons();
        document.dispatchEvent(new Event('motionchange'));
      });
    });
    syncButtons();
  }

  // ---------- Loops only while on screen ----------
  function watchLoops() {
    var loops = document.querySelectorAll('[data-motion-loop]');
    if (!loops.length || !('IntersectionObserver' in window)) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { e.target.classList.toggle('is-offscreen', !e.isIntersecting); });
    }, { rootMargin: '80px 0px' });
    loops.forEach(function (el) { io.observe(el); });
  }

  // ---------- Scroll reveal ----------
  function reveal() {
    var blocks = Array.prototype.slice.call(document.querySelectorAll('.reveal'));
    if (!blocks.length || !enabled() || !('IntersectionObserver' in window)) return;
    var waiting = [];
    // The observer's first answer says which blocks start off screen: only those wait (they are not seen,
    // so hiding them never flashes), and no layout is forced to find out.
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) {
        var el = e.target;
        if (!el.dataset.revealSeen) {
          el.dataset.revealSeen = '1';
          if (e.isIntersecting) { io.unobserve(el); return; }
          // Siblings in one group rise one after another (the stagger), set through the CSSOM.
          var group = Array.prototype.filter.call(el.parentElement ? el.parentElement.children : [el], function (c) { return c.classList.contains('reveal'); });
          el.style.setProperty('--i', String(Math.max(0, group.indexOf(el))));
          el.classList.add('reveal-wait');
          waiting.push(el);
          return;
        }
        if (!e.isIntersecting) return;
        el.classList.remove('reveal-wait');
        el.dispatchEvent(new Event('revealed'));
        io.unobserve(el);
      });
    }, { rootMargin: '0px 0px -8% 0px' });
    blocks.forEach(function (el) { io.observe(el); });
    // In print every block shows (app.css), and nothing waits after printing.
    window.addEventListener('beforeprint', function () {
      waiting.forEach(function (el) { el.classList.remove('reveal-wait'); });
    });
  }

  // ---------- Count-up ----------
  var easeOut = function (t) { return 1 - Math.pow(1 - t, 4); };
  var running = new WeakMap();

  // el's text becomes format(value). From: the number it showed last (an update) or 0 (first show).
  function countTo(el, value, format, duration) {
    if (!el) return;
    var fmt = format || function (n) { return String(Math.round(n)); };
    var to = Number(value);
    var first = el.dataset.countValue === undefined;
    var from = first ? 0 : Number(el.dataset.countValue);
    el.dataset.countValue = String(to);
    if (running.has(el)) cancelAnimationFrame(running.get(el));
    if (!enabled() || document.hidden || !isFinite(to) || from === to) {
      el.textContent = fmt(to);
      return;
    }
    var ms = duration || (first ? 900 : 600);
    var start = null;
    function frame(now) {
      if (start === null) start = now;
      var t = Math.min(1, (now - start) / ms);
      el.textContent = fmt(from + (to - from) * easeOut(t));
      if (t < 1) running.set(el, requestAnimationFrame(frame));
      else { el.textContent = fmt(to); running.delete(el); }
    }
    running.set(el, requestAnimationFrame(frame));
  }

  // ---------- Loading bar ----------
  var bar = null;
  var pendingCount = 0;
  var showTimer = null;
  function ensureBar() {
    if (bar || !document.body) return bar;
    bar = document.createElement('div');
    bar.className = 'load-bar';
    bar.setAttribute('aria-hidden', 'true');
    document.body.appendChild(bar);
    return bar;
  }
  // busy(true) when a load starts, busy(false) when it ends. The bar shows only for loads that take
  // longer than 250 ms, so quick answers never flash it.
  function busy(start) {
    pendingCount = Math.max(0, pendingCount + (start ? 1 : -1));
    if (!ensureBar()) return;
    if (pendingCount > 0 && showTimer === null && !bar.classList.contains('on')) {
      showTimer = window.setTimeout(function () {
        showTimer = null;
        if (pendingCount > 0) { bar.classList.remove('done'); bar.classList.add('on'); }
      }, 250);
    }
    if (pendingCount === 0) {
      if (showTimer !== null) { clearTimeout(showTimer); showTimer = null; }
      if (bar.classList.contains('on')) {
        bar.classList.add('done');
        window.setTimeout(function () { if (pendingCount === 0) bar.classList.remove('on', 'done'); }, 450);
      }
    }
  }

  window.EcoMotion = { enabled: enabled, countTo: countTo, busy: busy };

  document.addEventListener('DOMContentLoaded', function () {
    addButtons();
    watchLoops();
    reveal();
  });
  // Loops ([data-motion-loop]) wait until the page has loaded and the browser is idle (app.css).
  window.addEventListener('load', function () {
    var ready = function () { root.classList.add('motion-ready'); };
    if ('requestIdleCallback' in window) window.requestIdleCallback(ready, { timeout: 1200 });
    else window.setTimeout(ready, 300);
  });
  if (reduce.addEventListener) reduce.addEventListener('change', function () { apply(); syncButtons(); });
})();
