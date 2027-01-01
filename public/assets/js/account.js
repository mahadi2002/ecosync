'use strict';

// CR-006, "My account", for every role. The server checks everything again (api/account.php).
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

const WORK = [
  ['Sign-ups approved', ['APPROVE']], ['Reports resolved', ['REPORT_RESOLVE']], ['Replies sent', ['REPORT_REPLY']],
  ['Reset links sent', ['RESET_LINK']], ['Messages sent', ['ANNOUNCE']],
];

function render(user) {
  const first = [...user.full_name][0]?.toUpperCase() ?? '';
  $('who').textContent = user.full_name;
  $('role').textContent = ROLE_NAMES[user.role];
  $('me-avatar').textContent = first;
  $('avatar').textContent = first;
  $('me-name').textContent = user.full_name;
  $('me-role').textContent = ROLE_NAMES[user.role];
  $('fact-email').textContent = user.email;
  $('fact-username').textContent = user.username ?? 'None yet';
  $('fact-since').textContent = Format.date(user.created_at);
  $('fact-last').textContent = Format.dateTime(user.last_login_at, 'Never');
  $('full-name').value = user.full_name;
  $('username').value = user.username ?? '';
  const noMail = /\.(local|localhost|test|invalid|example)$/i.test(user.email);
  $('checks').replaceChildren(...[
    [user.email_verified && !noMail, 'Your email is confirmed', noMail ? 'This is not a real email address' : 'Your email is not confirmed'],
    [Boolean(user.username), 'You have a user name', 'You have no user name yet'],
  ].map(([ok, yes, no]) => Object.assign(document.createElement('li'), { className: ok ? 'ok' : 'todo', textContent: ok ? yes : no })));
  $('email-warning').textContent = noMail
    ? 'A forgotten password could not be reset. Add a real address under Change email.'
    : 'Confirm this address, so you can be sure to get back in if you forget your password.';
  $('email-use').hidden = user.role !== 'USER'; // managers have their own mail choices
  $('email-warning').hidden = user.email_verified && !noMail;
  $('resend').hidden = user.email_verified || noMail;
  renderCode(user);
  if (user.notify_email !== undefined) { // some answers carry only what changed
    $('notify-email').checked = user.notify_email;
    $('notify-hint').textContent = user.email_verified && !noMail
      ? `They go to ${user.email}. The bell shows everything either way.`
      : 'They need a real email that you have confirmed. Until then, only the bell tells you.';
  }
  if (user.work === undefined) return; // not a manager, or an answer without it
  const tiles = WORK.map(([name, actions]) => [name, actions.reduce((sum, action) => sum + (user.work[action] ?? 0), 0)]).filter(([, n]) => n > 0);
  $('work-empty').hidden = tiles.length > 0;
  $('work-tiles').replaceChildren(...tiles.map(([name, n]) => {
    const tile = document.createElement('div');
    tile.append(Object.assign(document.createElement('dt'), { textContent: name }), Object.assign(document.createElement('dd'), { textContent: n }));
    return tile;
  }));
}

// The whole account. Only this answer tells whether there is a sign-in code: an Admin who became a User has none to set up.
async function reload() {
  const user = await Api.get('api/account.php');
  $('code-card').hidden = user.code_on === undefined;
  render(user);
}

// SEC-12: the sign-in code, for the Super Admin and Admins. The answer to one changed field comes without code_on.
function showCodePart(part) {
  ['code-start', 'code-confirm', 'code-recovery', 'code-off'].forEach((id) => { $(id).hidden = id !== part; });
}

function renderCode(user) {
  if (user.code_on === undefined) return;
  const left = user.recovery_codes_left;
  $('code-state').textContent = user.code_on
    ? `On. Signing in asks for a code of your authenticator app after the password. ${left} recovery ${left === 1 ? 'code is' : 'codes are'} left.${left < 3 ? ' For ten new ones, turn it off and set it up again.' : ''}`
    : 'Off. With it on, signing in asks for a code of an authenticator app on your phone after the password, so a stolen password is not enough.';
  if ($('code-confirm').hidden && $('code-recovery').hidden) showCodePart(user.code_on ? 'code-off' : 'code-start');
}

