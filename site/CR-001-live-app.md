# Change request CR-001: a live, fully working EcoSync at ecosync.mahadihasantanmay.com

Date: 2026-12-18 · Status: **approved by Mahadi on 2026-12-18; amended 2026-12-19: no live server (see below)** (G2: this CR and the design). Still to come: G3 (Oracle account, Mahadi only) and G4 (DNS switch)
Affects: ADR-5 (static showcase site), site/PLAYBOOK.md decision 2 and the non-goals in site/PRD.md, the app's deployment, the design (Mono Yellow "grid to home" mockup)

## Update, 2026-12-22: the app is live on shared hosting

Since 22 December 2026 `ecosync.mahadihasantanmay.com` runs the real PHP app on cPanel shared hosting (`docs/final-report.md` ADR-6, `docs/deploy-cpanel.md`). This replaces the hosting outcome of the amendment below.

## Amendment, 2026-12-19: no live server

Oracle Always Free had no capacity in the Mumbai home region (both free shapes, A1.Flex and E2.1.Micro, returned "Out of capacity"), and Mahadi decided to skip the live server instead of paying or running the app from a laptop through a tunnel. So:

- `ecosync.mahadihasantanmay.com` stays the static showcase on Cloudflare Pages, with the recorded demo (ADR-5 stands; ADR-6 is not deployed).
- Tasks 1 (server, SCRUM-97) and 8 (DNS switch, SCRUM-104) are dropped. Task 7 (SCRUM-103) tests the app on the laptop and the Pages site instead.
- Tasks 2-6 are done and stay in the app: live mode, sensor keys and readings API, MQTT bridge, demo account, redesign. They run on the team's laptop for the final demo.
- `deploy/` and `site/SERVER.md` stay as an unused kit for anyone who hosts the app later.

## What changed

The site plan approved at G1 on 2026-12-17 was **direction A**: a static showcase on Cloudflare Pages whose demo replays a recorded day in the browser. A live app online was left for later ("direction B", PLAYBOOK interview row 2 and 3).

Mahadi now wants direction B: the website **is** the live, fully working EcoSync. It runs all the time, needs only data from sensors (meters, smart plugs, room sensors) to manage the floor, and anyone can try it with a demo account. The design also changes: a "grid to home" scene (pylons, power lines, meter, building, EV charger) behind the home page, and a sign-in page with a "Continue with the demo account" button. The mockup is the Design canvas "EcoSync website redesign: grid to home".

Decisions taken in the Q&A on 2026-12-18:

| Question | Answer |
|---|---|
| Where the app runs | Oracle Cloud Always Free VM |
| Address | One address for both: `ecosync.mahadihasantanmay.com` becomes the live app, showcase pages included |
| Sensor data | A mix: HTTPS readings with a key per device first, an MQTT listener second, and the simulated day for every device without a sensor |
| Demo account | Operator role, one button, reset every night |

## What the in-depth check found

What the current code already gives a live app, and what it lacks. Each gap is a task below.

| Area | Today | Gap for a live site |
|---|---|---|
| Hosting | Runs on one laptop (XAMPP); the site is static | A server that is always on, with HTTPS |
| Sensor data | No endpoint receives readings. Watts, occupancy and rule timing come only from the scenario CSV through `api/simulation/tick.php` | `POST api/readings.php` with device keys; an MQTT listener; per-device "sensor or simulated" |
| Clock | The simulated clock moves only while a browser page calls `tick.php` once a second | A live mode on the real clock, driven by a server job every minute, so rules run with nobody watching |
| Shared state | One simulation for everyone; **any logged-in user can Play, Pause or Reset it** (`api/simulation/control.php` checks login only) | Only the Super Admin controls the simulation; the demo account cannot |
| Demo account | None; the static demo has a built-in "Demo visitor" | A real Operator account, a one-click sign-in, a nightly reset to a snapshot |
| Default password | The seeded Super Admin password `EcoSync@2026` is printed in README.md | A new strong password on the server, set with `database/set_password.php`, never committed |
| Security already in place | Prepared statements, CSRF on every write, HttpOnly + SameSite session cookie (Secure on HTTPS), login limit (5 per email, 30 per IP in 15 min), safety rule in one state machine | Add HTTPS-only headers (HSTS, CSP, frame-ancestors) to the app, a firewall, automatic security updates, nightly backups |
| Outside data | Open-Meteo and Electricity Maps from the backend, 5-minute cache, offline fallback | Works as is on a server (outbound HTTPS) |
| Device control | `MqttDriver` publishes commands with `mosquitto_pub` (SCRUM-93) | Mosquitto on the VM; the same broker carries sensor readings in |

## Options

