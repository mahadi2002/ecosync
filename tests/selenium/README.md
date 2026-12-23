# Selenium tests

Browser tests for sign-in, the dashboard ON/OFF switch, rules and Reports (SCRUM-41, updated for the CR-002 roles in SCRUM-148). They drive the real pages in Chrome (or Firefox) against a running copy of the app.

| File | Checks |
|---|---|
| `test_login.py` | The Super Admin lands on the account panel and is sent back there from the dashboard. The UIU account lands on the dashboard with its devices. A wrong password shows "Invalid email or password" and stays on the sign-in page. |
| `test_device_toggle.py` | The UIU account switches a normal device (`Lights-301`) and back; the badge, the switch and the server all agree, also after a reload. Switching off `Server Rack` asks first, and Cancel keeps it ON. Another User sees none of the building, and the server refuses their switch request. |
| `test_rules_and_reports.py` | The UIU account creates the rule from the user trial. An ordinary User's Reports page shows the summaries and no error. |

`ecosync_ui.py` holds the page helpers and `conftest.py` the browser and account setup. `tests/selenium/.gitignore` keeps the virtual environment and Python caches out of Git. PHPUnit does not see these files: `phpunit.xml` only lists `tests/Unit` and `tests/Integration`.

## What you need

- Python 3.10 or newer.
- Google Chrome or Chromium (or Firefox). Selenium 4 finds the matching driver by itself (Selenium Manager), which needs internet the first time.
- The app running against a **test** database, not your real `ecosync` one. The tests change data (see below).

## 1. Install

From the repo folder:

```
python -m venv tests/selenium/.venv
tests\selenium\.venv\Scripts\activate      # Windows
source tests/selenium/.venv/bin/activate   # Linux / macOS
pip install -r tests/selenium/requirements.txt
```

## 2. Make a test database

Use a separate database, for example `ecosync_selenium`, filled the same way as in the main README:

```
mysql -u root -e "CREATE DATABASE ecosync_selenium CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
mysql -u root ecosync_selenium < database/schema.sql
mysql -u root ecosync_selenium < database/seed.sql
```

On XAMPP use `C:\xampp\mysql\bin\mysql` instead of `mysql`. Then set `DB_NAME=ecosync_selenium` in `.env` while the tests run.

## 3. Start the app

```
php -S 127.0.0.1:8000 -t public
```

On XAMPP with Apache you can skip this and point the tests at `http://localhost/ecosync/public/` instead (next step).

## 4. Run

```
python -m pytest tests/selenium -v
```

Settings, all optional:

| Variable | Default | Meaning |
|---|---|---|
| `ECOSYNC_URL` | `http://127.0.0.1:8000/` | Where the app is served |
| `ECOSYNC_EMAIL` | `superadmin@ecosync.local` | Super Admin sign-in |
| `ECOSYNC_PASSWORD` | `EcoSync@2026` | Super Admin password |
| `ECOSYNC_OWNER_EMAIL` | `uiu@ecosync.local` | Building operator sign-in |
| `ECOSYNC_OWNER_PASSWORD` | `EcoSync@2026` | Building operator password |
| `ECOSYNC_BROWSER` | `chrome` | `chrome` or `firefox` |
| `ECOSYNC_BROWSER_BINARY` | | Path to the browser if Selenium does not find it |
| `ECOSYNC_HEADLESS` | `1` | `0` opens a visible window, handy while writing a test |
| `ECOSYNC_TIMEOUT` | `10` | Seconds to wait for a page |
| `ECOSYNC_TOGGLE_DEVICE` | `Lights-301` | Normal device for the ON/OFF test |
| `ECOSYNC_SAFETY_DEVICE` | `Server Rack` | Safety-critical device for the question test |

For example, in PowerShell: `$env:ECOSYNC_URL="http://localhost/ecosync/public/"; python -m pytest tests/selenium -v`.

## What the tests leave behind

- The normal device ends in the state it started in. Its manual override time and two `MANUAL` rows in `device_state_log` stay.
- Two tests each sign up a new User on `signup.html` with a new `@example.test` email, have the Super Admin approve it on `users.html`, and deactivate it again at the end. The app has no delete, so two INACTIVE accounts per run stay in `users`, and one switched-off rule stays in `rules`. Re-import `schema.sql` and `seed.sql` to start clean.
- The wrong-password test makes one failed login for the Super Admin email. The app blocks an email after 5 failed logins in 15 minutes; any successful login of that email clears the count, and the other tests do one. If you still get "Too many login attempts", run `DELETE FROM login_attempts;` on the test database.
- The tests expect the simulation to be paused (as `seed.sql` leaves it), so no rule switches a device while they run.
