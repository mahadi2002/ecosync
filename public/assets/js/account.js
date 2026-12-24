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
    [!noMail, 'Your email can receive mail', 'Your email cannot receive mail'],
    [user.email_verified && !noMail, 'Your email is confirmed', 'Your email is not confirmed'],
    [Boolean(user.username), 'You have a user name', 'You have no user name yet'],
  ].map(([ok, yes, no]) => Object.assign(document.createElement('li'), { className: ok ? 'ok' : 'todo', textContent: ok ? yes : no })));
  $('email-warning').textContent = noMail
    ? 'A forgotten password could not be reset. Add a real address under Change email.'
    : 'Confirm this address, so you can be sure to get back in if you forget your password.';
  $('email-warning').hidden = user.email_verified && !noMail;
  $('resend').hidden = user.email_verified || noMail;
  if (user.work === undefined) return; // not a manager, or an answer without it
  const tiles = WORK.map(([name, actions]) => [name, actions.reduce((sum, action) => sum + (user.work[action] ?? 0), 0)]).filter(([, n]) => n > 0);
  $('work-empty').hidden = tiles.length > 0;
  $('work-tiles').replaceChildren(...tiles.map(([name, n]) => {
    const tile = document.createElement('div');
    tile.append(Object.assign(document.createElement('dt'), { textContent: name }), Object.assign(document.createElement('dd'), { textContent: n }));
    return tile;
  }));
  $('notify-email').checked = user.notify_email;
  $('notify-hint').textContent = user.email_verified && !noMail
    ? `They go to ${user.email}. The bell shows everything either way.`
    : 'They need a real email that you have confirmed. Until then, only the bell tells you.';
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
    showMessage(box.checked ? 'You get an email about new sign-ups and reports.' : 'No more emails about sign-ups and reports.', false);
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

$('refresh').addEventListener('click', () => Api.get('api/account.php').then(render).catch((error) => showMessage(error.message, true)));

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
  const manager = me.role !== 'USER';
  $('users-link').hidden = true;
  $('work').hidden = !manager;
  $('notify').hidden = !manager;
  if (manager) document.querySelectorAll('.nav a:not(#home-link)').forEach((link) => { link.hidden = true; });
  document.querySelector('.brand').href = manager ? 'users.html' : './';
  const stays = me.role === 'SUPER_ADMIN' || me.operator === true;
  $('leave').hidden = (await Api.session()).is_demo === true;
  if (manager) $('delete-what').textContent = 'Your account is removed. The list of account actions keeps your name. Nobody can bring it back.';
  if (manager) $('close-what').textContent = 'You are signed out and cannot sign in. The Super Admin can open the account again.';
  $('leave-form').hidden = stays;
  $('leave-refused').hidden = !stays;
  $('leave-refused').textContent = me.role === 'SUPER_ADMIN'
    ? 'The Super Admin account cannot be closed or deleted here: nobody else could manage the accounts.'
    : 'This account runs the UIU building and its simulation, so it cannot be closed or deleted.';
  render(await Api.get('api/account.php'));
})().catch((error) => showMessage(error.message, true));