| Option | What it means | Effort | Risk | Monthly cost |
|---|---|---|---|---|
| Keep + workaround | Stay static; apply only the new design | 1-2 days | None, but no real data and no real logins | $0 |
| Partial: Render free + TiDB | Docker PHP on Render, MySQL-compatible TiDB Starter | 5-7 days | Sleeps after 15 min (about 1 min to wake), no free scheduled jobs or workers, so no live clock and no MQTT; SQL compatibility to prove | $0 |
| **Full: Oracle Always Free VM** | One Ampere A1 VM (Arm, up to 4 cores and 24 GB free) with Caddy (HTTPS), PHP-FPM, MariaDB, Mosquitto and cron; Cloudflare DNS in front | 6-8 days | Server upkeep (updates, backups); a card is needed to open the account (not charged); one server, so if it is down the site is down | $0 |

**Recommended and chosen: the Oracle VM.** It is the only free option that is always on, runs scheduled jobs and MQTT, and uses the same PHP and MariaDB as the lab laptop, so no SQL changes. The risk of "one address, one server" is covered by the Cloudflare Pages copy kept as a fallback (Rollback, below).

## Target architecture

```
browsers, and sensors over HTTPS                       sensors over MQTT
   |  POST /api/readings.php (Bearer device key)          |  ecosync/<device>/watts, user + password per device
   v                                                      |  (Cloudflare's proxy carries only web traffic, so MQTT uses a
Cloudflare DNS + proxy (free TLS at the edge,             |   DNS-only record to the VM and the VM's own Let's Encrypt
hides the VM's IP)                                        |   certificate on port 8883)
   |                                                      v
Oracle VM (Ubuntu, Arm)  ── firewall: 80/443 from Cloudflare only, 8883 for MQTT over TLS, SSH by key only
   ├─ Caddy: HTTPS, security headers, serves public/ and the showcase pages
   ├─ PHP-FPM 8.x: the EcoSync app (public/api/*.php → services → repositories)
   ├─ MariaDB: schema, seed, migrations 001-006+
   ├─ Mosquitto (MQTT over TLS) + ecosync-mqtt-bridge (systemd): readings in → the same ReadingService; MqttDriver commands out
   └─ cron: live tick every minute (rules on the real clock), demo reset at 03:00, nightly backup at 03:30
```

Browsers, sensors and the bridge all go through the same services, so the rule engine, the state machine and the safety rule stay the single source of truth.

### How data flows in live mode

1. A reading arrives: `POST api/readings.php` `{"device":"AC-301","watts":1480,"at":"..."}` with the device's key, or an MQTT message on `ecosync/AC-301/watts`. Occupancy sensors post `{"zone":"Room 301","occupied":true}`.
2. `ReadingService` checks the key (stored hashed, like passwords), the device, the value range (0 to 3 × rated watts) and the time (not in the future, not older than 1 hour); then stores an `energy_readings` row and updates the device's last-seen time. Bad input → 400, wrong key → 401, more than 60 a minute per device → 429.
3. Every minute cron runs `bin/live-tick.php`: the rule engine runs on the real clock for every device, using sensor data where a device has it and the simulated day where it does not. Decisions go through `DeviceStateMachine` as today, then through the device's driver (simulated, or MQTT to the real plug).
4. The dashboard, alerts, Eco Board and reports read the same tables they read today.

A device shows "sensor" or "simulated" on the dashboard. A sensor silent for 10 minutes raises an alert, and the device falls back to the simulated day until it reports again.

### The demo account

- `demo@...` (address set on the server), role Admin/Operator, password not secret: the sign-in page's "Continue with the demo account" button signs it in.
- It can watch, switch normal devices and check in to rooms. It cannot change rules, users or the simulation clock (control.php becomes Super Admin only), and the safety rule blocks it from safety-critical devices as for any Operator.
- At 03:00 every night a job restores the demo floor (devices, overrides, check-ins, alerts read state) from a snapshot. Readings from real sensors are kept.
- Its own login limit is higher (it is shared), and failed logins on it are not counted against the IP limit.

### One address for both

`ecosync.mahadihasantanmay.com` points to the VM through Cloudflare (proxied). The showcase pages (home, how it works, FAQ, docs, progress) move into the app and get the new design. The recorded demo becomes unnecessary on the live site (the real app is there), but the Pages project stays deployed at `ecosync-site.pages.dev` as the fallback.

## Data migration plan

