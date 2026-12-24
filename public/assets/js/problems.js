'use strict';

// CR-002: "Report a problem". A User sends a short report and reads the replies of the Super Admin and Admins.
// Text is shown with textContent only.
const $ = (id) => document.getElementById(id);
const ROLE_NAMES = { SUPER_ADMIN: 'Super Admin', ADMIN: 'Admin', USER: 'User' };
const STATUS_NAMES = { OPEN: 'Open', RESOLVED: 'Resolved' };

function showMessage(text, isError) {
  $('message').textContent = text;
  $('message').classList.toggle('error', isError);
  $('message').hidden = text === '';
}

function el(tag, className, text) {
  const node = document.createElement(tag);
  if (className) node.className = className;
  if (text !== undefined) node.textContent = text;
  return node;
}

async function load() {
  const reports = await Api.get('api/problems.php');
  $('mine-empty').hidden = reports.length > 0;
  $('mine-list').replaceChildren(...reports.map((report) => {
    const item = el('div', 'card-form');
    const head = el('p');
    head.append(el('strong', '', report.subject), ' ', el('span', `badge ${report.status.toLowerCase()}`, STATUS_NAMES[report.status] ?? report.status));
    if (report.unread) head.append(' ', el('span', 'badge', 'New answer'));
    item.append(head, el('p', 'muted', `Sent ${Format.dateTime(report.created_at)}`), el('p', 'report-message', report.message));
    if (report.reply) item.append(el('p', '', `Reply from ${report.replied_by ?? 'the EcoSync team'}: ${report.reply}`));
    return item;
  }));
  // Shown now, so the notice in the header and on the other pages goes away.
  if (reports.some((report) => report.unread)) await Api.patch('api/problems.php', { read: true });
  NavAlerts.setReportNews(0);
}

$('report-form').addEventListener('submit', async (event) => {
  event.preventDefault();
  const button = event.target.querySelector('button');
  const subject = $('report-subject').value.trim();
  const message = $('report-message').value.trim();
  // The last one shown is where the keyboard goes: the first empty field.
  if (message === '') Fields.fail($('report-message'), 'Write what happened.');
  if (subject === '') Fields.fail($('report-subject'), 'Write a subject.');
  if (subject === '' || message === '') return;
  button.disabled = true;
  try {
    await Api.post('api/problems.php', { subject, message });
    $('report-subject').value = '';
    $('report-message').value = '';
    showMessage('Thank you. Your report was sent; any reply shows below.', false);
    await load();
  } catch (error) {
    showMessage(error.message, true);
  } finally {
    button.disabled = false;
  }
});

$('refresh').addEventListener('click', () => load().catch((error) => showMessage(error.message, true)));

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
  $('who').textContent = me.full_name;
  $('role').textContent = ROLE_NAMES[me.role];
  $('users-link').hidden = true;
  await load();
})().catch((error) => showMessage(error.message, true));
