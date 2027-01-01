'use strict';

const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

// Shows the form, or the account panel when somebody is logged in already.
function render(user) {
  $('login').hidden = user !== null;
  $('account').hidden = user === null;
  if (user) {
    $('account-name').textContent = user.full_name;
    $('account-role').textContent = `Signed in as ${ROLE_NAMES[user.role] || 'User'}`;
    // The Super Admin and Admins manage accounts: their place is the account panel.
    $('users-link').hidden = !['SUPER_ADMIN', 'ADMIN'].includes(user.role);
  }
}

// CR-004: one card on login.html and signup.html. The toggle (a tab list) swaps the form in place, keeps
// the address in step without a reload, and moves focus to the first field when a person switched.
const MODES = {
  signin: { tab: 'tab-signin', panel: 'panel-signin', file: 'login.html', title: 'Sign in - EcoSync', first: 'email' },
  signup: { tab: 'tab-signup', panel: 'panel-signup', file: 'signup.html', title: 'Create account - EcoSync', first: 'full_name' },
};

function setMode(mode, moveFocus) {
  Object.entries(MODES).forEach(([name, m]) => {
    const on = name === mode;
    $(m.tab).setAttribute('aria-selected', on ? 'true' : 'false');
    $(m.tab).tabIndex = on ? 0 : -1;
    $(m.panel).hidden = !on;
  });
  $('panel-code').hidden = true;
  document.body.dataset.mode = mode;
  charge();
  document.title = MODES[mode].title;
  showMessage('', false);
  const here = window.location.pathname.split('/').pop();
  if (here !== MODES[mode].file) {
    const url = new URL(MODES[mode].file, window.location.href);
    window.history.replaceState(null, '', url.pathname + window.location.search.replace(/[?&]mode=[^&]*/, ''));
  }
  if (moveFocus) $(MODES[mode].first)?.focus();
}

// The line under the tabs fills with every completed field of the form in view.
function charge() {
  const fields = [...document.querySelectorAll(`#${MODES[document.body.dataset.mode].panel} input[required]`)];
  if (fields.length === 0) return; // signed up: the form has gone
  const done = fields.filter((field) => field.value !== '' && field.validity.valid).length;
  $('charge').style.transform = `scaleX(${done / fields.length})`;
  $('charge').parentElement.classList.toggle('full', done === fields.length);
}
document.querySelector('.auth-panels').addEventListener('input', () => {
  charge();
  showMessage('', false); // it was about what the form said before
});

const startMode = new URLSearchParams(window.location.search).get('mode') === 'signup' || document.body.dataset.mode === 'signup'
  ? 'signup' : 'signin';
setMode(startMode, false);

['signin', 'signup'].forEach((mode) => {
  $(MODES[mode].tab).addEventListener('click', () => setMode(mode, true));
});
// Arrow keys move between the two tabs (the tab list pattern); Home and End jump to the ends.
$('tab-signin').parentElement.addEventListener('keydown', (event) => {
  const keys = { ArrowLeft: 'signin', ArrowRight: 'signup', Home: 'signin', End: 'signup' };
  if (!(event.key in keys)) return;
  event.preventDefault();
  setMode(keys[event.key], false);
  $(MODES[keys[event.key]].tab).focus();
});
document.querySelectorAll('[data-mode-link]').forEach((link) => {
  link.addEventListener('click', (event) => {
    event.preventDefault();
    setMode(link.dataset.modeLink, true);
  });
});

// Said once, after "Close or delete my account".
try {
  const left = sessionStorage.getItem('ecosync-left');
  sessionStorage.removeItem('ecosync-left');
  if (left === 'delete') showMessage('Your account and everything in it are deleted. Thank you for trying EcoSync.', false);
  if (left === 'close') showMessage('Your account is closed. To open it again, ask the EcoSync team.', false);
} catch { /* storage blocked */ }

