# Security and live-mode checks (SCRUM-103)

Run on 19 December 2026 on a fresh install of `main` at commit `f2dc242`: a new database loaded from `schema.sql`
and `seed.sql`, `.env` with `APP_MODE=live` and `DEMO_EMAIL=demo@ecosync.local`, the demo account made with
`php bin/create-demo-account.php`, and the app served on the laptop with `php -S 127.0.0.1:8095 -t public`
(PHP 8.3.6, MariaDB). There is no live server (Jira comment, 19 Dec), so this pass covers the app in live mode on the
laptop and the Cloudflare Pages showcase site.

All requests were made with `curl` and a cookie jar. `$B` is `http://127.0.0.1:8095`. `$T` is the CSRF token read
from `GET $B/api/auth/me.php` (or from the login or demo sign-in answer) in the same cookie jar. The sensor keys were
made with `php bin/sensor-key.php create device "AC-301"` and `... "AC-302"` and are written below as `$KEY_301` and
`$KEY_302`; their values are not recorded anywhere. The new Super Admin password in P1 was a random throwaway and is
not recorded either.

## Results

26 checks: 25 passed (P2 after its fix in SCRUM-108, S2 after SCRUM-106 added HSTS), 1 left for a person.

| ID | Check | Command or steps | Expected | Actual | Pass/Fail |
|---|---|---|---|---|---|
| D1 | Demo account signs in | `POST $B/api/auth/demo.php` with `X-CSRF-Token: $T`, body `{}` | 200, role ADMIN | 200, `"email":"demo@ecosync.local","role":"ADMIN"` | Pass |
| D2 | Demo cannot reach Users | As demo: `GET api/users.php`; `PATCH api/users.php?id=1` `{"status":"INACTIVE"}` | 403 | 403 and 403, "You are not allowed to do this" | Pass |
| D3 | Demo cannot write rules | As demo: `POST api/rules.php`, `PUT api/rules.php?id=1`, `PATCH api/rules.php?id=1` `{"enabled":false}` | 403 | 403 each, "Only Super Admin can change rules." | Pass |
| D4 | Demo cannot control the simulation | As demo: `POST api/simulation/control.php` `{"action":"pause"}` and `{"action":"reset"}` | 403 | 403 each, "You are not allowed to do this" | Pass |
| D5 | Demo cannot add or change zones | As demo: `POST api/zones.php`, `PUT api/zones.php?id=1`, `DELETE api/zones.php?id=1` | 403 | 403 each, "The demo account cannot add or change zones and devices" | Pass |
| D6 | Demo cannot add or change devices | As demo: `POST api/devices.php`, `PUT api/devices.php?id=1`, `DELETE api/devices.php?id=1` | 403 | 403 each, same message as D5 | Pass |
| D7 | Demo cannot run a what-if | As demo: `POST api/savings/whatif.php` `{"rule_ids":[1],"scenario":"uiu-weekday.csv"}` | 403 | 403, "The demo account cannot run a what-if" | Pass |
| D8 | Demo cannot switch a real device | Set `devices.driver='mqtt'` on Projector-301 (id 3) in the test database; as demo `POST api/devices/toggle.php?id=3` `{"state":"ON"}`; then the same on Lights-301 (id 2, simulated) `{"state":"OFF"}`; driver set back to NULL after | 403 for the real device, 200 for the simulated one | 403 "The demo account cannot switch real devices"; 200 for Lights-301 | Pass |
| D9 | Demo cannot reach sensor keys or a savings run | As demo: `GET api/sensor-keys.php`; `POST api/savings/run.php` | 403 | 403 and 403 (demo `GET api/dashboard.php` gave 200 as a control) | Pass |
| R1 | Reading with no key | `POST $B/api/readings.php -d '{"device":"AC-301","watts":1000}'` | 401 | 401, "Send a sensor key: Authorization: Bearer esk_..." | Pass |
| R2 | Reading with a wrong key | Same with `Authorization: Bearer esk_wrong...` (bad format), then with a well-formed random `esk_` + 64 hex key | 401 | 401 "Send a sensor key..." and 401 "Unknown or revoked sensor key" | Pass |
| R3 | Reading with another device's key | `Authorization: Bearer $KEY_302`, body for AC-301 | 401 | 401, "This key is not for that device" | Pass |
| R4 | Reading with a revoked key | As Super Admin `DELETE api/sensor-keys.php?id=1` (200), then a reading with `$KEY_301` | 401 | 401, "Unknown or revoked sensor key" | Pass |
| R5 | Body over 2 KB | `Authorization: Bearer $KEY_301`, a 2141-byte JSON body | 413 (README); the ticket said 400 | 413, "A reading is at most 2 KB". The code and README use 413, the right status for a body that is too large; the ticket text should say 413 | Pass |
| R6 | Over 60 readings a minute | After a 65 s pause, 62 valid readings with `$KEY_302` in a loop, counted with `uniq -c` | 60 × 200, then 429 with `Retry-After: 60` | 60 × 200, 2 × 429; headers `Retry-After: 60`, "At most 60 readings a minute per sensor" | Pass |
| R7 | Valid reading (control) | `Authorization: Bearer $KEY_301`, and again as `X-Sensor-Key: $KEY_301` | 200 | 200 each, `{"target":"AC-301","stored_at":...}` | Pass |
| P1 | Seeded Super Admin password stops working after a change | `php database/set_password.php superadmin@ecosync.local` (it reads the new password from the prompt), then log in with `EcoSync@2026`, then with the new password | Old: 401; new: 200 | Old: 401 "Invalid email or password"; new: 200 | Pass |
| P2 | A session opened with the old password ends after the change | Log in as Super Admin before P1 (cookie jar `sa.jar`), run P1, then `GET api/users.php` with `sa.jar` | 401 (common practice; not written in the SRS) | Before the fix: 200 (the old session kept working). After SCRUM-108, rerun 19 Dec on a local copy: 401 "Please log in" | Pass (fixed in SCRUM-108) |
| L1 | Login lockout after 5 failed logins | 7 logins as `superadmin@ecosync.local` with a wrong password, then 1 with the right one | 401 × 5, then 429 | 401 × 5; tries 6 and 7: 429, `Retry-After: 900`, "Too many login attempts. Try again in 15 minutes"; the right password was also refused with 429 | Pass |
| L2 | API without a session | No cookie: `GET` dashboard, zones, users, rules, sensor-keys, simulation/control; `POST savings/whatif.php` | 401 | 401 for all 7, "Please log in" | Pass |
| L3 | A write without the CSRF token | As Super Admin: `PATCH api/rules.php?id=1` with no `X-CSRF-Token`, then with `X-CSRF-Token: 0000`; `POST api/zones.php` with none; `POST api/auth/login.php` with none (fresh jar) | 403 | 403 for all 4, "Your form expired. Reload the page and try again" | Pass |
| M1 | Live mode: nobody plays the clock | As Super Admin: `POST api/simulation/control.php` `{"action":"play"}` | 409 (README) | 409, "The clock follows real time in live mode..." | Pass |
| S1 | Showcase site security headers (config) | Read `site/SiteBuilder.php` (`HEADERS`), `site/build.php` and `.github/workflows/site.yml`; built with `php site/build.php --out=<tmp>` and read the generated `_headers` | CSP, nosniff and a referrer policy for every path | `_headers` for `/*`: `Content-Security-Policy: default-src 'self'; img-src 'self' data:; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`. No `Strict-Transport-Security` or `Permissions-Policy` line | Pass |
| S2 | Showcase site HTTPS-only behaviour | `curl -sI http://ecosync.mahadihasantanmay.com/` and `curl -sI https://ecosync.mahadihasantanmay.com/`, after SCRUM-106 added HSTS to `_headers` | HTTP goes to HTTPS; HSTS sent | 19 Dec, after the production deploy: HTTP 301 to `https://ecosync.mahadihasantanmay.com/`; HTTPS 200 with `strict-transport-security: max-age=31536000` | Pass |
| S3 | Showcase site loads | WebFetch `https://ecosync.mahadihasantanmay.com/` | The home page | Loaded: title "EcoSync: carbon-aware building management", nav Home, How it works, Live demo, FAQ, Docs | Pass |
| S4 | securityheaders.com grade | Paste `https://ecosync.mahadihasantanmay.com/` into https://securityheaders.com/ (tick "Hide results" and "Follow redirects") | No missing CSP or nosniff | Not run: no browser here | Left for a person |

