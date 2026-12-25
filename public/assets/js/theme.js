// Light and dark theme (SCRUM-95). Runs synchronously in <head> so the page never flashes.
// Choice order: the saved choice (localStorage 'ecosync-theme'), then the page default
// (data-default-theme="dark" on the Eco Board), then the device setting.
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

  function saved() {
    try {
      var value = localStorage.getItem(KEY);
      return value === 'light' || value === 'dark' ? value : null;
    } catch (error) {
      return null; // private mode or storage blocked
    }
  }

  function save(theme) {
    try {
      localStorage.setItem(KEY, theme);
    } catch (error) {
      // Not saved: the choice lasts for this page only.
    }
  }

  function deviceTheme() {
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }

  function apply(theme) {
    root.setAttribute('data-theme', theme);
  }

  function current() {
    return root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  function pageDefault() {
    return root.getAttribute('data-default-theme') === 'dark' ? 'dark' : deviceTheme();
  }

  apply(saved() || pageDefault());

  function syncButtons() {
    var dark = current() === 'dark';
    document.querySelectorAll('.theme-toggle').forEach(function (button) {
      button.setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
      button.setAttribute('aria-pressed', dark ? 'true' : 'false');
    });
  }

  document.addEventListener('DOMContentLoaded', function () {
    syncButtons();
    document.querySelectorAll('.theme-toggle').forEach(function (button) {
      button.addEventListener('click', function () {
        var next = current() === 'dark' ? 'light' : 'dark';
        apply(next);
        save(next);
        syncButtons();
        document.dispatchEvent(new Event('themechange'));
      });
    });
  });
})();
// A User has no Rules or Planner page (api.js remembers it): hide the links before the first paint.
try { document.documentElement.classList.toggle('not-operator', localStorage.getItem('ecosync-not-operator') === '1'); } catch { /* storage blocked */ }
