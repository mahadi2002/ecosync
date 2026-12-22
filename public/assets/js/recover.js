'use strict';

// CR-006. Three visits to one page: ask for a link; open a reset link (#reset=token) and choose a password;
// open a confirmation link (#verify=token). The token sits after the #, so it is never sent in an address,
// and it leaves the address bar as soon as it is read.
const $ = (id) => document.getElementById(id);

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function show(id) {
  ['ask', 'choose', 'done'].forEach((name) => { $(name).hidden = name !== id; });
}

function done(title, text) {
  $('done-title').textContent = title;
  $('done-text').textContent = text;
  show('done');
  $('done-title').focus();
}

async function submit(form, work) {
  const button = form.querySelector('button[type=submit]');
  button.disabled = true;
  showMessage('', false);
  try {
    await work();
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
}

const [kind, token] = window.location.hash.slice(1).split('=');
window.history.replaceState(null, '', window.location.pathname);

$('ask-form').addEventListener('submit', (event) => {
  event.preventDefault();
  submit(event.target, async () => {
    await Api.post('api/auth/recover.php', { action: 'request', login: $('login').value });
    done('Check your email', 'If an account matches, a link is on its way. It works once, for 60 minutes. Look in the spam folder too.');
  });
});

$('choose-form').addEventListener('submit', (event) => {
  event.preventDefault();
  submit(event.target, async () => {
    await Api.post('api/auth/recover.php', { action: 'reset', token, password: $('password').value });
    done('Password changed', 'Sign in with your new password.');
  });
});

if (kind === 'verify' && token) {
  Api.post('api/auth/recover.php', { action: 'verify', token })
    .then(() => done('Email confirmed', 'You can recover your account with this address.'))
    .catch((error) => { show('ask'); showMessage(error.message, true); });
} else {
  show(kind === 'reset' && token ? 'choose' : 'ask');
}