// Show or hide a password: the button says what a press will do.
document.querySelectorAll('.pw-toggle').forEach((button) => {
  button.addEventListener('click', () => {
    const input = $(button.dataset.reveal);
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? 'Hide' : 'Show';
    button.setAttribute('aria-pressed', show ? 'true' : 'false');
    button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
});

// SCRUM-112: a user who has no place of their own yet starts in the set-up wizard, unless they
// pressed "Skip for now" there before. Anyone else, or any error here, goes to the dashboard.
async function startPage(user) {
  let invite = null;
  try { invite = localStorage.getItem('ecosync-invite'); } catch { /* storage blocked */ }
  if (invite !== null && user.role === 'USER') return `share.html${invite}`; // share.js takes it out of the storage
  try {
    const setup = await Api.get('api/setup.php');
    let skipped = false;
    try { skipped = localStorage.getItem(`ecosync-setup-skipped-${user.id}`) === '1'; } catch { /* storage blocked */ }
    if (setup.needs_setup && !skipped) return 'setup.html';
  } catch {
    // The dashboard works without the wizard.
  }
  return './'; // index.php picks the page
}

// SEC-12: the password was right and this account also asks for a code. The form keeps its place, so the card stays as it is.
function askForCode() {
  $('password').value = '';
  $('panel-signin').hidden = true;
  $('panel-code').hidden = false;
  $('code').value = '';
  $('code').focus();
}

$('code-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button[type=submit]');
  button.disabled = true;
  showMessage('', false);
  try {
    const { user } = await Api.post('api/auth/login.php', { code: $('code').value });
    window.location.assign(await startPage(user));
  } catch (error) {
    if (error.status === 403) setMode('signin', true); // it took too long: the password again
    else $('code').select();
    showMessage(error.message, true);
    button.disabled = false;
  }
});

// The link of the sign-up email (#confirm=token) brings a person here: with the password it opens the account. The token
// leaves the address at once, and stays for this tab so that a refresh does not lose it.
const CONFIRM_KEY = 'ecosync-confirm';
let confirmToken = null;
try {
  const [kind, token] = window.location.hash.slice(1).split('=');
  if (kind === 'confirm' && token) {
    sessionStorage.setItem(CONFIRM_KEY, token);
    window.history.replaceState(null, '', window.location.pathname);
  }
  confirmToken = sessionStorage.getItem(CONFIRM_KEY);
} catch { /* storage blocked: the link has to be opened again after a refresh */ }

function forgetLink() {
  confirmToken = null;
  try { sessionStorage.removeItem(CONFIRM_KEY); } catch { /* storage blocked */ }
}

async function resendLink(button, login) {
  button.disabled = true;
  try {
    await Api.post('api/auth/recover.php', { action: 'resend', login });
    showMessage('If this account is not confirmed yet, a new link is on its way. Look in the spam folder too.', false);
  } catch (error) {
    showMessage(error.message, true);
  }
  button.disabled = false;
}
document.querySelector('[data-resend]').addEventListener('click', (event) => resendLink(event.target, $('email').value));

async function openLink() {
  if (confirmToken === null) return;
  setMode('signin', false);
  try {
    const { email, state } = await Api.post('api/auth/recover.php', { action: 'signup_link', token: confirmToken });
    $('email').value = email;
    $('password').focus();
    $('resend-box').hidden = state !== 'expired';
    if (state !== 'open') forgetLink();
    if (state === 'open') document.querySelector('#panel-signin h1').textContent = 'One last step: your password'; // the card says it itself
    else if (state === 'expired') showMessage('This link is older than 24 hours. Ask for a new one.', true);
    else showMessage('Your account is open. Sign in.', false);
  } catch (error) {
    forgetLink();
    showMessage(error.message, true);
  }
}

$('login-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button[type=submit]');
  button.disabled = true;
  showMessage('', false);
  try {
    const { user, code_needed: codeNeeded } = await Api.post('api/auth/login.php', { email: $('email').value, password: $('password').value, ...(confirmToken === null ? {} : { confirm: confirmToken }) });
    forgetLink();
    if (codeNeeded) {
      button.disabled = false;
      askForCode();
      return;
    }
    window.location.assign(await startPage(user));
  } catch (error) {
    showMessage(error.message, true);
    $('resend-box').hidden = !/not confirmed/.test(error.message);
    button.disabled = false;
  }
});

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    render(null);
  } catch (error) {
    showMessage(error.message, true);
  }
});

// CR-001: the public demo account signs in with one button, where the server has one.
// After the session call, never beside it: on a first visit each would start a session of its own, and the first
// Sign in could fail with "Your form expired".
Api.session().then(() => Api.get('api/auth/demo.php'))
  .then(({ available }) => { $('demo-block').hidden = !available; })
  .catch(() => {}); // no demo account here: the button stays hidden

$('demo-signin').addEventListener('click', async (event) => {
  event.target.disabled = true;
  showMessage('', false);
  try {
    await Api.post('api/auth/demo.php');
    window.location.assign('./');
  } catch (error) {
    showMessage(error.message, true);
    event.target.disabled = false;
  }
});

Api.session()
  .then(({ user }) => {
    render(user);
    if (user === null) return openLink();
    return forgetLink(); // signed in already
  })
  .catch((error) => {
    render(null);
    showMessage(error.message, true);
  });