## Still to do by a person

- **securityheaders.com run (S4).** Needs a browser. Paste `https://ecosync.mahadihasantanmay.com/` into
  https://securityheaders.com/ and record the grade and the headers it lists. Expect it to report a missing
  Permissions-Policy header (not verified), since `_headers` does not set one. HSTS and the HTTP to HTTPS redirect
  are now checked (S2).
- **Device run on phones (SCRUM-71).** Needs two or more real phones (Android Chrome, iPhone Safari) and the laptop.
  Follow [device-matrix.md](device-matrix.md): the showcase site, the demo and the QR check-in page on each phone, and
  the NFR-02 stopwatch timing on the laptop.
- **Accessibility audit (SCRUM-81) on the new pages.** Needs a browser with axe DevTools and a keyboard-only pass.
  Run [accessibility.md](accessibility.md) on the pages added since the last audit (Planner, Alerts with anomaly
  alerts, the demo banner and the Sensor keys panel on Zones) and add the results there.

## Other notes from this run

- **Live mode on the laptop needs the minute job.** Until `php bin/live-tick.php` ran, the clock stayed at the seed
  date (21 Dec 2026 00:00), so D8's manual switch got `override_until` 21 Dec 01:00. One run of `live-tick.php` moved
  the clock to the real time. On a Windows laptop in live mode this needs a Task Scheduler job every minute (the
  README describes cron on a server only).
- **Seed rows and the database time zone.** The app sets the session time zone to Dhaka, but rows written by
  `seed.sql` through the `mysql` client take the server's zone. Here MariaDB ran on UTC, so the seeded Super Admin's
  `created_at` reads 6 hours behind the demo account's. On XAMPP set to Dhaka time this does not show.
- **site.yml comment.** The deploy job's comment says a push to `main` goes live; the code (and `site/DEPLOY.md`) send
  a push to the preview and only a manual "production" run to the live site. The code is right; the comment is not.
