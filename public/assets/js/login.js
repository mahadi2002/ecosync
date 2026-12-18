'use strict';

const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin/Operator' };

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
    $('account-role').textContent = `Logged in as ${ROLE_NAMES[user.role]}`;
    $('users-link').hidden = user.role !== 'SUPER_ADMIN';
  }
}

$('login-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button');
  button.disabled = true;
  showMessage('', false);
  try {
    await Api.post('api/auth/login.php', { email: $('email').value, password: $('password').value });
    window.location.assign('./'); // index.php picks the page
  } catch (error) {
    showMessage(error.message, true);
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
Api.get('api/auth/demo.php')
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
  .then(({ user }) => render(user))
  .catch((error) => {
    render(null);
    showMessage(error.message, true);
  });
