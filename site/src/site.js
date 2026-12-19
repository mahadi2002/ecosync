/* EcoSync showcase site: theme, the "Try it" widget, the diagram viewer and the on-page contents. Plain ES2017, no modules, no libraries.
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

  /* Diagram viewer: a link with class "zoom" or "zoom-link" opens its image full size in a dialog,
     fitted to the screen first, then at actual size to scroll or drag around. Without dialog support
     (or with a modifier key) the link opens the image as usual, in a new tab. */
  var viewer = null;

  function makeButton(label, className) {
    var b = document.createElement('button');
    b.type = 'button';
    b.className = className;
    b.textContent = label;
    return b;
  }

  function buildViewer() {
    var dialog = document.createElement('dialog');
    dialog.className = 'viewer fit';
    dialog.setAttribute('aria-label', 'Diagram, full size');

    var bar = document.createElement('div');
    bar.className = 'viewer-bar';
    var title = document.createElement('span');
    title.className = 'viewer-title';
    var size = makeButton('Actual size', 'btn btn-ghost');
    var open = document.createElement('a');
    open.className = 'btn btn-ghost';
    open.target = '_blank';
    open.rel = 'noopener';
    open.textContent = 'Open in a new tab';
    var close = makeButton('Close', 'btn btn-primary');
    bar.appendChild(title);
    bar.appendChild(size);
    bar.appendChild(open);
    bar.appendChild(close);

    var body = document.createElement('div');
    body.className = 'viewer-body';
    body.tabIndex = 0;
    var img = document.createElement('img');
    body.appendChild(img);

    dialog.appendChild(bar);
    dialog.appendChild(body);
    document.body.appendChild(dialog);

    function setFit(fit) {
      dialog.classList.toggle('fit', fit);
      size.textContent = fit ? 'Actual size' : 'Fit to screen';
    }

    size.addEventListener('click', function () {
      setFit(!dialog.classList.contains('fit'));
    });
    close.addEventListener('click', function () {
      dialog.close();
    });
    img.addEventListener('click', function () {
      if (dialog.classList.contains('fit')) {
        setFit(false);
      }
    });

    // Drag to move around a large image at actual size.
    var drag = null;
    body.addEventListener('pointerdown', function (event) {
      if (dialog.classList.contains('fit') || event.button !== 0) {
        return;
      }
      drag = { x: event.clientX, y: event.clientY, left: body.scrollLeft, top: body.scrollTop };
      body.classList.add('dragging');
      event.preventDefault();
    });
    window.addEventListener('pointermove', function (event) {
      if (drag) {
        body.scrollLeft = drag.left - (event.clientX - drag.x);
        body.scrollTop = drag.top - (event.clientY - drag.y);
      }
    });
    window.addEventListener('pointerup', function () {
      drag = null;
      body.classList.remove('dragging');
    });

    return {
      show: function (src, alt, label) {
        img.src = src;
        img.alt = alt;
        title.textContent = label;
        open.href = src;
        setFit(true);
        dialog.showModal();
        body.scrollTop = 0;
        body.scrollLeft = 0;
        close.focus();
      }
    };
  }

  function initViewer() {
    var links = document.querySelectorAll('a.zoom, a.zoom-link');
    if (links.length === 0 || typeof document.createElement('dialog').showModal !== 'function') {
      return;
    }
    for (var i = 0; i < links.length; i++) {
      links[i].addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
          return;
        }
        var link = event.currentTarget;
        var figure = link.closest('figure');
        var image = figure ? figure.querySelector('img') : null;
        var heading = figure && figure.parentNode ? figure.parentNode.querySelector('h2') : null;
        event.preventDefault();
        viewer = viewer || buildViewer();
        viewer.show(link.getAttribute('href'), image ? image.alt : '', heading ? heading.textContent : 'Diagram');
      });
    }
  }

  /* On-page contents: marks the link of the section being read. */
  function initToc() {
    var links = document.querySelectorAll('.toc a[href^="#"]');
    if (links.length === 0 || !('IntersectionObserver' in window)) {
      return;
    }
    var byId = {};
    for (var i = 0; i < links.length; i++) {
      byId[links[i].getAttribute('href').slice(1)] = links[i];
    }
    var observer = new IntersectionObserver(function (entries) {
      for (var j = 0; j < entries.length; j++) {
        if (entries[j].isIntersecting && byId[entries[j].target.id]) {
          for (var k = 0; k < links.length; k++) {
            links[k].removeAttribute('aria-current');
          }
          byId[entries[j].target.id].setAttribute('aria-current', 'location');
        }
      }
    }, { rootMargin: '-90px 0px -60% 0px' });
    for (var id in byId) {
      var section = document.getElementById(id);
      if (section) {
        observer.observe(section);
      }
    }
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
    initViewer();
    initToc();
  });
})();
