'use strict';

// The rooms' QR codes on the Rooms page (FR-13, U-04, SEC-02). Each code is the room's check-in link, drawn here as
// an SVG by the vendored qrcode-generator, so the link never leaves the browser. Uses zones.js: zones, floorZones,
// el, run, showMessage. Loaded after it.
const RoomCodes = (() => {
  const SVG = 'http://www.w3.org/2000/svg';
  const QUIET = 4; // the white border a scanner needs, in modules
  const PER_PAGE = 6;
  let room = null; // the room in the dialog

  const link = (zone) => new URL(`checkin.html?token=${encodeURIComponent(zone.qr_token)}`, window.location.href).href;

  function svg(text, label) {
    const code = qrcode(0, 'M'); // 0: the smallest size that holds the text; M: still reads with 15 % damaged
    code.addData(text);
    code.make();
    const n = code.getModuleCount();
    let path = '';
    for (let y = 0; y < n; y += 1) {
      for (let x = 0; x < n; x += 1) {
        if (code.isDark(y, x)) path += `M${x + QUIET} ${y + QUIET}h1v1h-1z`;
      }
    }
    const node = document.createElementNS(SVG, 'svg');
    const size = n + QUIET * 2;
    node.setAttribute('viewBox', `0 0 ${size} ${size}`);
    node.setAttribute('class', 'qr');
    node.setAttribute('role', 'img');
    node.setAttribute('aria-label', label);
    node.setAttribute('shape-rendering', 'crispEdges');
    const paper = document.createElementNS(SVG, 'rect');
    paper.setAttribute('width', String(size));
    paper.setAttribute('height', String(size));
    paper.setAttribute('fill', '#fff'); // black on white in both themes, or phones do not read it
    const dots = document.createElementNS(SVG, 'path');
    dots.setAttribute('d', path);
    dots.setAttribute('fill', '#000');
    node.append(paper, dots);
    return node;
  }

  const place = (zone) => [Floors.label(zone), zone.site_name].filter(Boolean).join(', ');

  function card(zone) {
    const box = el('div', 'qr-card');
    box.append(
      el('p', 'qr-room', zone.name),
      el('p', 'qr-floor', place(zone)),
      svg(link(zone), `QR code of ${zone.name}`),
      el('p', 'qr-hint', zone.caretakers ? 'For the caretaker: scan when the room opens and when everyone has left' : 'Scan to say the room is in use'),
    );
    return box;
  }

  // Prints only the cards: everything else on the page is hidden while it runs (app.css, printing-qr).
  function print(pages) {
    document.getElementById('qr-print')?.remove();
    const sheets = el('div', 'qr-print');
    sheets.id = 'qr-print';
    sheets.append(...pages.map((cards) => {
      const page = el('div', cards.length === 1 && pages.length === 1 ? 'qr-page single' : 'qr-page');
      page.append(...cards.map(card));
      return page;
    }));
    document.body.append(sheets);
    document.body.classList.add('printing-qr');
    window.addEventListener('afterprint', () => {
      document.body.classList.remove('printing-qr');
      sheets.remove();
    }, { once: true });
    window.print();
  }

  // Each floor starts on a new page, six rooms to a page.
  function pagesOf(list) {
    const floors = new Map();
    list.forEach((zone) => {
      const key = `${zone.site_id}|${zone.floor}`;
      floors.set(key, [...(floors.get(key) ?? []), zone]);
    });
    return [...floors.values()].flatMap((cards) => Array.from({ length: Math.ceil(cards.length / PER_PAGE) }, (_, i) => cards.slice(i * PER_PAGE, (i + 1) * PER_PAGE)));
  }

  const printable = () => floorZones.filter((zone) => zone.can_manage === true && zone.qr_token);

  function draw() {
    $('qr-title').textContent = `QR code: ${room.name}`;
    $('qr-place').textContent = place(room);
    $('qr-image').replaceChildren(svg(link(room), `QR code of ${room.name}`));
    $('qr-link').href = link(room);
    $('qr-who-link').href = `place.html?place=${room.site_id}#scan`;
    $('qr-who').textContent = room.caretakers
      ? 'Only the caretakers update this room: one scan when it opens, one when everyone has left. Other people don\'t need to scan.'
      : 'People scan it at the door to say the room is in use or empty. They need no account.';
  }

  // A new code may have been made in another tab, and an old one is useless on a door: ask before showing or printing.
  async function freshen() {
    const tokens = new Map((await Api.get('api/zones.php')).map((zone) => [zone.id, zone.qr_token]));
    [...zones, room].forEach((zone) => { if (zone && tokens.has(zone.id)) zone.qr_token = tokens.get(zone.id); });
  }

  async function open(zone) {
    try {
      await freshen();
    } catch (error) {
      showMessage(error.message, true);
      return;
    }
    room = zone;
    draw();
    $('qr-note').hidden = !['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname);
    $('qr-message').hidden = true;
    $('qr-dialog').showModal();
  }

  $('qr-print-one').addEventListener('click', async () => {
    try {
      await freshen();
      draw();
      print([[room]]);
    } catch (error) {
      $('qr-message').textContent = error.message;
      $('qr-message').classList.add('error');
      $('qr-message').hidden = false;
    }
  });
  $('qr-close').addEventListener('click', () => $('qr-dialog').close());
  $('qr-new').addEventListener('click', async (event) => {
    if (!window.confirm(`Make a new QR code for "${room.name}"? The old code stops working at once, so print the new one and put it on the door.`)) return;
    event.target.disabled = true;
    const said = $('qr-message');
    try {
      room.qr_token = (await Api.patch(`api/zones.php?id=${room.id}`, { action: 'new_qr' })).qr_token;
      draw();
      said.textContent = 'This is the new code. The old one no longer works.';
      said.classList.remove('error');
    } catch (error) {
      said.textContent = error.message;
      said.classList.add('error');
    } finally {
      said.hidden = false;
      event.target.disabled = false;
      event.target.focus();
    }
  });
  $('qr-print-all').addEventListener('click', () => freshen().then(() => print(pagesOf(printable()))).catch((error) => showMessage(error.message, true)));

  return {
    open,
    /** After the room list was drawn: the button prints the rooms on screen, so it names the floor when there is one. */
    refresh() {
      const list = printable();
      $('qr-print-all').hidden = list.length === 0;
      $('qr-print-all').title = Floors.active() && list.length > 0 ? `The rooms of ${Floors.label(list[0])}` : 'Every room, each floor on its own page';
    },
  };
})();
