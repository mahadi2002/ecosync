# Accessibility checks (SCRUM-81)

These scripts repeat the audit in [docs/testing/accessibility.md](../../docs/testing/accessibility.md). They run
against a local copy of the app with the seed data, signed in as the seeded Super Admin (`EcoSync@2026`). Playwright
and its Chromium must already be installed.

```bash
php -S 127.0.0.1:8090 -t public
```

```bash
cd tests/a11y && npm i --no-save --no-package-lock lighthouse@12 axe-core@4
```

What each script does:

- **`lighthouse-axe.mjs`** writes one Lighthouse report per page (Accessibility, Mobile) and `results.json` to the
  folder you give it. It also runs axe-core (WCAG A and AA) three ways: as the page loads, with its forms open, and in
  dark theme.
- **`keyboard.js`** does each page's main task with Tab, Enter and Space only, and checks every Tab stop for a visible
  focus change. It changes data: it signs up, checks in, approves an account, runs savings and marks alerts read.
- **`zoom.js`** opens each page at 200% zoom (640×400 CSS pixels) and checks for sideways scroll and cut-off text.

Run the keyboard pass on a fresh copy, not on real data. It needs a pending account to approve (sign one up first),
and unread alerts to mark: press **Step 15 min** twice on the dashboard first, which raises the overnight alerts.

```bash
node lighthouse-axe.mjs http://127.0.0.1:8090/ ../../docs/testing/a11y <room-302-qr-token>
```

```bash
node keyboard.js <room-302-qr-token> ../../docs/testing/a11y/keyboard-results.json
```

```bash
node zoom.js <room-302-qr-token>
```
