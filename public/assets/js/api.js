'use strict';

// Shared API helper. Load it before the page's own script.
//   const me = await Api.me();                 // redirects to login if not logged in
//   const zones = await Api.get('api/zones.php');
//   await Api.post('api/zones.php', { name: 'Room 303' });
// A failed call throws an Error with .message (safe to show) and .status.
const Api = (() => {
  let csrfToken = null;
  let inFlight = 0;
  let failures = 0;
  let pageLoaded = false; // after the first data load, background refreshes (GET) do not show the loading bar

  // The dashboard's clock: what it asks goes first. While a tick is on its way and until the device cards show what it
  // changed, the other reads wait, because a server that answers one request at a time would do them before the cards.
  const WAIT_MS = 3000; // no read waits longer than this
  const GOES_FIRST = /api\/(dashboard|auth\/me)\.php/; // the cards, and the form token that a tick may need
  let cards = null; // settles when the newest tick is drawn
  function cardsFirst(drawn) {
    const done = drawn.catch(() => {}).then(() => { if (cards === done) cards = null; });
    cards = done;
  }
  async function afterCards() {
    let late = false;
    const limit = new Promise((go) => { window.setTimeout(() => { late = true; go(); }, WAIT_MS); });
    while (cards !== null && !late) await Promise.race([cards, limit]); // the next tick may be on its way already
  }

  async function send(method, url, body) {
    const showBar = typeof EcoMotion !== 'undefined' && (method !== 'GET' || !pageLoaded);
    if (showBar) EcoMotion.busy(true);
    inFlight += 1;
    try {
      if (method === 'GET' && cards !== null && !GOES_FIRST.test(url)) await afterCards();
      return await request(method, url, body);
    } catch (error) {
      failures += 1;
      throw error;
    } finally {
      inFlight -= 1;
      if (showBar) EcoMotion.busy(false);
      if (method === 'GET' && !url.includes('auth/me.php')) pageLoaded = true;
    }
  }

  async function request(method, url, body, again = false) {
    const headers = { Accept: 'application/json' };
    if (method !== 'GET') {
      if (csrfToken === null) await session();
      headers['X-CSRF-Token'] = csrfToken;
      headers['Content-Type'] = 'application/json';
    }

    let response;
    let result;
    try {
      response = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: method === 'GET' ? undefined : JSON.stringify(body ?? {}),
      });
      result = await response.json();
    } catch {
      // An answer that is not JSON is the web server's own error page: the connection works, the server has a problem.
      throw response
        ? Object.assign(new Error('The server had a problem. Try again in a minute.'), { status: response.ok ? 500 : response.status })
        : Object.assign(new Error('Cannot reach the server. Try again.'), { status: 0 });
    }
    // One browser holds one sign-in for all its windows. If another account signed in in a second window, this
    // answer is about that account: open the page again for it and never show its data under the old name.
    const account = response.headers.get('X-Account');
    if (signedInAs !== null && account !== null && Number(account) !== signedInAs) {
      reopen();
      return new Promise(() => {});
    }
    if (!result.ok) {
      if (response.status === 401 && result.error === 'Please sign in') {
        csrfToken = null; // the next try asks for the new session's token
        if (method !== 'GET') result.error = 'You are signed out: after a long break, a new password, or because the account was closed. Sign in again in a new tab, then come back and press the button again. What you entered here is still on this page.';
        if (signedInAs !== null) saySignedOut();
      }
      // The page was open for long, or somebody signed in in another tab: the session has a new form token. The server
      // refused before doing anything, so get the token and send the same thing once more; nobody has to reload and type again.
      if (response.status === 403 && method !== 'GET' && !again && result.error.startsWith('Your form expired')) {
        csrfToken = null;
        const { user } = await session();
        if (signedInAs !== null && user && user.id !== signedInAs) { // never send one person's form as another
          reopen();
          return new Promise(() => {});
        }
        return request(method, url, body, true);
      }
      if (response.status === 403 && signedInAs !== null) checkSameUser(); // a changed role: open the page that fits it
      throw Object.assign(new Error(result.error), { status: response.status });
    }
    if (signedInAs !== null) document.getElementById('signed-out')?.remove(); // signed in again in another tab
    if (result.data && result.data.csrf_token) csrfToken = result.data.csrf_token;
    return result.data;
  }

  // { user: {...} or null, csrf_token, super_admin_exists }
  // CR-001: signed in as the public demo account, every page says so at the top of <main>.
  function showDemoBanner() {
    const main = document.querySelector('main');
    if (!main || document.getElementById('demo-account-banner')) return;
    const note = document.createElement('p');
    note.id = 'demo-account-banner';
    note.className = 'demo-account-banner';
    note.textContent = 'Demo account: you can watch, switch devices and check in to rooms. Changes reset every night.';
    main.prepend(note);
  }

  // Callers at the same moment share one request. A browser with no cookie yet would otherwise get two
  // sessions and could keep the token of the wrong one: the first Sign in then failed with 403.
  let pending = null;
  function session() {
    pending ??= loadSession().finally(() => { pending = null; });
    return pending;
  }

  async function loadSession() {
    const data = await send('GET', 'api/auth/me.php');
    if (data && data.is_demo) {
      if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', showDemoBanner);
      else showDemoBanner();
    }
    return data;
  }

  // CR-002: the pages show a place somebody shares with this User: say whose it is and what they may do, on every page,
  // with the way back. Alerts, prices and the rest stay the owner's.
  function showSharedPlace(place) {
    document.documentElement.classList.toggle('is-guest', place !== null);
    if (place === null) return;
    const main = document.querySelector('main');
    if (!main || document.getElementById('shared-place')) return;
    const bar = document.createElement('p');
    bar.id = 'shared-place';
    bar.className = 'shared-place';
    const name = document.createElement('strong');
    name.textContent = place.name;
    const link = document.createElement('a');
    link.href = 'share.html';
    link.textContent = 'Change place';
    bar.append(name, ` is shared by ${place.owner}. ${place.can_switch ? 'You can look and switch devices.' : 'You can look, not switch.'} `, link);
    main.prepend(bar);
  }

  // CR-002: the what-if planner is the UIU building's, so only its operator gets its link.
  function hideOperatorPages() {
    const hide = () => {
      document.querySelectorAll('.nav a[href="planner.html"]').forEach((a) => { a.hidden = true; });
      document.querySelector('.topbar')?.classList.add('short-nav'); // room to show whose account it is (app.css)
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', hide);
    else hide();
    // D-28, D-29: opened by its address, such a page says whose it is. Its own script goes on behind the notice.
    const main = document.querySelector('main');
    if (!/(^|\/)planner(\.html)?$/.test(window.location.pathname) || !main || main.hidden) return;
    const notice = document.createElement('main');
    notice.className = 'page';
    notice.id = 'main';
    notice.tabIndex = -1;
    const title = document.createElement('h1');
    title.textContent = 'This page belongs to the UIU building';
    const text = document.createElement('p');
    text.textContent = 'The planner works on the UIU building, so only its account can use it. Your own places have rules on the Rules page, and schedules, after-hours switch-off and comfort settings on the Rooms page.';
    const back = document.createElement('a');
    back.className = 'button';
    back.href = 'dashboard.html';
    back.textContent = 'Back to the dashboard';
    const line = document.createElement('p');
    line.append(back);
    notice.append(title, text, line);
    main.hidden = true;
    main.removeAttribute('id');
    main.before(notice);
  }

  // CR-002: the Super Admin and Admins manage accounts only: the Users page, and their own account (CR-006).
  const isAccountManager = (user) => user.role === 'SUPER_ADMIN' || user.role === 'ADMIN';
  const onUsersPage = () => /(^|\/)(users|account|whats-new)(\.html)?$/.test(window.location.pathname);

  const CHANGED_KEY = 'ecosync-account-changed';
  let signedInAs = null;
  let signedInRole = null;
  let reopening = false;
  function reopen(why = 'account') {
    if (reopening) return;
    reopening = true;
    try { sessionStorage.setItem(CHANGED_KEY, why); } catch { /* storage blocked: no notice, still the right page */ }
    window.location.reload();
  }

  // After reopen(): say why the page changed, and how to use two accounts at once.
  function sayAccountChanged(user) {
    let why;
    try {
      why = sessionStorage.getItem(CHANGED_KEY);
      if (why === null) return;
      sessionStorage.removeItem(CHANGED_KEY);
    } catch { return; }
    const note = document.createElement('p');
    note.id = 'account-changed';
    note.className = 'report-news';
    note.setAttribute('role', 'status');
    note.textContent = why === 'role' ? 'What your account may do has changed, so the page opened again.' : `This browser is now signed in as ${user.full_name} (${user.email}), from another window. To use two accounts at the same time, open the second one in a private window.`;
    document.querySelector('main')?.prepend(note);
  }

  // Signed out while the page was open: the message alone leaves nowhere to go, so give the link.
  function saySignedOut() {
    if (document.getElementById('signed-out')) return;
    const note = document.createElement('p');
    note.id = 'signed-out';
    note.className = 'report-news';
    note.setAttribute('role', 'status');
    const link = document.createElement('a');
    link.href = 'login.html';
    link.textContent = 'Sign in';
    note.append('You are signed out. ', link, ' to go on.');
    document.querySelector('main')?.prepend(note);
  }

  async function checkSameUser() {
    if (document.visibilityState !== 'visible') return;
    try {
      const { user } = await session();
      if (user && (user.id !== signedInAs || user.role !== signedInRole)) reopen(user.id === signedInAs ? 'role' : 'account');
    } catch { /* offline: the next call says so */ }
  }

  // The logged-in user. Sends the browser to the login page if there is none, and an account manager
  // anywhere but the Users page to the Users page.
  async function me() {
    const { user, shared_place: sharedPlace } = await session();
    if (!user) {
      if (/^#code=/.test(window.location.hash)) { // an invitation: login.js comes back here with it
        try { localStorage.setItem('ecosync-invite', window.location.hash); } catch { /* storage blocked: they open the link again */ }
      }
      window.location.replace('login.html');
      return new Promise(() => {}); // stop the page while the browser leaves
    }
    if (isAccountManager(user) && !onUsersPage()) {
      window.location.replace('users.html');
      return new Promise(() => {});
    }
    // The profile card shows the email too: two accounts can have the same or a similar name.
    const email = document.getElementById('profile-email');
    if (email) email.textContent = user.email ?? '';
    // Two people sharing one browser share one sign-in: say whose account this is, and when somebody else has
    // signed in in another tab, load this one again, so it never mixes one name with the other's rooms.
    if (signedInAs === null) {
      signedInAs = user.id;
      signedInRole = user.role;
      document.addEventListener('visibilitychange', checkSameUser);
      window.addEventListener('pageshow', (event) => { if (event.persisted) checkSameUser(); }); // the Back button
      sayAccountChanged(user);
    }
    const who = document.querySelector('.topbar .who');
    if (who) who.title = `My account: signed in as ${user.email}`;
    // Remembered for the next page: theme.js then hides the links before anything is drawn.
    document.documentElement.classList.toggle('not-operator', user.operator === false);
    document.documentElement.classList.toggle('is-team', isAccountManager(user));
    try { localStorage.setItem('ecosync-team', isAccountManager(user) ? '1' : ''); } catch { /* storage blocked: the day bar goes when the account is known */ }
    try { localStorage.setItem('ecosync-not-operator', user.operator === false ? '1' : ''); } catch { /* storage blocked: the links go when the account is known */ }
    if (user.operator === false) hideOperatorPages();
    if (sharedPlace !== undefined) { // not in the demo, which has no accounts to share with
      showSharedPlace(sharedPlace);
      const signOut = document.getElementById('logout');
      if (!isAccountManager(user) && signOut && !document.getElementById('share-card-link')) {
        const share = document.createElement('a');
        share.className = 'profile-link';
        share.id = 'share-card-link';
        share.href = 'share.html';
        share.textContent = 'Share a place';
        signOut.before(share);
      }
    }
    return user;
  }

  const activity = () => ({ inFlight, failures });
  return {
    session,
    me,
    get: (url) => send('GET', url),
    post: (url, body) => send('POST', url, body),
    put: (url, body) => send('PUT', url, body),
    patch: (url, body) => send('PATCH', url, body),
    delete: (url, body) => send('DELETE', url, body),
    activity,
    cardsFirst,
  };
})();

// Every page's message can be closed. The pages set the message's text, which also takes the old button away, so the
// button is put back whenever the text changes.
document.addEventListener('DOMContentLoaded', () => {
  const box = document.querySelector('p.message#message');
  if (!box) return;
  const addClose = () => {
    if (box.textContent.trim() === '' || box.querySelector('.message-close')) return;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'message-close';
    close.setAttribute('aria-label', 'Close this message');
    close.addEventListener('click', () => {
      box.hidden = true;
      box.textContent = '';
    });
    box.append(close);
  };
  new MutationObserver(addClose).observe(box, { childList: true });
  addClose();
});
