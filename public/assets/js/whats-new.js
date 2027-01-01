'use strict';

// "What's new": the updates in whats-new.json, newest first. Each signed-in page gets the link in the account card, with a
// dot while an update is unread; the first page (Dashboard, or the account panel of the managers) also gets one line that can
// be closed; whats-new.html shows them all. Users do not see what only concerns the Admins or the UIU building.
// Which update was read is kept in this browser for each account. Updates from before the account count as read.
(() => {
  const at = (page) => new RegExp(`(^|/)${page}(\\.html)?$`).test(window.location.pathname);
  const onPage = at('whats-new');
  const KINDS = { new: 'New', improved: 'Improved', solved: 'Solved' };
  const $ = (id) => document.getElementById(id);
  const el = (tag, className, text) => {
    const node = document.createElement(tag);
    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;
    return node;
  };
  const date = (day) => new Date(`${day}T12:00:00`).toLocaleDateString('en-GB', { day: 'numeric', month: 'long', year: 'numeric' });

  // The number of an update on rolling drums, like the register of an electricity meter.
  function drums(number, size) {
    return String(number).padStart(size, '0').split('').map((digit) => {
      const drum = el('i');
      const reel = el('b', '', '0123456789'.split('').join('\n'));
      reel.style.setProperty('--digit', digit);
      drum.append(reel);
      return drum;
    });
  }

  function itemNode(item) {
    const li = el('li', 'news-item');
    li.dataset.kind = item.kind;
    const text = el('p', '', item.text);
    if (item.link) {
      const link = el('a', '', item.label);
      link.href = item.link;
      text.append(' ', link);
    }
    li.append(el('span', `news-kind ${item.kind}`, KINDS[item.kind]), text);
    if (item.for === 'admin') text.append(' ', el('span', 'badge', 'For Admins'));
    return li;
  }

  function filter(kind) {
    let shown = 0;
    document.querySelectorAll('.news-item').forEach((li) => {
      li.hidden = kind !== '' && li.dataset.kind !== kind;
      if (!li.hidden) shown += 1;
    });
    document.querySelectorAll('#news > li, #latest').forEach((box) => { box.hidden = !box.querySelector('.news-item:not([hidden])'); });
    document.querySelectorAll('#filter button').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.kind === kind)));
    $('filter-status').textContent = `${shown} ${shown === 1 ? 'change' : 'changes'} shown`;
  }

  function showPage(updates, read) {
    const [latest, ...older] = updates;
    $('register').replaceChildren(...drums(latest.id, 4));
    $('latest-date').textContent = date(latest.date);
    $('latest-title').textContent = latest.title;
    $('latest-items').replaceChildren(...latest.items.map(itemNode));
    // The disc: marks that go past behind the slot, one of them yellow.
    $('disc').replaceChildren(...Array.from({ length: 41 }, (_, i) => {
      const mark = el('i', i === 40 ? 'mark' : '');
      mark.style.setProperty('--i', i);
      return mark;
    }));
    $('latest').hidden = false;
    $('news').replaceChildren(...older.map((update) => {
      const li = el('li');
      const side = el('div', 'news-side');
      side.append(el('p', 'news-date', date(update.date)));
      if (read > 0 && update.id > read) side.append(el('span', 'news-unread', 'Not read yet'));
      const main = el('div', 'news-main');
      const list = el('ul', 'news-items');
      list.append(...update.items.map(itemNode));
      main.append(el('h2', '', update.title), list);
      li.append(side, main);
      return li;
    }));
    $('filter').hidden = false;
    $('filter').addEventListener('click', (event) => {
      const button = event.target.closest('button');
      if (button) filter(button.dataset.kind);
    });
    $('refresh').addEventListener('click', () => window.location.reload());
  }

  function addLink(unread) {
    const before = $('logout');
    if (!before || $('news-link')) return;
    const link = el('a', 'profile-link', "What's new");
    link.id = 'news-link';
    link.href = 'whats-new.html';
    if (onPage) link.setAttribute('aria-current', 'page');
    if (unread) {
      link.append(el('span', 'news-dot'), el('span', 'sr-only', ' (not read yet)'));
      $('profile').append(el('span', 'news-dot'));
    }
    (before.parentElement.querySelector('#install-link') ?? before).before(link);
  }

  function addLine(latest, close) {
    const place = NavAlerts.dock();
    if (!place) return;
    const bar = el('section', 'news-line');
    bar.setAttribute('aria-label', "What's new");
    const count = el('span', 'register small');
    count.setAttribute('aria-hidden', 'true');
    count.append(...drums(latest.id, 2));
    const text = el('p', '', 'New in EcoSync: ');
    text.append(el('strong', '', latest.title));
    const open = el('a', '', 'See what changed');
    open.href = 'whats-new.html';
    const shut = el('button', 'news-close');
    shut.type = 'button';
    shut.setAttribute('aria-label', 'Close this line');
    shut.addEventListener('click', () => {
      close();
      bar.remove();
      $('main')?.focus({ preventScroll: true });
    });
    bar.append(count, text, open, shut);
    place.append(bar);
  }

  async function start() {
    const me = await Api.me();
    const manager = me.role !== 'USER';
    if (onPage) {
      $('who').textContent = me.full_name;
      $('role').textContent = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' }[me.role];
      if (manager) document.querySelectorAll('.nav a:not(#home-link)').forEach((link) => { link.hidden = true; });
      document.querySelector('.brand').href = manager ? 'users.html' : './';
      $('logout').addEventListener('click', async () => {
        await Api.post('api/auth/logout.php').catch(() => {});
        window.location.assign('login.html');
      });
    }
    const answer = await fetch('whats-new.json', { cache: 'no-cache' });
    if (!answer.ok) throw new Error('The list of updates could not be loaded. Try Refresh.');
    const sees = (item) => item.for === undefined || (item.for === 'admin' ? manager : manager || me.operator === true);
    const updates = (await answer.json()).map((update) => ({ ...update, items: update.items.filter(sees) }));
    const latest = updates[0];

    const KEY = `ecosync-news-${me.id}`;
    const before = Math.max(0, ...updates.filter((u) => u.date <= String(me.created_at).slice(0, 10)).map((u) => u.id));
    let kept = {};
    try { kept = JSON.parse(localStorage.getItem(KEY)) ?? {}; } catch { /* storage blocked: shown again next time */ }
    const read = Math.max(before, Number(kept.read) || 0);
    const closed = Math.max(read, Number(kept.closed) || 0);
    const keep = (what) => { try { localStorage.setItem(KEY, JSON.stringify({ read, closed, ...what })); } catch { /* as above */ } };

    addLink(!onPage && latest.id > read);
    if (onPage) {
      showPage(updates, read);
      keep({ read: latest.id });
    } else if ((at('dashboard') || at('users')) && latest.id > closed) {
      addLine(latest, () => keep({ closed: latest.id }));
    }
  }

  document.addEventListener('DOMContentLoaded', () => start().catch((error) => {
    if (!onPage) return; // news are never worth an error on another page
    $('message').textContent = error.message;
    $('message').classList.add('error');
    $('message').hidden = false;
  }));
})();
