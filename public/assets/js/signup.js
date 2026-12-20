'use strict';

const $ = (id) => document.getElementById(id);

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

$('signup-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.target;
  const button = form.querySelector('button');
  button.disabled = true;
  showMessage('', false);
  try {
    const user = await Api.post('api/auth/signup.php', Object.fromEntries(new FormData(form)));
    form.hidden = true;
    if ($('intro')) $('intro').hidden = true; // the online demo has no intro line (SiteBuilder drops it)
    showMessage(user.status === 'ACTIVE'
      ? 'Account created. You can log in now.'
      : 'Account created. You can log in after a Super Admin approves it.', false);
  } catch (error) {
    showMessage(error.message, true);
    button.disabled = false;
  }
});

Api.session()
  .then((session) => { $('role-field').hidden = session.super_admin_exists; })
  .catch((error) => showMessage(error.message, true));
