'use strict';

// login.js (loaded first on the same card) defines $ and showMessage.

$('signup-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.target;
  const button = form.querySelector('button[type=submit]');
  button.disabled = true;
  showMessage('', false);
  try {
    const user = await Api.post('api/auth/signup.php', Object.fromEntries(new FormData(form)));
    // The browser may have filled the sign-in form with an older account it remembers: offer the new one.
    $('email').value = user.email;
    $('password').value = '';
    if ($('intro')) $('intro').hidden = true; // the online demo has no intro line (SiteBuilder drops it)
    // The card itself says what happens next; the form's own place would otherwise be an empty box.
    const done = document.createElement('div');
    done.className = 'signup-done';
    done.id = 'signup-done';
    const lines = user.status === 'ACTIVE'
      ? ['Account created. You can sign in now.']
      : ['Account created. You can sign in after the EcoSync team approves it.', ...(user.verification_sent ? ['We sent a link to confirm your email.'] : [])];
    done.append(...lines.map((line) => Object.assign(document.createElement('p'), { textContent: line })));
    form.replaceWith(done);
    const title = document.querySelector('#panel-signup h1');
    title.textContent = 'You are signed up';
    title.tabIndex = -1;
    title.focus();
  } catch (error) {
    showMessage(error.message, true);
    button.disabled = false;
  }
});

Api.session()
  .then((session) => { $('role-field').hidden = session.super_admin_exists; })
  .catch((error) => showMessage(error.message, true));
