'use strict';

// The four tabs of the Rooms page (J4-4). The part after # in the address names the tab, so a tab can be linked to and
// the back button returns to the last one. A tab reads its data when it is opened for the first time; its forms stay in
// the page while another tab shows, so what somebody typed is still there afterwards.
//   RoomTabs.whenOpen('comfort', async () => { ... });  // throws when the data cannot be read
//   RoomTabs.isOpen('sensors');                         // has it been opened yet?
const RoomTabs = (() => {
  const $ = (id) => document.getElementById(id);
  const TABS = ['rooms', 'times', 'comfort', 'sensors'];
  // Older links name a section; it opens its tab and is scrolled to.
  const SECTIONS = { schedules: 'times', 'after-hours': 'times', 'sensor-keys': 'sensors', 'solar-settings': 'sensors' };
  const loaders = Object.fromEntries(TABS.map((name) => [name, []]));
  const opened = new Set();
  const runs = {}; // how often each tab was read: an older, slower answer writes no note
  let current = null;

  function note(name, text, failed) {
    const box = $(`note-${name}`);
    if (!box) return;
    box.replaceChildren(document.createTextNode(text));
    box.classList.toggle('error', failed);
    box.hidden = text === '';
    if (!failed) return;
    const again = document.createElement('button');
    again.type = 'button';
    again.className = 'secondary small';
    again.textContent = 'Try again';
    again.addEventListener('click', () => {
      $(`tab-${name}`).focus(); // the pressed button goes away
      read(name);
    });
    box.append(' ', again);
  }

  async function read(name) {
    runs[name] = (runs[name] ?? 0) + 1;
    const run = runs[name];
    if (loaders[name].length === 0) return;
    note(name, 'Loading', false);
    const results = await Promise.allSettled(loaders[name].map((load) => load()));
    if (run !== runs[name]) return;
    const errors = results.filter((r) => r.status === 'rejected').map((r) => r.reason);
    // 403 and 404: this server or the online demo does not have that part. Anything else can be tried again.
    const failure = errors.find((error) => error.status !== 403 && error.status !== 404);
    const empty = ![...$(`panel-${name}`).querySelectorAll('.panel')].some((panel) => !panel.hidden);
    if (failure) note(name, `Could not load everything here. ${failure.message}`, true);
    else if (empty) note(name, errors.length > 0 ? 'This part is not available here.' : 'Nothing to set yet. Add a room first.', false);
    else note(name, '', false);
  }

  function open(name) {
    current = name;
    TABS.forEach((other) => {
      $(`panel-${other}`).hidden = other !== name;
      $(`tab-${other}`).setAttribute('aria-selected', String(other === name));
      $(`tab-${other}`).tabIndex = other === name ? 0 : -1;
    });
    $('floors-wrap').hidden = name === 'sensors'; // its lists hold every room
    if (opened.has(name)) return Promise.resolve();
    opened.add(name);
    return read(name);
  }

  function fromAddress() {
    const hash = window.location.hash.slice(1);
    const section = SECTIONS[hash];
    if (section) {
      open(section).then(() => { if (window.location.hash === `#${hash}`) $(hash).scrollIntoView(); });
    } else if (TABS.includes(hash) || hash === '' || current === null) { // any other name, such as #main, is not a tab
      open(TABS.includes(hash) ? hash : 'rooms');
    }
  }

  document.addEventListener('DOMContentLoaded', () => { // the sections' own scripts have named their loaders by now
    TABS.forEach((name) => $(`tab-${name}`).addEventListener('click', () => {
      if (name !== current) window.history.pushState(null, '', `#${name}`);
      open(name);
    }));
    $('tabs').addEventListener('keydown', (event) => {
      const at = TABS.indexOf(current);
      const next = { ArrowRight: TABS[(at + 1) % TABS.length], ArrowLeft: TABS.at(at - 1), Home: TABS[0], End: TABS.at(-1) }[event.key];
      if (!next) return;
      event.preventDefault();
      window.history.replaceState(null, '', `#${next}`); // walking along the tabs does not fill the history
      open(next);
      $(`tab-${next}`).focus();
    });
    window.addEventListener('popstate', fromAddress); // also sent when only the part after # changes
    fromAddress();
  });

  return {
    whenOpen: (name, load) => { loaders[name].push(load); },
    isOpen: (name) => opened.has(name),
    /** Reads the open tab again (the Refresh button). */
    refresh: () => read(current),
  };
})();
