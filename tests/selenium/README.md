# Selenium tests

Browser tests for login and the dashboard ON/OFF switch (SCRUM-41). They drive the real pages in Chrome (or Firefox) against a running copy of the app.

| File | Checks |
|---|---|
| `test_login.py` | The seeded Super Admin logs in, lands on the dashboard and sees the role "Super Admin". A wrong password shows "Invalid email or password" and stays on the login page. |
| `test_device_toggle.py` | The Super Admin switches a normal device (`Lights-301`) OFF and back ON; the badge, the switch and the server (asked again through `api/dashboard.php`, and after a page reload) all agree. An Admin/Operator who tries to switch off `Server Rack` gets "Safety-critical devices can only be switched off by the Super Admin", the switch flips back and the server keeps it ON. |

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
| `ECOSYNC_EMAIL` | `superadmin@ecosync.local` | Super Admin login |
| `ECOSYNC_PASSWORD` | `EcoSync@2026` | Super Admin password |
| `ECOSYNC_BROWSER` | `chrome` | `chrome` or `firefox` |
| `ECOSYNC_BROWSER_BINARY` | | Path to the browser if Selenium does not find it |
| `ECOSYNC_HEADLESS` | `1` | `0` opens a visible window, handy while writing a test |
| `ECOSYNC_TIMEOUT` | `10` | Seconds to wait for a page |
| `ECOSYNC_TOGGLE_DEVICE` | `Lights-301` | Normal device for the ON/OFF test |
| `ECOSYNC_SAFETY_DEVICE` | `Server Rack` | Safety-critical device for the refusal test |

For example, in PowerShell: `$env:ECOSYNC_URL="http://localhost/ecosync/public/"; python -m pytest tests/selenium -v`.

## What the tests leave behind

- The normal device ends in the state it started in. Its manual override time and two `MANUAL` rows in `device_state_log` stay.
- The safety test signs up a new Admin/Operator on `signup.html` with a new `@example.test` email each run, has the Super Admin approve it on `users.html`, and deactivates it again at the end. The app has no delete, so one INACTIVE account per run stays in `users`. Re-import `schema.sql` and `seed.sql` to start clean.
- The wrong-password test makes one failed login for the Super Admin email. The app blocks an email after 5 failed logins in 15 minutes; any successful login of that email clears the count, and the other tests do one. If you still get "Too many login attempts", run `DELETE FROM login_attempts;` on the test database.
- The tests expect the simulation to be paused (as `seed.sql` leaves it), so no rule switches a device while they run.
