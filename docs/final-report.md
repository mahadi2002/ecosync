# EcoSync: final report (draft)

> SCRUM-45 draft, 2026-12-18. Owner: Mahadi Hasan Tanmay. Nushrat Shormi does evidence, formatting and proofreading (SCRUM-62).
> Sections marked **TO FILL** wait for work that has not happened yet: the Postman run (SCRUM-42), the manual test cases (SCRUM-60), the student trial (SCRUM-43), the device and accessibility runs (SCRUM-71, SCRUM-81) and the checked references (SCRUM-72). Updated 18 December 2026.
> If the instructor gives a template, move these sections into it. The content stays the same.
> Savings numbers come from `main` on 19 December 2026, after SCRUM-76 and SCRUM-77.

## 1. Introduction

### 1.1 Problem
On a university campus, classroom ACs, lights and projectors often stay on in empty rooms. Nobody sees in real time how much power is in use, or how dirty the grid is at that hour. Bangladesh's grid runs mostly on gas, oil and coal, so each wasted kWh also costs CO2.

### 1.2 Goal
EcoSync is a web app for one building. It:
- tracks zones (rooms) and the devices in them;
- shows live load and grid carbon;
- runs energy-saving rules automatically, without ever touching safety-critical equipment;
- shows how much energy, CO2 and money the automation saves, compared with the same day without it.

