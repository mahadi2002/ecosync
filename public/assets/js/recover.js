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
const opened = window.history.state?.reset === true; // refreshed after opening a reset link: the token is gone (U-21)
window.history.replaceState(kind === 'reset' && token ? { reset: true } : null, '', window.location.pathname);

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
    window.history.replaceState(null, '', window.location.pathname);
    done('Password changed', 'Sign in with your new password.');
  });
});

if (kind === 'verify' && token) {
  Api.post('api/auth/recover.php', { action: 'verify', token })
    .then(() => done('Email confirmed', 'You can recover your account with this address.'))
    // The form to recover a password would answer a question nobody asked here.
    .catch(() => done('This link no longer works', 'It worked once, for 24 hours. You can sign in as usual. To confirm your email, open My account and ask for a new link.'));
} else {
  show(kind === 'reset' && token ? 'choose' : 'ask');
  if (opened && kind !== 'reset') showMessage('This page was refreshed, so the link has to be opened again: go back to the email and press it once more. It still works until its 60 minutes are over. Or ask for a new one here.', true);
}
