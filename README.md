# EcoSync

[![CI](https://github.com/mahadi2002/ecosync/actions/workflows/ci.yml/badge.svg)](https://github.com/mahadi2002/ecosync/actions/workflows/ci.yml)

EcoSync is an energy-management platform for any building, office, home or society. You sign up, map your place as floors, units and rooms, add its appliances from a list with label watts, and connect sensors and smart plugs. Every place gets schedules, after-hours switch-off, comfort settings, and energy, CO2 and cost by day, week and month. On the UIU pilot building, automatic rules also switch off lights in empty rooms and move heavy loads to cleaner or sunnier hours. Its first pilot is one UIU campus floor, and the seed data, scenarios and demo are that floor; the live site also holds the whole UIU building ([docs/uiu-building.md](docs/uiu-building.md)). Each account sees only its own places. The app is live at https://ecosync.mahadihasantanmay.com. Sharing a place with others and our own hardware come after the course.
CSE 3422 Software Engineering Lab, UIU, Fall 2026, Section H.

Team: Mahadi Hasan Tanmay (team lead and project architect; frontend and backend, with input on most of the work), Rohana Akter Nisha (backend), Masud Sarrowar (frontend and backend), Nushrat Shormi (testing and documentation).

How to use it, with screenshots of every page: [docs/user-manual.md](docs/user-manual.md). The illustrated manual for users, as a PDF: [EcoSync-User-Manual.pdf](docs/user-manual/EcoSync-User-Manual.pdf).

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
   The pages are Dashboard, Rooms, Reports, Alerts, Rules, Planner and Report a problem for Users, and the
   Account panel (`users.html`) for the Super Admin and Admins, plus the lobby screen `ecoboard.html` and the phone
   check-in page `checkin.html`.

Re-running `schema.sql` drops and recreates all tables, so it also wipes the data. Run `seed.sql` again after it.

**Already have the database?** After a pull, import the new files in `database/migrations/` instead. They keep your data. Login needs `001_login_attempts.sql`, live weather and carbon need `002_external_cache_attempts.sql`, the Sprint 3 tables (rules, alerts, simulation) need `003_sprint3_tables.sql`, the savings split per rule needs `004_savings_by_rule.sql`, real devices over MQTT (SCRUM-93) need `005_device_driver.sql`, the exam-week and holiday scenarios (SCRUM-82) need `009_scenario_days.sql`, sites, floors and units above rooms (SCRUM-110) need `012_sites_floors_units.sql`, which puts every existing room under the site "UIU campus", the household appliance categories and amps entry (SCRUM-111) need `013_appliance_categories.sql`, device schedules (SCRUM-121) need `014_device_schedules.sql`, after-hours alerts that can be answered (SCRUM-122) need `015_after_hours.sql`, room temperature, CO2 and PM2.5 with comfort rules (SCRUM-123) need `016_room_climate.sql`, "something else" places in the set-up wizard (SCRUM-120) need `017_site_type_other.sql`, rooftop solar and the yearly report (SCRUM-124) need `018_site_solar.sql`, solar first, battery, grid export and the peak limit (CR-003) need `019_solar_grid.sql`, outdoor air quality on the Eco Board needs `020_external_cache_air.sql`, account roles (User, Admin, Super Admin) need
`021_account_roles.sql`, reported problems need `022_problem_reports.sql`, the account audit trail needs
`023_account_events.sql`, buildings with hundreds of rooms need `024_building_scale.sql`, changing a place's plan (CR-005)
needs `025_place_plan.sql`, and user names, confirmed emails and password reset (CR-006) need `026_account_recovery.sql`, and the notice that a problem report was answered needs `027_report_reply_notice.sql`, and announcements and the monthly budget need `028_announcements_budget.sql`. Deleting accounts needs `029_delete_account.sql`, and closing or deleting your own account needs `030_audit_fixes.sql`. The rules for empty rooms and for other places need `031_empty_room_ac_and_place_rules.sql`, and the hourly energy table needs `032_energy_hours.sql`; `033_state_log_sim_time.sql` keeps the alert check of every tick fast when the switch log is long. The audience of a message needs `034_audience_and_manager_mail.sql`, and name changes in the audit trail, the sign-in code for managers and the sign-in limit per account need `035_account_security.sql`. `037_meters_and_check_ins.sql` keeps the readings of real meters on the real clock, and which browser made a check-in; import it before the new code. The electricity prices per place type need `038_tariffs.sql`: import it before the new code. `039_signup_echoes.sql` lets sign-in give the same answer after every sign-up; import it before the new code. Import them in number order. After 021, make your UIU account the owner of the UIU campus
Space with `php bin/assign-space-owner.php <email>` (see "Roles" below).

### Demo login

`seed.sql` creates two accounts for local demos (local only: never on a shared or live database):

| Email | Password | Role |
|---|---|---|
| `superadmin@ecosync.local` | `EcoSync@2026` | Super Admin: the Account panel only |
| `uiu@ecosync.local` | `EcoSync@2026` | User that owns the UIU campus Space: the building operator |

### Roles (CR-002)

| Role | Manages | Sees |
|---|---|---|
| Super Admin (one) | Every account: Admins (add by email, remove), approvals, deactivation, reported problems | The Account panel: accounts, their counts of Spaces and rooms, reports, recent account actions. No Space data |
| Admin | User accounts: approve or reject, deactivate or reactivate, answer their reports | The same for Users only. No Space data |
| User | Their own Spaces: rooms, appliances, schedules, comfort, after-hours hours | Only their own Spaces |
| Owner of UIU campus (the UIU account) | Also the building controls: simulation clock and scenario, rules (they also act in another Space when its owner switches them on), Planner what-if, savings run | The UIU Space |

Every Space endpoint filters by owner in its query (`SpaceScope`) and answers 403 to the Super Admin and Admins.
The public Eco Board and QR check-in stay public. The demo account (CR-001) watches and switches the UIU Space
without owning it. On the live site the UIU account signs up like anyone else; then run once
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


## Scenario files

A scenario is one simulated day, read by `src/Simulation/ScenarioLoader.php`. Rows must be in time order:

```
sim_time,type,target,value
08:30,occupancy,Room 301,1
08:30,reading,AC-301,1450
```

- `occupancy`: the target is a zone name, and the value is 1 (occupied) or 0 (empty).
- `reading`: the target is a device name, and the value is the watts it draws while ON (0 to 20000).
- `carbon` (SCRUM-89): the target is `grid`, and the value is the grid carbon intensity in g CO2/kWh (0 to 1500).
- `solar` (SCRUM-89): the target is `sky`, and the value is the solar radiation in W/m² (0 to 1200).
- A `carbon` or `solar` row holds from its time until the next row of the same type. While the simulation runs,
  it wins over the live API value for the rules and the dashboard (the card then says "scenario"), so the
  carbon and solar rules fire at known times with or without internet (`src/Simulation/ScenarioLevels.php`).
  A scenario with no such rows uses the live values, as before. `uiu-weekday.csv` sets 550 g/kWh all day except
  the 17:00 to 20:00 evening peak (680 g/kWh, HIGH), and strong sun from 11:00 to 14:00 (620 W/m², HIGH).
  These values are illustrative; their sources are tracked in `docs/research-figures.md` (SCRUM-72).
- Three days ship (SCRUM-82): `uiu-weekday.csv` (id 1, the default), `uiu-exam-week.csv` (rooms busy 08:00 to 21:00,
  Lab 4 to 22:00, high carbon 18:00 to 21:00) and `uiu-holiday.csv` (only the Faculty Office used, 10:00 to 13:00;
  strong sun 11:00 to 15:00). Pick one with a reset that passes its `scenario_id`. What each day is based on:
  `docs/research-figures.md`, section "Scenario days".
- Names must match the zones and devices in the database exactly. `tests/Integration/Sprint3SchemaTest.php` checks this for `uiu-weekday.csv`, and `tests/Integration/ScenarioDaysTest.php` for the other two.

## Folder layout

```
public/         web root: HTML pages, assets, api/*.php
bin/            command-line scripts (refresh-external.php)
src/            PHP classes (namespace App\): Http, External, Models, Repositories, Services, Simulation, Exceptions
database/       schema.sql, seed.sql, migrations/, set_password.php
scenarios/      24-hour scenario CSV files (uiu-weekday, uiu-exam-week, uiu-holiday), fallback-external.json
tests/          Unit, Integration, Site, selenium, postman, rehearsal (demo dry run)
docs/           SRS and diagrams (*.mmd + *.png)
```

## Diagrams (SCRUM-14)

The use case, class, ER and device state diagrams live in `docs/diagrams/`. The Mermaid sources are the editable files, and the PNGs are rendered from them.

- Use case diagram: [`use-case.mmd`](docs/diagrams/use-case.mmd), image [`use-case.png`](docs/diagrams/use-case.png)
- Class diagram: [`class-diagram.mmd`](docs/diagrams/class-diagram.mmd), image [`class-diagram.png`](docs/diagrams/class-diagram.png)
- ER diagram: [`er-diagram.mmd`](docs/diagrams/er-diagram.mmd), image [`er-diagram.png`](docs/diagrams/er-diagram.png)
- Device states: [`device-state.mmd`](docs/diagrams/device-state.mmd), image [`device-state.png`](docs/diagrams/device-state.png)

Render each from the repo root with the pinned mermaid-cli (needs Node.js; the first run downloads a headless Chrome). `docs/diagrams/puppeteer-config.json` sets a wide viewport, so the class diagram is not scaled down to 800 px:

```
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/use-case.mmd -o docs/diagrams/use-case.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/class-diagram.mmd -o docs/diagrams/class-diagram.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/er-diagram.mmd -o docs/diagrams/er-diagram.png
npx -y @mermaid-js/mermaid-cli@12.2.0 -p docs/diagrams/puppeteer-config.json -b white -s 2 -i docs/diagrams/device-state.mmd -o docs/diagrams/device-state.png
```

On Linux without a Chrome download, add `"executablePath"` (your Chrome) and `"args": ["--no-sandbox"]` to that config.

## Coding rules

1. SQL only in `src/Repositories/`, always prepared statements with `?` placeholders.
2. Logic only in `src/Services/`. API files check the guard, read input, call a service and return JSON.
3. Validate every input on the server. Browser checks are for convenience only.
4. In JS, put user text on the page with `textContent`, never `innerHTML`.
5. No secret in Git. Keys go in `.env`.
6. One branch per task (`feat/zone-crud`), a PR into `main`, one teammate reviews, CI green before merge.

## Writing an API endpoint

Every API file starts the same way. `bootstrap.php` loads `.env`, the autoloader, the session and a JSON error handler, so a thrown `App\Exceptions\*` exception becomes the right HTTP status automatically.

```php
<?php
require __DIR__ . '/../../src/bootstrap.php';   // adjust the ../ depth

use App\Http\Guard;
use App\Http\Request;
use App\Http\Response;

Guard::method('GET', 'POST');
$user = Guard::requireLogin();                    // 401 if not logged in or not ACTIVE

if (Request::method() === 'POST') {
    Guard::requireCsrf();                         // 403 without a valid X-CSRF-Token header
    Guard::requireRole($user, 'SUPER_ADMIN');     // 403 for other roles
    $input = Request::json();
    // ... call a service ...
    Response::created($result);
}

Response::ok($data);
```

Every response is `{ "ok": true, "data": ... }` or `{ "ok": false, "error": "message" }`.

`GET api/auth/me.php` returns `{ user, csrf_token, super_admin_exists }`, with `user: null` when nobody is logged in. Postman and Selenium tests read the CSRF token from there. Login and signup need the token too.

In page JS, use `assets/js/api.js`. It sends the CSRF header on every write for you:

```js
const me = await Api.me();                        // redirects to login if the session is gone
const zones = await Api.get('api/zones.php');
await Api.post('api/zones.php', { name: 'Room 303', floor: '3', type: 'CLASSROOM' });
```

## Dashboard API (P3)

`GET api/dashboard.php` (a User; their own places only) returns:

```
{ generated_at,
  api_status: { carbon: {status, fetched_at}, weather: {status, fetched_at}, overall },   // LIVE | STALE | NO_DATA
  banner: { level, title, message, g_per_kwh },                                        // level LOW | MEDIUM | HIGH | UNKNOWN
  kpis: { grid_carbon: {g_per_kwh, level, zone},
          weather: {temperature_c, cloud_cover_pct, solar_w_m2, solar_level},
          active_load: {watts, devices_on, devices_total},                             // sum of rated_watt of ON devices
          today_carbon: {kwh, kg},
          carbon_saved: {kg, run_at} },                                                        // kg null before the first savings run
  zones: [ { id, name, floor, type, occupied, load_watts, devices: [ {id, name, category, rated_watt, safety_critical, state, override_until, ..., source, watt_source, energy_basis} ],
             site_id, site_name, floor_id, floor_name, unit_id, unit_name } ],                 // SCRUM-110, SCRUM-111
  best_window: { from, to, avg_w_m2, reason, source } | null }                         // SCRUM-85
```

**Best time to run heavy loads (SCRUM-85).** `best_window` is the 2-hour block with the most sun left today, starting at the next full hour and ending by 18:00 (`DashboardService::bestWindow`). Ties go to the earliest block. It is null when no block is left or none has any sun.
- **Simulation:** if the running scenario sets solar values, its curve is the forecast and the simulated time is "now" (`source: "scenario"`). On the UIU weekday this gives 11:00 to 13:00 at 620 W/m².
- **Otherwise:** the forecast is Open-Meteo's hourly `shortwave_radiation`. It comes from the same weather call (`hourly`, `forecast_days=1`), is kept in the cached payload as `forecast: [{hour, solar_w_m2}]` with the same 5-minute cache, and gives `source: "api"`.
- **Offline:** `scenarios/fallback-external.json` has an illustrative December curve for Dhaka.

Carbon levels: LOW below 400 g/kWh, MEDIUM from 400, HIGH from 600. A source is LIVE when its `external_cache` row has `ok = 1` and is at most 10 minutes old, otherwise STALE with its last value.

The dashboard reads `external_cache.payload` as the API sent it: Electricity Maps `{ "zone": "BD", "carbonIntensity": 642 }` and Open-Meteo `{ "current": { "temperature_2m": 24.1, "cloud_cover": 35, "shortwave_radiation": 410 } }`. Flat keys (`carbon_intensity`, `temperature_2m` at the top) also work.

`POST api/devices/toggle.php?id=` with `{ "state": "ON" | "OFF" }` (the place's owner) switches a device, sets `override_until` to now + `override_minutes`, and logs a MANUAL row in `device_state_log`. It is refused for a device in somebody else's place, and returns 409 when the state changed in the meantime. Asking for the current state changes nothing. `POST api/devices/hand-back.php?id=` (the same people) ends that hour early: it clears `override_until`, leaves the state as it is and logs a MANUAL row with the reason "Given back to the rules"; 409 for a safety-critical device.

Unit tests for this live in `tests/Unit/` (namespace `Tests\Unit`) and run with the rest of the suite (`vendor/bin/phpunit`).

## Eco Board leaderboard (SCRUM-86)

The lobby Eco Board (`ecoboard.html`, `GET api/public/ecoboard.php`) shows the greenest rooms today as `leaderboard`: the top three zones by kWh per occupied hour, lowest first. Today is the simulated day, and only the part up to the simulated clock counts. A zone's kWh is the sum of its devices' `energy_readings` (SUM(watts) / 60000), and its occupied time is the minutes in `occupancy_log` where it was occupied. Zones with under 60 occupied minutes are not ranked; ties go by zone name. The board shows zone names and scores only, never device names. The maths is `EcoBoardService::rankGreenest()`, and `DashboardRepository::kwhByZone()` and `occupiedMinutesByZone()` run one query each for all zones.

## Simulation API (SCRUM-29)

The page that runs the simulation calls `POST /api/simulation/tick.php` once a second while it plays. Only one tab should do this; other screens read `GET /api/simulation/control.php`.

On shared hosting (SCRUM-138, `docs/deploy-cpanel.md`) the cron job `php bin/sim-tick.php`, every minute, keeps a playing day moving when no dashboard is open: it calls the same `tick()` but counts up to 2 real minutes (`SimulationEngine::MAX_REAL_SECONDS_PER_CRON_TICK`) instead of 5 seconds. Time is counted from the last tick of either, so cron and open dashboards never count a second twice. Paused, day over or `APP_MODE=live`: it changes nothing.

| Call | Body | Does |
|---|---|---|
| `GET /api/simulation/control.php` | | Current clock, speed, occupancy |
| `POST /api/simulation/control.php` | `{"action":"play"}` / `{"action":"pause"}` | Start or stop the clock |
| | `{"action":"speed","speed":60}` | 1, 10 or 60 |
| | `{"action":"step","minutes":15}` | Move forward 1 to 240 simulated minutes |
| | `{"action":"reset","scenario_id":1}` | Back to 00:00, paused, clears that day's replay data (QR check-ins stay); `scenario_id` is optional |
| `POST /api/simulation/tick.php` | | Advance by real seconds x speed (at most 5 real seconds per tick), apply the CSV rows due, run the rules |

The dashboard's simulation panel (SCRUM-31, `assets/js/simulation.js`) has Play/Pause, 1x/10x/60x, Step 15 min and Reset. While the clock runs it ticks once a second and reloads the dashboard after any tick that applied scenario rows or rule decisions; zone badges follow the simulated occupancy.

Every response has `sim_time`, `speed`, `running`, `day_over`, `occupancy` (zone name to true/false), `events` (rows applied in this call) and `rule_decisions`. Readings are stored only for devices that are ON. Rules plug in through `App\Simulation\RuleRunner`: `SimulationEngineFactory` passes the `RuleEngine` (SCRUM-26), which runs the enabled rules from the Rules page after every tick. A rule that tries to switch off a safety-critical device is refused and raises a SAFETY_BLOCKED alert. The rules read grid carbon and solar from the scenario's `carbon` and `solar` rows when it has them (see Scenario files), otherwise from the live APIs.

### The rules and their order

Rules run after every tick in `priority` order, lowest number first. The first rule that wants a device owns it for that run, so a later rule cannot undo it. Safety comes first, and a manual switch beats every rule for `override_minutes`.

| # | Rule | When | Then |
|---|---|---|---|
| 1 | Pause EV chargers at high carbon | carbon 600 g or more | pause the EV chargers |
| 2 | Raise AC setpoint at high carbon | carbon 600 g or more | raise each running AC from 24 to 26 °C, once |
| 2 | Keep peak grid use under the limit (CR-003) | peak hours and grid import above the place's limit | pause the EV chargers |
| 3 | Lights off in empty zones | zone empty for 30 min | switch the lights off |
| 4 | Start delayed heavy loads at high solar | solar 500 W/m² or more | restart paused or throttled loads |
| 5 | Lights on when a zone fills (SCRUM-77) | zone in use | switch back on the lights a rule switched off |
| 6 | Resume EV chargers when carbon is normal (SCRUM-90) | carbon LOW or MEDIUM | restart the chargers a rule paused |
| 7 | Restore AC setpoint when carbon is normal (SCRUM-90) | carbon LOW or MEDIUM | put back to 24 °C the setpoints a rule raised |
| 8 | AC on when an occupied room is hot (SCRUM-90) | zone in use and 28 °C or more outside | switch on the zone's ACs |
| 9 | Run EV chargers on surplus solar (CR-003) | own surplus solar covers 80% of a charger | restart the chargers a rule paused |
| 10 | AC off in empty zones | zone empty for 30 min | switch the zone's ACs off, except in a room with a running server rack |
| 11 | AC back on when a zone fills | zone in use | switch back on the ACs a rule switched off |

- **Saving rules (1 to 4 and 10) and comfort rules (5 to 8 and 11).** The first ones wait at the higher numbers, so a saving rule wins when both want the same device; 10 and 11 never want the same room, because one acts on empty rooms and the other on rooms in use.
- **What comfort rules undo.** They only undo what a rule did (the device's last change is a RULE row), never a person's change.
- **Unknown carbon.** With no carbon data, the carbon is not "normal", so nothing is restarted on a guess.
- **Temperature.** Rule 8 uses the outdoor temperature from the weather API, standing in for a room sensor.
- **Savings split.** A comfort rule's effect is netted into the saving rule that changed the same device (`StateTrackingRunner`).
- **Seeding.** New installs get the rules from `seed.sql`; existing databases from migrations `008_rule5_lights_on.sql`, `010_comfort_rules.sql`, `019_solar_grid.sql` and `031_empty_room_ac_and_place_rules.sql`.

**Scenario picker (SCRUM-84).** For the UIU account, the simulation panel has a "Kind of day" dropdown (the scenarios from `GET /api/scenarios.php`). Picking another day asks to confirm, then sends `reset` with its `scenario_id`: the clock goes back to 00:00, pauses, and the day replays that scenario. With one scenario the dropdown is shown but disabled.

## Sites, floors and units (SCRUM-110)

Rooms (zones) sit in places above them: a **site** (type `HOME`, `FLAT`, `OFFICE_BUILDING`, `OFFICE_FLOOR`, `SOCIETY` or `CAMPUS`) has **floors**, a floor has **units** (`OFFICE`, `FLAT`, `SHOP`, `LAB`, `COMMON_AREA` or `OTHER`), and every room belongs to one unit. The UIU floor is the first site, "UIU campus", with the floors "Floor 0", "Floor 3" and "Floor 4" and one unit per floor named like the floor. The dashboard shows the rooms under their floor and unit headings.

| Call | Body | Who |
|---|---|---|
| `GET /api/sites.php` | | Anyone logged in: every site with its `floors` and their `units`, plus `is_default` and `can_manage` |
| `POST /api/sites.php` | `{name, type}` | Any active user; that user becomes the site's creator (`created_by`) |
| `PUT /api/sites.php?id=N` | `{name, type?}` | The place's owner |
| `DELETE /api/sites.php?id=N` | | Same; only a site with no floors and no rooms (409 otherwise). The default site is never deleted |
| `POST /api/floors.php` | `{site_id, label, sort_order?}` | Same; `sort_order` defaults to one above the top floor |
| `PUT` / `DELETE /api/floors.php?id=N` | `{label?, sort_order?}` | Same; delete only without units |
| `POST /api/units.php` | `{floor_id, name, type?}` | Same; `type` defaults to `OTHER` |
| `PUT` / `DELETE /api/units.php?id=N` | `{name?, type?}` | Same; delete only without rooms |

Somebody else's id gets the same 404 as one that does not exist, managers get 403, every write needs the CSRF token, and the demo account changes nothing. A floor label is unique in its site and a unit name in its floor (409).

**Rooms.** `POST /api/zones.php` also takes `unit_id`; the floor number is then optional and defaults to the floor's `sort_order`. Rooms are added, changed and deleted by the owner of their place only. In the default site (the UIU campus), a room sent with only a floor number goes to the unit "Floor N" (made if missing). Moving a room into or out of the default site (a `unit_id` of another site) is for the Super Admin only; a move between two other sites needs the right to change both. Room names are unique **per site**, so two sites can each have a "Room 1"; the same name twice in one site is a 409. `GET /api/zones.php` and the dashboard add `site_id`, `site_name`, `floor_id`, `floor_name`, `unit_id` and `unit_name` to every room and keep all the old fields.

**How the database keeps it right.** MySQL cannot put a unique key across a join, so `zones` stores `site_id` next to `unit_id` with `UNIQUE (site_id, name)`. `floors` and `units` store the site id too, and composite foreign keys (`units (floor_id, site_id)` to `floors`, `zones (unit_id, site_id)` to `units`) refuse a room whose site differs from its unit's.

**The simulation.** The scenario files name rooms and devices of the default site (the lowest site id, "UIU campus"), so the simulation looks names up only inside that site (`SiteRepository::DEFAULT_SITE_SQL`). A room called "Room 301" in another site gets no scenario rows. Limiting what each tenant can see is not built yet.

## Set up a place (SCRUM-112)

A new user describes their place in a guided wizard, `setup.html`, one step per screen: the type of place (home, flat, office floor, office building, society or something else), its name and floors, its units and rooms, the appliances in each room, and a summary. A home or a flat skips the floors and units: it is saved as one floor, "Main floor", with one unit named after the place. Nothing is saved until **Save my place** on the summary.

**SCRUM-120.** A home or flat is the **whole home** or **one room** (`scope`: `WHOLE`, the default, or `ROOM`). One room skips the rooms step and saves exactly one site, floor, unit and room, named like the place. **Something else** is site type `OTHER` with the user's own word for it in `type_label` (1 to 50 characters, for example "Mosque"), set up with floors and units like an office building; the dashboard heading shows "Central Mosque · Mosque". Migration `017_site_type_other.sql` adds both. Each appliance row has a **Find an appliance** box that narrows its list as you type, by the appliance's English name (the catalogue has 93 items; names are English only).

**When it opens.** After logging in, an active user who is not the Super Admin, is not the demo account and has created no site yet goes to the wizard instead of the dashboard. **Skip for now** goes to the dashboard, and that browser remembers it for the next login. The dashboard has a **Set up a place** button for adding another place later. The demo account can walk through the wizard (with **Try with a sample flat**) but cannot save.

**Appliances.** Each row picks an item from the appliance catalogue (`GET /api/appliances.php`), with how many, the watts (filled with the typical value; type the W from the rating sticker if you can) and the hours a day it runs. A label that shows only amps can be entered as amps instead: the watts are 220 x A and marked estimated. A count above 1 makes that many devices, numbered "Ceiling fan 1", "Ceiling fan 2"; the hours are used only for the estimate.

**Estimate.** kWh a day = watts x hours x count / 1000, so a 75 W fan for 8 hours a day is 0.6 kWh. A month is 30 days, and the bill uses the flat price of the kind of place, from the `tariffs` table. The same arithmetic is in `public/assets/js/estimate.js` (the summary) and `App\Devices\EnergyEstimate` (the answer after saving).

| Call | Body | Who |
|---|---|---|
| `GET /api/setup.php` | | Anyone logged in: `needs_setup`, `can_save`, `tariffs` (place type to its flat BDT per kWh), `days_per_month`, the types and the limits |
| `POST /api/setup.php` | `{type, name, scope?, rooms: [...]}` for `HOME` and `FLAT`, `{type: "OTHER", type_label, name, floors: [...]}` for something else, `{type, name, floors: [{label, units: [{name, type, rooms: [...]}]}]}` for the others | Any active user except the demo account (403); 201 with the site, the counts and the estimate |

A room is `{name, type, appliances: [{appliance_key, name?, count, hours, rated_watt? or amps?}]}`. The server checks everything before it writes anything: names are required (the place and units up to 100 characters, floors up to 50, appliance names up to 90), counts 1 to 50, hours 0 to 24, watts 1 to 20000, at most 50 floors, 50 units a floor, 30 rooms a unit, 30 appliance rows a room and 500 devices in one save. An office floor has exactly one floor. Floor labels must differ in the place, unit names on a floor and room names in a unit (400). A room name used in more than one unit gets the unit's name after it, "Bedroom (Flat 2A)", because room names are unique per site. The save runs `SiteService`, `ZoneService` and `DeviceService` inside one transaction (`App\Services\SetupService`), so a failure half way leaves no rows.

**Devices in your own site.** As with rooms, devices follow their place: its owner adds, edits and deletes them, and everyone else is refused. Switching a device ON or OFF by hand (`POST api/devices/toggle.php`) follows the same rule as editing it: any admin in the default site, only the creator and the Super Admin in another site.

**Sensors.** The summary's **Connect sensors** opens **Connect a sensor** on the Rooms page, where every owner makes keys for their own devices and rooms.

**Browser test.** `node tests/browser/setup-wizard.mjs http://127.0.0.1:8090/` (Playwright with Chromium) signs up and approves a new account, walks the wizard at 390 px in light and dark theme, checks the 0.6 kWh fan and saves the sample flat.

## QR check-in (SCRUM-32)

Each room's QR code holds `checkin.html?token=<qr_token>` (the 32-character `zones.qr_token`, made on import). The page works on a phone with no login.

| Call | Body | Does |
|---|---|---|
| `GET /api/occupancy.php?token=...` | | The room's `name`, `floor` and `occupied` (from `occupancy_log` at the simulated time, as the dashboard shows it), and `leave`: `ANY` for who may switch the room's devices, `OWN` for a browser with its own check-in, else null |
| `POST /api/occupancy.php` | `{"token":"...","occupied":true}` | Marks the room in use (anybody with the code) or, with `false`, empty (SEC-02): who may switch its devices always can; any other browser ends only its own check-in, and the room stays in use while another check-in of the last 12 hours, the sensor or the scenario says so; else 403. Sets `zones.occupied` and writes an `occupancy_log` row with source `QR` at the simulated time |

A wrong or unknown token is a 404 with the same message, and the zone id is never sent to the phone. POST needs the `X-CSRF-Token` from `GET /api/auth/me.php`, which `api.js` sends. The owner of the place prints the codes on the Rooms page: **QR code** for one room, **Print all codes** for a floor (six to an A4 page). The browser draws them with the vendored qrcode-generator (MIT, `public/assets/vendor/qrcode`). **New QR code** there, or `PATCH api/zones.php?id=N` with `{"action": "new_qr"}`, replaces the token, and the old code stops working at once (owner only).

## Browser tests (SCRUM-41)

Selenium tests for sign-in, the dashboard ON/OFF switch, rules and Reports live in `tests/selenium` (Python, pytest). Run them against a test database, never `ecosync`:

```
pip install -r tests/selenium/requirements.txt
php -S 127.0.0.1:8000 -t public
python -m pytest tests/selenium -v
```

Setup, settings and what the tests leave in the database are in `tests/selenium/README.md`. PHPUnit does not run them.

## Savings report (SCRUM-36)

FR-16: replays the scenario day twice, with automation off (baseline, `NoRules`) and with the rules on, and compares the energy. `src/Services/SavingsCalculator.php` does the run; `src/Simulation/EnergyIntegrator.php` turns readings into kWh.

| Call | Who | Does |
|---|---|---|
| `POST /api/savings/run.php` | the building operator | Runs both replays (a second or less), stores a `savings_runs` row, returns it with 201 |
| `GET /api/savings.php` | Users; the runs only for the building operator | `{ automation_available, latest, runs }`, the last 10 runs, newest first; each run has `by_rule` |

A run returns `baseline_kwh`, `automated_kwh`, `saved_kwh`, `co2_saved_kg` (each saved kWh at the grid carbon the scenario sets for its hour; `carbon_factor_kg_per_kwh`, 0.55, where it sets none) and `bdt_saved` (each kWh saved at its place's price in that hour) with `price_note` (that price in words), plus `automation_available` and `rule_decisions`. It is refused with 409 while the simulation plays or while another run is going.

How a run works:

- Both replays start at 00:00 with every device ON and no manual override, and step through the day 15 minutes at a time; the rules run after each step.
- A reading counts from its time until that device's next reading or midnight. OFF and PAUSED draw nothing; a device that goes ON again draws its last reading. THROTTLED (EV chargers only) counts as half.
- Afterwards the device states and overrides, the clock, and the day's readings and scenario occupancy are put back as they were. Rule log rows written during the replays are removed, since those decisions never happened.

`SavingsCalculatorFactory` passes the `RuleEngine` to the automated replay. On the seeded `uiu-weekday.csv` day with the 12 seeded rules (the two CR-003 rules do not act in a replay), a run saves 43.21 kWh, 25.73 kg CO2 and BDT 615.65 (204.33 kWh baseline, 140.72 automated). The other 20.40 kWh are EV charging held back by rule 1: `held_back` in the API, never part of `saved_kwh`, because the car leaves with less charge (`SavingsCalculator::savedAndHeldBack`). The baseline is the recorded day with every device on all day: nobody switches anything off by hand. CO2 is counted at the grid carbon the scenario sets at each moment (680 g/kWh from 17:00 to 20:00), so an evening saving weighs more than a noon one; the `carbon_factor_kg_per_kwh` setting is used only where the scenario sets no carbon. Money works the same way: BDT 11.32 per kWh, and 15.72 from 17:00 to 23:00, the campus's class (see **Prices**). A run keeps the money and the price it was counted at. Runs from before migration 038 were counted at BDT 8 all day; they are not counted again, because the hours of their saving were not stored, and the Reports page names their price.

**Prices.** One table, `tariffs`, has the price of each place type's customer class, with its date and source (BERC order 2026/22, June 2026): a flat, an off-peak and a peak price. `App\Energy\Prices` is the only code that reads it, for the savings, the reports, the planner, the Energy flow, the net bill, the set-up estimate and the Eco Board. The peak hours (`peak_start`, `peak_end`) and the price of solar sold (`export_rate_bdt_per_kwh`, 6) are settings. A home has one stated average, BDT 8.00: the real slabs run from 5.26 to 17.35 with the month's use. The prices are the energy charge only, without demand charge, meter rent and VAT. To change a price, change its row in `tariffs`. The Reports page has the **Run savings comparison** button for the Super Admin.

**Saving per rule (SCRUM-78).** Each run also stores `by_rule` (`savings_runs.by_rule`, migration `004_savings_by_rule.sql`): `{ rules: [{rule_id, name, decisions, kwh, kg, bdt}], combined }`, biggest saving first. A device's saving (baseline kWh minus automated kWh) belongs to the rule that changed it during the automated replay. An AC that two rules changed at different times (switched off in an empty room, set warmer at high carbon) is split by time between them (`EnergyIntegrator::savedByRule`). What cannot be told apart goes to `combined`, shown as "Combined effects", so the rows always add up to the total. On the seeded weekday, the split of the 63.61 kWh between the replays is: "AC off in empty zones" 33.82 kWh, "Pause EV chargers at high carbon" 20.40 kWh, "Lights off in empty zones" 8.40 kWh and "Raise AC setpoint at high carbon" 0.98 kWh (`docs/final-report.md` §6). Runs stored before this change have `by_rule: null`, and the Reports page says the split is not available for them.

The dashboard's carbon-saved card (`kpis.carbon_saved`) now shows `{ kg, run_at }` of the latest run, and `kg: null` before the first run.

### What-if API (SCRUM-83)

What a chosen set of rules would save on a chosen scenario day, before anyone turns them on. It is the same two replays as a savings run, with only the chosen rules in the rules-on replay (enabled or not), on the chosen scenario. Nothing is stored, and everything is put back afterwards.

| Call | Who | Does |
|---|---|---|
| `POST /api/savings/whatif.php` | the building operator | Body `{ "rule_ids": [1, 3], "scenario": "uiu-weekday.csv" }`. Returns 200 with `{ baseline_kwh, automated_kwh, saved_kwh, kg, bdt, by_rule, scenario: { id, name, file } }` |

- `rule_ids`: a list of 0 to 100 ids of existing rules. An empty list saves nothing.
- `scenario`: a `csv_path` stored in the `scenarios` table, exactly. The table is the allowlist, so a path such as `../../etc/passwd` is refused.
- `by_rule` has the same shape as a savings run's.
- Errors: 400 for bad `rule_ids` or an unknown scenario; 409 while the simulation plays or another savings run or what-if is going (they share one lock); 401 logged out; 403 for any other account or without the CSRF token.
- Only the UIU account may call it, for the Planner page (SCRUM-84). The public demo account may not: for a second or two the replays use the shared simulation.
- `GET /api/scenarios.php` lists the scenarios as `[{id, name, file}]`, for the pickers.

**Planner page (SCRUM-84).** `planner.html` and `planner.js` build on this API:
- Tick rules, pick a kind of day and click **Compare**. The page shows the kWh, kg CO2 and BDT saved, the split per rule (chart and table), and how it compares with the rules that are on now (a second what-if, kept per scenario).
- **Turn these rules on** (the UIU account only) PATCHes each rule that changes, after a confirm dialog that lists the changes.
- The rule sentences come from `assets/js/rule-words.js`, shared with the Rules page.
- In the online demo, `demo-api.js` answers from recorded what-ifs: all rules, no rule, or one rule alone, per scenario.
- It takes about a second on the seeded weekday.

## Anomaly alerts (SCRUM-91)

Besides the fixed-threshold alerts, `AlertService::scan()` raises **ANOMALY** (WARNING) when a device behaves unlike its own normal use. There is at most one per device per simulated day, read or not. Safety-critical devices never raise one.

- **Overnight:** ON and drawing power between 23:00 and 06:00 while its zone has been empty for an hour or more, for example "Projector-301 has been on overnight in an empty room (Room 301)". EV chargers, fridges and freezers are left out, since running overnight is normal for them, and so is a device at 0 W.
- **Spike:** its last 3 readings are all above 1.5 times its usual watts for this hour, for example "AC-Lab4 is drawing 2.2 kW, usually 1.4 kW at this hour". The usual value is the median of each day's average for that hour over the 7 days before. With no earlier day (a single simulated day) there is no spike check.
- **Cost:** two queries for all devices per scan (`AlertRepository::hourlyBaseline()` and `latestReadings()`).
- **Where it shows:** migration `011_anomaly_alert.sql` adds the type, and the Alerts page labels it "Unusual use".

## Weekly report (SCRUM-92)

A one-page summary of one ISO week, for the facility manager to print or save as PDF. `src/Services/WeeklyReportService.php` builds it; the SQL is in `src/Repositories/WeeklyReportRepository.php`. The page is `weekly.html` (linked from Reports as "Weekly summary") with a week picker and a **Print or save as PDF** button; the print styles in `app.css` hide the menu and buttons and fit the report on one A4 page.

| Call | Who | Does |
|---|---|---|
| `GET /api/reports/weekly.php?week=2026-W52` | Users, their own places | The report for that week. Without `week`, the week of the simulated day (`sim_state.sim_time`, else today in Asia/Dhaka). 401 logged out, 405 for other methods, 400 for a bad week |

The week is `YYYY-Www`, years 2020 to 2100, weeks 01 to 53 (a week 53 must exist in that year), and runs Monday 00:00 to Sunday 23:59:59 of simulated time. The answer has `totals` (kWh = SUM(watts) / 60000, kg CO2 from the setting `carbon_factor_kg_per_kwh`, BDT at each place's price in the hour of use) and `price_note`, `days` (7 entries, zero-filled), `busiest_day`, `savings` (`latest`: the newest savings comparison of all, whatever the week, with its `by_rule` split, or `null`; runs are stamped with the real clock, so they cannot be matched to a simulated week) and `alerts` (`total` and `by_type` for alerts whose `sim_time` is in the week).

## Device schedules (SCRUM-121)

A device can switch on and off at set times on chosen days, or from dusk to dawn. On the Dashboard, each device has a **Schedule** link (**Edit schedule** once it has one) that opens a short form: the days, the on time and the off time (a set time, **At dusk** or **At dawn**), and whether the schedule is on. The Rooms page lists every schedule under **Device schedules**. A device has at most one schedule, with up to 5 times: **Add another time** gives each its own days, on time and off time (API: `more`, a list of `{days, on_at, off_at}`; stored in `more_times`).

**What a schedule does.** On a chosen day the device is kept ON from the on time to the off time (its window). An off time at or before the on time ends the next morning, so DUSK to DAWN runs through the night and belongs to the day it started on. Inside the window the schedule says what the state should be (not only "switch at 18:00"), so a jump of the simulated clock past the on time still ends with the device on. At the end of the window it switches the device off **once**, unless the device was changed after the window ended. Outside its windows the schedule has no say: the rules and people decide, so a classroom light on DUSK to DAWN still comes on when a class fills the room in the day. Each schedule keeps `handled_until` (simulated time), so every window's switch-off acts once, and a window that ended before the schedule was saved never switches anything off.

**Every tick.** In the simulation and in live mode, each tick runs the schedules first and then the rules (`App\Simulation\SchedulesThenRules`, built in `SimulationEngineFactory::create`). A schedule switches through `DeviceStateMachine` and `DeviceStateRepository::changeState`, as the rules do, so every change is logged (source `SCHEDULE`, with the simulated time) and shows in Live activity as "Schedule changed Lamp: OFF to ON". Then:

- **Manual change wins for 60 minutes.** A device switched by hand has `override_until` set (60 minutes, `override_minutes` in settings); the schedule leaves it alone until then and then puts the scheduled state back. Switched off by hand at 19:00 inside an 18:00 to 23:00 schedule, a lamp stays off until 20:00 and then comes back on. Switched on by hand outside the window, it stays on.
- **Safety first.** The state machine never lets a schedule switch a safety-critical device off, and the API does not let one have a schedule at all (400).
- **Schedules and rules do not fight.** While a schedule keeps a device on, no rule switches it OFF (`RuleEngine`'s `keptOn`), so an outdoor light on DUSK to DAWN stays on in an "empty" zone. Other rule actions still apply inside the window: at high carbon a scheduled EV charger is still paused (rule 1) and resumed (rule 6), and an AC's setpoint is still raised. "Lights on when a zone fills" brings back a light that a rule **or a schedule** switched off; one a person switched off stays off.
- A paused or throttled EV charger is left to the rules. The savings replay and the what-if planner run the rules alone, so schedules are not part of the saving.

**Dusk and dawn** are sunset and sunrise at the site, worked out by PHP's `date_sun_info()` from `LAT` and `LON` in `.env` (`App\Schedules\SunTimes`). It needs no network, works offline and for any simulated date; in Dhaka on 21 December it gives 06:34 and 17:17. (The ticket suggested the Open-Meteo daily forecast with a fixed Dhaka table when offline; the calculation gives the same times without either.)

**Who.** A User sees the schedules of their own places. Only the owner of the device's place adds, changes or deletes one (`SiteService::canManage`). The demo account cannot change schedules.

| Call | Body | Who |
|---|---|---|
| `GET /api/schedules.php` | Optional `?site_id=` or `?device_id=` | Anyone logged in: `{schedules, sun: {date, dawn, dusk}, can_manage_sites}`; `sun` is for the simulated day |
| `PUT /api/schedules.php?device_id=N` | `{"days": ["MON", "FRI"], "on_at": "18:00" \| "DUSK" \| "DAWN", "off_at": ..., "enabled": true}` | The place's owner: 200 with the saved schedule (creates or replaces); 400 bad input or a safety-critical device; 404 unknown device, or somebody else's |
| `DELETE /api/schedules.php?id=N` | | The same; 404 unknown schedule |

Tests: `tests/Unit/ScheduleWindowTest.php` (the windows, overnight and days, dusk and dawn), `tests/Integration/ScheduleRunnerTest.php` (the three acceptance cases, safety, the tick and the rules, a dusk-to-dawn light coming on for a class, a scheduled EV charger paused at high carbon, and each switch-off acting once), `ScheduleServiceTest.php`, `SchedulesApiTest.php` and `Migration014Test.php`.

## After-hours alerts: Keep on or Turn off (SCRUM-122)

Outside working hours EcoSync asks about every device that is still ON (FR-14's `AFTER_HOURS` alert), and the answer is one tap. A one-line banner at the top of every app page says how many are unanswered; **Show them** opens the list, each with **Turn off**, **Keep on** until a time, and **Until tomorrow**. The list is open on the Alerts page, and the choice to show or hide it is kept for the browser tab, so many alerts at night never push a page down. The page checks every minute, and with the browser's permission (the banner's link asks) it also shows a browser notification for a new one while the page is open. A notification for a closed page (web push) is future work. The Alerts page shows what happened to each: kept on until when and by whom, turned off by whom, switched off because nobody answered, or no longer needed.

**Each tick** (simulation and live), `AlertService::scan` hands the after-hours part to `App\Services\AfterHoursService::tick`:

1. An unanswered alert whose device is no longer ON, or whose place is back in working hours, is closed as no longer needed.
2. An unanswered alert past its deadline switches its device off, **only if the device is marked** "switch off if nobody answers". It goes through the state machine as source `AFTER_HOURS`, is logged with the simulated time, and shows in Live activity as "After hours: nobody answered, so Lights-301 was switched off". A safety-critical device is never switched off and cannot be marked.
3. Every ON device that is not safety-critical, at a place that is after hours, gets one alert. It gets none while it has an unanswered one, or while someone chose to keep it on. A marked device's alert has a deadline: now plus the place's wait (default 30 minutes; 0 means never). A device marked after its alert came gets the deadline then: the wait starts when it was marked.

**Answers.** **Turn off** is a normal manual switch (`DeviceToggleService`), so the log names the person, and the rules leave the device alone for the override time. **Keep on** keeps the device on until the chosen time (a time already past today means tomorrow) or until working hours next begin. After that, if it is still on, a new alert appears. For a device on the UIU campus, anyone who sees alerts (Super Admin, Admin) may answer, as for switching it. For a device in a place a user set up, only that user and the Super Admin may answer, as for changing its devices, and the banner shows each person only the alerts they may answer. The Alerts page names who answered only to someone who may answer that alert; for a place they do not manage it shows what happened without the name. The demo account may not answer.

**Working hours per place.** The settings hold the defaults: `working_hours_start` 09:00, `working_hours_end` 18:00, `working_days` (every day, so the UIU pilot works as before) and `after_hours_grace_minutes` 30. On the Rooms page, **After hours** sets a place's own start, end, working days and wait (`site_hours`), with up to 4 **other hours** that have their own days (a break in the day, or other hours on Friday), and ticks the devices that may be switched off. Only the place's owner can change them. A day that is not a working day is after hours all day. An end before the start is a shift past midnight that belongs to the day it started on. A default start equal to the default end (which would never be after hours) falls back to 09:00 to 18:00; a place's own hours cannot be saved that way.

**One pass at a time.** The after-hours pass takes a database lock, so two dashboards ticking at once cannot raise two alerts for one device. If a device still has a second open alert, or someone chose Keep on for it, the extra alert is closed, so another alert's deadline never switches off a device that was kept on.

**One answer per alert.** An answer, or the pass that switches a device off because nobody answered, first claims the alert (it closes only if it is still unanswered) and only then switches the device. So when two people answer at once, the second gets 409 and only one switch happens. If the switch is refused, the alert goes back to unanswered and can be answered again.

**Reset starts clean.** The simulated clock stops at 23:59:59 and Reset goes back to 00:00, so a deadline or a Keep on past midnight would never be reached. Reset therefore closes the unanswered after-hours alerts as no longer needed and ends every Keep on at 00:00, and the replay asks again. Live mode has no reset, and the savings report's replays leave the alerts alone.

**A device on by its schedule is left alone.** A device that its schedule (SCRUM-121) wants ON at that moment, such as a light from dusk to dawn, is on after hours on purpose: it gets no after-hours alert, and the after-hours timer never switches it off.

**Nothing is switched off on its own until a device is marked.** Every device starts unmarked, including the 13 seeded UIU devices, so the pilot, the demo script and the recorded demo behave as before. They get the alerts, but nothing goes off by itself.

| Call | Body | Who |
|---|---|---|
| `GET /api/after-hours.php` | | Users: the unanswered after-hours alerts the viewer may answer, newest first (`id`, `device`, `zone`, `site`, `message`, `sim_time`, `deadline`, `auto_off`) |
| `POST /api/after-hours.php` | `{"alert_id": 12, "action": "TURN_OFF"}` or `{"alert_id": 12, "action": "KEEP_ON", "until": "21:00" \| "TOMORROW"}` | Users, not the demo account; 404 for an alert of someone else's place; 409 when it was already answered or is no longer needed |
| `GET /api/after-hours.php?site_id=N` | | Users: the place's hours (its own or the defaults, `own_hours`), `can_manage`, and its devices with `auto_off_after_hours` |
| `PUT /api/after-hours.php?site_id=N` | `{"work_start": "09:00", "work_end": "17:00", "work_days": ["SUN", "MON", "TUE", "WED", "THU"], "grace_minutes": 30}` | The place's owner |
| `PUT /api/after-hours.php?device_id=N` | `{"auto_off": true}` | The same; 400 for a safety-critical device |

Migration `015_after_hours.sql` adds `site_hours`, `devices.auto_off_after_hours`, the answer columns on `alerts` (`action_status`, `deadline`, `keep_until`, `answered_by`, `answered_at`), the `AFTER_HOURS` change source (added to whatever sources the database already has) and the two settings. Tests: `tests/Unit/WorkingHoursTest.php`, `tests/Integration/AfterHoursServiceTest.php` (the three acceptance cases, resolving, per-place hours, permissions, the engine tick), `AfterHoursKeepOnTest.php`, `AfterHoursFollowupsTest.php` (reset, answer claimed before the switch, names on the Alerts page), `AfterHoursApiTest.php` and `Migration015Test.php`.

## Room temperature, CO2 and PM2.5, and comfort rules (SCRUM-123)

**Readings.** A zone's sensor key now also takes the room's climate through `POST api/readings.php`: `{"zone": "Room 301", "temperature_c": 27.4, "co2_ppm": 1350, "pm25": 12.5, "at"?: ...}`. Any of them, with or without `occupied`; at least one value. Out of range is a 400: temperature -20 to 60 °C, CO2 250 to 10000 ppm, PM2.5 0 to 1000 µg/m³ (200 °C is refused). Scenario files take the same values as rows `HH:MM,temperature,Room 301,27.5`, `HH:MM,co2,Room 301,1250` and `HH:MM,pm25,Room 301,12`. `uiu-weekday.csv` now has the four rooms' temperature and CO2 through the day. The temperatures stay between 24 and 28 °C, so no comfort rule acts on the pilot day and the savings figures are unchanged. CO2 rises in the occupied classrooms in the morning, which shows the warning.

Each reading is a row in `climate_readings` at its simulated time (like `occupancy_log`). The value that counts is the latest at or before the clock, while it is at most an hour old. A Reset and the savings replay clear the scenario's rows the way they clear its occupancy.

**On the dashboard** each room card shows its temperature, CO2 and PM2.5. When CO2 is over `co2_high_ppm` (1000) the card says "CO2 high: open a window"; when PM2.5 is over `pm25_high` (35) it says "Dusty air: keep windows shut".

**Comfort rules** (`App\Comfort\ComfortRunner`) run on every tick after the schedules and before the rules, for each room with a fresh temperature and comfort on:

- **Occupied and above the hot threshold** (`comfort_hot_c`, 29 °C): its fans (`FAN`) go on. At 2 °C hotter its ACs (`HVAC`) go on too.
- **Occupied and below the cold threshold** (`comfort_cold_c`, 18 °C): its heaters go on. `HEATER` is a new device category; the appliance list files "Room heater" and "Oil-filled heater" under it (an aquarium or water heater is not a room heater and stays `OTHER`).
- **Backing off:** what a comfort rule switched on goes off again once the reading is 1 °C back inside the threshold, the room is empty, or there has been no reading for an hour. A device a person or a rule switched is never switched off by comfort.
- **Limits:** nothing is switched on in an empty room. A manual change still wins for 60 minutes. A device a schedule owns at that moment is left to the schedule. The rules skip the devices comfort is running. Every change goes through the state machine (a safety-critical device is never switched off) and is logged as source `COMFORT` with the reason. Live activity says, for example, "Comfort: Room 301 is 31.0 °C, above 29.0 °C, so Fan-301 was switched on".

The savings replay and the what-if planner run the rules alone, so comfort is not part of the saving. Smoke and fire are out of scope: they need certified standalone alarms.

**Thresholds per room.** The Rooms page's **Room comfort** section lists every room with its latest readings, and sets its own "cool above" and "heat below" (5 to 45 °C, at least 3 °C apart) or turns comfort off for it (`zone_comfort`). Only the place's owner can change them; on the UIU campus that is the UIU account.

| Call | Body | Who |
|---|---|---|
| `GET /api/comfort.php` | | Anyone logged in: `{defaults: {hot_c, cold_c}, zones: [{id, name, site, own, hot_c, cold_c, enabled, climate, can_manage}]}` |
| `PUT /api/comfort.php?zone_id=N` | `{"hot_c": 28, "cold_c": 17, "enabled": true}` | The place's owner |

Migration `016_room_climate.sql` adds `climate_readings`, `zone_comfort`, the `HEATER` category, the `COMFORT` source with `device_state_log.reason`, and the settings `comfort_hot_c`, `comfort_cold_c`, `co2_high_ppm` and `pm25_high`. The category and source are appended to whatever the database already has. Tests: `tests/Integration/ComfortRunnerTest.php` (the acceptance cases: fan at 31 °C with the reason in the feed, heater at 15 °C; also backing off, the manual override, per-room thresholds, schedules and the engine tick), `ClimateApiTest.php` (200 °C is a 400; the dashboard warning; permissions), `Migration016Test.php` and `ScenarioLoaderTest`.

## Monthly report (SCRUM-111)

The same report for a whole month, on `monthly.html` (linked from the weekly summary and from Reports). `src/Services/MonthlyReportService.php` builds it on `WeeklyReportService::period()`, the calculation the weekly report uses, so a week inside the month shows the same kWh on both pages.

| Call | Who | Does |
|---|---|---|
| `GET /api/reports/monthly.php?month=2026-12` | Users, their own places | The report for that month. Without `month`, the month of the simulated day. 401 logged out, 405 for other methods, 400 for a bad month |

The month is `YYYY-MM`, years 2020 to 2100, and runs from the 1st 00:00 to the last day 23:59:59 of simulated time. The answer has the weekly report's `totals`, `savings` and `alerts`, plus `days` (every day of the month, zero-filled), `weeks` (one row per ISO week, counting only its days in this month, with kWh, kg CO2 and BDT) and `busiest_day`. The total is the sum of the days and of the weeks.

Both reports also have `by_device` (kWh per device, biggest first) and `energy_basis` (`measured_kwh` and `estimated_kwh`). A device's energy is **measured** when its sensor last reported inside the period (or within 10 minutes after it), and **estimated** otherwise, because a label's watts are a maximum. Only the sensor's last report is kept, so an older period of a device whose sensor still reports reads as estimated: it errs on the side of "estimated". The dashboard marks each device the same way in `energy_basis`, against the last 10 minutes.

## Solar and yearly report (SCRUM-124)

A place can have rooftop solar. Its size in kW (and an optional battery in kWh) is set in the set-up wizard's summary step ("Rooftop solar (kW, optional)") or later on the Rooms page under **Rooftop solar**. Only the place's owner can change it. Existing databases need `database/migrations/018_site_solar.sql`, which adds `sites.solar_kw`, `sites.battery_kwh` and the tables `site_solar_readings` and `solar_radiation_hours`.

`GET api/energy.php` (any logged-in user, CR-003) returns each place's energy flow for the simulated day so far: `now` (solar, load, solar used, battery in and out and the part it buys, export, import in kW, battery charge), `totals` (kWh: solar, load, solar used, battery in and out, export, import, import in the peak, the peak grid draw in kW, the share of solar kept on site and of the load covered without the grid), `money` (BDT bought, sold, net) and kWh per hour. The clock writes one `site_energy_minutes` row per place per minute; `docs/CR-003-solar-grid.md` describes the dispatch (with the battery's top-up from the grid before the peak), the two rules and the settings `peak_start`, `peak_end` and `export_rate_bdt_per_kwh`.

**Estimate.** Solar power (kW) = size (kW) x radiation (W/m²) / 1000 x 0.75 (`App\Solar\SolarMath::PERFORMANCE_RATIO`, the usual PV "performance ratio" for losses from heat, dust, wiring and the inverter). A 2 kW system at 600 W/m² gives 2 x 0.6 x 0.75 = 0.9 kW. The radiation is the one the dashboard shows: the running scenario's `solar` rows, else Open-Meteo's `shortwave_radiation`.

**Measured.** An inverter can post its own watts to `api/solar-readings.php` (see docs/real-devices.md). A reading from the last 10 minutes makes the dashboard's figures **measured** (the same window as `EnergyBasis`). In the reports, each reading counts until the next, for at most 10 minutes; a span that crosses an hour (or a month) is split between the two. Within an hour, the minutes the readings cover use them and the rest of the hour gets the estimate pro rata (an inverter posting every 15 minutes covers 40 minutes; the other 20 are estimated). An hour partly covered adds to both `measured_kwh` and `estimated_kwh`, so its month is `mixed`. Inverter readings are stored on the real clock, like `api/readings.php`, so they line up with the reports' hours only in live mode (`APP_MODE=live`); in simulation mode they land on the real date, not the simulated day.

**Dashboard.** A **Solar** panel appears when a place has a size or inverter readings: solar now, used from solar, and taken from the grid (the place's active load, the rated watts of its devices that are ON, minus solar, never below 0), each marked measured or estimated. Used from solar and taken from the grid count as measured only when the solar is measured and every device that is on has a sensor reporting.

**Reports.** The monthly report has a `solar` block (`sites` and `totals`): solar kWh, grid kWh avoided (solar used on the place, directly or from its battery; solar sent back to the grid is not counted). A day in `site_energy_minutes` gives the Energy flow card's own figures (`App\Energy\FlowDays`); any other day goes through the same battery model from its hours. The block also has BDT saved (at the place's price in the hour the solar was used), kg CO2 avoided (at `carbon_factor_kg_per_kwh`), and `measured_kwh`, `estimated_kwh` and `basis` (`measured`, `estimated` or `mixed`). The estimate for past hours uses `solar_radiation_hours`, which `GET api/solar.php` (every dashboard reload) and `bin/live-tick.php` fill in: a scenario's whole curve up to the clock, in live mode the weather forecast's earlier hours, otherwise only the current hour's value. Weather is saved only when its last fetch worked, it is at most an hour old and it is for today's date; stale, failed or fallback weather saves nothing. A Reset removes the hours the clock has not passed again. Hours that were never seen have no estimate.

**Net bill.** The weekly, monthly and yearly reports have a `net` block next to `totals`: `bdt` (grid bought at the normal and the peak price, minus solar sold, the Energy flow card's sum for each day), the kWh and BDT bought and sold, `days_recorded` and `days_missing` (days with energy but no flow data, counted at the cost of their energy). `bdt` is null when no day has flow data. A place without solar or a battery pays for all its energy at its place's price. The monthly budget compares with the net bill when there is one.

**Hourly sums.** The reports read `device_energy_hours` (migration 032), the minute readings added up per device and hour, written together with the readings (`EnergyHoursRepository`). In live mode `bin/live-tick.php` removes minute readings older than `READINGS_KEEP_DAYS` (8, the least the alerts need) once their hours are added up, two hours of readings per tick; the reports keep their figures (`ReadingsGrowthTest`). `php bin/prune-readings.php` does all of it at once. In simulation mode `bin/sim-tick.php` does the same for the places on the real clock; nothing of UIU's simulated day is removed. Readings of real meters (`meter_readings`) are kept for 60 days. A sensor reading that arrives after the clock has written its minute corrects the hour in the report, but not that minute's solar and grid split, so the net bill can differ slightly from the total.

The yearly report (`yearly.html`, linked from Reports, the weekly and the monthly summary) lists the twelve months of a year. Each row is that month's monthly report (`YearlyReportService` calls `MonthlyReportService::report()` for each month), and every yearly total, energy and solar, is the sum of the month rows.

| Call | Who | Does |
|---|---|---|
| `GET /api/solar.php` | Anyone logged in | `{radiation_w_m2, radiation_source, performance_ratio, sites: [{site_id, name, can_manage, solar_kw, battery_kwh, last_reading_at, now}]}`; `now` is null for a place with no size and no readings, else `{solar_kw, solar_basis, load_kw, used_from_solar_kw, grid_kw, flow_basis}` |
| `PATCH /api/sites.php?id=N` | The place's owner, not the demo account | `{"solar_kw": 3.5, "battery_kwh": 5}`; a key left out keeps its value; empty, null or 0 means none; 0 to 5000 each, else 400 |
| `POST /api/setup.php` | As before | Takes an optional `solar_kw` |
| `GET /api/reports/yearly.php?year=2026` | Users, their own places | `{year, totals, energy_basis, carbon_factor_kg_per_kwh, carbon_factor_varies, price_note, months: [{month, kwh, co2_kg, bdt, solar}], solar: {totals, sites}}`; the factor is the months' common value, or null with `carbon_factor_varies: true` (the page then says "varies by month"). Without `year`, the year of the simulated day; 400 for a bad year |

Tests: `tests/Unit/SolarMathTest.php` (the 2 kW at 600 W/m² case, readings, the battery, the dashboard figures), `tests/Integration/SolarReportTest.php` (estimated and measured months, the battery, the radiation history, and yearly totals equal to the sum of the monthly reports), `SolarFollowupsTest.php` (partly covered hours, readings split across hours and months, stale weather, the watts limit, the yearly rates), `SolarApiTest.php` and `Migration018Test.php`.

## Appliances and label watts (SCRUM-111)

Devices have ten categories: `HVAC`, `LIGHTING`, `EV_CHARGER`, `IT_LOAD`, and for homes and offices `FAN`, `REFRIGERATION`, `ENTERTAINMENT`, `KITCHEN`, `WATER_PUMP` and `OTHER` (`App\Devices\DeviceCategories`, migration `013_appliance_categories.sql`). The rules act on a category by name, so the new ones are left alone: lights off in empty zones still switches off `LIGHTING` only, and the AC rules act on `HVAC` only. The overnight anomaly check leaves out fridges and freezers as it does EV chargers.

`GET /api/appliances.php` (any logged-in user, read-only) returns the appliance catalogue in `src/Devices/appliance-catalogue.json`: common Bangladeshi household and office items, each with a typical label wattage, a hint on where to find the real number, and `auto_off_safe`. The wattages are typical and rounded, not measured.

`POST /api/devices.php` takes the watts in one of three ways, and `devices.watt_source` records which:

- `rated_watt`: the W printed on the label (`LABEL`).
- `amps`: for a label that shows only A, the watts are 220 x A, rounded (`AMPS_ESTIMATE`). 0.5 A is saved as 110 W. It is rough for motors such as fans, pumps and fridges.
- neither, with `appliance_key`: the catalogue's typical watts (`TYPICAL`).

`appliance_key` also fills in the name and category when they are left out. An entry with `auto_off_safe: false` (fridge, freezer, water pump, medical equipment and a few more) makes the new device safety-critical, so no rule switches it off. The place's owner can turn that off, by sending `safety_critical: false`. A new device starts OFF, except a safety-critical one (from the catalogue or set by the Super Admin), which starts ON.

## Real devices (SCRUM-93)

The same rules can switch a real smart plug over MQTT. Set `devices.driver = 'mqtt'` for a device and EcoSync publishes `cmnd/ecosync-<id>/POWER` `ON` or `OFF` to the broker in `.env` (`MQTT_HOST`, `MQTT_PORT`) after each saved state change. The database stays the truth, a failed publish raises a `DEVICE_UNREACHABLE` alert instead of undoing anything, and a safety-critical device is never sent OFF. Needs migration `005_device_driver.sql` and `mosquitto_pub`. How to try it with a local broker, the Tasmota mapping and what is not done (broker auth and TLS): [docs/real-devices.md](docs/real-devices.md).

## Live mode, sensors and the demo account (CR-001)

The same app runs on the lab laptop and, once the project's server is set up, as the live site. `.env` decides:

| Setting | Lab laptop (default) | Live server |
|---|---|---|
| `APP_MODE` | `simulation`: the dashboard plays the scenario day | `live`: the real clock; cron runs `php bin/live-tick.php` every minute |
| `READINGS_KEEP_DAYS` | the same, but never UIU's simulated day | days of minute readings to keep (8); `bin/live-tick.php` removes older ones |
| `DEMO_EMAIL` | empty: no demo button | the demo account's email; set it up once with `php bin/create-demo-account.php`, reset it nightly with `php bin/demo-reset.php` |

**Two clocks ([CR-007](docs/CR-007-two-clocks.md)).** In simulation mode only the UIU building plays the scenario day (`sim_state.id = 1`). Every other place follows the real time (`id = 2`), which nobody can play or reset; `bin/sim-tick.php` and an open dashboard move it once a minute. Where this README says "simulated time", it means the clock of the place.

In live mode nobody can play, pause, step or reset the clock (409), and only the UIU account can control the simulation in either mode (403 for others). Devices whose sensor reported in the last 10 minutes show a **Sensor** tag on the dashboard. The scenario's rows skip a device with a meter, also when it is silent: no energy is counted for it until it reports again. The rest follow the simulated day. In simulation mode a meter in the UIU building is counted on the real clock, apart from the simulated day (`meter_readings`, `MeterRepository`), and shown per device as **Measured today, real time**; in every other place it counts in the totals, the rules and the reports. A sensor that goes quiet raises one `SENSOR_SILENT` warning.

### Readings API

`POST api/readings.php`, authenticated by the sensor's own key (no login, no CSRF):

```
Authorization: Bearer esk_...          (or X-Sensor-Key: esk_... where a server strips Authorization)
{"device": "AC-301", "watts": 1480, "at": "2027-01-05T09:30:00+06:00"}   a device key
{"zone": "Room 301", "occupied": true}                                    a zone key
```

| Answer | When |
|---|---|
| 200 `{target, stored_at}` | stored; watts go in the minute they fall in, replacing a reading already there |
| 400 | bad JSON, watts outside 0 to 3 × rated, `at` not ISO 8601 with an offset, more than 1 minute ahead or 1 hour old |
| 401 | no key, unknown or revoked key, a key for another device or zone (also: the old name after a rename), or the owner's account is not active |
| 413 | body over 2 KB |
| 429 | over 60 readings a minute for this key (`Retry-After: 60`) |

Keys: the owner of a place creates them on the Rooms page (**Connect a sensor**), or whoever runs the server with `php bin/sensor-key.php create device "AC-301" [--place=ID]`, and sees each one once; only its SHA-256 is stored. A key is tied to one device or room by its id. `GET api/sensor-keys.php` lists the signed-in owner's keys, `POST {"device_id": 12}` or `{"zone_id": 3}` creates one (`{"device": name}` and `{"zone": name}` work while only one of the owner's places uses the name), `DELETE ?id=N` revokes one. Somebody else's device or room answers 400, somebody else's key 404. At most 100 working keys an account (409) and 30 new ones an hour (429); accounts that own no place, the demo and Admins make none.

### MQTT bridge and the live server

`bin/mqtt-bridge.php` stores readings that sensors publish to `ecosync/place-<id>/<device>/watts` and `ecosync/place-<id>/<room>/occupied` (docs/real-devices.md). A live server can be set up with `deploy/setup-server.sh` and run by `site/SERVER.md` (not deployed: no free Oracle capacity, see CR-001): Caddy (HTTPS and headers), PHP-FPM, MariaDB, Mosquitto, the cron jobs and the bridge under systemd.

### Demo account

`GET api/auth/demo.php` says whether this server has one; `POST` (with the CSRF token) signs it in, no password. It is a User with three more limits: it cannot add or change zones and devices, cannot switch a device with a real driver, and cannot control the clock. The role checks and the safety rule apply as for anyone. Every page shows a demo banner while it is signed in, and `bin/demo-reset.php` puts the devices back each night through the logged state change (QR check-ins are kept: they may be real).

## Test coverage (SCRUM-40)

`composer coverage` runs PHPUnit with PCOV or Xdebug and writes the HTML report to `build/coverage/index.html`. Setup, including Xdebug on XAMPP, is in `tests/README.md`. CI uploads the same report as the `coverage-report` artifact on every run.

## Device state machine (SCRUM-13)

`App\Services\DeviceStateMachine` decides every device state change (NFR-03, NFR-04). THROTTLED and PAUSED exist for EV chargers only.

| Change | Allowed source |
| --- | --- |
| OFF to ON | MANUAL, RULE |
| ON to OFF | MANUAL, RULE |
| ON to THROTTLED or PAUSED | RULE, EV chargers only |
| THROTTLED or PAUSED to ON | RULE only |
| THROTTLED or PAUSED to OFF | MANUAL only |

Everything else is refused: same state to same state, THROTTLED to PAUSED and back, any SCENARIO source, unknown values, and THROTTLED or PAUSED for any other category. A RULE can never move a safety-critical device to anything but ON (NFR-03). Manual switch-off of safety-critical devices is for the owner of the place, after a confirmation (`DeviceToggleService`).

A refusal throws a 409 and writes one line to the PHP error log, for example `EcoSync: refused state change device #4 Hall light ON->PAUSED by RULE: A LIGHTING device cannot be PAUSED`. Counting those lines measures NFR-04.
