# EcoSync: final report (draft)

> SCRUM-45 draft, 2026-12-18. Owner: Mahadi Hasan Tanmay. Nushrat Shormi does evidence, formatting and proofreading (SCRUM-62).
> Sections marked **TO FILL** wait for work that has not happened yet: the Postman run (SCRUM-42), the manual test cases (SCRUM-60), the student trial (SCRUM-43) and the device test run (SCRUM-71).
> If the instructor gives a template, move these sections into it. The content stays the same.
> Numbers in this draft come from the code with every open pull request (#17 to #37) merged, branch `integration/sprint3`. Run them again on `main` once those PRs are merged.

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
- Devices are **simulated**: a scenario CSV plays one working day minute by minute. No real hardware is switched.
- Occupancy comes from the scenario and from QR check-ins (a phone scans the room's QR code).
- Weather (Open-Meteo) and grid carbon (Electricity Maps) are live when reachable. Otherwise the last known values are shown with their time.
- Roles: **Super Admin** (one account, approves others) and **Admin/Operator**.

### 1.4 Team

| Member | Main parts |
|---|---|
| Mahadi Hasan Tanmay (lead) | Setup and CI, device state machine, rule engine, savings, showcase website, report |
| Masud Sarrowar | Auth and users, dashboard, zones page, reports page, Eco Board |
| Rohana Akter Nisha | Zones and devices API, rules API and page, alerts and activity feed |
| Nushrat Shormi | Research figures, Postman, manual tests, user manual, user trial, proofreading |

**TO FILL:** check this table against Jira before submitting.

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

### 2.4 The four rules

| Priority | Rule | Condition | Action |
|---|---|---|---|
| 1 | Pause EV chargers at high carbon | grid carbon high | pause EV chargers |
| 2 | Raise AC setpoint at high carbon | grid carbon high | raise the AC setpoint by 2 C |
| 3 | Lights off in empty zones | zone empty for 30 min | switch the lights off |
| 4 | Start delayed heavy loads at high solar | solar output high | start the delayed heavy loads |

How conflicts resolve, in order:
1. **Safety first.** A safety-critical device is never switched off or paused. The attempt raises an alert instead.
2. **Lower priority number wins.**
3. **A manual switch wins** for `override_minutes` (60) of simulated time.

Known limits:
- Rule 2 reports "not supported", because there is no AC setpoint column. Adding one needs a schema change that has not been approved.
- The seed has no EV charger, so rule 1 has nothing to act on in the seeded day.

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

## 4. Implementation notes
- **Simulated time.** Everything time-based uses the simulation clock, never the real clock: rules, grace periods, overrides, occupancy and energy readings. This was a real bug: manual overrides first used real NOW() and expired at the wrong time. It was found in review and fixed with a regression test.
- **Savings.** The scenario day is replayed twice in a throwaway copy: once with no rules (baseline) and once with the rules. `EnergyIntegrator` turns the watt readings into kWh. CO2 = kWh x 0.55 kg/kWh. Money = kWh x 8 BDT/kWh. Both factors are in `settings`, and the sources are discussed in `docs/research-figures.md`.
- **Public pages** (Eco Board, check-in) show totals only: no emails, tokens or device names. A test checks the Eco Board JSON for each of these.

## 5. Testing

### 5.1 Automated tests (PHPUnit)
- 577 tests, 1669 assertions. All pass on `integration/sprint3` (2026-12-18).
- They run in CI on every pull request.

```
TEST_DB_USER=... TEST_DB_PASS=... TEST_DB_REQUIRED=1 vendor/bin/phpunit
```

### 5.2 Coverage (NFR-06)
Measured with PCOV, all PRs merged:

| Scope | Lines |
|---|---|
| Whole codebase | 77.82% (1347 / 1731) |
| `RuleEngine` | 100% (82 / 82) |
| `DeviceStateMachine` | 100% (31 / 31) |
| `AlertService` | 98.33% (59 / 60) |
| `RuleService` | 97.78% (44 / 45) |
| `SavingsCalculator` | 94.51% (86 / 91) |

NFR-06 is met: the rule engine and state machine are well above 80%.

To rerun: `composer coverage`. Screenshot `build/coverage/index.html` for the appendix.

### 5.3 Browser tests (Selenium)
`tests/selenium` covers login (correct and wrong password) and device toggling, including the safety refusal for an Admin/Operator.

**TO FILL:** run on the lab PC (see `tests/selenium/README.md`) and paste the pytest summary here.

### 5.4 UI check (SCRUM-47)
Every page was checked with Playwright at 390x844 (phone) and 1920x1080 (lobby screen), as Super Admin and as Admin/Operator. There was no sideways scrolling and no console errors. The fixes are in PR #37.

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
| Baseline (no automation) | 170.332 kWh |
| With automation | 155.712 kWh |
| **Saved** | **14.620 kWh (8.6%)** |
| CO2 avoided | 8.041 kg (at 0.55 kg/kWh) |
| Money saved | BDT 116.96 (at 8 BDT/kWh) |

What this means:
- 14.62 kWh a day for four rooms is roughly 3.7 kWh per room per day.
- The research summary (`docs/research-figures.md`, section 4) compares this with published occupancy-control savings.
- Rules 1 and 2 cannot act in this seed yet: there is no EV charger and no setpoint column (SCRUM-76 adds both).
- **Saving per rule** (SCRUM-78, Reports page): each device's saving goes to the one rule that changed it, and a device changed by two rules is shown as "Combined effects" instead of being guessed. On the seeded weekday all of it comes from one rule:

| Rule | Decisions | Saved kWh | CO2 saved kg | BDT saved |
|---|---|---|---|---|
| Lights off in empty zones | 4 | 14.620 | 8.041 | 116.96 |

  Rule 4 (start delayed loads at high solar) had no delayed load to start, so it saved nothing. These numbers change once SCRUM-76 lets rules 1 and 2 act.

**TO FILL:** a screenshot of `reports.html` and of the Eco Board after a run.

## 7. Showcase website
`ecosync.mahadihasantanmay.com`, on the free Cloudflare Pages tier (approved at G3):
- the project pages;
- a recorded demo that runs the real app pages in the browser, with no server;
- a progress page built from the merged GitHub pull requests.

Live at **https://ecosync.mahadihasantanmay.com** since 18 December 2026, served over HTTPS with a free certificate that Cloudflare renews automatically. A merge to `main` updates only a preview copy. The live site changes only when the Site workflow is run by hand with `target=production`, so every release passes the same check first: the preview is smoke-tested, then approved (G4). The first release was checked at phone (390 px) and desktop (1280 px) widths: all 12 pages loaded with no errors, and the demo's Reports page showed the same 14.62 kWh saving as the real app.

## 8. Limitations and future work
- Simulated devices only. Real switching would need smart plugs or a BMS integration.
- The AC setpoint (rule 2) needs a setpoint column and device support.
- One building, one scenario day. More scenarios (exam week, holidays) would test the rules more widely.
- Live carbon data depends on the Electricity Maps free tier. Without a key, fixed sample values are used.

## 9. References
See `docs/research-figures.md`, section "References". **TO FILL:** Nushrat verifies those links (SCRUM-72) before they are copied here.

## Appendix
- **TO FILL:** screenshots of every page (from the user manual, SCRUM-61).
- **TO FILL:** coverage report screenshot.
- **TO FILL:** Jira sprint board and burndown screenshots.