1. **Backup:** there is no production data yet: the live database starts from `schema.sql`, `seed.sql` and every migration. From day one, `mysqldump` runs nightly to the VM's disk and to Oracle Object Storage (Always Free), keeping 14 days. One restore into a scratch database is tested before launch (sre runbook).
2. **Move:** create the VM → install packages → clone `main` → set `.env` on the server → import schema, seed and migrations → set a new Super Admin password → create the demo account → smoke-test on the VM's own test address → switch DNS (G4).
3. **Check:** the automated dry run (`tests/rehearsal/dry-run.mjs`) against the VM, the site smoke checks, a reading posted with a test key shows on the dashboard within a minute, and a demo sign-in cannot reach `control.php` (403).

## Rollback

- **Site down or broken after the switch:** in Cloudflare DNS, point `ecosync.mahadihasantanmay.com` back to the Pages project (one record; takes effect in minutes because the record is proxied). The static site and its recorded demo are still deployed there. Data on the VM is untouched.
- **Bad release on the VM:** `git checkout <previous tag>` on the VM and reload PHP-FPM; database migrations are forward-only and tested on a copy first.
- Rollback triggers: login or the dashboard fails, error rate clearly up, pages blank or slow (over 3 s), sensors rejected.

## Status (18 December 2026)

| Ticket | State |
|---|---|
| SCRUM-98 live mode | Done (PR #61) |
| SCRUM-99 readings API | Done (PR #61) |
| SCRUM-102 demo account | Done (PR #61) |
| SCRUM-101 redesign | Home and login done (PR #61, released); moving the showcase pages into the app waits for the VM |
| SCRUM-100 MQTT bridge | Built and tested against a local Mosquitto broker (PR #62) |
| SCRUM-97 server | Setup kit and runbook ready (`deploy/`, `site/SERVER.md`, PR #62); waits for the Oracle account (Mahadi) |
| SCRUM-103 security and test pass | Nushrat, on the VM before the switch |
| SCRUM-104 address switch | Mahadi, after SCRUM-97 and SCRUM-103 (G4) |

## Work breakdown (proposed Jira tickets, Sprint 5)

| # | Ticket | Owner | Depends on | Size |
|---|---|---|---|---|
| 1 | Oracle account (card verification) and VM; firewall; SSH keys; Caddy, PHP, MariaDB, Mosquitto; deploy script; backups and a tested restore; runbook | Mahadi (account: Mahadi only, G3) | approval | 1.5 days |
| 2 | Live mode: `bin/live-tick.php`, per-device sensor/simulated source, sensor-silent alert; control.php Super Admin only | Mahadi | 1 | 1.5 days |
| 3 | `POST api/readings.php` + device keys (hashed, migration 007), rate limit, validation, tests | Rohana | 2 | 1.5 days |
| 4 | MQTT bridge (systemd service, Mosquitto ACL per device), docs/real-devices.md update | Rohana | 1, 3 | 1 day |
| 5 | Redesign: home with the grid-to-home scene, "Connect sensors" page, showcase pages moved into the app, sign-in page with the demo button | Masud | design approval | 2 days |
| 6 | Demo account, nightly reset job, demo login limit | Masud | 2 | 0.5 day |
| 7 | Security and test pass on the live site: OWASP checklist, headers, demo-account limits, sensor API misuse, phone and browser run, update the report's architecture and test sections | Nushrat | 1-6 | 1 day |
| 8 | DNS switch to the VM (G4), watch for 15 minutes, keep Pages as fallback | Mahadi | 1-7 | 0.5 day |

About 9-10 working days in total, partly in parallel. Before the final demo (about 9 January) this competes with SCRUM-76/77/83/84/85 and the trial. If time runs short, the order to drop is: MQTT bridge (4) first, then the showcase pages move (part of 5); the laptop demo and the static site stay as the presentation's safety net either way.

## What needs Mahadi

1. ~~Approve this CR~~ and 2. ~~confirm the design~~: both approved on 2026-12-18.
3. **Create the Oracle Cloud account** (G3): it needs your phone and a credit or debit card for verification (not charged on Always Free). Choose a home region close to Dhaka (for example Singapore or Mumbai) where Ampere A1 capacity is available; Always Free resources exist only in the home region. Then add an SSH key and share only the VM's address, never the card or account password.
4. **Approve the DNS switch** (G4) after the VM passes its checks.

## Updates in the same change (when approved)

- [ ] ADR-5 superseded by ADR-6 "Live app on an Oracle Always Free VM" in the report §3.3 and site/ARCHITECTURE.md
- [ ] site/PRD.md non-goals and site/PLAYBOOK.md (decision, change log)
- [ ] README: live address, server setup, env vars (no secrets)
- [ ] .env.example: `APP_MODE=live|simulation`, `DEMO_EMAIL`, MQTT settings for the bridge
- [ ] site/DEPLOY.md → a server runbook (deploy, backup, restore, rollback)
- [ ] docs/real-devices.md: how to connect a sensor