### 1.3 Scope
- One building, four seeded zones (Room 301, Room 302, Faculty Office, Lab 4) and 12 devices.
- Devices are **simulated** by default: a scenario CSV plays one working day minute by minute. In live mode (CR-001) a device or zone with a real sensor uses its readings instead (HTTPS API with a key, or MQTT), and plugs with an MQTT driver are switched for real (SCRUM-93).
- Occupancy comes from the scenario and from QR check-ins (a phone scans the room's QR code).
- Weather (Open-Meteo) and grid carbon (Electricity Maps) are live when reachable. Otherwise the last known values are shown with their time.
- Roles: **Super Admin** (one account, approves others) and **Admin/Operator**.

### 1.4 Team

| Member | Main parts |
|---|---|
| Mahadi Hasan Tanmay | Team lead and project architect. Frontend and backend, with input on most of the work: the database, login and security core, live data with fallback, the simulation engine and scenarios, the savings comparison, tests, CI and static analysis, the showcase site's hosting and releases, the Mono Yellow build, the MQTT proof of concept, integration and the report |
| Masud Sarrowar | Frontend and backend: the dashboard and its API, zones, rules (sentence editor), simulation panel, QR check-in, alerts and reports pages, the per-rule and weekly reports, the Eco Board and leaderboard, the site skeleton and progress page, and the Mono Yellow design |
| Rohana Akter Nisha | Backend: the zones and devices API, the device state machine, the rule engine, the rules API, alerts and the activity feed, energy readings, the use case and class diagrams, and the demo recorder |
| Nushrat Shormi | Testing and documentation: the site text, research figures, Postman, manual tests, the user trial, the user manual and proofreading |

The full table, with tickets and files, is in `docs/presentation/who-built-what.md` (SCRUM-88). Most pull requests were opened from the team lead's account because he integrated and merged each member's branch; the Jira ticket owner is the feature owner.

Roles confirmed by the team lead on 18 December 2026.

## 2. Software Requirements Specification

### 2.1 Users and roles

| Role | Can |
|---|---|
| Super Admin | Everything. Approves sign-ups, edits rules, deletes zones and devices, runs the savings comparison, and is the only role that can switch off a safety-critical device by hand. |
| Admin/Operator | Sees the dashboard, zones, reports, alerts and rules. Switches normal devices and runs the simulation. |
| Visitor (no login) | Sees the public Eco Board (totals only) and checks in to a room with its QR code. |

### 2.2 Functional requirements

| ID | Requirement | Where it is built | Status |
|---|---|---|---|
| FR-01 | Sign up. A new account waits for Super Admin approval. | `api/auth/signup.php`, `UserService` | Done |
| FR-02 | Log in and log out with a session. Login attempts are limited per account and IP. | `api/auth/*`, `login_attempts` | Done |
| FR-03 | The Super Admin approves or rejects accounts. | `api/users.php`, `users.html` | Done |
| FR-04 | Create, edit and delete zones. | `api/zones.php`, `zones.html` | Done |
| FR-05 | Create, edit and delete devices (category, rated watts, priority, safety-critical). | `api/devices.php` | Done |
| FR-06 | Switch a device ON/OFF by hand. Every change is logged. | `DeviceToggleService`, `device_state_log` | Done |
| FR-07 | The dashboard shows each zone's devices, state and load. | `api/dashboard.php`, `dashboard.html` | Done |
| FR-08 | The dashboard shows KPIs: active load, today's energy and carbon, carbon saved. | `DashboardService` | Done |
| FR-09 | Live weather and grid carbon, cached for 5 minutes, with fallback values. | `ExternalDataService`, `external_cache` | Done |
| FR-10 | Energy-saving rules run automatically in priority order. | `RuleEngine` | Done (PR #35) |
| FR-11 | The Super Admin edits, enables and disables rules. | `api/rules.php`, `rules.html` | Done (PR #32, #33) |
| FR-12 | A simulation plays a scenario day: play, pause, speed 1x/10x/60x, step, reset. | `SimulationEngine`, `api/simulation/*` | Done |
| FR-13 | Room occupancy from the scenario and from QR check-ins. | `OccupancyService`, `checkin.html` | Done |
| FR-14 | Alerts (rule blocked by safety, API down, empty zone with devices on, after-hours use, long runtime, over rated power), with read and unread. | `AlertService`, `alerts.html` | Done (PR #29, #31) |
| FR-15 | A live activity feed of device changes. | `api/activity.php` | Done (PR #26, #31) |
| FR-16 | A savings report: the same day with automation off and on, in kWh, kg CO2 and BDT. | `SavingsCalculator`, `reports.html` | Done |
| FR-17 | Energy readings per device per simulated minute. | `energy_readings` | Done (PR #27) |
| FR-18 | A public Eco Board: a read-only lobby screen that anyone can open without logging in. It shows totals only, with no emails, tokens or device names. | `api/public/ecoboard.php`, `EcoBoardService`, `ecoboard.html` | Done (PR #21) |

**TO FILL:** if the course SRS numbered the requirements differently, map them here. These IDs are the ones the code comments use.

### 2.3 Non-functional requirements

| ID | Requirement | How it is met | Evidence |
|---|---|---|---|
| NFR-01 | Security: every API checks login, role and CSRF. Passwords use bcrypt. SQL uses prepared statements only. | `Guard`, repositories | Integration tests for 401/403/419; code review |
| NFR-02 | The dashboard updates within 1 second of a simulation tick. | Polling and a reload on change | **TO FILL:** stopwatch measurement during SCRUM-71 |
| NFR-03 | Safety: rules never switch off or pause a safety-critical device. | `DeviceStateMachine`, `RuleEngine` | 100% line coverage on both classes; `BLOCKED_SAFETY` tests |
| NFR-04 | Every refused state change is logged and counted. | `DeviceStateMachine` error log line | Unit tests |
| NFR-05 | When an external API is down, the app still works with the last known values and says so. | `external_cache` LIVE / STALE / NO_DATA | Integration tests; the dashboard badge "APIs: last known values" |
| NFR-06 | Test coverage of at least 80% on the rule engine and state machine. | PHPUnit + PCOV | Section 5.2 |
| NFR-07 | Runs on one laptop with XAMPP. No paid service needed. | Plain PHP 8 + MariaDB | `docs/install-checklist.md` |

### 2.4 The five rules

| Priority | Rule | Condition | Action |
|---|---|---|---|
| 1 | Pause EV chargers at high carbon | grid carbon high | pause EV chargers |
| 2 | Raise AC setpoint at high carbon | grid carbon high | raise the AC setpoint by 2 C |
| 3 | Lights off in empty zones | zone empty for 30 min | switch the lights off |
| 4 | Start delayed heavy loads at high solar | solar output high | start the delayed heavy loads |
| 5 | Lights on when a zone fills | zone in use again | switch back on the lights a rule switched off (never a person's OFF) |

How conflicts resolve, in order:
1. **Safety first.** A safety-critical device is never switched off or paused. The attempt raises an alert instead.
2. **Lower priority number wins.**
3. **A manual switch wins** for `override_minutes` (60) of simulated time.

Known limits:
- Rule 2 raises each running AC from 24 °C to 26 °C once (`devices.setpoint_c`, migration 006). The saving is an estimate: 6 % less AC power per °C above 24 °C.
- A charger paused by rule 1 stays paused until strong sun (rule 4). Nothing resumes it when carbon falls again; that is SCRUM-90.

## 3. Design

### 3.1 Architecture
A layered plain-PHP app:

```
browser (HTML + vanilla JS, textContent only)
   |  fetch + X-CSRF-Token
public/api/*.php      Guard -> input -> Service -> JSON {ok,data} | {ok,error}
src/Services          business logic (RuleEngine, DeviceStateMachine, SavingsCalculator, ...)
src/Repositories      the only place with SQL, prepared statements only
MariaDB               schema.sql + seed.sql + migrations/
```

CI (GitHub Actions) runs PHPUnit on PHP 8.1 and 8.2 with MariaDB for every pull request, plus a coverage job.

### 3.2 Diagrams
All diagrams are in `docs/diagrams/`. The `.mmd` Mermaid sources sit next to the PNGs.

| Diagram | File |
|---|---|
| Use case | `docs/diagrams/use-case.png` |
| Class | `docs/diagrams/class-diagram.png` |
| ER | `docs/diagrams/er-diagram.png` (new in this draft, checked against the real columns) |
| Device state | `docs/diagrams/device-state.png` (new in this draft) |

![Use case](diagrams/use-case.png)
![Class diagram](diagrams/class-diagram.png)
![ER diagram](diagrams/er-diagram.png)
![Device states](diagrams/device-state.png)

Device state rules, which the diagram cannot show:
- THROTTLED and PAUSED exist for EV chargers only.
- A RULE never moves a safety-critical device away from ON.
- A manual switch-off of a safety-critical device needs the Super Admin.
- A SCENARIO source never changes a device state.

### 3.3 Design decisions
Each entry is a short architecture decision record: the context, the decision, and what follows from it.

| # | Decision | Context | Consequences |
|---|---|---|---|
| ADR-1 | Plain PHP 8, no framework | The course lab runs XAMPP; the team knew PHP; a framework would add setup and magic the team must explain in the viva. | Every request path is readable top to bottom (`Guard` → service → repository). Routing, validation and escaping are written by hand, so the code review checks them on every PR. |
| ADR-2 | Layered design with SQL only in repositories | Many people edit the same code; SQL scattered in pages is hard to test and easy to get wrong. | Services are unit-testable with small fakes; repositories use prepared statements only, which rules out SQL injection by construction (NFR-01). |
| ADR-3 | Simulation instead of real hardware | No budget for smart plugs; a demo must be repeatable. | A scenario CSV plays one working day, including grid carbon and sunshine (SCRUM-89), so every rule fires at a known time with or without internet. The savings replay can compare the same day with and without rules. Real switching is future work (SCRUM-93). |
| ADR-4 | A state machine for every device change | Rules, people and the scenario all change devices; a safety-critical device must never be switched off by a rule. | `DeviceStateMachine` is the single gate for every change, logged with its source; the safety rule lives in one place and is covered 100% by tests (NFR-03). |
| ADR-5 | A static showcase site with a recorded demo | The app runs on one laptop, so examiners and visitors cannot reach it; hosting PHP and MySQL would cost money. | The site (Cloudflare Pages, free) replays a recorded day in the browser using the app's own pages. A strict CSP (`default-src 'self'`) and a build that refuses secrets, PHP and external URLs keep it safe; every release is checked on a preview first. |
| ADR-6 | The website becomes the live app on an Oracle Always Free VM (CR-001, approved 18 December 2026; **not deployed**, amended 19 December 2026) | Visitors should use the real app, and real sensors should feed it; the static site could only replay a recording. Render's free tier sleeps and has no free scheduled jobs; free PHP hosts block API calls from sensors. | The app side was built and tested: live mode runs the rules on the real clock, sensors post readings with a key each or over MQTT, anything without a sensor follows the simulated day, and a demo account is limited and reset nightly. The server itself was dropped: Oracle had no free capacity in the Mumbai home region for either free shape, and the team chose not to pay. The website stays the static Pages site (ADR-5), and the live app runs on the lab laptop. The server kit (`deploy/`, `site/SERVER.md`) is kept for later. |

### 3.4 User interface
- Design: "Mono Yellow" by Masud (`docs/design/`): zinc greys with one yellow accent, light and dark themes, used by both the app and the showcase site (SCRUM-95).
- The theme follows the device setting on the first visit and remembers the user's choice; the lobby Eco Board opens in dark mode.
- Accessibility: yellow is only a fill in light mode (never thin text), text pairs reach 4.5:1 and form borders 3:1, carbon levels are always written (Low, Moderate, High), every page works by keyboard and at 390 px wide, and all motion stops when the device asks for reduced motion.
- Rules read as sentences ("When a zone is empty for at least 30 minutes, then switch the lights off."), with a live preview while one is being built (SCRUM-79).

## 4. Implementation notes
- **Simulated time.** Everything time-based uses the simulation clock, never the real clock: rules, grace periods, overrides, occupancy and energy readings. This was a real bug: manual overrides first used real NOW() and expired at the wrong time. It was found in review and fixed with a regression test.
- **Savings.** The scenario day is replayed twice in a throwaway copy: once with no rules (baseline) and once with the rules. `EnergyIntegrator` turns the watt readings into kWh. CO2 = kWh x 0.55 kg/kWh. Money = kWh x 8 BDT/kWh. Both factors are in `settings`, and the sources are discussed in `docs/research-figures.md`.
- **Public pages** (Eco Board, check-in) show totals only: no emails, tokens or device names. A test checks the Eco Board JSON for each of these.
- **Scenario-driven carbon and sunshine** (SCRUM-89). A scenario row such as `17:00,carbon,grid,680` wins over the live API while the simulation runs. The value is read from the file at the simulated time, so nothing is stored and Reset clears it.
- **Savings per rule** (SCRUM-78). Each device's saving goes to the one rule that changed it in the automated replay; a device changed by two rules is reported as "Combined effects" instead of being guessed, so the rows always add up to the total.

## 5. Testing

### 5.1 Automated tests (PHPUnit)
- 872 tests, 2451 assertions. All pass on `main` (18 December 2026).
- They run in CI on every pull request, on PHP 8.1 and 8.2 with MariaDB.
- Every new feature is merged with a regression proof: the new test was shown to fail with the change removed.

```
TEST_DB_USER=... TEST_DB_PASS=... TEST_DB_REQUIRED=1 vendor/bin/phpunit
```

### 5.2 Coverage (NFR-06)
Measured with PCOV on `main` (872 tests):

| Scope | Lines |
|---|---|
| Whole codebase | 90.84% (1885 / 2075) |
| `RuleEngine` | 100% (87 / 87) |
| `DeviceStateMachine` | 100% (31 / 31) |
| `AlertService` | 96.15% (75 / 78) |
| `RuleService` | 97.78% (44 / 45) |
| `SavingsCalculator` | 95.83% (115 / 120) |

Measured on 18 December 2026. CI fails a pull request when line coverage drops below 85%, or when `RuleEngine` or `DeviceStateMachine` loses a covered line (`bin/coverage-gate.php`, SCRUM-80). CI also runs PHPStan at level 6 on `src/` and `public/api/`, with no baseline.

NFR-06 is met: the rule engine and state machine are well above 80%.

To rerun: `composer coverage`. The summary page is in the appendix. `src/Http`, `src/External` and `bootstrap.php` show 0% because they run only inside a real web request. Those requests are made by the Selenium tests, the automated dry run and two HTTP-level API tests, in separate PHP processes that PCOV does not measure.

### 5.3 Browser tests (Selenium)
`tests/selenium` covers login (correct and wrong password) and device toggling, including the safety refusal for an Admin/Operator.

Run on 18 December 2026 on a fresh `schema.sql` + `seed.sql` database, headless Chromium 158 on Linux, with no internet for the app:

```
tests/selenium/test_device_toggle.py::test_super_admin_switches_normal_device_off_and_on PASSED
tests/selenium/test_device_toggle.py::test_operator_cannot_switch_off_safety_critical_device PASSED
tests/selenium/test_login.py::test_super_admin_logs_in_and_sees_role PASSED
tests/selenium/test_login.py::test_wrong_password_is_refused PASSED
4 passed in 9.46s
```

Run them once more on the lab PC before the demo (`tests/selenium/README.md`).

### 5.4 UI check (SCRUM-47)
Every page was checked with Playwright at 390x844 (phone) and 1920x1080 (lobby screen), as Super Admin and as Admin/Operator. There was no sideways scrolling and no console errors. The fixes are in PR #37.

### 5.4a Showcase site and demo checks
- `site/tests/smoke.mjs`: every page of the built site at 390 and 1280 px; fails on console errors, failed requests or sideways scrolling.
- `site/tests/demo.mjs`: 33 checks of the recorded demo (dashboard, zones, reports, alerts, rules, check-in), including the savings figure and the per-rule split.
- A content-security check opens every page with the live CSP in light and dark at both widths; any blocked script or style is an error.
- `tests/rehearsal/dry-run.mjs --offline`: the full 5-minute demo script on a fresh database with every outside host blocked. It passes in about 37 seconds.

### 5.5 API tests (Postman)
**TO FILL** from SCRUM-42: the collection file, the number of requests, and pass/fail.

### 5.6 Manual test cases
**TO FILL** from SCRUM-60: one row per FR/NFR, with steps, expected, actual and pass/fail.

### 5.7 User trial
**TO FILL** from SCRUM-43 (5+ students): the tasks given, completion, problems found, and what was fixed (SCRUM-44).

## 6. Results: savings
One savings run on the seeded "UIU weekday" scenario:

| | Value |
|---|---|
| Baseline (no automation) | 204.332 kWh |
| With automation | 163.632 kWh |
| **Saved** | **40.700 kWh (19.9%)** |
| CO2 avoided | 22.385 kg (at 0.55 kg/kWh) |
| Money saved | BDT 325.60 (at 8 BDT/kWh) |

What this means:
- The floor is four rooms and one 7 kW EV charger that charges from 16:00 to 21:00.
- The research summary (`docs/research-figures.md`, section 4) compares this with published occupancy-control savings.
- Two-thirds of the saving (27.2 kWh) is rule 1 pausing the EV charger from 17:00. That moves charging out of the high-carbon evening rather than making it more efficient, and the car ends the day less charged (see the limit in section 2).
- The lights save 8.4 kWh: rule 3 switches them off in empty rooms and rule 5 switches them back on when people return, so they are on whenever a room is in use.
- **Saving per rule** (SCRUM-78, Reports page): each device's saving goes to the one rule that changed it, and a device changed by two rules is shown as "Combined effects" instead of being guessed. On the seeded weekday:

| Rule | Decisions | Saved kWh | CO2 saved kg | BDT saved |
|---|---|---|---|---|
| Pause EV chargers at high carbon | 1 | 27.200 | 14.960 | 217.60 |
| Lights off in empty zones | 12 | 0 (combined) | | |
| Lights on when a zone fills | 8 | 0 (combined) | | |
| *Combined effects* (the lights, switched by rules 3 and 5) | | 8.400 | 4.620 | 67.20 |
| Raise AC setpoint at high carbon | 4 | 5.099 | 2.805 | 40.80 |

  Rule 4 (start delayed loads at high solar) had no delayed load to start, so it saved nothing.

The Reports page after this run, and the lobby Eco Board in the demo at 09:31 (Room 301 and Lab 4 have been in use for an hour, so they are ranked):

![Reports page after a savings run](screenshots/reports-desktop-savings.png)
![Eco Board with the greenest-rooms leaderboard](screenshots/ecoboard-lobby-after-run.png)

## 7. Showcase website
`ecosync.mahadihasantanmay.com`, on the free Cloudflare Pages tier (approved at G3):
- the project pages;
- a recorded demo that runs the real app pages in the browser, with no server;
- a progress page built from the merged GitHub pull requests.

Live at **https://ecosync.mahadihasantanmay.com** since 18 December 2026, served over HTTPS with a free certificate that Cloudflare renews automatically. A merge to `main` updates only a preview copy. The live site changes only when the Site workflow is run by hand with `target=production`, so every release passes the same check first: the preview is smoke-tested, then approved (G4). The first release was checked at phone (390 px) and desktop (1280 px) widths: all 12 pages loaded with no errors, and the demo's Reports page showed the same 14.62 kWh saving as the real app.

Since 18 December 2026 the site and the app use the Mono Yellow design in light and dark (SCRUM-95). The landing page explains how EcoSync decides, with a "Try it" widget that follows the real rule engine, and lists every feature with its status from one `features.json`. The project-status page lists each merged pull request once, with its own date.

## 8. Development process
- **Sprints in Jira:** Sprints 1-2 (foundation), Sprint 3 (rules, alerts, showcase site), Sprint 4 (every rule live, test evidence, redesign), Sprint 5 (trial, report, presentation), Sprint 6 (stretch, after submission). Each sprint has a goal, and every member has work in it.
- **Tickets in one industry format:** user story, context, step-by-step tasks, files to touch, numbered Given/When/Then acceptance criteria, tests, out of scope, branch and PR name.
- **Definition of Done and a PR template** (`CONTRIBUTING.md`, `.github/pull_request_template.md`): tests pass locally and in CI, UI checked at 390 and 1280 px, docs updated, every acceptance criterion ticked with proof.
- **Pull requests:** 62 pull requests by 18 December 2026 (60 merged), each with CI on PHP 8.1 and 8.2. Larger changes were also reviewed by an automated code review; its findings were fixed with tests before merging.
- **Releases:** a merge to `main` deploys a preview of the site; production is a manual step after the preview passes its checks (seven releases by 18 December 2026, each recorded on SCRUM-74).

## 9. Evaluation against the goals

| Goal (§1.2) | Evidence | Status |
|---|---|---|
| Track zones and devices | Zones and devices pages and API, 13 seeded devices in 5 zones, FR-04 to FR-08 tests | Met |
| Show live load and grid carbon | Dashboard with carbon banner, live APIs with last-known-value fallback (NFR-05), scenario values in the demo | Met |
| Run energy-saving rules automatically, never touching safety-critical devices | `RuleEngine` with priority, grace and safety first; 100% line coverage; `BLOCKED_SAFETY` alerts | Met |
| Show the saving in energy, CO2 and money against the same day without automation | Savings replay: 40.70 kWh, 22.39 kg CO2, BDT 325.60 on the recorded weekday, split per rule | Met |
| Make it easy to use | Sentence-style rules, light and dark themes, phone layouts, user trial (SCRUM-43) | Met; trial results to follow |

## 10. Limitations and future work
- Real devices are supported but not yet installed: sensors can report over HTTPS or MQTT and plugs can be switched over MQTT, tested with a local broker only. The app is not hosted online: Oracle Always Free had no capacity in our home region, so the live app runs on the lab laptop and the website replays a recorded day. The server kit (`site/SERVER.md`) is ready for anyone who hosts it later.
- Rule 2's saving is estimated from the setpoint (6 % per °C), not measured, and a paused EV charger is not resumed when carbon drops (SCRUM-90).
- One building, one scenario day. Exam-week and holiday days are being written (SCRUM-82).
- The scenario's grid carbon and sunshine values are illustrative; their sources are being checked (SCRUM-72).
- Live carbon data depends on the Electricity Maps free tier. Without a key, fixed sample values are used.
- Planned next: a what-if planner (SCRUM-83, 84), a "best time to run" suggestion from the solar forecast (SCRUM-85), and comfort and anomaly rules (SCRUM-90, 91).

## 11. References
See `docs/research-figures.md`, section "References". **TO FILL:** Nushrat verifies those links (SCRUM-72) before they are copied here.

## Appendix
- **TO FILL:** screenshots of every page (from the user manual, SCRUM-61).
- Coverage summary (PCOV, 18 December 2026):

  ![Coverage summary](screenshots/coverage-summary.png)
- **TO FILL:** Jira sprint board and burndown screenshots.
