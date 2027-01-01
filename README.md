# EcoSync

[![CI](https://github.com/mahadi2002/ecosync/actions/workflows/ci.yml/badge.svg)](https://github.com/mahadi2002/ecosync/actions/workflows/ci.yml)

EcoSync is an energy-management platform for any building, office, home or society. You sign up, map your place as floors, units and rooms, add its appliances from a list with label watts, and connect sensors and smart plugs. Every place gets schedules, after-hours switch-off, comfort settings, and energy, CO2 and cost by day, week and month. Every place can add automatic rules that switch off lights and ACs in empty rooms and move heavy loads to cleaner or sunnier hours. Its first pilot is one UIU campus floor, and the seed data, scenarios and demo are that floor; the live site also holds the whole UIU building ([docs/uiu-building.md](docs/uiu-building.md)). Each account sees only its own places and the places shared with it. The app is live at https://ecosync.mahadihasantanmay.com. A real smart plug in a room and our own hardware are the next steps.
CSE 3422 Software Engineering Lab, UIU, Fall 2026, Section H.

Team: Mahadi Hasan Tanmay (team lead and project architect; frontend and backend, with input on most of the work), Rohana Akter Nisha (backend), Masud Sarrowar (frontend and backend), Nushrat Shormi (testing and documentation).

How to use it: the illustrated user manual, [EcoSync-User-Manual.pdf](docs/user-manual/EcoSync-User-Manual.pdf). An older text manual with more detail on some topics: [user-manual.md](docs/archive/user-manual-2026-12-19/user-manual.md).

Stack: plain PHP 8 (layered, no framework), MySQL/MariaDB on XAMPP, vanilla JS + Chart.js, JSON REST API, PHPUnit.

## Setup on XAMPP (Windows)

1. Install XAMPP (PHP 8.1 or newer) and start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Clone the repo into the web folder:
   ```
   cd C:\xampp\htdocs
   git clone https://github.com/mahadi2002/ecosync.git
   ```
3. Create the config file:
   ```
   cd ecosync
   copy .env.example .env
   ```
   (`cp .env.example .env` on macOS or Linux.)
   Edit `.env` if your MySQL user or password is not the XAMPP default (`root`, empty password).
4. Create the database. Open http://localhost/phpmyadmin, click **New**, name it `ecosync`, collation `utf8mb4_unicode_ci`, then **Create**.
5. With the `ecosync` database selected, use **Import** to run, in this order:
   1. `database/schema.sql`
   2. `database/seed.sql`

   Or from a terminal:
   ```
   C:\xampp\mysql\bin\mysql -u root ecosync < database\schema.sql
   C:\xampp\mysql\bin\mysql -u root ecosync < database\seed.sql
   ```
6. Open http://localhost/ecosync/public/ in the browser and log in with the demo account below.
   The pages are Dashboard, Rooms, Reports, Alerts, Rules, Planner, Share a place, My account, What's new and Report a
   problem for Users, and the Account panel (`users.html`) for the Super Admin and Admins. Without an account: the lobby
   screen `ecoboard.html`, the phone check-in page `checkin.html`, `bill-split.html` and `certificate.html`.

Re-running `schema.sql` drops and recreates all tables, so it also wipes the data. Run `seed.sql` again after it.

**Already have the database?** After a pull, import the new files in `database/migrations/` instead, in number order. They keep your data. [docs/upgrading.md](docs/upgrading.md) says what each one is for.

### Demo login

`seed.sql` creates two accounts for local demos (local only: never on a shared or live database):

| Email | Password | Role |
|---|---|---|
| `superadmin@ecosync.local` | `EcoSync@2026` | Super Admin: the Account panel only |
| `uiu@ecosync.local` | `EcoSync@2026` | User that owns the UIU campus Space: the building operator |

### Roles (CR-002)

| Role | Manages | Sees |
|---|---|---|
| Super Admin (one) | Every account: Admins (add by email, remove), approval by hand where no email arrives, deactivation, reported problems | The Account panel: accounts, their counts of Spaces and rooms, reports, recent account actions. No Space data |
| Admin | User accounts: approve by hand or reject, deactivate or reactivate, answer their reports | The same for Users only. No Space data |
| User | Their own Spaces: rooms, appliances, schedules, rules, comfort, after-hours hours, and who may look or also switch | Their own Spaces and the ones shared with them |
| Owner of UIU campus (the UIU account) | Also the building controls: simulation clock and scenario, rules of the UIU Space, Planner what-if, savings run | The UIU Space |

Every Space endpoint filters by owner in its query (`SpaceScope`) and answers 403 to the Super Admin and Admins.
The public Eco Board and QR check-in stay public. The demo account (CR-001) watches and switches the UIU Space
without owning it. For a new server: the UIU account signs up like anyone else, then run once
`php bin/assign-space-owner.php <its email>` (refuses account managers, safe to run twice).

After 5 failed logins for one email, login is blocked for up to 15 minutes. To unblock it at once, run `DELETE FROM login_attempts;` in phpMyAdmin.

This password is only for a local XAMPP database. Change it on any shared machine:

```
php database/set_password.php superadmin@ecosync.local
```

### Why only `public/` is served

The repo sits inside `htdocs`, so the root `.htaccess` denies every request and `public/.htaccess` allows only the web folder. That keeps `.env`, `src/` and `database/` from being downloaded. Check it once: http://localhost/ecosync/.env must return **403 Forbidden**.

### Without Apache

PHP's built-in server also works, for example on a laptop that has PHP and MySQL but no XAMPP. PHP needs the `pdo_mysql` and `mbstring` extensions (XAMPP has both); `curl` is needed for live weather and carbon. Create the database with the `mysql` commands of step 5, then run the server from the repo folder and open http://localhost:8090/:

```
php -S localhost:8090 -t public
```

### Live weather, air and carbon data

The dashboard and the Eco Board refresh weather and outdoor air quality (Open-Meteo Forecast and Air Quality APIs, no key) and grid carbon (Electricity Maps) by themselves when the cached values are older than 5 minutes. To refresh by hand, or from Windows Task Scheduler:

```
C:\xampp\php\php.exe bin\refresh-external.php
```

- Put the Electricity Maps key in `.env` as `CARBON_API_KEY`. Without it, carbon shows the sample value from `scenarios/fallback-external.json`, marked as not live.
- When an API is down, the dashboard keeps the last good value and shows its time. A dead API is retried once a minute.
- Outdoor air (US AQI, PM2.5, PM10) has no sample value on purpose: a made-up AQI would read as a real one. With no network the Eco Board says the air reading is not available.
- If the PHP error log says **SSL certificate problem**, XAMPP's PHP has no CA bundle. Download `cacert.pem` from https://curl.se/docs/caextract.html, save it as `C:\xampp\php\extras\ssl\cacert.pem`, set `curl.cainfo` to that path in `C:\xampp\php\php.ini`, and restart Apache. Do not turn certificate checks off.

## Tests

```
composer install   # the exact versions in composer.lock
vendor/bin/phpunit
```

Integration tests rebuild their own database, `ecosync_test`, never `ecosync`. See `tests/README.md`. GitHub Actions runs the same tests on pull requests to `main` that change more than documents or pictures.

## Browser tests (SCRUM-41)

Selenium tests for sign-in, the dashboard ON/OFF switch, rules and Reports live in `tests/selenium` (Python, pytest). Run them against a test database, never `ecosync`:

```
pip install -r tests/selenium/requirements.txt
php -S 127.0.0.1:8000 -t public
python -m pytest tests/selenium -v
```

Setup, settings and what the tests leave in the database are in `tests/selenium/README.md`. PHPUnit does not run them.

## Test coverage (SCRUM-40)

`composer coverage` runs PHPUnit with PCOV or Xdebug and writes the HTML report to `build/coverage/index.html`. Setup, including Xdebug on XAMPP, is in `tests/README.md`. CI uploads the same report as the `coverage-report` artifact on every run.

## Folder layout

```
public/         web root: HTML pages, assets, api/*.php
bin/            11 command-line scripts: the clock (sim-tick, live-tick), backup-database, refresh-external, demo account,
                sensor keys, the MQTT bridge, assign-space-owner, prune-readings, coverage-gate
src/            PHP classes (namespace App\): Http, Services, Repositories, Models, Exceptions, Simulation, Schedules,
                AfterHours, Comfort, Devices, Energy, Solar, External, Mail
database/       schema.sql, seed.sql, migrations/, set_password.php, uiu-building.sql (the whole campus, optional)
scenarios/      24-hour scenario CSV files (uiu-weekday, uiu-exam-week, uiu-holiday, uiu-building), fallback-external.json
tests/          Unit, Integration, Site, Support, browser, selenium, postman, a11y, rehearsal (demo dry run)
deploy/         cpanel/ (upload zip for the live host), and the set-up of a server of our own (Caddy, Mosquitto, systemd)
site/           the old showcase site with its recorded demo; CI still builds and tests it (site/ARCHITECTURE.md)
docs/           api.md, final report, user manual, diagrams, testing, audit, presentation (see Documents below)
```

## Documents

| Document | What it holds |
|---|---|
| [docs/api.md](docs/api.md) | Every feature and its API: writing an endpoint, dashboard, scenario files, simulation and rules, savings, schedules, after-hours alerts, comfort, reports, solar, readings, device states |
| [docs/upgrading.md](docs/upgrading.md) | Which migration an existing database needs |
| [docs/deploy-cpanel.md](docs/deploy-cpanel.md) | Putting the app on the live host: backup, update, restore |
| [docs/real-devices.md](docs/real-devices.md) | Sensors and smart plugs over HTTPS and MQTT |
| [docs/show-lamp.md](docs/show-lamp.md) | The real lamp for the show table: parts, wiring and steps |
| [docs/user-manual/](docs/user-manual/README.md) | How to use every page (PDF), and how to rebuild it |
| [docs/final-report.md](docs/final-report.md) | The course report: requirements, design, tests, results |
| [docs/diagrams/](docs/diagrams/README.md) | Use case, class, ER and device state diagrams, and how to render them |
| [docs/demo-script.md](docs/demo-script.md), [docs/install-checklist.md](docs/install-checklist.md) | The 5-minute demo and preparing the laptop for it |
| [docs/testing/](docs/testing) | Test cases, bug log, accessibility, user trial, live-site checks |
| [AUDIT.md](AUDIT.md) | The audit: verdict and what is still open |
| [CONTRIBUTING.md](CONTRIBUTING.md) | How the team works: branches, commits, reviews |
| [site/](site/ARCHITECTURE.md) | The old showcase site and its recorded demo |

## Coding rules

1. SQL only in `src/Repositories/`, always prepared statements with `?` placeholders.
2. Logic only in `src/Services/`. API files check the guard, read input, call a service and return JSON.
3. Validate every input on the server. Browser checks are for convenience only.
4. In JS, put user text on the page with `textContent`, never `innerHTML`.
5. No secret in Git. Keys go in `.env`.
6. One branch per task (`feat/zone-crud`), a PR into `main`, one teammate reviews, CI green before merge.
