/* EcoSync showcase site: theme and the "Try it" widget. Plain ES2017, no modules, no libraries.
   Loaded in <head>: the theme is set before first paint; DOM work waits for DOMContentLoaded.
   Text only: every node is made with createElement and textContent. */
(function () {
  'use strict';

  var KEY = 'ecosync-theme';

  function readSaved() {
    try {
      return localStorage.getItem(KEY);
    } catch (e) {
      return null;
    }
  }

  function saveChoice(value) {
    try {
      localStorage.setItem(KEY, value);
    } catch (e) {
      /* private mode: the choice lasts for this page only */
    }
  }

  function systemTheme() {
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  }

  // Runs now, in <head>, so the page never flashes the wrong theme.
  var saved = readSaved();
  document.documentElement.dataset.theme = saved === 'light' || saved === 'dark' ? saved : systemTheme();

  function currentTheme() {
    return document.documentElement.dataset.theme === 'dark' ? 'dark' : 'light';
  }

  function paintToggles() {
    var dark = currentTheme() === 'dark';
    var buttons = document.querySelectorAll('.theme-toggle');
    for (var i = 0; i < buttons.length; i++) {
      buttons[i].setAttribute('aria-label', dark ? 'Switch to light theme' : 'Switch to dark theme');
      buttons[i].setAttribute('aria-pressed', dark ? 'true' : 'false');
    }
  }

  function flipTheme() {
    var next = currentTheme() === 'dark' ? 'light' : 'dark';
    document.documentElement.dataset.theme = next;
    saveChoice(next);
    paintToggles();
  }

  /* "Try it": what the rules do for one combination of inputs.
     Mirrors src/Simulation/RuleEngine.php; the rule order matters (rule 1 wins over rule 4). */
  var TONE_IDLE = 'idle';

  function outcomes(s) {
    var rows = [];

    if (s.carbon === 'high') {
      rows.push({ name: 'EV chargers', status: 'Paused', why: 'Rule 1: grid carbon is high. It wins over rule 4, even in strong sun.', tone: 'warn' });
    } else if (s.sun === 'strong') {
      rows.push({ name: 'EV chargers', status: 'Charging', why: 'Rule 4: strong sun restarts paused chargers.', tone: 'good' });
    } else {
      rows.push({ name: 'EV chargers', status: 'No change', why: 'No rule acts. A paused charger waits for strong sun.', tone: TONE_IDLE });
    }

    if (s.carbon === 'high') {
      rows.push({ name: 'AC on the floor', status: '24 → 26 °C', why: 'Rule 2: grid carbon is high. Each AC that is on goes up 2 °C, once.', tone: 'warn' });
    } else {
      rows.push({ name: 'AC on the floor', status: 'Normal', why: 'Rule 2 acts only at high carbon.', tone: TONE_IDLE });
    }

    if (s.room === 'empty') {
      rows.push({ name: 'Lights in Room 301', status: 'Off after 30 min', why: 'Rule 3: the room is empty.', tone: 'good' });
    } else {
      rows.push({ name: 'Lights in Room 301', status: 'On', why: 'Rule 5: people are back, so lights rule 3 switched off come back on.', tone: 'good' });
    }

    rows.push({ name: 'Server rack', status: 'Always on', why: 'Safety-critical: no rule switches it off.', tone: TONE_IDLE });

    return rows;
  }

  function makeRow(row) {
    var li = document.createElement('li');

    var what = document.createElement('div');
    what.className = 'what';

    var name = document.createElement('strong');
    name.textContent = row.name;

    var why = document.createElement('p');
    why.textContent = row.why;

    what.appendChild(name);
    what.appendChild(why);

    var pill = document.createElement('span');
    pill.className = 'pill tone-' + (row.tone === 'good' ? 'good' : row.tone === 'warn' ? 'warn' : 'idle');
    pill.textContent = row.status;

    li.appendChild(what);
    li.appendChild(pill);
    return li;
  }

  function initTry(root) {
    var state = { carbon: 'high', room: 'empty', sun: 'weak' };
    var list = document.getElementById('scn-out');
    var count = document.getElementById('scn-count');
    var buttons = root.querySelectorAll('[data-scn]');

    function render() {
      for (var i = 0; i < buttons.length; i++) {
        var b = buttons[i];
        b.setAttribute('aria-pressed', state[b.dataset.scn] === b.dataset.val ? 'true' : 'false');
      }

      var rows = outcomes(state);
      var acting = 0;
      while (list.firstChild) {
        list.removeChild(list.firstChild);
      }
      for (var j = 0; j < rows.length; j++) {
        if (rows[j].tone !== TONE_IDLE) {
          acting++;
        }
        list.appendChild(makeRow(rows[j]));
      }
      count.textContent = acting === 1 ? '1 rule acting' : acting + ' rules acting';
    }

    for (var k = 0; k < buttons.length; k++) {
      buttons[k].addEventListener('click', function (event) {
        var target = event.currentTarget;
        state[target.dataset.scn] = target.dataset.val;
        render();
      });
    }

    render();
  }

  document.addEventListener('DOMContentLoaded', function () {
    paintToggles();

    var toggles = document.querySelectorAll('.theme-toggle');
    for (var i = 0; i < toggles.length; i++) {
      toggles[i].addEventListener('click', flipTheme);
    }

    var tryRoot = document.getElementById('try');
    if (tryRoot) {
      initTry(tryRoot);
    }
  });
})();
