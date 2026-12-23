'use strict';

// CR-006, "My account", for every role. The server checks everything again (api/account.php).
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function render(user) {
  $('who').textContent = user.full_name;
  $('role').textContent = ROLE_NAMES[user.role];
  $('username').value = user.username ?? '';
  $('email-line').textContent = `${user.email} (${user.email_verified ? 'confirmed' : 'not confirmed'})`;
  const noMail = /\.(local|localhost|test|invalid|example)$/i.test(user.email);
  $('email-warning').textContent = noMail
    ? 'This address cannot receive email, so a forgotten password could not be reset. Add a real address below.'
    : 'Confirm this address, so you can be sure to get back in if you forget your password.';
  $('email-warning').hidden = user.email_verified && !noMail;
  $('resend').hidden = user.email_verified || noMail;
}

async function run(button, work) {
  button.disabled = true;
  showMessage('', false);
  try {
    showMessage(await work(), false);
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
    $('message').scrollIntoView({ block: 'center' });
  }
}

function onSubmit(id, work) {
  $(id).addEventListener('submit', (event) => {
    event.preventDefault();
    run(event.target.querySelector('button[type=submit]'), work);
  });
}

const change = (body) => Api.patch('api/account.php', body);
const linkSent = (sent, email) => {
  if (!sent) throw new Error('The email could not be sent. You can ask for 3 links an hour; if it still fails, report a problem.');
  return `A link is on its way to ${email}. It works once, for 24 hours. Look in the spam folder too.`;
};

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
  $('users-link').hidden = !manager;
  if (manager) document.querySelectorAll('.nav a:not(#users-link, #team-reports-link)').forEach((link) => { link.hidden = true; });
  document.querySelector('.brand').href = manager ? 'users.html' : './';
  const stays = me.role === 'SUPER_ADMIN' || me.operator === true;
  $('leave').hidden = (await Api.session()).is_demo === true;
  $('leave-form').hidden = stays;
  $('leave-refused').hidden = !stays;
  $('leave-refused').textContent = me.role === 'SUPER_ADMIN'
    ? 'The Super Admin account cannot be closed or deleted here: nobody else could manage the accounts.'
    : 'This account runs the UIU building and its simulation, so it cannot be closed or deleted.';
  render(await Api.get('api/account.php'));
})().catch((error) => showMessage(error.message, true));