// The same drawing as the room codes (qr-codes.js), by the same local library: the key never leaves this page.
function qrPicture(text) {
  const code = qrcode(0, 'M');
  code.addData(text);
  code.make();
  const n = code.getModuleCount();
  const SVG = 'http://www.w3.org/2000/svg';
  let path = '';
  for (let y = 0; y < n; y += 1) {
    for (let x = 0; x < n; x += 1) {
      if (code.isDark(y, x)) path += `M${x + 4} ${y + 4}h1v1h-1z`;
    }
  }
  const make = (tag, attributes) => {
    const node = document.createElementNS(SVG, tag);
    Object.entries(attributes).forEach(([name, value]) => node.setAttribute(name, value));
    return node;
  };
  const svg = make('svg', { viewBox: `0 0 ${n + 8} ${n + 8}`, class: 'qr', role: 'img', 'aria-label': 'QR code for your authenticator app', 'shape-rendering': 'crispEdges' });
  svg.append(make('rect', { width: n + 8, height: n + 8, fill: '#fff' }), make('path', { d: path, fill: '#000' }));
  return svg;
}

async function run(button, work, password = null) {
  button.disabled = true;
  showMessage('', false);
  try {
    showMessage(await work(), false);
  } catch (error) {
    // A wrong password is said beside its field, and the keyboard goes there.
    if (password && /current password/i.test(error.message)) Fields.fail(password, error.message);
    else showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
}

function onSubmit(id, work) {
  $(id).addEventListener('submit', (event) => {
    event.preventDefault();
    run(event.target.querySelector('button[type=submit]'), work, event.target.querySelector('[autocomplete="current-password"]'));
  });
}

const change = (body) => Api.patch('api/account.php', body);
const linkSent = (sent, email) => {
  if (!sent) throw new Error('The email could not be sent. You can ask for 3 links an hour; if it still fails, report a problem.');
  return `A link is on its way to ${email}. It works once, for 24 hours. Look in the spam folder too.`;
};

onSubmit('name-form', async () => {
  render(await change({ action: 'name', full_name: $('full-name').value }));
  return 'Name saved.';
});

$('notify-email').addEventListener('change', async (event) => {
  const box = event.target;
  try {
    box.checked = (await change({ action: 'notify', on: box.checked })).notify_email;
    showMessage(box.checked ? 'These emails are on.' : 'These emails are off. The bell still tells you.', false);
  } catch (error) {
    box.checked = !box.checked;
    showMessage(error.message, true);
  }
});

onSubmit('username-form', async () => {
  render(await change({ action: 'username', username: $('username').value }));
  return 'User name saved.';
});

onSubmit('password-form', async () => {
  render(await change({ action: 'password', current_password: $('current').value, new_password: $('new').value }));
  $('password-form').reset();
  await Api.session(); // the session is new, and so is its form token
  return 'Password changed. Other devices are signed out.';
});

onSubmit('email-form', async () => {
  const email = $('email').value.trim();
  const { sent } = await change({ action: 'email', email, current_password: $('email-password').value });
  $('email-form').reset();
  return linkSent(sent, email);
});

onSubmit('code-start', async () => {
  const { key, link } = await change({ action: 'code_start', current_password: $('code-password').value });
  $('code-start').reset();
  $('code-key').textContent = key.match(/.{1,4}/g).join(' ');
  $('code-link').href = link;
  $('code-qr').replaceChildren(qrPicture(link));
  showCodePart('code-confirm');
  $('code-first').value = '';
  $('code-first').focus();
  return '';
});

onSubmit('code-confirm', async () => {
  const { recovery_codes: codes } = await change({ action: 'code_on', code: $('code-first').value });
  $('code-qr').replaceChildren();
  $('code-key').textContent = '';
  $('code-list').replaceChildren(...codes.map((code) => Object.assign(document.createElement('li'), { textContent: code })));
  showCodePart('code-recovery');
  await reload();
  $('code-recovery').focus();
  return 'The sign-in code is on. Your other devices are signed out.';
});

const closeCodeSetup = async () => {
  $('code-qr').replaceChildren();
  $('code-key').textContent = '';
  $('code-list').replaceChildren();
  showCodePart(null);
  await reload();
};
$('code-cancel').addEventListener('click', () => closeCodeSetup().catch((error) => showMessage(error.message, true)));
$('code-saved').addEventListener('click', () => closeCodeSetup().catch((error) => showMessage(error.message, true)));
$('code-copy').addEventListener('click', async () => {
  try {
    await navigator.clipboard.writeText([...$('code-list').children].map((li) => li.textContent).join('\n'));
    showMessage('Copied. Keep them somewhere safe, not beside your password.', false);
  } catch {
    showMessage('The browser did not allow copying. Write the codes down.', true);
  }
});

onSubmit('code-off', async () => {
  await change({ action: 'code_off', current_password: $('code-off-password').value, code: $('code-off-code').value });
  $('code-off').reset();
  await reload();
  return 'The sign-in code is off. Your password alone signs you in.';
});

// Close or delete. The words on the button always say which one it is; deleting also asks for the email.
const leaving = () => document.querySelector('input[name=leave]:checked').value;
document.querySelectorAll('input[name=leave]').forEach((radio) => radio.addEventListener('change', () => {
  const forGood = leaving() === 'delete';
  $('leave-confirm-row').hidden = !forGood;
  $('leave-button').textContent = forGood ? 'Delete my account for good' : 'Close my account';
}));

$('leave-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const action = leaving();
  const empty = [$('leave-password'), ...(action === 'delete' ? [$('leave-confirm')] : [])].find((field) => field.value.trim() === '');
  if (empty) {
    showMessage(empty === $('leave-password') ? 'Enter your current password' : 'Type your email to delete your account', true);
    empty.focus();
    return;
  }
  const question = action === 'delete'
    ? 'Delete your account and everything in it for good? This cannot be undone.'
    : 'Close your account? You are signed out at once.';
  if (!window.confirm(question)) return;
  $('leave-button').disabled = true;
  showMessage('', false);
  try {
    const { left } = await change({ action, current_password: $('leave-password').value, confirm: $('leave-confirm').value });
    try { sessionStorage.setItem('ecosync-left', left); } catch { /* storage blocked: no goodbye line */ }
    window.location.replace('login.html');
  } catch (error) {
    showMessage(error.message, true);
    $('leave-password').value = '';
    $('leave-password').focus();
    $('leave-button').disabled = false;
  }
});

