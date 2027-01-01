'use strict';

// login.js (loaded first on the same card) defines $ and showMessage.

// The line under the password says how strong it is while it is typed. It is one short line at all times, so the card
// keeps its size. The server decides; this only helps to choose.
const HINT = $('password-hint').textContent;
function passwordHint(text, look = '') {
  $('password-hint').textContent = text;
  $('password-hint').dataset.look = look;
  $('signup-password').toggleAttribute('aria-invalid', look === 'bad');
}
function strength(password) {
  if (password === '') return [HINT];
  const missing = 8 - [...password].length;
  if (missing > 0) return [`${missing} more ${missing === 1 ? 'character' : 'characters'} needed.`, 'bad'];
  const kinds = [/\p{Ll}/u, /\p{Lu}/u, /\d/, /[^\p{L}\d]/u].filter((kind) => kind.test(password)).length;
  if (new Set(password).size < 5 || (password.length < 12 && kinds < 2)) return ['Weak: make it longer or mix in numbers.', 'weak'];
  return password.length >= 12 ? ['Strong password.', 'good'] : ['Good. Longer is stronger.', 'good'];
}
$('signup-password').addEventListener('input', () => passwordHint(...strength($('signup-password').value)));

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
      : user.verification_sent
        ? [`We sent a link to ${user.email}. Open it within 24 hours and type your password there. Then you are in.`, 'Nothing there after a minute? Look in the spam folder too.']
        : ['Account created. No email can reach this address, so the EcoSync team has to approve it first.'];
    done.append(...lines.map((line) => Object.assign(document.createElement('p'), { textContent: line })));
    if (user.verification_sent && user.status !== 'ACTIVE') {
      const again = Object.assign(document.createElement('button'), { type: 'button', className: 'link-button', textContent: 'Send the link again' });
      again.addEventListener('click', () => resendLink(again, user.email)); // login.js
      done.append(again);
    }
    form.replaceWith(done);
    const title = document.querySelector('#panel-signup h1');
    title.textContent = user.status === 'ACTIVE' || !user.verification_sent ? 'You are signed up' : 'Check your email';
    title.tabIndex = -1;
    title.focus();
  } catch (error) {
    button.disabled = false;
    if (error.status === 400 && /password/i.test(error.message)) {
      // About the password: said beside it, and gone with the next key.
      passwordHint(/attackers/.test(error.message) ? 'Too easy to guess. Choose another.' : /your email/.test(error.message) ? 'Do not use your email here.' : error.message, 'bad');
      $('signup-password').focus();
      return;
    }
    showMessage(error.message, true);
  }
});

Api.session()
  .then((session) => { $('role-field').hidden = session.super_admin_exists; })
  .catch((error) => showMessage(error.message, true));