$('resend').addEventListener('click', (event) => run(event.target, async () => {
  const user = await Api.get('api/account.php');
  return linkSent((await change({ action: 'resend' })).sent, user.email);
}));

$('refresh').addEventListener('click', () => reload().catch((error) => showMessage(error.message, true)));

$('logout').addEventListener('click', async () => {
  try {
    await Api.post('api/auth/logout.php');
    window.location.assign('login.html');
  } catch (error) {
    showMessage(error.message, true);
  }
});

(async () => {
  const me = await Api.me();
  const session = await Api.session();
  const manager = me.role !== 'USER';
  $('users-link').hidden = true;
  $('work').hidden = !manager;
  $('notify').hidden = session.is_demo === true;
  if (manager) $('notify-what').textContent = 'Email me when somebody signs up or reports a problem';
  if (manager) document.querySelectorAll('.nav a:not(#home-link)').forEach((link) => { link.hidden = true; });
  document.querySelector('.brand').href = manager ? 'users.html' : './';
  const stays = me.role === 'SUPER_ADMIN' || me.operator === true;
  $('leave').hidden = session.is_demo === true;
  if (manager) $('delete-what').textContent = 'Your account is removed. The list of account actions keeps your name and a masked email. Nobody can bring it back.';
  if (manager) $('close-what').textContent = 'You are signed out and cannot sign in. The Super Admin can open the account again.';
  $('leave-form').hidden = stays;
  $('leave-refused').hidden = !stays;
  $('leave-refused').textContent = me.role === 'SUPER_ADMIN'
    ? 'The Super Admin account cannot be closed or deleted here: nobody else could manage the accounts.'
    : 'This account runs the UIU building and its simulation, so it cannot be closed or deleted.';
  await reload();
})().catch((error) => showMessage(error.message, true));
