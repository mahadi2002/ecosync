# EcoSync: final report (draft)

CSE 3422 Software Engineering Laboratory, Section H, United International University, Fall 2026.
Team: Mahadi Hasan Tanmay, Masud Sarrowar, Rohana Akter Nisha and Nushrat Shormi. Last checked: 2 January 2027.

> **Still to add before the hand-in** (each place is marked **TO FILL** in the text):
> - the 13 manual test cases that need a browser, phone, stopwatch or lab laptop (§5.6, SCRUM-60);
> - the rest of the device run (§5.6, SCRUM-71 and SCRUM-169);
> - the Jira board and burndown screenshots (Appendix);
> - the course's own requirement numbers and report template, if the instructor gives them (§2.2).

## 1. Introduction

### 1.1 Problem
In buildings, offices and homes, ACs, lights, fans and projectors often stay on in empty rooms. Nobody sees in real time how much power is in use, or how dirty the grid is at that hour. Bangladesh's grid runs mostly on gas, oil and coal, so each wasted kWh also costs CO2. A UIU campus floor shows the problem clearly: classrooms and labs empty between classes with their ACs still running.

### 1.2 Goal
EcoSync is a platform for managing the energy of any place that uses power: a building with many floors and tenants, an office, a home or flat, or a housing society. Its owner or manager:

- signs up and maps the place as a site with floors, units and rooms;
- adds appliances from a list with the wattage on the label, and connects sensors and smart plugs;
- sees live load and grid carbon;
- lets energy-saving rules run automatically, without ever touching safety-critical equipment;
- sees how much energy, CO2 and money the automation saves, compared with the same day without it, and the energy and cost by day, week, month and year.

The UIU campus floor is the first pilot place on the platform. Everything measured in this report (§6) comes from that pilot.

### 1.3 Scope
**Built in this course:**

- Places: a site of type home, flat, office floor, office building, society, campus or "something else" (the user types their own word for it, such as "Mosque"), with floors, units and rooms (SCRUM-110, SCRUM-120). A set-up wizard creates a place, its rooms and appliances in one step, with a kWh and bill estimate (SCRUM-112). A home or flat is set up as the whole home or as one room (SCRUM-120). The appliance catalogue has 93 common Bangladeshi household and office items with typical label watts, and each appliance row has a search box that finds an item by its name (SCRUM-120; names are in English only since 22 December 2026); a device's watts come from the label, from its amps, or from the typical value (SCRUM-111).
- Solar and the grid (CR-003, `docs/changes/CR-003-solar-grid.md`): every simulated minute each place's power is dispatched solar first, then into the battery, then sold to the grid, and the battery is saved for the evening peak, topped up from the grid in the 4 hours before it if the sun has not filled it; the grid supplies only the rest. Two rules use it: a peak grid limit holds the EV chargers back in the peak hours, and chargers run on the place's own surplus solar even when grid carbon is high. The dashboard's Energy flow card shows the flows live and the day's kWh and BDT bought and sold. The pilot floor has 30 kW of panels, a 15 kWh battery and a 6 kW peak limit.
- Schedules: a device switches on and off at set times on chosen days, or from dusk to dawn, with sunset and sunrise worked out offline from `LAT` and `LON` in `.env` (SCRUM-121).
- After-hours alerts: outside a place's working hours, every device still on gets an alert that is answered with **Keep on** or **Turn off**. A device is switched off when nobody answers only if it is ticked on the Rooms page, and a Keep on is never overruled (SCRUM-122).
- Rooftop solar: a place's panel size in kW and an optional battery in kWh, with a solar estimate on the dashboard and in the monthly report, replaced by an inverter's own readings when it sends them (SCRUM-124). A yearly report adds up the twelve monthly reports (SCRUM-124).
- The pilot: the site "UIU campus" with five seeded rooms and areas (Room 301, Room 302, Lab 4, Faculty Office and the Parking EV Bay) and 13 devices. The savings in §6 come from these. On the live site the same Space also holds the whole UIU building for the demonstration: 173 rooms and areas in 14 parts and about 1,300 devices, shown one floor at a time. Room numbers and class times come from UIU's public routines; the wattages are typical values ([uiu-building.md](uiu-building.md)).
- Devices are **simulated** by default: a scenario CSV plays one day minute by minute, and three pilot days ship (weekday, exam week, holiday). In live mode (CR-001) a device or zone with a real sensor uses its readings instead (HTTPS API with a key, or MQTT), and plugs with an MQTT driver are switched for real, tested with a local broker (SCRUM-93).
- Occupancy comes from the scenario and from QR check-ins (a phone scans the room's QR code).
- Weather (Open-Meteo) and grid carbon (Electricity Maps) are live when reachable. Otherwise the last known values are shown with their time.
- Reports: the savings comparison per rule, the weekly, monthly and yearly reports, the what-if planner and the "best time to run" card.
- Room climate: temperature, CO2 and PM2.5 per room, from the room's sensor key or the scenario file, with a warning on the dashboard and comfort rules that switch on fans, ACs or heaters in an occupied room that is too hot or cold, then back off (SCRUM-123).
- Roles (CR-002, [CR-002](changes/CR-002-three-role-bems.md)): the **Super Admin** and **Admins** manage accounts only and never see a place. A **User** owns private Spaces and sees only those. The **UIU account** is an ordinary User that owns the UIU campus, so it also runs the building controls: the simulation clock, the rules, the planner's what-if and the savings run.
- Report a problem: a User sends a short report, an Admin or the Super Admin answers and resolves it in the Account panel, and every action is kept in an audit trail.
- Place plans (CR-005): the owner fills a building floor by floor from a short list, each room with its usual equipment, and moves a place between room, home, floor and building at any time. Going down sets rooms aside instead of deleting them.
- Accounts (CR-006): sign in with the email or a user name, confirm the email by a link, and reset a forgotten password by email, for every role.

**After the course:** a real smart plug in a room (the loop is rehearsed with a stand-in plug, SCRUM-114), brand clouds such as Tuya, and our own hardware.

### 1.4 Team

**Table 1.** Team members and their main parts

| Member | Main parts |
|---|---|
| Mahadi Hasan Tanmay | Team lead and project architect. Frontend and backend, with input on most of the work: the database, login and security core, live data with fallback, the simulation engine and scenarios, the savings comparison, tests, CI and static analysis, the showcase site's hosting and releases, the Mono Yellow build, the MQTT proof of concept, integration and the report |
| Masud Sarrowar | Frontend and backend: the dashboard and its API, zones, rules (sentence editor), simulation panel, QR check-in, alerts and reports pages, the per-rule and weekly reports, the Eco Board and leaderboard, the site skeleton and progress page, and the Mono Yellow design |
| Rohana Akter Nisha | Backend: the zones and devices API, the device state machine, the rule engine, the rules API, alerts and the activity feed, energy readings, the use case and class diagrams, and the demo recorder |
| Nushrat Shormi | Testing and documentation: the site text, research figures, Postman, manual tests, the user trial, the user manual and proofreading |

The full table, with tickets and files, is in `docs/presentation/who-built-what.md` (SCRUM-88). Most pull requests were opened from the team lead's account because the team lead integrated and merged each member's branch; the Jira ticket owner is the feature owner.

Roles confirmed by the team lead on 18 December 2026.

## 2. Software Requirements Specification

### 2.1 Users and roles
Two names changed during the project. Until 22 December 2026 an ordinary account was called **Admin/Operator**, and only the Super Admin ran the simulation, the rules and the savings report; tests and checks from before that date use the old name. The app calls a **zone** a **room** since the platform features, while the code, the API and the rule names still say zone.

**Table 2.** Roles and what each may do

| Role | Can |
|---|---|
| Super Admin (one) | Manages every account: adds and removes Admins, approves, rejects, deactivates and reactivates, answers reported problems, and sees the audit trail. Gets 403 for every Space: no rooms, devices, readings or alerts. |
| Admin | The same for User accounts only. No Space data. |
| User | Owns private Spaces and sees only those: rooms, devices, schedules, comfort limits, working hours, solar, alerts and reports. Sends problem reports. The owner is the only person who can switch off a safety-critical device by hand. |
| UIU account (a User that owns the UIU campus) | Also runs the building: the simulation clock and scenario, the rules of the building, the planner's what-if and the savings run. |
| Visitor (no login) | Sees the public Eco Board (no private data) and checks in to a room with its QR code. |

### 2.2 Functional requirements

**Table 3.** Functional requirements

| ID | Requirement | Where it is built | Status |
|---|---|---|---|
| FR-01 | Sign up. The link in the email and the password together open a new account; where no email arrives, the Super Admin or an Admin approves it by hand. | `api/auth/signup.php`, `AuthService` | Done |
| FR-02 | Log in and log out with a session. Login attempts are limited per account and IP, and per account for places it never signed in from (when a reset link can reach the owner). | `api/auth/*`, `login_attempts` | Done |
| FR-03 | The Super Admin and Admins approve or reject accounts. | `api/users.php`, `users.html` | Done |
| FR-04 | Create, edit and delete zones. | `api/zones.php`, `zones.html` | Done |
| FR-05 | Create, edit and delete devices (category, rated watts, priority, safety-critical). | `api/devices.php` | Done |
| FR-06 | Switch a device ON/OFF by hand. Every change is logged. | `DeviceToggleService`, `device_state_log` | Done |
| FR-07 | The dashboard shows each zone's devices, state and load. | `api/dashboard.php`, `dashboard.html` | Done |
| FR-08 | The dashboard shows KPIs: active load, today's energy and carbon, carbon saved. | `DashboardService` | Done |
| FR-09 | Live weather and grid carbon, cached for 5 minutes, with fallback values. | `ExternalDataService`, `external_cache` | Done; without an Electricity Maps key the carbon is a sample value (§9.2) |
| FR-10 | Energy-saving rules run automatically in priority order. | `RuleEngine` | Done (PR #35) |
| FR-11 | The building operator (the owner of the UIU campus) edits, enables and disables rules. | `api/rules.php`, `rules.html` | Done (PR #32, #33) |
| FR-12 | A simulation plays a scenario day: play, pause, speed 1x/10x/60x, step, start at any time, reset. | `SimulationEngine`, `api/simulation/*` | Done |
| FR-13 | Room occupancy from the scenario and from QR check-ins. A place may leave check-in to its caretakers, who enter a code once; their "Everyone has left" also switches off the room's lights, fans and ACs. | `OccupancyService`, `checkin.html` | Done |
| FR-14 | Alerts (rule blocked by safety, API down, empty zone with devices on, after-hours use, long runtime, over rated power), with read and unread. | `AlertService`, `alerts.html` | Done (PR #29, #31) |
| FR-15 | A live activity feed of device changes. | `api/activity.php` | Done (PR #26, #31) |
| FR-16 | A savings report: the same day with automation off and on, in kWh, kg CO2 and BDT. | `SavingsCalculator`, `reports.html` | Done |
| FR-17 | Energy readings per device per simulated minute. | `energy_readings` | Done (PR #27) |
| FR-18 | A public Eco Board: a read-only lobby screen that anyone can open without logging in. It shows building totals, a short ranking of the greenest rooms and the outdoor air, with no emails, tokens or device names. | `api/public/ecoboard.php`, `EcoBoardService`, `ecoboard.html` | Done (PR #21) |
| FR-19 | Places above rooms: a site has floors, a floor has units, and every room is in one unit. Only the owner of a place sees and changes its floors, units, rooms and devices; to another User they do not exist (404), and account managers get 403. | `api/sites.php`, `api/floors.php`, `api/units.php`, `SiteService`, `ZoneService`, `DeviceService`, `DeviceToggleService`, migration `012` | Done (SCRUM-110, SCRUM-125) |
| FR-20 | Appliance categories for homes and offices, with the watts from the label, from amps (220 x A) or the catalogue's typical value, and a monthly energy report. | `DeviceCategories`, `DeviceService`, `api/reports/monthly.php`, `monthly.html`, migration `013` | Done (SCRUM-111) |
| FR-21 | A set-up wizard: the type of place (home or flat, whole or one room; office floor or building; society; something else), its floors, units and rooms, and appliances from a searchable catalogue whose watts fill in and can be changed, saved in one go with an estimate. | `api/setup.php`, `SetupService`, `api/appliances.php`, `setup.html`, migration `017` | Done (SCRUM-112, SCRUM-120) |
| FR-22 | Device schedules: on and off at set times on chosen days, or from dusk to dawn, with every change logged. | `api/schedules.php`, `ScheduleService`, `ScheduleRunner`, migration `014` | Done (SCRUM-121) |
| FR-23 | After-hours alerts answered with Keep on or Turn off. A device is switched off when nobody answers only if it is ticked on the Rooms page; a Keep on is never overruled by another open alert. | `api/after-hours.php`, `AfterHoursService`, migration `015` | Done (SCRUM-122) |
| FR-24 | Rooftop solar per place (size in kW, optional battery in kWh), with the solar estimate on the dashboard and in the monthly report. | `api/solar.php`, `PATCH api/sites.php`, `SolarService`, migration `018` | Done (SCRUM-124) |
| FR-25 | A yearly report: the twelve monthly reports of a year, energy and solar, with yearly totals that are the sum of the months. | `api/reports/yearly.php`, `YearlyReportService`, `yearly.html` | Done (SCRUM-124) |
| FR-26 | Account roles and private Spaces: the Super Admin and Admins manage accounts and never read a Space; a User sees only their own Spaces; the owner of the UIU campus runs the building controls. | `SpaceScope`, `Guard`, `api/users.php`, `bin/assign-space-owner.php`, migrations `021`, `023` | Done (CR-002) |
| FR-27 | Report a problem: a User writes to the account managers, is told when they answer, and reads the reply; at most 5 reports an hour. | `api/problems.php`, `ProblemReportService`, `problems.html`, migration `022` | Done (CR-002) |
| FR-28 | Place plans: fill a building from a list of floors with ready room kits, and move between room, home, floor and building without losing rooms. | `api/plan.php`, `PlacePlanService`, `RoomKits`, `place.html`, migration `025` | Done (CR-005) |
| FR-29 | Sign in with the email or a user name, confirm the email, and reset a forgotten password by a one-time link. | `api/auth/recover.php`, `api/account.php`, `AccountService`, `recover.html`, `account.html`, migration `026` | Done (CR-006) |
| FR-30 | Leaving EcoSync: the Super Admin deletes any Admin or User account by typing its email, and a person closes or deletes their own account with their password. Deleting removes the places, devices and history. | `api/users.php`, `api/account.php`, `AccountService::leave`, `UserRepository::deleteWithPlaces`, migrations `029`, `030` | Done |
| FR-31 | Sharing a place: its owner invites people with a code, link or QR code to look at it or also switch its devices; a member changes nothing else, never switches a safety-critical device off, and is out at once when removed | `api/sharing.php`, `share.html`, migration 051 | Done (PR #188) |

**TO FILL:** if the course SRS numbered the requirements differently, map them here. The code comments use FR-01 to FR-17; for FR-18 to FR-31 the table above is the link to the code.

### 2.3 Non-functional requirements

**Table 4.** Non-functional requirements

| ID | Requirement | How it is met | Evidence |
|---|---|---|---|
| NFR-01 | Security: every API checks login, role and CSRF. Passwords use bcrypt. SQL uses prepared statements only. | `Guard`, repositories | HTTP tests for 401 (not logged in) and 403 (wrong role, missing CSRF token); code review (§9.3) |
| NFR-02 | The dashboard updates within 1 second of a simulation tick. | Polling and a reload on change | Partly met: 8 changes measured, 0.40 to 1.45 s, average 0.86 s (TC-37) |
| NFR-03 | Safety: rules never switch off or pause a safety-critical device. | `DeviceStateMachine`, `RuleEngine` | 100% line coverage on both classes; `BLOCKED_SAFETY` tests |
| NFR-04 | Every refused state change is logged and counted. | `DeviceStateMachine` error log line | Unit tests |
| NFR-05 | When an external API is down, the app still works with the last known values and says so. | `external_cache` LIVE / STALE / NO_DATA | Integration tests; the dashboard badge "APIs: last known values" |
| NFR-06 | Test coverage of at least 80% on the rule engine and state machine. | PHPUnit + PCOV | §5.2 |
| NFR-07 | Runs on one laptop with XAMPP. No paid service needed. | Plain PHP 8 + MariaDB | `docs/install-checklist.md` |

### 2.4 The twelve rules

**Table 5.** The twelve rules, as seeded

| No. | Rule | Priority | Condition | Action |
|---|---|---|---|---|
| 1 | Pause EV chargers at high carbon | 1 | grid carbon high | pause EV chargers |
| 2 | Raise AC setpoint at high carbon | 2 | grid carbon high | raise the AC setpoint by 2 °C |
| 3 | Lights off in empty zones | 3 | zone empty for 30 min | switch the lights off |
| 4 | Start delayed heavy loads at high solar | 4 | solar output high | start the delayed heavy loads |
| 5 | Lights on when a zone fills | 5 | zone in use again | switch back on the lights a rule switched off (never a person's OFF) |
| 6 | Resume EV chargers when carbon is normal | 6 | grid carbon LOW or MEDIUM | restart the chargers a rule paused |
| 7 | Restore AC setpoint when carbon is normal | 7 | grid carbon LOW or MEDIUM | put back to 24 °C the setpoints a rule raised |
| 8 | AC on when an occupied room is hot | 8 | zone in use and 28 °C or more outside | switch on the zone's ACs |
| 9 | Keep peak grid use under the limit | 2 | peak hours and the grid import is above the place's limit | pause the place's EV chargers |
| 10 | Run EV chargers on surplus solar | 9 | the place's own surplus solar covers 80% of a charger | restart the chargers a rule paused |
| 11 | AC off in empty zones | 10 | zone empty for 30 min | switch the zone's ACs off, except in a room with a running server rack |
| 12 | AC back on when a zone fills | 11 | zone in use again | switch back on the ACs a rule switched off (never a person's OFF) |

Rules 1 to 4 save energy; rules 5 to 8 give comfort back once the reason for a saving is gone (SCRUM-77, SCRUM-90). The comfort rules have the higher priority numbers, so a saving rule wins when both want a device, and they only undo what a rule did, never a person's change. With no carbon data, carbon does not count as normal, so nothing is restarted on a guess.

Rules 11 and 12 were added on 23 December 2026, after the audit. Rule 11 is a saving rule: it switches off the ACs of a room that has been empty for 30 minutes. It leaves an AC on when a safety-critical IT device of 500 W or more is running in the same room, so the Lab 4 AC keeps cooling the Server Rack. A manual switch, a running schedule and a comfort setting win over it. Rule 12 is its comfort rule.

Rules 9 and 10 (CR-003, `docs/changes/CR-003-solar-grid.md`) manage solar and the grid. While the peak rule holds, rule 6 cannot restart a charger, and rule 1 does not pause a charger that runs on the place's own surplus solar.

How conflicts resolve, in order:

1. **Safety first.** A safety-critical device is never switched off or paused. The attempt raises an alert instead.
2. **Lower priority number wins.**
3. **A manual switch wins** for `override_minutes` (60) of simulated time.

Schedules and after-hours alerts sit beside the rules (SCRUM-121, SCRUM-122). Each tick runs the schedules first and then the rules. While a schedule keeps a device on, no rule switches it off, and rule 5 also brings back a light that a schedule switched off. A manual switch wins over a schedule for the same 60 minutes. A device that its schedule wants on gets no after-hours alert. Neither a schedule nor an unanswered after-hours alert ever switches off a safety-critical device.

Known limits:

- Rule 2 raises each running AC from 24 °C to 26 °C once (`devices.setpoint_c`, migration 006). The saving is an estimate: 6% less AC power per °C above 24 °C.
- Rule 8 uses the outdoor temperature from the weather API as a stand-in for a room sensor.

## 3. Design

### 3.1 Architecture
A layered plain-PHP app:

```
browser (HTML + vanilla JS, textContent only)
   |  fetch + X-CSRF-Token
public/api/*.php      Guard -> input -> Service -> JSON {ok,data} | {ok,error}
src/Services, ...     business logic (DeviceStateMachine, SavingsCalculator, ...; RuleEngine in src/Simulation)
src/Repositories      the only place with SQL, prepared statements only
MariaDB               schema.sql + seed.sql + migrations/
```

CI (GitHub Actions) runs PHPUnit on PHP 8.1, 8.2 and 8.5 with MariaDB for pull requests to `main` that change more than documents or pictures, plus a coverage job and PHPStan (§8.5).

The platform features follow the same layers. Schedules: `api/schedules.php`, `ScheduleService`, `ScheduleRepository`, with `ScheduleRunner`, `ScheduleWindow` and `SunTimes` in `src/Schedules`; each tick runs them before the rules (`SchedulesThenRules`). After-hours alerts: `api/after-hours.php`, `AfterHoursService`, `AfterHoursRepository` and `WorkingHours` (`src/AfterHours`), called from `AlertService` on each tick. Solar and the yearly report: `api/solar.php`, `api/solar-readings.php`, `api/reports/yearly.php`, `SolarService`, `SolarReportService`, `YearlyReportService`, `SolarRepository` and `SolarMath` (`src/Solar`). New pages: `yearly.html`; the schedule form, the after-hours banner and the solar panel are parts of the existing pages.

### 3.2 Diagrams
All diagrams are in `docs/diagrams/`. The `.mmd` Mermaid sources sit next to the PNGs.

**Table 6.** Diagram sources

| Diagram | File | Shows |
|---|---|---|
| Use case | `docs/diagrams/use-case.mmd` | FR-01 to FR-30 with the five kinds of user of §2.1 |
| Class | `docs/diagrams/class-diagram.mmd` | The main classes and their public methods, with the energy flow, account roles, problem reports, place plans and account recovery |
| ER | `docs/diagrams/er-diagram.mmd` | 34 of the 42 tables of `database/schema.sql` with their main columns; not drawn: `meter_readings`, `signup_echoes`, `suggested_rules`, `charge_jobs`, `tariff_slabs`, `savings_certificates`, `place_members` and `place_invites` |
| Device state | `docs/diagrams/device-state.mmd` | Which source may make each change, as `DeviceStateMachine::TRANSITIONS` allows it |

The sources were updated on 24 December 2026 (SCRUM-149) and the pictures rendered from them. A script compared the class names, methods and parameters with `src/`, and the tables and columns with `database/schema.sql`. The class and ER pictures are large: open the files to read them.

Tables and columns that the later migrations added (`database/schema.sql` has them all; an existing database gets them from the migration):

**Table 7.** Database migrations 014 to 051

| Migration | Ticket | Adds |
|---|---|---|
| `014_device_schedules.sql` | SCRUM-121 | table `device_schedules` (one per device: `days`, `on_at`, `off_at` as HH:MM, DUSK or DAWN, `enabled`, `handled_until`); change source `SCHEDULE` in `device_state_log` |
| `015_after_hours.sql` | SCRUM-122 | table `site_hours` (a place's `work_start`, `work_end`, `work_days`, `grace_minutes`); `devices.auto_off_after_hours`; on `alerts`: `action_status`, `deadline`, `keep_until`, `answered_by`, `answered_at`; change source `AFTER_HOURS`; settings `working_days` and `after_hours_grace_minutes` |
| `016_room_climate.sql` | SCRUM-123 | tables `climate_readings` (temperature, CO2 and PM2.5 per room, from the scenario or a sensor) and `zone_comfort` (a room's hot and cold limits); device category `HEATER`; change source `COMFORT` and `device_state_log.reason` |
| `017_site_type_other.sql` | SCRUM-120 | site type `OTHER` and `sites.type_label` |
| `018_site_solar.sql` | SCRUM-124 | `sites.solar_kw` and `sites.battery_kwh`; tables `site_solar_readings` (inverter watts per place) and `solar_radiation_hours` (the sunlight of each simulated hour, from the scenario or the weather API) |
| `019_solar_grid.sql` | CR-003 | table `site_energy_minutes` (where each simulated minute's power came from and went to); `sites.exports_to_grid`, `sites.peak_grid_limit_kw`; the peak window and prices in `settings`; rules 9 and 10 |
| `020_external_cache_air.sql` | Eco Board | outdoor air quality in `external_cache` |
| `021_account_roles.sql` | CR-002 | the role `USER`; `users.last_login_at` |
| `022_problem_reports.sql`, `023_account_events.sql` | CR-002 | tables `problem_reports` and `account_events` (the audit trail) |
| `024_building_scale.sql` | UIU building | room type `COMMON`; indexes for a building with a thousand devices |
| `025_place_plan.sql` | CR-005 | `sites.parked_for`: rooms set aside when a place is made smaller |
| `026_account_recovery.sql` | CR-006 | `users.username`, `users.email_verified_at`; table `account_tokens` (only the SHA-256 of each link) |
| `027_report_reply_notice.sql` | CR-002 | `problem_reports.owner_unread`: the report was answered and the User has not looked yet |
| `028_announcements_budget.sql` | Account panel | table `announcements`; `users.announcement_seen_id` and `users.monthly_budget_bdt`; audit action `RESET_LINK` |
| `029_delete_account.sql` | Audit | `account_events.target_name` keeps the name of a deleted account; audit action `DELETE` |
| `030_audit_fixes.sql` | Audit | audit actions for rejected sign-ups, announcements, and people who close or delete their own account |
| `031_empty_room_ac_and_place_rules.sql` | Audit | rules 11 and 12 (the ACs of empty rooms); `sites.auto_rules`: the owner lets the rules run in a place |
| `032_energy_hours.sql` | Audit | table `device_energy_hours`: the readings added up per device and hour, for the reports |
| `033_state_log_sim_time.sql` | Audit | an index on `device_state_log`, so the check of every tick stays fast as the log grows |
| `034_audience_and_manager_mail.sql` | Account panel | `announcements.audience`: a message for everyone, Users or admins; `users.notify_email`: emails to managers about sign-ups and reports |
| `035_account_security.sql` | Audit | `users.session_version`: a switched-off account ends its sessions for good; `users.totp_secret` (encrypted) and `users.totp_last_step`: the sign-in code of managers; `account_events.detail`; tables `recovery_codes` and `login_addresses` |
| `037_meters_and_check_ins.sql` | Audit | table `meter_readings`: a real meter's readings on the real clock; `occupancy_log.visitor` and `occupancy_log.left_at`: which browser checked in, and when it left |
| `038_tariffs.sql` | Audit | table `tariffs`: the electricity prices per place type; `savings_runs.price_note` |
| `039_signup_echoes.sql` | Audit | table `signup_echoes`: a keyed digest, for a week, so that signing in after a sign-up answers the same whether or not the address had an account |
| `040_two_clocks.sql` | CR-007 | `sim_state` holds two rows: UIU's simulated day and the real time of every other place; `sim_state.started_at` |
| `041_caretaker_check_in.sql` | Live test | `sites.caretaker_code` (a hash): only the caretakers of the place update its rooms by QR code; empty = everybody may |
| `042_more_times.sql` | Live test | `more_times` on `device_schedules` and `site_hours`: up to 4 further times, each with its own days |
| `043_solar_since.sql` | Walkthrough | `solar_since` on `sites`: the reports estimate a place's solar from the moment its size was entered |
| `044_power_cut.sql` | Project show | `power_cut_since` on `sites`, `in_power_cut` on `devices`, `grid_down` and `unserved_w` on `site_energy_minutes`: the power-cut drill |
| `045_charge_jobs.sql` | Project show | `charge_jobs`: one row per "so many kWh by this time" request for an EV charger |
| `046_tariff_slabs.sql` | Project show | `tariff_slabs`: the official monthly price steps of homes, for the home bill and the fair bill split |
| `047_careful_people.sql` | Project show | `savings_runs.careful`: the same day with people who switch off after the last use of a room |
| `048_savings_certificates.sql` | Project show | `savings_certificates`: one signed copy of a savings run, checked by QR code |
| `049_own_rules.sql` | Project show | `site_id`, `zone_id`, target and times on `rules`, and the table `suggested_rules`: every place has its own rules, and the Admins keep the suggestions |
| `050_budget_alerts.sql` | Project show | `budget_alert_month`, `budget_alert_level` and `budget_alert_seen` on `users`: one warning at 80% and one at 100% of the monthly budget |
| `051_share_place.sql` | Project show | `place_members` (who besides the owner looks at a place or also switches its devices) and `place_invites` (open invitations, as hashes) |

![Use case](diagrams/use-case.png)

**Figure 1.** Use case diagram

![Class diagram](diagrams/class-diagram.png)

**Figure 2.** Class diagram

![ER diagram](diagrams/er-diagram.png)

**Figure 3.** ER diagram

![Device states](diagrams/device-state.png)

**Figure 4.** Device states

Device state rules, which the diagram cannot show:

- THROTTLED and PAUSED exist for EV chargers only.
- A RULE never moves a safety-critical device away from ON.
- A manual switch-off of a safety-critical device needs the owner of its place.
- A SCENARIO source never changes a device state.
- A SCHEDULE source (SCRUM-121) and a COMFORT source (SCRUM-123) switch between OFF and ON only. An AFTER_HOURS source only switches a device off (SCRUM-122). None of them switches off a safety-critical device.

### 3.3 Design decisions
Each entry is a short architecture decision record (ADR): the context, the decision, and what follows from it. The source line names the files the entry is based on.

#### ADR-1: Plain PHP 8 with no framework

- **Context.** The app has to run on one laptop with XAMPP and no paid service (NFR-07). The lab and the team's laptops use XAMPP (README, "Setup on XAMPP"). A new Composer or JS dependency needs the team lead's approval, and everything stays free (CONTRIBUTING §4). In the viva each member explains two of their own files without notes (`docs/presentation/who-built-what.md`).
- **Decision.** Plain PHP 8.1 or newer with PDO, no framework. At run time the app needs only PHP, `ext-pdo` and `ext-json`; PHPUnit and PHPStan are development tools only (`composer.json`).
- **Consequences.** Installing means copying the folder into `htdocs` and importing `schema.sql` and `seed.sql`. Every request can be read top to bottom: `Guard`, then a service, then a repository. The cost is that routing, input checks, CSRF and output escaping are written by hand (`src/Http/`), so the review checklist covers them (CONTRIBUTING §6) and CI runs PHPStan at level 6 on `src/` and `public/api/` (`phpstan.neon`).
- **Source.** `README.md` (Stack), `composer.json`, `CONTRIBUTING.md` §4 and §6.

#### ADR-2: A layered design: pages, API, services, repositories

- **Context.** Four people changed the same code in parallel: 105 pull requests were merged into `main` between 16 and 21 December 2026, 63 of them by 19 December (§8.6). SQL spread across pages is hard to test and easy to get wrong.
- **Decision.** Four layers, each with one rule (CONTRIBUTING §4). An endpoint in `public/api/` only calls `Guard` (login, role, CSRF), reads the input, calls one service and returns JSON. Services in `src/Services` and `src/Simulation` hold the business rules and throw typed exceptions that become 400, 403, 404 or 409. Repositories in `src/Repositories` are the only place with SQL, and use prepared statements with `?` only. Pages put data on screen with `textContent` and call the API through `api.js`, which adds the CSRF header.
- **Consequences.** Services can be tested against a test database without a web server, and the safety and savings logic sits in a few classes that the coverage gate watches (§5.2). Reviewers check the layer rules first (CONTRIBUTING §6, items 2 to 4). The cost is more files per feature (endpoint, service, repository, page, script), even for a simple read.
- **Source.** `CONTRIBUTING.md` §4 and §6, §3.1 of this report.

#### ADR-3: Simulation instead of real hardware

- **Context.** The project has no budget for meters or smart plugs (free tiers only, `site/PLAYBOOK.md`; CONTRIBUTING §4). The demo has to give the same result every time and work without internet: the rehearsal script blocks every outside host (§5.4a).
- **Decision.** A scenario CSV (`scenarios/uiu-weekday.csv`) plays one working day minute by minute on a simulated clock (`SimulationEngine`). Everything time-based reads the clock of its place in `sim_state`, never NOW() (CONTRIBUTING §4, "Time"). Only the UIU building plays the simulated day; every other place's clock is the real time (CR-007, `docs/changes/CR-007-two-clocks.md`). During a run, grid carbon and sunshine also come from the scenario (SCRUM-89). Real devices came later as an option: sensor readings over HTTPS or MQTT and an MQTT plug driver (SCRUM-93, SCRUM-99, SCRUM-100; `docs/real-devices.md`).
- **Consequences.** Every rule fires at a known minute. The savings replay runs the same day twice, without and with rules, in a throwaway copy (§4). Tests and CI need no hardware. The costs: the results describe a scenario day, not measured use, and the scenario's carbon and sunshine values are illustrative until their sources are checked (§10, SCRUM-72). Mixing the two clocks caused a real bug (manual overrides used `NOW()`); it was fixed with a regression test (§4, `docs/testing/bug-log.md`).
- **Source.** `docs/api.md`, §1.3 and §4 of this report, `CONTRIBUTING.md` §4.

#### ADR-4: A state machine for every device change

- **Context.** Three sources changed devices at first: a person (`MANUAL`), a rule (`RULE`) and the scenario (`SCENARIO`), as in the `device_state_log.source` column of `database/schema.sql`. Schedules (`SCHEDULE`, SCRUM-121) and after-hours switch-offs (`AFTER_HOURS`, SCRUM-122) were added later. A rule must never switch off a safety-critical device (NFR-03), and every refused change must be logged (NFR-04).
- **Decision.** Every state change goes through `DeviceStateMachine` (CONTRIBUTING §4). It checks the from and to states, the category, the safety-critical flag and the source. A refused change throws and writes one log line. An allowed change is then written to `device_state_log` with its source (FR-06).
- **Consequences.** The safety rule lives in one class with 100% line coverage, and CI fails if `RuleEngine` or `DeviceStateMachine` loses a covered line (`bin/coverage-gate.php`). The rule engine records a refused safety action as `BLOCKED_SAFETY`, and the alert service raises `SAFETY_BLOCKED`. States that apply to one category only (THROTTLED and PAUSED for EV chargers) are added in one place. The cost is that every write path has to pass through it. The MQTT plug driver adds a second check of its own and never sends OFF to a safety-critical plug (`src/Devices/MqttDriver.php`).
- **Source.** `src/Services/DeviceStateMachine.php`, `tests/Unit/DeviceStateMachineTest.php`, `.github/workflows/ci.yml`.

#### ADR-5: A static showcase site with a recorded day, and no live server (superseded by ADR-6 on 22 December 2026)

- **Context.** The app runs on one laptop, so examiners and visitors cannot reach it. Free PHP and MySQL hosting sleeps when idle, asks for card checks or needs database changes (hosting research of 17 December 2026, `site/ARCHITECTURE.md` ADR-1). The domain's DNS is already on Cloudflare (ADR-2 there).
- **Decision.** Each site build records the real engine's output for one day on a throwaway database, and the visitor's browser replays it (`site/recorder/record.php`, `demo-api.js`). The site is deployed to Cloudflare Pages from GitHub Actions. A push to `main` updates a preview; the live site changes only when the Site workflow is run by hand with `target=production` (`.github/workflows/site.yml`).
- **Consequences.** Nothing runs on a server and nothing costs money. The build fails if `dist/` holds PHP, SQL, `.env`, the demo password, a token pattern or a link to the private repository, and the site sends a strict CSP (`default-src 'self'`). The costs: a visitor's changes stay in their own browser, anything not recorded cannot be shown, and the recording must be rebuilt whenever the app's behaviour changes (for example after PR #64).
- **History.** Change request CR-001, approved on 18 December 2026, proposed replacing this site with the live app on an Oracle Always Free VM. The app-side work was merged: live mode, the sensor readings API, the MQTT bridge and the demo account (PRs #61 and #62). On 19 December 2026 the server was dropped: Oracle had no free capacity in the Mumbai home region for either free shape (A1.Flex and E2.1.Micro), and the team chose not to pay, so this decision stood until ADR-6. The server kit (`deploy/`, `site/SERVER.md`) is kept for anyone who hosts the app later.
- **Source.** `site/ARCHITECTURE.md`, `site/CR-001-live-app.md` (amendment of 19 December 2026), `.github/workflows/site.yml`.

#### ADR-6: The real app on shared cPanel hosting, with a cron that moves the clock

- **Context.** The showcase (ADR-5) could not show what the app does with a server behind it: real accounts and approval, the set-up wizard saving a place, rules acting on their own, the savings run. The team lead already pays for a shared cPanel hosting plan (DianaHost) with PHP and MySQL, so hosting the app there adds no cost. Shared hosting allows no long-running process, so nothing can tick the simulation clock between page loads, and the old clock counted at most 5 seconds of real time per tick (`SimulationEngine::MAX_REAL_SECONDS_PER_TICK`).
- **Decision.** The app itself runs at `ecosync.mahadihasantanmay.com` (SCRUM-138, PRs #116 and #119), on PHP 8.1 and MariaDB 10.6. Only `public/` is the web root; `.env` (permissions 600), `src/` and `database/` sit outside it, behind a deny-all `.htaccess`. `deploy/cpanel/build-zip.sh` builds the upload zip from a git commit with the production `.htaccess` (CSP, HSTS, `nosniff`, `Referrer-Policy`, `X-Frame-Options`, HTTP to HTTPS), a `.user.ini` with error display off, and an `.env` template. A cron job runs `bin/sim-tick.php` every minute; a cron tick counts up to 2 minutes of real time (`MAX_REAL_SECONDS_PER_CRON_TICK`), so the clock and the rules keep running with no page open. The domain's Cloudflare record points to the host (DNS only) and cPanel AutoSSL issues a Let's Encrypt certificate. A release is a new zip, uploaded and extracted over the app folder, after CI passes and the owner says yes.
- **Consequences.** Visitors and examiners use the real app: sign-up, approval, the wizard, the dashboard, the Eco Board and the savings run, against the database. The cost: the clock moves in one-minute steps between page loads; the MQTT bridge (`bin/mqtt-bridge.php`) cannot run, because shared hosting allows no long-running process, so real plugs still need a VPS; deploying is a manual upload, not a pipeline. The showcase on Cloudflare Pages is kept as a fallback until after the project show.
- **Source.** `docs/deploy-cpanel.md`, `deploy/cpanel/`, `bin/sim-tick.php`, `tests/Integration/SimulationEngineTest.php` (the cron tick tests), `AUDIT.md` (22 December 2026, in git history at cce4a11). The upload kit and the cron script are in PRs #116 and #119, merged into `main` on 22 December 2026 at 04:11 (+06).

### 3.4 User interface

- Design: "Mono Yellow" by Masud (`docs/design/`): zinc greys with one yellow accent, light and dark themes, used by both the app and the showcase site (SCRUM-95). Since the evening of 25 December 2026 the signed-in pages have a soft yellow-to-green background, a wish from the team's live test; the start, sign-in and Eco Board pages and printed reports keep the plain one.
- The theme follows the device setting on the first visit and remembers the user's choice; the lobby Eco Board opens in dark mode.
- Accessibility: yellow is only a fill in light mode (never thin text), text pairs reach 4.5:1 and form borders 3:1, carbon levels are always written (Low, Moderate, High), every page works by keyboard and at 390 px wide, and all motion stops when the device asks for reduced motion.
- Rules read as sentences ("When a zone is empty for at least 30 minutes, then switch the lights off."), with a live preview while one is being built (SCRUM-79).

### 3.5 Sensors and data sources

What EcoSync can detect about a room and the grid, and how each value gets in. Readings arrive over HTTPS with a key per sensor (`POST api/readings.php`) or over MQTT (`docs/real-devices.md`). A device or room without a sensor follows the simulated day in the UIU building; elsewhere the device counts its rated power while it is on, as an estimate (CR-007). After 10 minutes of silence a room follows it again, and a device with a meter is shown as silent and counts no energy.

**Table 8.** What EcoSync can read, and how

| Value | How it gets in | Hardware that could send it (examples, not tested on real devices) |
|---|---|---|
| Room in use or empty | QR check-in from a phone; a room sensor (`{"zone": "Room 301", "occupied": true}`, or MQTT `ecosync/<zone>/occupied`); or the scenario file | A motion or presence sensor on an ESP32 |
| Room temperature, CO2 and PM2.5 | The room's sensor key (`{"zone": "Room 301", "temperature_c": 27.4, "co2_ppm": 1350, "pm25": 12.5}`, SCRUM-123) or the scenario file | A CO2 and temperature sensor (such as an SCD40) and a PM2.5 sensor (such as a PMS5003) on an ESP32 |
| Power per device (watts) | A meter or smart plug (`{"device": "AC-301", "watts": 1480}`, or MQTT `ecosync/<device>/watts`; Tasmota energy messages are understood) | A Tasmota or Shelly smart plug for small loads; a clamp meter for ACs |
| Outside weather: temperature, cloud cover, sunlight | Open-Meteo (free, no key), cached for 5 minutes | None |
| Outside air: US AQI, PM2.5 and PM10 (shown on the Eco Board) | Open-Meteo Air Quality (a model, not a local sensor) | None |
| Grid carbon intensity | Electricity Maps, or a fixed sample value without a key; the scenario file in the simulation | None |
| Rooftop solar output (watts) | An inverter posts its watts with the sensor key of any device or room in its place (`POST api/solar-readings.php`, SCRUM-124); without readings, an estimate from the panel size and the sunlight | A solar inverter that can send HTTP requests |

Not measured: humidity and light level. Each would need a new reading type and a rule that uses it (§10).

## 4. Implementation notes

- **Simulated time.** Everything time-based uses the clock of its place, never NOW(): rules, grace periods, overrides, occupancy and energy readings. This was a real bug: manual overrides first used real NOW() and expired at the wrong time. It was found in review and fixed with a regression test.
- **Savings.** The scenario day is replayed twice in a throwaway copy: once with no rules (baseline) and once with the rules. `EnergyIntegrator` turns the watt readings into kWh. CO2 is counted by time of day: each kWh, in both replays, at the grid carbon the scenario sets at that moment (550 g/kWh, 680 from 17:00 to 20:00, 560 after on the weekday), the same values the rules act on; 0.55 kg/kWh from `settings` is used only where the scenario sets none. Money = each kWh at the price of its hour for the place's customer class (campus: BDT 11.32, 15.72 from 17:00 to 23:00; table `tariffs`, BERC order of 3 June 2026). The CO2 factor is in `settings`, and the sources are discussed in `docs/research-figures.md`.
- **Public pages** (Eco Board, check-in) show no emails, tokens or device names. A test checks the Eco Board JSON for each of these.
- **Scenario-driven carbon and sunshine** (SCRUM-89). A scenario row such as `17:00,carbon,grid,680` wins over the live API while the simulation runs. The value is read from the file at the simulated time, so nothing is stored and Reset clears it.
- **Savings per rule** (SCRUM-78). Each device's saving goes to the rule that changed it in the automated replay; an AC that two rules changed is split by time between them, and what cannot be split is reported as "Combined effects" instead of being guessed, so the rows always add up to the total.
- **Schedules** (SCRUM-121). A schedule says what a device's state should be inside its window, not only when to switch, so a jump of the simulated clock past the on time still ends with the device on. At the end of a window it switches the device off once; `handled_until` keeps a window's switch-off from acting twice. The savings replay and the what-if planner run the rules alone, so schedules are not part of the saving.
- **After-hours alerts** (SCRUM-122). The after-hours pass takes a database lock, so two dashboards ticking at once raise one alert per device (fix f38e091). An answer, or the pass that switches off a device nobody answered for, first claims the alert and only then switches the device, so a second answer gets 409; Reset closes unanswered alerts and ends every Keep on, because the simulated clock never passes midnight (fix f5d00cb). Turn off is a normal manual switch, so the log names the person.
- **Solar** (SCRUM-124). Solar power (kW) = size (kW) x sunlight (W/m²) / 1000 x 0.75, the performance ratio for heat, dust, wiring and inverter losses (`SolarMath`). Only solar used on the place counts as grid energy avoided; the battery is the Energy flow card's (one model), and a recorded day gives the card's own figures. An inverter reading counts until the next one for at most 10 minutes, and the minutes of an hour that no reading covers are estimated (fix 99b471e). The yearly report calls the monthly report for each month, so every yearly total is the sum of the months.

## 5. Testing

### 5.1 Automated tests (PHPUnit)
The latest CI run in the table (PR #196, 1 January 2027) has **1,919 tests and 14,194 assertions, with no failures**; 10 tests are skipped.

For PR #138 (24 December 2026) CI could not start (§7). The unit and integration tests were run on a Windows laptop with PHP 8.2 instead: 1,460 tests, of which 1,456 passed, 2 were skipped and 2 failed because they start outside programs in a way that does not work on Windows. One speed test failed while other tests shared the laptop, and passed when run alone. The tests of the showcase build were not run.

For PR #141 (evening of 24 December 2026) CI could not start either. On the same laptop, 720 unit tests ran and the same 2 failed. Of 767 integration tests, 2 were skipped, one missed its 5-second limit (the planner: 5.5 to 9.3 s), and one had relied on the old charger load; it was corrected and passed. The recorded demo passed its 134 browser checks, and 31 of 31 build tests.

For the release of 25 December 2026 CI could not start either. On the same laptop, 736 unit tests ran and the same 2 failed; they gave the same result on PHP 8.1, the version of the server. All 828 integration tests passed except 2 skipped on Windows and one that counted files other test runs were writing at the same moment; it passed twice alone. The recorded demo passed its 135 browser checks, the demo script ran through in 67.7 s, and 100 accessibility runs (every page, two themes, phone and laptop width) found no problem.

For the two afternoon releases of that day the same laptop ran 736 unit tests (the same 2 failed) and 851 integration tests: 2 were skipped on Windows, and the one that counts files failed in the parallel run and passed alone. Before that, the 828 integration tests of the sign-up change ran on PHP 8.5 with only the 2 Windows skips. After the last change to the clocks only the affected test classes were repeated. The demo script and 1,212 of 1,220 permission checks passed as before, and 88 accessibility runs found no problem. Start at has its own browser test (`tests/browser/start-time.mjs`), and playing to 11:30 in steps of an hour, a quarter of an hour or a minute gave the same 3,578 readings and 45.411 kWh. The offline demo, whose simulation buttons PR #146 had hidden, passes its 135 checks again.

For the evening release of that day (PR #150) CI could not start either. On the same laptop, 736 unit tests ran and the same 2 failed. The full integration run (860 tests) was made after the caretaker check-in and before the last page changes: the Eco Board class cannot run on Windows, and the one that counts files failed in the full run and passed alone. The five classes of this release passed again on the released code (45 tests), and PHPStan found no errors. The demo script ran through in 58.5 s, the offline demo passed its 135 checks, and the text on the new background had enough contrast on 12 pages in both themes.

**Table 9.** Test totals on `main` over the project

| Date | State of `main` | CI run | Tests | Assertions | Lines covered |
|---|---|---|---|---|---|
| 19 December 2026 | Rules, reports, savings (a2af121) | 50530338582 | 1,087 | 3,506 | 93.12% (3250 / 3490) |
| 21 December 2026 | Platform features and room climate (b25057d); the same after the audit (12e66cb, run 50788965281) | 50669048743 | 1,429 | 5,251 | 91.19% (4345 / 4765) |
| 22 December 2026 | CR-003, solar and grid (7f36ffc) | 50969941080 | 1,456 | 8,557 | 89.95% (4573 / 5084) |
| 23 December 2026 | Account roles, UIU building, place plans, account recovery and the sign-in fixes (60a0e18) | 51251223088 | 1,544 | 9,205 | 90.53% (5442 / 6011) |
| 23 December 2026 | Notification bell, announcements, room off and monthly budget (PR #132 before its merge, 4220fc5) | 51273897050 | 1,552 | 9,299 | 89.10% (5453 / 6120) |
| 1 January 2027 | Everything up to sharing a place and What's new (PR #196 before its merge, 60cf218) | 53163069968 | 1,919 | 14,194 | 86.41% (8014 / 9274) |

- The tests run in CI on PHP 8.1, 8.2 and (since the end of December) 8.5 with MariaDB, for pull requests to `main` that change more than documents or pictures. Until 24 December 2026 they ran on every pull request and every push to `main`. That morning the billing limit stopped them (§7); they run again since 27 December 2026.
- Every new feature is merged with a regression proof: the new test was shown to fail with the change removed.

```
TEST_DB_USER=... TEST_DB_PASS=... TEST_DB_REQUIRED=1 vendor/bin/phpunit
```

### 5.2 Coverage (NFR-06)
Measured with PCOV by the CI coverage job (CI run 51251223088 on 60a0e18, 23 December 2026):

**Table 10.** Line coverage

| Scope | Lines |
|---|---|
| Whole codebase | 90.53% (5442 / 6011) |
| `RuleEngine` | 100% (166 / 166) |
| `DeviceStateMachine` | 100% (31 / 31) |
| `AlertService` | 97.41% (113 / 116) |
| `RuleService` | 97.78% (44 / 45) |
| `SavingsCalculator` | 97.51% (196 / 201) |

The earlier totals are in the table in §5.1. CI fails a pull request when line coverage drops below 85%, or when `RuleEngine` or `DeviceStateMachine` loses a covered line (`bin/coverage-gate.php`, SCRUM-80). CI also runs PHPStan at level 6 on `src/` and `public/api/`, with no baseline.

NFR-06 is met: the rule engine and state machine are well above 80%.

To rerun: `composer coverage`. An early summary page is in the appendix. `src/Http`, `src/External` and `bootstrap.php` show 0% because they run only inside a real web request. Those requests are made by the Selenium tests, the automated dry run and 18 HTTP-level test classes, in separate PHP processes that PCOV does not measure.

### 5.3 Browser tests (Selenium)
`tests/selenium` covers sign-in for each role, device switching, the question before a safety-critical device is switched off, privacy between Spaces, creating a rule, and the Reports page of an ordinary User. The suite was run again on 2 January 2027 on a fresh copy of the live code: 8 of 8 passed (one clean-up step timed out on a busy laptop and passed when repeated). It was updated for the CR-002 roles and run on 23 December 2026 against a freshly seeded local database (Python 3, Selenium 4.55.0, headless Chrome on Windows): 8 of 8 passed.

```
tests/selenium/test_device_toggle.py::test_owner_switches_normal_device_off_and_on PASSED
tests/selenium/test_device_toggle.py::test_switching_off_a_safety_critical_device_asks_first PASSED
tests/selenium/test_device_toggle.py::test_another_user_cannot_see_or_switch_the_building PASSED
tests/selenium/test_login.py::test_super_admin_lands_on_the_account_panel PASSED
tests/selenium/test_login.py::test_building_operator_lands_on_the_dashboard PASSED
tests/selenium/test_login.py::test_wrong_password_is_refused PASSED
tests/selenium/test_rules_and_reports.py::test_owner_creates_the_rule_from_the_user_trial PASSED
tests/selenium/test_rules_and_reports.py::test_reports_shows_an_ordinary_user_the_summaries_and_no_error PASSED
```

Run them once more on the lab PC before the demo (`tests/selenium/README.md`).

### 5.4 UI check (SCRUM-47)
Every page was checked with Playwright at 390x844 (phone) and 1920x1080 (lobby screen), as Super Admin and as Admin/Operator. There was no sideways scrolling and no console errors. The fixes are in PR #37.

### 5.4a Website, showcase and demo checks

- `site/tests/smoke.mjs`: every page of the built site at 390 and 1280 px; fails on console errors, failed requests or sideways scrolling.
- `site/tests/demo.mjs`: 134 checks of the recorded demo (dashboard, zones, reports, alerts, rules, check-in and other pages), including the savings figure and the per-rule split (Site run on 7f36ffc, 22 December 2026).
- A content-security check opens every page with the live CSP in light and dark at both widths; any blocked script or style is an error.
- `tests/rehearsal/dry-run.mjs --offline`: the full 5-minute demo script on a fresh database with every outside host blocked. It passed in 37 seconds on Linux, and in 67 to 107 seconds on a Windows laptop on 23 December 2026, with the account roles.
- Audit of the live app, 22 December 2026 (`AUDIT.md` in git history at cce4a11, fixes in PR #119), with the roles as they were that day, after the move to cPanel (ADR-6). Every role was used on the live app. A visitor gets 401 from all 21 protected endpoints; a pending account is refused at login ("Account not active"; a deactivated one goes through the same check, `AuthService::login`); an Admin/Operator gets 403 for the clock, the savings run, the users list and sensor keys; the Super Admin opens all 12 app pages. axe-core found no violations on any of the 12 app pages as either role, and no page scrolled sideways in light or dark (as the Super Admin at 375, 768, 1280 and 1920 px, as an Admin/Operator at 375 and 1280 px). After the fixes (English-only appliance names, the phone login form on the first screen, the role shown as "User", bcrypt cost 12, a favicon, meta and social tags, a 404 page) and the new landing page, Lighthouse on the live site scored 99 to 100 in Performance, Accessibility, Best practices and SEO on the landing, login and Eco Board pages, on mobile and desktop. A savings run on the live server took 1.6 seconds and gave the same 30.99 kWh, 20.34 kg CO2 and BDT 247.92 as §6.
- Repository, design and performance audit, 21 December 2026 (`AUDIT.md` in git history at 5e6aaf5, PR #112). 20 pages of the live site and of CI's build of `main` were opened at 375, 768, 1280 and 1920 px in light and dark: 320 screenshots, with no console errors, failed requests, sideways scrolling or images without `alt`. axe-core (WCAG 2.0, 2.1 and 2.2 A and AA) found no violations on any of the 20 pages in either theme. Lighthouse scored Accessibility, Best Practices and SEO 100 on all 10 pages it was run on, mobile and desktop. The audit listed 55 items, and the 10 with the best severity-to-effort ratio were fixed:
  - the Alerts page on the live site did not open the after-hours list, because Cloudflare Pages serves `alerts.html` as `/alerts`;
  - the dashboard and Eco Board moved while loading (layout shift 0.61 and 0.37 on a phone, down to 0.17 and 0.09);
  - a lone sixth KPI card;
  - a header that wrapped to two rows from 761 to 1279 px, and at 1280 px once an alert count showed;
  - the demo bar cut off on phones;
  - six hero animations running forever (mobile Lighthouse Performance median 77 to 92 over 7 runs on the home page);
  - no pressed state on buttons;
  - this report calling room climate "planned";
  - repository clean-up.

  The layout-shift fixes are partial: the after-hours banner and the greenest-rooms list still move content when they appear. These checks ran in Chromium only, on the demo copies of the app pages, not on the XAMPP app.

### 5.5 API tests (Postman)

[`tests/postman/EcoSync.postman_collection.json`](../tests/postman/README.md) calls 41 of the 44 API files under `public/api/`; PHPUnit tests the three newest over HTTP (`AnnouncementsAndToolsApiTest`). It was updated on 23 December 2026 for the account roles (SCRUM-145).

**Result (Newman 6.2.3, a fresh local install, 23 December 2026):** 282 requests, 654 checks, 0 failed. The run of 21 December, before the account roles, had 229 requests and 529 checks and also passed.

- It signs in as each role in turn: the Super Admin, the UIU account, an ordinary User and an Admin made during the run.
- It checks what each role is refused: the Super Admin and an Admin get 403 for the dashboard and the rules, and a User gets 403 for the rules and the savings run, and 404 for UIU's devices.
- It checks the error codes 400, 401, 403, 404, 405, 409, 413 and 429 where they apply.
- It needs a freshly loaded database: a second run on the same one fails one check, because the first run leaves Lights-301 off.

### 5.5a Security and live-mode checks
[`docs/testing/live-site-checks.md`](testing/live-site-checks.md) (SCRUM-103) covers the app in live mode on the laptop (there was no live server then) and the showcase site, on a fresh install on 19 December 2026. The hosted app (ADR-6) sends CSP, HSTS, `X-Content-Type-Options`, `Referrer-Policy` and `X-Frame-Options` (not `Permissions-Policy`, which only the showcase sent), redirects HTTP to HTTPS and keeps `.env` and the code out of reach (403 and 404), checked on 22 December 2026. The 19 December checks cover the demo account's limits, the readings API (401 for a missing, wrong, revoked or other device's key, 413 over 2 KB, 429 over 60 a minute), the seeded password change, the login lockout, 401 without a session, 403 without the CSRF token, and the site's security headers.

Of the 26 checks, 25 passed and 1 is left for a person. One check failed at first: changing a password did not end sessions already signed in with the old one. That was fixed in SCRUM-108 (a session now keeps a digest of the password hash it logged in with, so the next call after a change gets 401) and the check passed on a rerun. The HTTP to HTTPS redirect and HSTS on the site's domain passed after SCRUM-106. SCRUM-103 is Done: the site also sends `X-Frame-Options` and `Permissions-Policy` (PR #89). The one left needs a browser: the securityheaders.com grade (check S4).

A User's sign-in ends after 7 days without use and after 30 days in all; it survives closing the browser. For the Super Admin and Admins it is 24 hours and 7 days. Its session file is kept in the app's own folder, outside the web root (`src/Http/Session.php`, `SessionLifetimeTest`).

### 5.6 Manual test cases
These runs were made before the account roles changed (CR-002, 22 December 2026). [`docs/testing/manual-test-cases.md`](testing/manual-test-cases.md): 82 cases (TC-01 to TC-82) covering FR-01 to FR-25 and NFR-01 to NFR-07, 27 of them negative. Summary: 82 cases, 79 run, 77 passed (TC-11 and TC-48 failed first and passed after the SCRUM-107 and SCRUM-125 fixes), 2 failed, 3 to run. Ten of them were run in a browser on 2 January 2027, with the current roles. The two that failed: some dashboard updates took a little over 1 second on a busy laptop (TC-37: 0.40 to 1.45 s, average 0.86 s), and the yearly summary prints on two pages, not one (TC-81). The first 42 (FR-01 to FR-18 and the NFRs) were run through the API on a fresh install on 19 December 2026: 35 run, all 35 passed. TC-11 (a zone name sent as a list) failed at first with a server error; it was logged as SCRUM-107, fixed (PR #71) and passed when run again. The 40 cases for the platform features (TC-43 to TC-82, FR-19 to FR-25) were run the same way on 20 December 2026: 34 run, all 34 passed. TC-48 failed at first: an Admin/Operator could move a UIU campus room or device into their own place. It was logged as SCRUM-125, fixed (84fa8ff) and passed when run again, and TC-82 was added for the switching half of that fix. The 3 cases still to run need a phone (TC-27), a big screen (TC-34) and a clean laptop (TC-42). **TO FILL** after that: their pass/fail, screenshots and any bug keys.

Accessibility (SCRUM-81, [accessibility audit](testing/accessibility.md)), 19 December 2026: all 14 app pages were checked with Lighthouse (Accessibility, Mobile) and with axe-core for WCAG 2.2 A and AA, in light and dark theme and with the forms open. Each page's main task was also done by keyboard only, and each page was checked at 200% zoom. After the fixes, every page scores 100 in Lighthouse, axe finds no violations, every task works by keyboard with a visible focus indicator at every stop, and nothing scrolls sideways or is cut off at 200%. Four Minor problems were found and fixed (SCRUM-116 to 119):

- Keyboard focus was lost after switching a device or pressing a simulation button.
- Keyboard focus was lost after closing a form.
- A table cell had no header.
- Read alerts failed the contrast check.

No screen reader was used; a person should try NVDA or TalkBack once. The Yearly summary page (`yearly.html`, SCRUM-124) was added after the audit. On 21 December 2026 axe-core found no violations on its demo copy, in light and dark (§5.4a), and on the other demo pages, which now show the after-hours banner. That check was automated only: the Yearly page, the after-hours banner, the schedule form and the solar panel have not had the keyboard and 200% zoom pass.

Device run (SCRUM-71, [device matrix](testing/device-matrix.md)), partly run. On 20 December 2026, 6 of the 10 pages (dashboard, zones, reports, alerts, rules, check-in) were run on 2 of the 5 columns, Laptop Chrome at 1280 px and the 1920 px lobby width, in a cloud Chromium on the public live demo. 10 of those 12 cells passed. The 2 that failed were the reports page at both widths: the "Saved by rule" chart showed only 3 of the 8 rule names, so a bar could be read as the wrong rule. That was logged as SCRUM-126 and fixed the same day (d93f65a). Both cells passed when run again on 21 December 2026, so all 12 cells run so far pass ([device matrix](testing/device-matrix.md)). On the rules and reports pages the main button is for the Super Admin only and could not be pressed in the demo. Login, signup, users and the Eco Board need the local app. The acceptance criterion (10 pages on 4 of the 5 devices) is not met yet. **TO FILL** after the rest of the run: the Android, iPhone and Firefox columns and the landscape table on real devices, the four pages that need the local app, the Eco Board read from 3 m and its self-update, and the QR check-in from a phone camera.

### 5.7 User trial
The trial (SCRUM-43) was run on 21 December 2026 with 5 students from other sections who had not seen EcoSync before. The results are in [user-trial.md](testing/user-trial.md), merged in PR #113 on 22 December 2026 at 03:52 (+06). The setup, consent text and SUS questionnaire are in [trial-script.md](testing/trial-script.md).

**Table 11.** User trial results

| Measure | Result |
|---|---|
| Task attempts recorded as done without help | 25 of 40 (63%) |
| Done by all 5 | sign up and log in, find the room using the most power, switch off the projector, QR check-in, the planner question |
| Done by none | explain why the Server Rack stays on, create a rule, find the energy saved by rules |
| Average SUS score | 74.0 (the ticket's target is above 75; 68 is the commonly quoted average) |

Three problems were logged. user-trial.md, written on the day of the trial, lists all three as To Do; this is what happened to them on 23 December 2026:

**Table 12.** What was done about the trial's problems

| Ticket | Problem in the trial | Severity | Now |
|---|---|---|---|
| SCRUM-132 | Rule creation fails | Major | Could not be repeated: the building operator saves the trial's rule at the first try, and a Selenium test covers it. The Priority box, which was empty, is now filled in. |
| SCRUM-133 | The saving per rule is hard to find | Major | The dashboard's "Carbon saved today" card links straight to the table. |
| SCRUM-134 | Nobody could say why the Server Rack stays on | Minor | Safety-critical devices say "Rules never switch this off", and switching one off asks first and explains why. |

The changes were tested by the team, not by the trial's participants, so the scores above are unchanged.

**Read these figures with care:**

- The eight tasks in user-trial.md do not match the ten tasks in trial-script.md, so the results cannot be traced to the script.
- The answer recorded for task 8, the planner question ("UIU holiday"), is wrong: the holiday saves 0.00 kWh (§6). The 25 of 40 therefore includes 5 wrong answers; without them it is 20 of 40 (50%).
- Task 6 is recorded as run with an "admin/moderator" account. There was no moderator role, and at the time of the trial only the Super Admin could add rules, so the refusal behind SCRUM-132 may have been that limit and not a fault. Since CR-002 the rules belong to the UIU account, and other accounts had no Rules page. Since 31 December 2026 every place has its own rules, and its owner adds a suggested one with one press.

### 5.8 Bug log
Every problem found by testing, the trial or a review is logged in [`docs/testing/bug-log.md`](testing/bug-log.md) (SCRUM-44), with its severity, status, fix and who verified it. Blocker and Major bugs are fixed; Minor bugs are fixed if time allows or listed in §10. The rows found before the formal test runs are already there; the trial and the test runs add the rest. Two came from the test runs on 20 December 2026 and one from the team's own use of the live site on 23 December; all three are fixed:

- SCRUM-125 (Major, found by manual case TC-48): an Admin/Operator could move a UIU campus room or device into their own place, and switch devices in a place someone else created. The fix limited such moves to the Super Admin and made switching by hand follow the place's edit rule; since CR-002 only the owner of a place can change or switch anything in it (84fa8ff, test `PlaceMovesTest`).
- SCRUM-126 (Minor, found by the device run): the reports "Saved by rule" chart hid most rule names. The chart now shows only the rules that saved something, with short names, and every rule stays in the table under it (d93f65a).
- Sudden sign-outs (Major, reported by Masud and Rohana on the live site): the host deleted a session after about 24 idle minutes, and an old tab could replace a new sign-in. A sign-in then lasted 12 idle hours (7 days since 24 December), and a form keeps what was typed (PR #129, test `SessionLifetimeTest`).

## 6. Results: savings
One savings run on the seeded "UIU weekday" scenario:

**Table 13.** One savings run on the UIU weekday

| | Value |
|---|---|
| Baseline (no automation) | 204.332 kWh |
| With automation | 140.724 kWh |
| **Saved** | **43.208 kWh (21.1%)** |
| CO2 avoided | 25.725 kg (at the grid carbon of each hour) |
| Money saved | BDT 615.65 (at 11.32 BDT/kWh, 15.72 from 17:00 to 23:00) |
| Car charging held back, not a saving | 20.400 kWh (13.872 kg, BDT 320.69) |

What this means:

- The baseline is the recorded day with everything on all day: nobody switches anything off by hand. Both sides are simulated on the pilot floor, not metered.
- A floor where people switch things off themselves would save much less. If the lights, ACs and projector went off by hand when each room's last use of the day ends, the day would use 150.70 kWh, and the rules would still save 7.73 kWh (5.1%), in the gaps between classes. So 43.21 kWh is the upper end for this floor. A plain timer is a third comparison: if it switched lights and ACs off at the last use of each room (except the AC that cools the server rack), it would save 37.30 kWh, 86% of the result, but only with a perfect closing time for every room. These figures come from a separate script that reads only the scenario file; it also reproduces Table 13.
- The floor is four rooms and one 7 kW EV charger that charges from 16:00 to 21:00.
- The research summary (`docs/research-figures.md`, section 4) compares this with published occupancy-control savings.
- Most of the saving (33.8 kWh, 78%) is rule 11 switching off the ACs of empty rooms, and rule 12 switches them back on when people return. The ACs use 56.90 kWh in empty rooms. Of that, 16.67 kWh is the Lab 4 AC, which stays on for the Server Rack, and 6.41 kWh is the 30 minutes before each switch-off.
- Rule 1 pauses the EV charger from 17:00 to 20:00, when rule 6 restarts it. That holds back 20.4 kWh: the car leaves at 21:00 with 13.6 kWh instead of 34. Until 24 December 2026 this was counted as saved (63.61 kWh, 31.1%). It is now reported on its own, on every page. If the car took the 20.4 kWh later at 560 g/kWh instead of 680, the shift would avoid about 2.4 kg CO2 and no energy.
- The lights save 8.4 kWh (19%): rule 3 switches them off in empty rooms and rule 5 switches them back on when people return, so they are on whenever a room is in use.
- The raised setpoint saves 0.98 kWh (2%), an estimate. It saved 2.19 kWh before rule 11; more than half of that was in empty rooms, whose ACs are now off.
- **Saving per rule** (SCRUM-78, Reports page): each device's saving goes to the saving rule that changed it. A comfort rule (5 to 8 and 12) gives back part of that saving, so its effect is netted into the saving rule it undoes (SCRUM-90). An AC changed by two saving rules is split by time: the hours it was off go to rule 11, the hours it ran warmer to rule 2. What cannot be split is shown as "Combined effects". On the seeded weekday:

**Table 14.** Saving per rule on the UIU weekday

| Rule | Decisions | Saved kWh | CO2 saved kg | BDT saved |
|---|---|---|---|---|
| AC off in empty zones (net of rule 12) | 9 | 33.824 | 20.074 | 480.99 |
| Pause EV chargers at high carbon (net of rule 6), held back and not in the total | 1 | 20.400 | 13.872 | 320.69 |
| Lights off in empty zones (net of rule 5) | 12 | 8.400 | 4.982 | 119.20 |
| Raise AC setpoint at high carbon (net of rule 7) | 3 | 0.984 | 0.669 | 15.47 |
| Lights on when a zone fills | 8 | 0 (netted) | | |
| Resume EV chargers when carbon is normal | 1 | 0 (netted) | | |
| Restore AC setpoint when carbon is normal | 3 | 0 (netted) | | |
| AC back on when a zone fills | 6 | 0 (netted) | | |

  The decisions are those of the pilot floor. With the whole UIU building loaded the rules also decide about its other ACs (310 setpoint decisions instead of 3), but those devices have no readings on this day, so the saving is the same. Rule 4 (start delayed loads at high solar) had no delayed load to start, so it saved nothing.

**Other kinds of day** (SCRUM-82, with the seeded rules; rules 9 and 10 do not act in a replay, §10; what-if planner, SCRUM-84):

**Table 15.** Saving on three kinds of day

| Scenario | Energy without rules | Saved | CO2 avoided |
|---|---|---|---|
| UIU weekday | 204.33 kWh | 43.21 kWh (21.1%) | 25.73 kg |
| UIU exam week | 228.79 kWh | 18.31 kWh (8.0%) | 10.87 kg |
| UIU holiday | 35.07 kWh | 0.00 kWh | 0.00 kg |

The exam week saves less because its rooms are busy from 08:00 to 21:00: rule 11 saves 13.83 kWh there, the lights 2.62 and the setpoint 1.86. The EV pause holds back the same 20.40 kWh on both days. On the holiday only the always-on server rack and network switch draw power, so the rules have nothing to save. That is the expected result, and the tests check that a holiday saves less than an exam week.

**How the saving changed during the project** (the same recorded weekday, one day):

**Table 16.** How the saving changed during the project

| Stage | What changed | Energy without rules | Saved | CO2 avoided | Money |
|---|---|---|---|---|---|
| Until 19 December 2026 | Only rule 3 (lights off) could act | 170.33 kWh | 14.62 kWh (8.6%) | 8.04 kg | BDT 116.96 |
| SCRUM-76 (PR #64) | A 7 kW EV charger joins the floor; rule 1 pauses it and rule 2 raises each running AC from 24 to 26 °C | 204.33 kWh | 46.92 kWh (23.0%) | 25.81 kg | BDT 375.36 |
| SCRUM-77 (PR #68) | Rule 5 switches lights back on when people return; the savings replay keeps the readings of devices that were off | 204.33 kWh | 40.70 kWh (19.9%) | 22.39 kg | BDT 325.60 |
| SCRUM-90 | Comfort rules: the EV charger restarts at 20:00 when carbon is normal, the ACs go back to 24 °C, and ACs come on in occupied rooms when it is 28 °C or more outside | 204.33 kWh | 30.99 kWh (15.2%) | 17.05 kg | BDT 247.92 |
| CO2 by hour (PR #81) | CO2 is counted at the grid carbon of each hour instead of one 0.55 kg/kWh rate; energy and money are unchanged | 204.33 kWh | 30.99 kWh (15.2%) | 20.34 kg | BDT 247.92 |
| Empty-room AC rules, 23 December 2026 | Rule 11 switches off the ACs of rooms empty for 30 minutes, except beside a running server rack; rule 12 switches them back on. Without the two rules the result is still 30.99 kWh | 204.33 kWh | 63.61 kWh (31.1%) | 39.60 kg | BDT 508.87 |
| Charging held back taken out, 24 December 2026 | The 20.4 kWh the paused EV charger does not deliver are no longer a saving. The rows from SCRUM-76 on include them; without them the row above is this one. The replays are unchanged | 204.33 kWh | 43.21 kWh (21.1%) | 25.73 kg | BDT 345.67 |
| Prices by class and hour, 25 December 2026, now | Money uses BERC's prices of June 2026 for a campus at 11 kV (class MT-5) by the hour, instead of BDT 8 all day. Energy and CO2 are unchanged | 204.33 kWh | 43.21 kWh (21.1%) | 25.73 kg | BDT 615.65 |

- The baseline rose because the EV charger was added, not because the floor uses more energy.
- SCRUM-77 and SCRUM-90 lowered the saving on purpose: before them, lights counted as off all day even while rooms were in use, and the charger and the ACs never came back from a high-carbon hour. The lower figure was the more honest one. The rise on 23 December comes from the two new rules alone: the day, the baseline and the other rules are the same.
- Today's 25.73 kg comes from the ACs of empty rooms (20.07 kg), the lights through rules 3 and 5 (4.98 kg) and the AC setpoint from 17:00 to 20:00 (0.67 kg). The charging held back would have caused 13.87 kg, all at 680 g/kWh; it is not in that figure. Until CO2 was counted by hour, one 0.55 kg/kWh rate gave 17.05 kg for the rules of that time instead of 20.34 kg: it undercounted exactly the savings the carbon rules exist for. The grid carbon values in the scenario are illustrative (`docs/research-figures.md`). The AC figure is an estimate (6% less AC power per °C).

The Reports page after this run is in Figure 5. Figure 6 is the lobby Eco Board at 09:31 of the pilot day, with the real outdoor air of 23 December 2026. Room 301 and Lab 4 have been in use for an hour, so they are ranked.

![Reports page after a savings run](presentation/img/reports.png)

**Figure 5.** The Reports page after a savings run: 43.21 kWh saved, split per rule, with the charging held back shown apart

![Eco Board with the greenest-rooms leaderboard](presentation/img/ecoboard.png)

**Figure 6.** The Eco Board on the lobby screen at 09:31 of the pilot day

## 7. The live website
Since 22 December 2026, **https://ecosync.mahadihasantanmay.com** is the real EcoSync app on the team lead's shared cPanel hosting (ADR-6, SCRUM-138):

- a landing page at `/` for visitors who are not signed in: what EcoSync does, an animated picture of power flowing from the grid to a building whose rooms light up and go dark, how it decides, the pilot results and who it is for; a signed-in user goes straight to the dashboard;
- sign-up by email link, the set-up wizard, the dashboard, rooms, rules, reports, alerts, the planner and, for the Super Admin and Admins, the Account panel, all against the server's database;
- the public Eco Board;
- the simulated pilot day, kept running by a cron job every minute (ADR-6).

The live site runs commit `e0d4ab4` (PR #202, a question before Reject and the power cut on the start page, and PR #203, one pull of the theme cord is one step) since 2 January 2027, about 17:28. Before the upload the full backup was restored on a PC (439 files, 42 tables, 977,514 rows) and signed in to with the old and the new version; afterwards the 30 changed files on the site matched the repository. `7370595` (PR #200, fresh pages after a release) ran from about 08:58; `abfa92a` (PR #197, the check before the show, and PR #198) ran from about 08:37, `c744fad` (PR #194, What's new) ran from about 21:14 on 1 January, `c525a42` (PR #192, a correction in the user manual) ran from about 20:46, `73c9f0f` (PR #190, the new user manual) ran from about 20:30, `5214cd2` (PR #188, sharing a place) ran from about 17:08, `7b472a9` (PR #186, EcoSync as an app on the phone) ran from about 13:58, `683f956` (PR #184, the day bar and the window blind) ran from about 13:16, `8d963f1` (PR #182, sign-up by email link) ran from about 11:52, `4fcbafd` (PR #181, the budget forecast and alerts) ran from about 07:24 and `4e25a62` (PR #180) ran from about 06:57. After CR-003 (`7f36ffc`) came, on 22 and 23 December: the account roles, private Spaces and the Account panel (CR-002); the UIU building; place plans (CR-005); a sign-in page that fits one screen; account recovery (CR-006); the notice that a report was answered; and the notification bell with announcements, room off and the monthly budget. The morning release of 24 December (`399ad08`, PR #138) added the fixes from the audit (`AUDIT.md` in git history at cdbf183), the two AC rules for empty rooms, account deletion, room QR codes and sensor keys for every owner. The afternoon release (PR #139) added the tabbed Account panel, the My account page, messages by audience, emails to account managers, the page bar and the fixes from the live test. The evening release (PR #141) added the fixes from the second audit: the corrected saving, the charger's load, the set-up wizard and the redrawn dashboard, Reports and set-up pages. The four releases of 25 December (PRs #144, #146, #147 and #150) are described below. Migrations 019 to 051 were applied to the live database, each after a backup (there is no 036). The domain has SPF and DKIM records since 23 December, and a real reset email reached a Gmail inbox that night. Choosing a new password from that link has been tested on a local copy, not on the live site. PR #182 needed no migration. Before its upload a full backup was made and restored on a laptop: all 420 files and 952,842 rows matched, and the new version opened 26 pages on that data without errors. After the upload the team lead signed up on the live site with a real address: the email arrived and its link opened the account. The error logs did not grow in the 15 minutes after the upload.

Checked on the live app after each release: protected pages and endpoints refuse visitors; `.env`, `src/` and `database/` cannot be fetched; the security headers are sent and HTTP goes to HTTPS; a new account is refused until it is opened, then the wizard opens and saves a place; a rule switched lights off at 01:27 simulated time with no page open, moved by the cron alone (the clock went from 00:17:55 to 02:26:18 in two real minutes at 60x); the savings run matches §6. The first upload, from PR #116 at `c6843b7`, was made on 21 December 2026 and the domain switched to it on 22 December; the audit fixes (`41480bb`) and the landing page with its animations (`5f6b2b6`) followed the same night, each after CI passed. The animations move only `transform` and `opacity` and stop when the visitor's system asks for reduced motion.

**The morning release of 24 December.** GitHub's checks could not start for PR #138, because of a billing limit on the account, so it was merged on the team lead's decision after the local run in §5.1. That run used PHP 8.2; the server runs PHP 8.1, for which the server code was only checked with PHPStan. After the upload, all 70 page, script and style files on the live site matched the commit, the seven public pages opened without errors at 1366 and 390 px, private endpoints refused visitors, and the hourly energy sums matched the minute readings (8,896.52 kWh). After a clock Reset, the Eco Board showed 17.55 kW at midnight; before it, the old release had left it at 356 kW with no room in use.

**The afternoon release of 24 December.** GitHub's checks could not start for PR #139 either, for the same reason, and it was merged on the team lead's decision. On a laptop, the 8 Selenium tests passed, 42 accessibility runs found no problems, and 1,217 of 1,219 permission checks passed; the other two expect an older rule for sensor keys. The full integration run came before the last page fixes, after which only the affected test classes were run again. The planner test missed its 5-second limit on the busy laptop (5.9 s). After the upload, all 71 page, script and style files matched the commit, seven public pages opened without errors at 1366 and 390 px, and private endpoints refused visitors. The pages behind the sign-in were not checked on the live site.

**The evening release of 24 December.** GitHub's checks could not start for PR #141 either, for the same reason, and it was merged on the team lead's decision. The local results are in §5.1 and in [the audit of the second round](audit/2026-12-second-round.md), section 7. The release needs no migration; the database was backed up first (31 tables). After the upload, all 70 page, script and style files matched the commit and private endpoints refused visitors. Signed in as the UIU account, the dashboard, Rooms, Reports, Planner, Rules, the weekly summary, Alerts, Set up, My account and the Eco Board opened and fitted the window. The savings comparison run on the live site gave 43.21 kWh, 25.73 kg CO2 and BDT 345.67, at the price of that day (BDT 8 per kWh). The Account panel, the monthly and yearly summaries, real phones and real emails were not checked on the live site.

**The release of 25 December.** GitHub's checks could not start for PR #144 either, for the same reason, and it was merged on the team lead's decision. The database was backed up first (31 tables, every row count equal to the live one), and the migrations 035, 037 and 038 were imported before the code. After the upload, all 71 page, script and style files matched the commit (3f70e65), seven public pages opened without errors at 1366 and 390 px, and private endpoints refused visitors. Signed in as the UIU account, 14 pages and the four tabs of Rooms opened without an error, and a light was switched on, handed back to the rules and reset. The savings comparison on the live site gave 43.21 kWh, 25.73 kg CO2 and BDT 615.65, at the official price of June 2026; the planner answered in 4.9 s. The Account panel, real phones, real emails and a real smart plug were not checked on the live site.

**The two afternoon releases of 25 December.** GitHub's checks could not start for PRs #146 and #147 either, and both were merged on the team lead's decision; the local results are in §5.1. PR #146 gave UIU and every other place their own clock (CR-007) and made signing in after a sign-up answer the same whether or not the address had an account. The database was backed up first (35 tables, 9,813 rows, equal to the live ones), and migrations 039 and 040 were imported before the code. Minutes later the second clock showed the real time and UIU's day was unchanged. PR #147 added **Start at** to the simulation: the day is played up to the chosen time with every rule and reading. It needs no database change. After each upload, all 72 page, script and style files matched the commit, seven public pages opened without errors at 1366 and 390 px, private endpoints refused visitors and the clock's error log stayed empty. The Accounts page opened for the Super Admin, and the team lead played the UIU day on an Android phone between the two releases. Start at, and the UIU pages after PR #147, were not tried on the live site by the tester. The host still runs PHP 8.1.

**The evening release of 25 December.** The team tested the live site that evening and reported what confused them. PR #150 answers those reports, after the planned code freeze and on the team lead's decision; GitHub's checks could not start for it either (§5.1). A saved schedule is no longer held back by an earlier hand switch. A place can leave its QR check-in to its caretakers, for example the imam, muezzin or khadem of a mosque, who enter a code once. Appliances are found in one box that suggests while typing, the week, month and year are picked from lists, the Reports page of a User shows the month so far and the five devices that used the most, and the signed-in pages have a soft background colour. The database was backed up first (36 tables, 528,977 rows, equal to the live ones), and migration 041 was imported before the code. After the upload, all 72 page, script and style files matched the commit, seven public pages opened without errors at 1366 and 390 px, private endpoints refused visitors and no table had lost rows. Signed in as the UIU account, 12 pages opened without an error at one width (676 px), and Reports showed 43.21 kWh and BDT 615.65. The caretaker check-in, the schedule fix, the pages of an ordinary User and the Account panel were tested on local copies, not on the live site.

**The release of 26 December.** PR #152 answers two more reports of the team. A schedule and a place's working hours can hold up to five times, each with its own days, and the set-up wizard asks for an appliance in one box instead of repeating its name. The database was backed up first (36 tables) and migration 042 was imported before the code. GitHub's checks could not start for this pull request either. Locally, PHPStan found no errors, both wizard browser tests passed and the demo passed its 135 checks. Of the 1,600 PHPUnit tests, two missed a time limit while the parts ran side by side and passed alone; two, and one test of the showcase build, fail only on the Windows test computer because of its paths. After the upload, the seven changed files that were compared matched the commit, and ten pages opened without errors. On the live site a user's schedule with two times switched a laptop on and off twice, each within a minute of the set time.

**The second release of 26 December.** PR #154 fixes the 12 findings of the new-user walkthrough (`docs/testing/walkthrough-2026-12-25.md`); one of them, the hour at which the car charger resumes on the home page, was a mistake of the test and is corrected again. A plan change now names the new electricity price and the safety-critical devices it switches off, a room takes the name of its floor, a home has the hours of a home, and the reports count solar from the moment its size was entered. The database was backed up first (36 tables) and migration 043 was imported before the code. GitHub's checks could not start for this pull request either. Of the 1,605 PHPUnit tests, three missed a time limit while the parts ran side by side and passed alone, and two fail only on the Windows test computer. PHPStan found no errors, a new browser test covers 11 of the findings, and the demo passed its 135 checks. After the upload, the eight changed page and script files matched the commit and the pages opened without errors, also signed in as an ordinary user; nothing was saved in that check.

**The release of 28 December.** It brings the clean-up of the repository with seven small fixes (PR #157) and the user manual on the website (PR #158). It needs no database change. Before it, the whole live site was saved for the first time in one file: 364 files with their SHA-256 values, the server's settings and an export of the database (36 tables, 814,605 rows). That copy was restored on a local computer, where the old and the new version both opened every main page on the restored data and the savings comparison gave 43.21 kWh and BDT 615.65. GitHub's checks could not start for these pull requests either; locally, PHPStan found no errors, and the only PHPUnit tests that failed were one that passes when it runs alone and ten that fail only on the Windows test computer. After the upload, all 75 page, script and style files matched the commit, 15 addresses answered as expected, private files refused visitors, the number of accounts, places, rooms and devices was unchanged and the error logs had not grown 14 minutes later. The signed-in pages were not opened on the live site after this release.

**The second release of 28 December.** PR #160 fixes three findings of the team. The reply box of the Account panel is empty after a reply was sent, every press of **Save solar** says what was saved, and a notification opens in a window with its full text. The text beside the sign-in card now changes every 8 seconds and shows the figures of the public Eco Board. GitHub's checks ran again and all passed (PHPUnit on PHP 8.1, 8.2 and 8.5, coverage, PHPStan, and the build and browser test of the showcase). Two new browser tests cover the changes. There is no database change. The whole site was saved first (365 files, 36 tables, 819,853 rows), and both versions opened every main page on the restored copy. After the upload, all 72 page, script and style files matched the commit, the public pages opened without errors at 1280 and 390 px, and private files refused visitors. The three fixes were tested on a local copy, not signed in on the live site.

**The third release of 28 December.** PR #162 lets the text beside the sign-in card always go on by itself; before, pressing a dot stopped it. On screens from 1400 px a quiet picture fills the empty sides of the signed-in pages: the sources of the power on the left, the building that uses it on the right. The documents name the commits by their numbers in the history as it is since 27 December. All of GitHub's checks passed, and a new browser test checks 13 signed-in pages and several window sizes. There is no database change and no change of the server's code. The whole site was saved first (366 files, 36 tables, 831,806 rows), and both versions opened every main page on the restored copy. After the upload, all 73 page, script and style files and the manual matched the commit, the public pages opened without errors at 1280 and 390 px, and private files refused visitors. The side pictures were tested on a local copy, not signed in on the live site.

**The fourth release of 28 December.** PR #164 makes the background of the signed-in pages one picture as wide as the display. Before, the cable of the side pictures was cut off at the content and ended in the air wherever no card covered it. Now a power line crosses the screen from the grid to the building, over hills, a town and a road. Behind the content the picture is so faint that text keeps a contrast of 4.5:1 on more than 99% of the area, measured in both themes; windows under 1400 px and phones show only that faint part, standing still. All of GitHub's checks passed. There is no database change and no change of the server's code. The whole site was saved and restored first (367 files, 36 tables, 834,580 rows), and the new version opened every main page on the restored copy. One browser crash during these tests could not be explained; it did not come back in 26 more sessions. After the upload, all 73 page, script and style files matched the commit, and private files refused visitors.

**The fifth release of 28 December.** PR #166 corrects an error found in the live error log: when a visitor left before the Eco Board answer was ready, the web server stopped the page in the middle of a query, and the refresh of weather, carbon and air values, which runs after the page on the same connection, failed with MySQL error 2014. The error was repeated on the live site by leaving pages early, and did not come in two control rounds that waited for the answers. The refresh now opens a new connection in that case; a new test fails without the correction and passes with it. All of GitHub's checks passed. There is no database change. The whole site was saved and restored first (367 files, 36 tables, 838,357 rows), and both versions opened every main page on the restored copy. The first upload stopped when the internet connection broke, before anything had reached the server; the second one succeeded. After it, all 73 page, script and style files matched the commit, and pages were left early in four more rounds without the error.

**The sixth release of 28 December.** After the fifth release the changes of the day were checked on the live site as UIU and as the Super Admin; the reply box was checked with its request blocked, so no user got a message. One small fault was found: the Account panel counted 24-hour spans, so a report of the day before could say "today". PR #168 counts by the date, with a check that fails without the correction. The messages beside the sign-in card now change every 5 seconds instead of 8. All of GitHub's checks passed. There is no database change and no change of the server's code. The whole site was saved and restored first (367 files, 36 tables, 850,310 rows), and both versions opened every main page on the restored copy. After the upload, all 73 page, script and style files matched the commit, and the time between two messages was measured on the live page.

**The seventh release of 28 December.** On the home page the dashed line that joins the four steps ran through a card's number while the mouse was on that card, because the moved card was drawn below the line. PR #170 gives the line a gap at each number and keeps the four cards in place on hover; their number lights up instead. A new browser test photographs every number with and without the line, in both themes and at two widths; it fails without the correction and passes with it, also on the live site. All of GitHub's checks passed. There is no database change and no change of the server's code. The whole site was saved and restored first (367 files, 36 tables, 857,883 rows), and both versions opened every main page on the restored copy. After the upload, all 73 page, script and style files matched the commit.

**The release of 31 December.** The theme button now offers System, Light and Dark; System follows the device, also when the device changes. The drawings on the sign-in page, on the home page and behind the signed-in pages used the colours of card borders and nearly disappeared in one theme or the other. Their outlines now have at least 3:1 contrast in both themes on the sign-in and home pages, and the solar scene shows morning, midday, evening and night in the dark theme too (PR #173). A new browser test checks the menu, the keyboard, a change of the device's theme, a 320 px phone and the outlines; it also passes on the live site. There is no database change and no change of the server's code. PR #172 (the first visit to the Eco Board and the home page's menu) was already live. The whole site was saved and restored first (367 files, 36 tables, 943,026 rows), and the new version opened every main page on the restored copy. After the upload, all 73 page, script and style files matched the commit.

**The design release of 1 January.** The first version of a new top bar was rejected by the team lead as too busy, before it went live. The second draws the day of the place under the menu: grey is the power in use, yellow the part straight from solar, and sliding along it reads any ten minutes (`GET api/day.php`, which gives each user only their own places). The menu is plain text with a line under the current page, and it stays while the page scrolls. The theme is a window blind on a cord with three lengths, Light, System and Dark, which also works with a tap and the arrow keys. No migration was needed. Before the upload a full backup was made and restored on a laptop: all 420 files and 964,771 rows matched, and the new version opened 26 pages on that data. After it, the 29 changed page files on the server matched the repository, six public pages opened at laptop and phone size without errors, and the theme test passed on the live site. Nine signed-in pages were opened on the live site with the UIU account without errors, and the power beside the curve matched the dashboard's Active load.

**EcoSync as an app.** The release after it makes EcoSync installable on a phone or computer: an icon, no browser bars, and shortcuts to Rooms, Alerts and Reports. "Install the app" appears only where the browser offers it; an iPhone gets the two steps, because Safari has no such button for websites. Without a connection a page says so. The service worker keeps only that page and its stylesheet, never a page with data, so an old reading cannot look like a current one and nothing personal stays on the device. No migration was needed. The backup made before the upload was restored on a laptop: all 422 files and 971,925 rows matched, and the new version opened 26 pages on that data. After it, the 33 changed files on the server matched the repository, Chrome found no reason not to install the live site, and the page for no connection and the way back were tested on it. The team lead then installed it on a real phone from the live site, and it worked.

**Sharing a place.** The next release lets the owner of a place invite 1, 5 or 50 people with a code, a link or a QR code that works for 7 days (PR #188). The owner chooses between looking only and also switching devices; rooms, rules, schedules, prices and switching a safety-critical device off stay with the owner. A guest sees either their own places or one shared place, never both added up. Migration 051 adds two tables. The full backup made before the upload was restored on a laptop: all 430 files and 992,014 rows matched, the migration ran twice on that data without changing the other tables, and the new version opened 26 pages on it. On the live site the 31 changed page, script and style files matched the repository, visitors without an account were refused, and the page opened for the UIU account. Making and accepting an invitation was tested on the development copy, not on the live site.

**The new user manual.** The evening release of 1 January replaces the manual on the website and its links on five pages (PR #190). The public copy has 61 pages; the copy in the repository has 68, with the appendices for the UIU operator and the Admins. The app's code and the database did not change. The full backup made before the upload was restored on a laptop: all 436 files and 1,006,933 rows matched, and the new version opened 26 pages on that data. After the upload the six changed files matched the repository, and the public pages opened without errors at laptop and phone size. A quarter of an hour later PR #192 corrected one warning in it: ticking the energy rules box in a place without rules adds the 12 suggested rules, which the manual had denied. The Plan page now says so, and a test checks it. Its backup was restored first as well (436 files, 1,031,523 rows), and the seven changed files matched the repository after the upload.

**The check before the show.** Every page and action was tried again with every kind of account on local copies, and the live site was compared with git. PR #197 fixes 40 findings, 15 of them Medium and none Critical or High: for example, a comma in the bill split is one number, a removed guest cannot come back with an old code, and the power cut card survives a lost answer. PR #198 takes the course, the section and the team's names off the website and the manual's cover; a unit test keeps them off. There is no database change. The full backup made before the upload was restored on a laptop: all 439 files and 953,376 rows matched, and the new version opened 26 pages on that data. After the upload 48 of the 49 changed public files matched the repository; the other one is PHP code, which the server runs instead of showing. The findings are in `docs/audit/2027-01-show-recheck.md`.

**Fresh pages after a release.** The check after that upload found that a browser could keep the old dashboard for a while and load the new script with it, which left the power-cut box empty. PR #200 extends the server rule for scripts and styles to pages, so browsers ask for a new version on every load. It also lets the sign-in page fit tablet-sized and half-screen windows without scrolling. A new full backup was restored before the upload: all 439 files and 957,870 rows matched. After it, the pages carried the rule and all 27 changed public files matched the repository.

**What's new.** PR #194 tells users and Admins what changed. After an update one line at the bottom of the first page names it once, and a page lists every update since 22 December, each change marked New, Improved or Solved. The list is one file in the repository (`public/whats-new.json`), written in the same pull request as the change; a unit test checks its numbers, dates and links. Users see what concerns them, the UIU account also what concerns the building, and Admins everything. The newest update stands on the face of an electricity meter whose register counts the updates. There is no database change and no change of the server's code. A browser test makes 20 checks as a User and as a manager, at 1280 and 320 px and in both themes. The full backup made before the upload was restored on a laptop: all 436 files and 1,035,593 rows matched, and the new version opened 26 pages on that data. After the upload all 32 changed files matched the repository, and the UIU account saw the line, the dot and 36 changes, none of them for Admins.

**The second release of 31 December.** The dashboard's Energy flow card has a power-cut drill (PR #175): it compares how long the battery lasts with everything on and with only what matters, switches the rest off when the owner starts a cut, and switches exactly those devices on again when the grid is back. In the full UIU building at 14:30 of the simulated weekday everything together needs 249 kW, more than the 100 kW the battery can give, so the building would go dark at once; what matters runs for 2 h 27 min without sun (measured on a local copy). The same pull request stops the car charger's use from being counted after the car has left, and keeps a relative `MAIL_LOG` out of the public folder. Migration 044 added four columns, first on the restored backup and then on the live database, with the same number of places, devices and accounts before and after. The whole site was saved and restored first (367 files, 36 tables, 952,351 rows), and the new version opened every main page on the restored copy. After the upload, all 75 checked files matched the commit.

**The third release of 31 December.** Every place has its own rules (PR #176): its owner adds the rules the Admins suggest with one press, or makes, changes, pauses and removes their own. Migration 049 added the table of suggested rules and gave the two places that already let the rules run their own copies of the 12 rules; the number of places, devices and accounts stayed the same, and the 12 rules of the UIU building, and so its saving, did not change. The whole site was saved and restored first (374 files, 36 tables, 960,800 rows), and the new version opened every main page on the restored copy. After the upload, all 75 checked files matched the commit, the UIU account's main pages opened without an error, and the error logs had no new line 15 minutes later.

**The release of 1 January 2027.** Four features for the project show went live together: a car that is ready by a set time (PR #177), the home bill by price steps with a public page that splits one meter's bill fairly between rooms (PR #178), the strict savings comparison with a signed certificate that anybody can check by QR code (PR #179), and an estimate of what the switch-offs saved in every other place (PR #180). Migrations 045 to 048 were tested twice on the restored backup before they ran on the live database; the number of places (21), devices (1,846) and accounts (12) stayed the same. The whole site was saved and restored first (381 files, 37 tables, 969,839 rows), and the new version opened every main page on the restored copy. After the upload, all 85 checked files matched the commit, the public pages and the UIU account's main pages opened without an error, and the error logs had no new line 15 minutes later. The strict figure and the certificate appear after the UIU account runs the savings comparison once.

### 7.1 The showcase site, 18 to 21 December 2026
Before the move, the domain served a showcase on the free Cloudflare Pages tier (ADR-5, approved by the team lead):

- the project pages;
- a recorded demo that runs the real app pages in the browser, with no server;
- a progress page built from the merged GitHub pull requests.

It went live on 18 December 2026, served over HTTPS with a free certificate that Cloudflare renews automatically. A merge to `main` updated only a preview copy. The live site changed only when the Site workflow was run by hand with `target=production`, so every release passed the same check first: the preview was smoke-tested, then approved by the team lead. The first release was checked at phone (390 px) and desktop (1280 px) widths: all 12 pages loaded with no errors, and the demo's Reports page showed the same 14.62 kWh saving as the real app.

The release for the project show (SCRUM-131) went live on 21 December 2026 from `main` at `12e66cb`, after the audit fixes (PR #112) and the pitch fixes (PR #111) were merged (Site workflow run 50790715463). The same checks were run on the preview and then on the live domain, in Chromium:

- sign-up, log in and the set-up wizard;
- a rule acting during the replay ("Lights off in empty zones");
- Reports with 30.99 kWh, 20.34 kg CO2 and BDT 247.92 and the "Saved by rule" chart;
- the monthly and yearly summaries and the Eco Board;
- the Alerts page opening the after-hours list;
- 20 pages at 375, 768, 1280 and 1920 px in light and dark (160 screenshots), with no console errors, failed requests or sideways scrolling.

All passed. `main` was then to stay frozen until the evening of 26 December 2026 unless a Blocker was found; PRs #116 and #119 were merged on 22 December 2026 at 04:11 (+06).

The showcase used the Mono Yellow design in light and dark, like the app (SCRUM-95). Its landing page explained how EcoSync decides, with a "Try it" widget that follows the real rule engine, and listed every feature with its status from one `features.json`; its project-status page listed each merged pull request once, with its own date. It is still built by the Site workflow and stays on Cloudflare Pages as a fallback until after the project show; the domain no longer points to it.

## 8. Development process
The counts in this section were read from the GitHub API on 21 December 2026 at 11:46 UTC (17:46 in Dhaka) and include every pull request up to #113. The first count, on 19 December 2026 at 05:43 UTC, covered #1 to #66; its figures are given next to the new ones in §8.6. Dates are Dhaka time (UTC+6).

### 8.1 Sprints
Work was planned in Jira sprints. Each sprint has a goal, and every member has work in it. The Jira dates below were read from the board on 21 December 2026 (Dhaka time). The last column gives the first and last merge of the pull requests that the repository ties to each sprint (by a sprint name in a title, commit or branch, or by a repository document that places the ticket in the sprint).

**Table 17.** Sprints and the work tied to them

| Sprint | Goal | Jira dates (state on 21 Dec) | Work the repository ties to it | Merged |
|---|---|---|---|---|
| 1-2 | Foundation | 16 Dec 20:59 to 19 Dec 23:00; closed on 17 Dec 23:25 | PRs #1 to #10: database, security core, sign-up and login, user approval, dashboard and zones pages, live data, PHPUnit and CI. PR #1's schema commit names "Sprint 2 tables" (SCRUM-6). | 16-17 Dec |
| 3 | Rules, alerts, showcase site | 17 Dec 18:00 to 26 Dec 23:00; closed on 18 Dec 09:58 | PR #11 ("Sprint 3 tables", SCRUM-25, 30) and #12, which was built on it; the 15 PRs integrated through the `integration/sprint3` branch (#17, #18, #20, #21, #22, #26, #27, #29, #30, #31, #32, #33, #34, #35, #36): state machine, rule engine, rules API and page, alerts, activity feed, energy readings, reports, Eco Board, research figures and the site workflow | 17-18 Dec |
| 4 | Every rule live, test evidence, redesign | 18 Dec 11:00 to 1 Jan 2027 23:00; active | SCRUM-42 and 60 (Postman and manual tests, merged 19 Dec), 81 (accessibility audit, 19 Dec), 71 (device run, partly run on 20 and 21 Dec). Work matching the goal: the Mono Yellow redesign, SCRUM-95 (PRs #50, #51, #52), and rules 1 and 2 acting, SCRUM-76 (PR #64). The platform features SCRUM-110 to SCRUM-126 (12 merged PRs between #81 and #108 name those tickets), the audit fixes (PR #112) and the release for the project show (SCRUM-131, 21 Dec) | 18-21 Dec |
| 5 | Trial, report, presentation | 2 Jan 2027 09:00 to 9 Jan 2027 23:00; not started | SCRUM-43, 61, 62 and 63 (trial, manual, evidence, video; placed in Sprint 5 by `who-built-what.md`, and moved to Sprint 4 in Jira). The user manual (SCRUM-61) was merged on 19 and 20 Dec; the others are not merged yet. PR #59 ("Sprint 5 presentation, viva, demo and report work"). The CR-001 tickets, proposed for Sprint 5 in `site/CR-001-live-app.md`: PRs #60, #61, #62 and #65 | 18-19 Dec, so far |
| 6 | Stretch, after submission | 10 Jan 2027 09:00 to 16 Jan 2027 23:00; not started | Nothing merged under this name | |

Pull requests not listed are not tied to a sprint in the repository. The two foundation sprints were run as one Jira sprint. Work ran ahead of the plan: on 21 December 2026 the Sprint 5 tickets SCRUM-46, SCRUM-83 to SCRUM-88 and SCRUM-97 to SCRUM-104, and the Sprint 6 tickets SCRUM-90 to SCRUM-94, were already Done, while those sprints had not started. **TO FILL:** the board and burndown screenshots in the appendix.

Dates ahead, as the repository records them: the viva on 5 January 2027 (`who-built-what.md`), Blocker and Major bugs fixed by 6 January 2027 (`docs/testing/bug-log.md`) and the final demo about 9 January 2027 (`site/CR-001-live-app.md`).

### 8.2 Tickets
Every ticket uses one format: user story, context, step-by-step tasks, files to touch, numbered Given/When/Then acceptance criteria, tests, out of scope, and the branch and PR name. A ticket is ready to start when it has a user story, numbered acceptance criteria and the files to touch, and every ticket it depends on is merged ([CONTRIBUTING §2](../CONTRIBUTING.md#2-definition-of-ready-before-you-start)).

### 8.3 Definition of Done
A ticket is Done when ([CONTRIBUTING §7](../CONTRIBUTING.md#7-definition-of-done)):

1. every acceptance criterion is met, with proof (a test, a screenshot or a document);
2. new or changed behaviour has tests, and `vendor/bin/phpunit` passes locally and in CI;
3. pages work at 390 px and 1280 px wide with no console errors;
4. the documents that describe the change are updated in the same pull request;
5. the pull request is merged into `main`, and the ticket has a comment with its link.

### 8.4 Pull request flow
The flow is set out in [CONTRIBUTING §1 and §6](../CONTRIBUTING.md#1-the-flow-of-one-ticket):

1. Move the ticket to In Progress and branch from the latest `main`, with a prefix (`feat/`, `fix/`, `test/`, `docs/`) and the ticket key in the branch name.
2. Commit in small steps, in Conventional Commits style with the ticket key at the end.
3. Run the checks for what changed: PHPUnit always; PHPStan and coverage for PHP; 390 and 1280 px for pages; the site build, smoke and demo tests for `site/`; two migration runs for a schema change (CONTRIBUTING §5).
4. Open one pull request per ticket against `main`, ideally under 400 changed lines, and fill in the template (`.github/pull_request_template.md`): what changed, how it was tested, each acceptance criterion ticked, and screenshots at 390 and 1280 px for any UI change. Move the ticket to In Review.
5. The team lead reviews. Review comments are answered within 24 hours, with new commits and no force-push.
6. The team lead merges, and the ticket moves to Done.

A pull request with red CI is not reviewed. The template and the written flow were added on 18 December 2026 (PR #46), so they apply from PR #47 on. Most pull requests were opened from the team lead's account, because the team lead integrated and merged each member's branch, so the PR author is not always the feature owner (`who-built-what.md`).

### 8.5 Continuous integration
Two GitHub Actions workflows run the checks.

**Table 18.** Continuous integration jobs

| Workflow | Job | Runs on | What it does |
|---|---|---|---|
| CI (`ci.yml`) | PHPUnit (PHP 8.1, 8.2 and 8.5) | pull requests to `main`, except those that change only documents or pictures; manual runs. Until 24 December 2026: every pull request and every push to `main` (PR #135) | `composer install`, then `vendor/bin/phpunit` against a MariaDB 10.11 service with `TEST_DB_REQUIRED=1`, so a missing database fails the run |
| | Coverage (PHP 8.2, PCOV) | same | `composer coverage`; `bin/coverage-gate.php` fails below 85% of lines, or when `RuleEngine` or `DeviceStateMachine` loses a covered line; uploads the HTML and Clover report |
| | PHPStan | same | `composer analyse`: level 6 on `src/` and `public/api/` (`phpstan.neon`), no baseline |
| Site (`site.yml`) | Build and test | pull requests and pushes to `main` that touch `site/`, `public/`, `docs/demo-script.md`, `docs/diagrams/`, `composer.json` or the workflow; manual runs | records the progress page from merged PRs, builds the site, runs the Playwright smoke and demo tests, uploads `site/dist` |
| | Deploy to Cloudflare Pages | `main` only, never a pull request | a push updates the preview; a manual run with `target=production` updated the live site until 22 December 2026. Since then the domain points to the cPanel app (ADR-6), released by uploading a zip from `deploy/cpanel/build-zip.sh` after CI passes |

### 8.6 Numbers from GitHub
Read from the GitHub REST API (`pulls`, `pulls/{n}/reviews`, `pulls/{n}/comments`, `issues/{n}/comments`, `actions/workflows/{file}/runs`) on 21 December 2026, 11:46 UTC. The figures of 19 December 2026 follow "19 Dec:" in brackets.

**Table 19.** Counts from GitHub

| Measure | Count |
|---|---|
| Pull requests opened | 113 (#1 to #113) (19 Dec: 66) |
| Merged | 106: 105 into `main`, and #8 into the `feat/dashboard-page` branch, which reached `main` through #7 (19 Dec: 64) |
| Closed without merging | 6 (#13, #42, #80, #83, #88, #103) (19 Dec: 2) |
| Open | 1 (#113, the user trial results; open at the time of this count, merged on 22 December 2026) |
| Merged into `main` per day | 16 Dec: 5; 17 Dec: 9; 18 Dec: 42; 19 Dec: 24; 20 Dec: 12; 21 Dec: 13 (up to 17:46) |
| Pull requests by GitHub account | `mahadi2002` 105, `masudsarrowar` 5, `rohana-1` 2, `nushrat-shormi-2002` 1 (19 Dec: 59, 5, 2, 0) |
| Formal GitHub reviews | 6, on 5 pull requests: #6 (approved), #64 (changes requested, then approved), #111 and #112 (commented), #113 (changes requested) (19 Dec: 3, on 2) |
| Review comments | 0 inline comments; 12 conversation comments on 11 pull requests (19 Dec: 0; 2 on 2) |
| CI workflow runs | 275: 264 passed, 11 failed (19 Dec: 147: 139 passed, 8 failed) |
| Manual Site workflow runs on `main` | 36, all passed (19 Dec: 13; the API does not show which were preview and which production) |

GitHub's review feature was used on 4 of the 106 merged pull requests; any other review is not recorded in GitHub. Some reviews happened outside it: PR #100 says in its merge commit that the review was delegated through Masud and is in the PR comments. PRs #111 and #112 were merged on 21 December 2026 with the repository owner's admin bypass of the one-approval rule, because GitHub does not let an author approve their own pull request and the release for the project show was due. Each had green CI and a review comment written with Claude Code and posted from the team lead's account, so neither had an independent human review. Seven production releases were recorded on SCRUM-74 by 18 December 2026, and the release of 21 December 2026 on SCRUM-131; each was checked on a preview first (§7).

By 23 December 2026 the repository had 129 pull requests, 115 of them merged into `main`, and none open. By 1 January 2027 there were 196: 187 merged and 9 closed without a merge. The other counts were not read again.

## 9. Evaluation against the goals
Status is **Met** when the code is on `main` and a test or check shows it, **Partly met** when part of the requirement is missing or depends on something outside the repository, **Not met** when it was dropped, and **Not yet evaluated** when the measurement belongs to a test run that has not happened. Test files are in `tests/`; a name after `::` is one test.

### 9.1 Goals (§1.2)

**Table 20.** Goals

| Goal | Evidence | Status |
|---|---|---|
| Track zones and devices | Rooms and devices pages and API, 13 seeded devices in 5 zones, FR-04 to FR-08 below | Met |
| Show live load and grid carbon | Dashboard with the carbon banner and last-known-value fallback (NFR-05); scenario values in the demo | Partly met: load and weather are live, but carbon uses an estimated sample value because the Electricity Maps API is now paid-only (FR-09) |
| Run energy-saving rules automatically, never touching safety-critical devices | `RuleEngine` with priority, grace and safety first; 100% line coverage; `BLOCKED_SAFETY` decisions and `SAFETY_BLOCKED` alerts | Met: rules 1 to 8 act on `main` (rules 1 and 2 since PR #64, SCRUM-76; rule 5 since SCRUM-77; rules 6 to 8 since SCRUM-90). Rules 9 and 10 (CR-003) are on `main` since PR #121, 22 December 2026 |
| Show the saving in energy, CO2 and money against the same day without automation | Savings replay: 43.21 kWh, 25.73 kg CO2 and BDT 615.65 on the recorded weekday, with 20.40 kWh of charging held back shown apart, split per rule (§6) | Met |
| Make it easy to use | Sentence-style rules, light and dark themes, layouts checked at 390 px (§5.4) | Partly met: in the user trial of 21 December 2026 (SCRUM-43, 5 students) the average SUS score was 74.0, below the target of above 75. The three problems logged were worked on afterwards (§5.7), but not tried again with students. The trial's task record has the limits listed in §5.7 |

### 9.2 Functional requirements (§2.2)

**Table 21.** Functional requirements against their evidence

| ID | Evidence | Status |
|---|---|---|
| FR-01 Sign-up by email link, or by approval | `SignupLinkApiTest`, `tests/browser/sign-up-link.mjs`, `AuthServiceTest::testSignupCreatesAPendingUserWithALowercaseEmail`, `::testPendingAccountIsForbiddenEvenWithTheRightPassword` | Met |
| FR-02 Login, logout, attempt limits | `AuthServiceTest` login tests; `LoginThrottleTest` (the 6th attempt for one email and the 31st from one address are refused); Selenium `test_login.py` (§5.3) | Met |
| FR-03 Accounts are approved or rejected | `AuthServiceTest::testApproveMovesAPendingAccountToActive`; `AccountPanelApiTest`; **Approve** and **Reject** in the Account panel | Met |
| FR-04 Zones CRUD | `ZoneServiceTest` (create, update, delete, name conflicts, delete refused while devices remain) | Met |
| FR-05 Devices CRUD | `DeviceServiceTest` (category, priority, safety-critical only by the owner of the place, delete) | Met |
| FR-06 Manual switch, every change logged | `DeviceToggleServiceTest`; `device_state_log` with its `source` column; Selenium `test_device_toggle.py` | Met |
| FR-07 Dashboard per zone | `DashboardOccupancyTest`, `DashboardServiceTest::testActiveLoadCountsOnlyDevicesThatAreOn` | Met |
| FR-08 Dashboard KPIs | `DashboardServiceTest` (active load, carbon level boundaries), `EnergyReadingsTest` (today's carbon from readings) | Met |
| FR-09 Live weather and grid carbon, 5-minute cache, fallback | `ExternalDataService::CACHE_MINUTES = 5`; `ExternalCacheRepositoryTest`; `ExternalDataServiceTest` | Partly met: weather is live (Open-Meteo needs no key). Live carbon needs an Electricity Maps key, which the team does not have; SCRUM-19 and SCRUM-20 record that the API is now paid-only. Without a key the app shows the sample value in `scenarios/fallback-external.json` (550 g/kWh, marked `isEstimated`), labelled as not live |
| FR-10 Rules run in priority order | `RuleEngineTest`, `RuleEngineUnitTest`; PR #35, and PR #64 for rules 1 and 2 | Met |
| FR-11 The building operator edits, enables and disables rules | `RuleServiceTest`; `DemoAccountApiTest` (the demo account gets 403 on a rule change) | Met |
| FR-12 Simulation controls | `SimulationEngineTest` (speeds 1, 10 and 60 only, step limits, reset), `SimulationControlApiTest` (only the building operator controls the clock) | Met |
| FR-13 Occupancy from the scenario and QR check-ins | `OccupancyServiceTest`, `CaretakerCheckInApiTest`, `ZoneOccupancyTest`, `SimulationEngineTest::testResetKeepsQrCheckIns` | Met |
| FR-14 Alerts with read and unread | `AlertServiceTest` (28 tests: the six alert types, no duplicates while unread, mark read); `AnomalyAlertTest` (SCRUM-91: overnight and spike anomalies, one per device per day, safety-critical devices left out, two queries for all devices) | Met |
| FR-15 Live activity feed | `ActivityFeedTest` (newest first, `since`, no email or password hash in the output) | Met |
| FR-16 Savings report in kWh, kg CO2 and BDT | `SavingsCalculatorTest`, `SavingsSplitTest`, `SavingsMathTest`; Reports page | Met |
| FR-17 Energy readings per device per simulated minute | `EnergyReadingsTest::testATickWritesOneReadingPerOnDevicePerMinute` | Met |
| FR-18 Public Eco Board, nothing private | `EcoBoardServiceTest::testNothingSensitiveInTheJson`, `::testShapeHasExactlyTheAllowedKeys`; `EcoBoardApiTest` (405 and 400) | Met |
| FR-19 Places with floors, units and rooms; only the owner sees and changes a place | `SiteServiceTest` (`::testTwoSitesMayEachHaveARoomCalledRoom1ButOneSiteOnlyOnce`), `SitesApiTest`, `PlaceMovesTest`, `Migration012Test`; manual TC-43 to TC-48 and TC-82 passed on 20 December, before the roles changed | Met. The browser view of places (TC-49) is still to run |
| FR-20 Label, amps or typical watts; monthly report | `ApplianceDeviceTest::testHalfAnAmpIsSavedAs110WattsEstimated`, `RatedWattsTest`, `ApplianceCatalogueTest`, `MonthlyReportServiceTest::testTotalsAreTheSumOfTheDaysAndOfTheWeeks`, `MonthlyReportApiTest`, `Migration013Test`; manual TC-50 to TC-53 passed | Met |
| FR-21 Set-up wizard with the new choices and a searchable catalogue | `SetupServiceTest::testAFailureHalfWayRollsEverythingBack`, `SetupApiTest`, `SetupChoicesTest` (`::testOneRoomMakesExactlyOneSiteFloorUnitAndRoom`, `::testSomethingElseKeepsItsOwnTypeNameAndTheDashboardShowsIt`), `ApplianceCatalogueTest::testItHasTheSCRUM120ItemsWithTheSafeDefaults`, `EnergyEstimateTest`, `EstimateJsTest`, `Migration017Test`; manual TC-54 to TC-58 passed | Met. The wizard in the browser, with the catalogue search (TC-59), is still to run |
| FR-22 Device schedules, set times or dusk to dawn | `ScheduleWindowTest` (`::testDuskToDawnTurnsOnAtSunsetAndRunsThroughTheNight`), `ScheduleRunnerTest` (`::testAManualOffWinsForSixtyMinutesThenTheScheduleTakesOver`, `::testASafetyCriticalDeviceIsSwitchedOnButNeverOff`), `ScheduleServiceTest`, `SchedulesApiTest`, `Migration014Test`; manual TC-60 to TC-63 passed | Met. The schedule form in the browser (TC-64) is still to run |
| FR-23 After-hours alerts with Keep on or Turn off | `AfterHoursServiceTest` (`::testNobodyAnswersThirtyMinutesSoMarkedDevicesGoOffAndTheRackStaysOn`, `::testKeepOnUntilNinePmThenANewAlertAppears`), `AfterHoursKeepOnTest::testKeepOnWinsOverASecondOpenAlertForTheSameDevice`, `AfterHoursFollowupsTest::testTurnOffClaimsTheAlertBeforeSwitchingSoASecondAnswerIsRefused`, `AfterHoursApiTest`, `WorkingHoursTest`, `Migration015Test`; manual TC-65 to TC-71 passed | Met. The banner, list and browser notification (TC-72) are still to run |
| FR-24 Rooftop solar per place, on the dashboard and in the monthly report | `SolarMathTest` (`::testTwoKilowattsAt600WattsPerSquareMetreGive1Point2KilowattsTimesThePerformanceRatio`, `::testABatteryMovesSurplusToTheEveningOfTheSameDayOnly`), `SolarReportTest::testInverterReadingsReplaceTheEstimateForTheirHour`, `SolarFollowupsTest`, `SolarApiTest::testOnlyTheOwnerSetsTheSize`, `Migration018Test`; manual TC-73 to TC-76 passed | Met. The Solar panel and settings in the browser (TC-77) are still to run |
| FR-25 Yearly report, the sum of its months | `SolarReportTest::testYearlyTotalsAreTheSumsOfTheMonthlyReports`, `::testABadYearIsRefused`, `SolarFollowupsTest::testAReadingAcrossMidnightIsSplitBetweenMonthsAndTheYearStillAddsUp`, `SolarApiTest::testTheYearlyReport`; manual TC-78 to TC-80 passed | Met. Printing on one page (TC-81) is still to run |
| FR-26 Account roles and private Spaces | `AccountPanelApiTest`, `AssignSpaceOwnerTest`; the demo dry run gets 403 for the Super Admin on the dashboard and for a visitor on rules, accounts and controlling the clock (`tests/rehearsal/dry-run.mjs`) | Met |
| FR-27 Report a problem | `ProblemReportServiceTest` (`::testAUserSendsAReportAndSeesOnlyTheirOwn`, `::testAnAdminSeesUsersReportsOnlyAndEveryActionIsAudited`) | Met |
| FR-28 Place plans | `PlacePlanTest` (`::testGoingDownSetsRoomsAsideAndGoingUpBringsThemBack`, `::testARealDeviceIsNeverLeftBehind`), `Migration025Test` | Met |
| FR-29 User names, confirmed email, password reset | `AccountServiceTest` (`::testAResetLinkWorksOnceAndEndsTheOldPassword`, `::testAVerifyLinkCannotResetAPassword`), `AccountRecoveryApiTest`, `Migration026Test`; a real reset email arrived on 23 December 2026 | Met |
| FR-30 Close or delete an account | `DeleteAccountApiTest`, `ManagerToolsApiTest` | Met |
| FR-31 Share a place | `SharingApiTest` (`::testAViewerSeesThePlaceAndChangesNothing`, `::testASwitcherSwitchesButNeverASafetyCriticalDeviceOff`, `::testACodeIsUsedOnceEndsAndCannotBeGuessed`), `Migration051Test`, `tests/browser/share-place.mjs` | Met |

### 9.3 Non-functional requirements (§2.3)

**Table 22.** Non-functional requirements against their evidence

| ID | Evidence | Status |
|---|---|---|
| NFR-01 Login, role and CSRF on every API; bcrypt; prepared statements | `WeeklyReportApiTest::testLoggedOutIs401`; `SimulationControlApiTest` and `DemoAccountApiTest` (403 for the wrong role); `DemoAccountApiTest::testTheButtonNeedsTheCsrfToken` (403 without the token); `AuthServiceTest::testSignupStoresAHashNotThePassword`; SQL only in repositories (CONTRIBUTING §4) | Met |
| NFR-02 Dashboard updates within 1 s of a tick | TC-37, 2 January 2027, a busy laptop with PHP's one-at-a-time test server: 8 changes, 0.40 to 1.45 s, average 0.86 s | Partly met: 5 of the 8 took 1.00 s or less. Not measured on the live server |
| NFR-03 Rules never switch off or pause a safety-critical device | `DeviceStateMachineTest::testRuleCannotSwitchOffSafetyCriticalDevice`; 100% line coverage of `DeviceStateMachine` and `RuleEngine` (§5.2); the CI coverage gate | Met |
| NFR-04 Every refused change is logged and counted | `DeviceStateMachineTest::testRefusalIsLoggedOnceAndThrown`; rule refusals are kept as `BLOCKED_SAFETY` decisions and raise `SAFETY_BLOCKED` alerts | Partly met: every refusal is logged, but the code has no counter for all refusals; a refused manual switch is written only to the PHP error log |
| NFR-05 Works with last known values when an API is down | `ExternalCacheRepositoryTest::testMarkFailedKeepsTheLastGoodAnswerAndItsTime`; `DashboardServiceTest::testOldOrFailedCacheIsStaleAndMissingCacheIsNoData`; the offline rehearsal (§5.4a) | Met |
| NFR-06 At least 80% coverage of the rule engine and state machine | 100% on both (§5.2); CI fails if either loses a covered line | Met |
| NFR-07 Runs on one laptop with XAMPP, no paid service | `composer.json` needs only PHP, PDO and JSON at run time; `docs/install-checklist.md`; the offline rehearsal | Met. Live carbon is optional; without it the sample value is used (FR-09) |

### 9.4 Other commitments

**Table 23.** Other commitments

| Commitment | Evidence | Status |
|---|---|---|
| CR-001: the website becomes the live app on a free server | App-side work merged (PRs #61, #62); the Oracle server dropped on 19 December 2026 (`site/CR-001-live-app.md`); the app hosted on 22 December 2026 on shared cPanel hosting the team lead already pays for (ADR-6, SCRUM-138) | Met differently: the website is the live app, on existing hosting instead of a free VM, so live mode's MQTT bridge does not run there (§10) |
| Website online | The showcase from 18 December 2026; the real app from 22 December 2026, at `https://ecosync.mahadihasantanmay.com` (§7) | Met |

In total, 30 of the 31 functional requirements are met and 1 is partly met (FR-09). Of the 7 non-functional requirements, 5 are met and 2 are partly met (NFR-02 and NFR-04).

## 10. Limitations and future work

- The savings comparison (§6) does not include CR-003: its replays run without the energy view, so the solar and peak rules never act there and the 43.21 kWh weekday result does not include them; the Energy flow reports their effect. Solar in the minute flow is estimated from size and sunlight, the export rate and peak prices are settings (Bangladesh's net-metering credit terms were not confirmed from an official source), and only EV chargers are flexible loads.
- **The empty-room AC rule relies on knowing that a room is empty.** On the pilot floor the scenario says so; in a real building check-outs or sensors must. The Lab 4 AC stays on in an empty lab because it also cools the Server Rack, which costs 16.67 kWh on the weekday; a separate cooler for the rack would let that AC go off too.
- Without the EV charger's part (20.40 kWh, charging held back) the weekday saves 43.21 kWh, 21.1% of the baseline. The baseline assumes that nobody switches anything off by hand, which favours the system.
- The twelve rules of the UIU building act there only. Every other place has its own rules, which its owner adds or makes, and a room there counts as empty only after a check-out. The savings comparison and the planner cover the UIU pilot floor only.
- Real devices are supported but not yet installed: sensors can report over HTTPS or MQTT and plugs can be switched over MQTT, tested with a local broker only. The hosted app (ADR-6) accepts sensor readings over HTTPS, but shared hosting allows no long-running process, so the MQTT bridge, and with it switching real plugs, needs a VPS (the kit is in `deploy/` and `site/SERVER.md`). On the host the clocks move in one-minute cron steps between page loads.
- Rule 2's saving is estimated from the setpoint (6% per °C), not measured. Rule 1's saving is mostly charging moved out of the evening: the car leaves with less charge.
- Rooms are sensed for occupancy, temperature, CO2 and PM2.5, and devices for power; humidity and light level are not read (§3.5). No real room sensor has been tried: the pilot day's climate comes from the scenario file (SCRUM-123).
- The platform holds any number of places, but only the UIU pilot has been run and measured. Every other place gets an estimate from its switch-offs, at most one hour each (`EstimatedSavingsService`). The simulation plays scenario rows for the pilot site only. There are three scenario days (weekday, exam week, holiday; SCRUM-82). Their occupancy and loads are modelled from the UIU calendar and routine, not measured (`docs/research-figures.md`).
- The scenario's hourly grid carbon and sunshine values are illustrative. The source check (SCRUM-72, 19 December 2026) found no published hourly grid carbon for Bangladesh, so the 680 g/kWh evening value is a modelled figure. For comparison, Ember's lifecycle average for 2025 is 696 g/kWh [1], and the app's 550 g/kWh default is below every recent average (`docs/research-figures.md`), so the CO2 savings are on the low side.
- Live grid carbon needs an Electricity Maps API key, and the team has none: SCRUM-19 and SCRUM-20 record that the API is now paid-only. Without a key the app uses the sample value in `scenarios/fallback-external.json` (550 g/kWh, marked as estimated and not live). Weather from Open-Meteo stays live.
- A shared place has two rights, looking and switching. Members limited to some rooms, and a member who also manages rooms or rules, are proposed, not built ([CR-002](changes/CR-002-three-role-bems.md)).
- Schedules use one sunset and sunrise for the whole app, from `LAT` and `LON` in `.env`, not each place's own location. Schedules are not part of the savings replay.
- After-hours alerts reach a person only while an app page is open (the banner, or a browser notification with permission). A notification for a closed page (web push) is not built.
- The solar figures are estimates unless an inverter sends readings, and no real inverter has been tried. Inverter readings are stored on the real clock, so they line up with the reports only in live mode.
- Done since the first draft: the what-if planner (SCRUM-83, SCRUM-84), the "best time to run" card (SCRUM-85), comfort rules (SCRUM-90), anomaly alerts (SCRUM-91), places with floors and units (SCRUM-110), appliances with label watts and the monthly report (SCRUM-111), the set-up wizard (SCRUM-112) with whole home or one room, "something else" places and a searchable catalogue (SCRUM-120), device schedules (SCRUM-121), after-hours alerts with Keep on and Turn off (SCRUM-122), room temperature, CO2 and PM2.5 with comfort rules (SCRUM-123), rooftop solar and the yearly report (SCRUM-124), the place move and switching rule (SCRUM-125) and the site's security headers (SCRUM-103). The spike check needs readings from earlier days, so it only works once the app has run for more than one day.
- No real smart plug has been tried. The project had no budget for one, so SCRUM-114 closed under its fallback: the whole loop was rehearsed with a stand-in Tasmota plug on a local broker (`tests/rehearsal/plug-rehearsal.sh`). The rule switched the plug off, and its power came back as measured watts ([real-devices.md](real-devices.md)).
- The live site's reset emails depend on the domain's SPF and DKIM records and the host's mail server. Accounts with an `@ecosync.local` address must add a real one before they can recover a password (CR-006).
- The UIU building's wattages, lampposts, cameras and shared lights are modelled, and its real solar system, if any, was not found, so only the pilot floor's savings are reported (§6).
- After the course: a real smart plug (the checklist is in `docs/real-devices.md`), brand clouds such as Tuya (devices are reached over MQTT today), and our own sensors and plugs.

## 11. References
Copied unchanged from `docs/research-figures.md`, where every link was opened on 19 December 2026 and the quoted value compared with the page (SCRUM-72). The numbers in brackets in `docs/research-figures.md`, such as [1], refer to this list; most entries are cited there and not in this report.

[1] Ember and Our World in Data, "Carbon intensity of electricity generation," Our World in Data, 2026. [Online]. Available: https://ourworldindata.org/grapher/carbon-intensity-electricity (accessed Dec. 19, 2026).

[2] Climate Analytics, "What is Bangladesh's pathway to limit global warming to 1.5°C? Power sector," 1.5°C National Pathway Explorer. [Online]. Available: https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power (accessed Dec. 19, 2026).

[3] IFI Technical Working Group on GHG Accounting, "IFI Dataset of Default Grid Factors v.2.0," UNFCCC, Jul. 2019. [Online]. Available: https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf (accessed Dec. 19, 2026).

[4] Ember, "Bangladesh," Ember, Apr. 21, 2026. [Online]. Available: https://ember-energy.org/countries-and-regions/bangladesh/ (accessed Dec. 19, 2026).

[5] International Energy Agency, "Emission Factors: Database Documentation (2023 edition)," IEA, 2023. [Online]. Available: https://www.iea.org/files/bf862218-7fd8-4637-aca6-5a347b6ca4f1/IEA_Methodology_Emission_Factors_2023.pdf (accessed Dec. 19, 2026).

[6] Institute for Global Environmental Strategies, "List of Grid Emission Factors," version 11.5, IGES, Oct. 2024. [Online]. Available: https://www.iges.or.jp/en/pub/list-grid-emission-factor/en (accessed Dec. 19, 2026).

[7] Dhaka Power Distribution Company, "Tariff rates" (in Bengali), DPDC, 2026. [Online]. Available: https://dpdc.gov.bd/pages/static-pages/6922de6f933eb65569e1a9c4 (accessed Dec. 19, 2026).

[8] Dhaka Electric Supply Company, "Electricity tariff" (in Bengali), DESCO, 2026. [Online]. Available: https://desco.gov.bd/pages/static-pages/6ad05ce93c97e6c4ab6519c9 (accessed Dec. 19, 2026).

[9] Power Division, Ministry of Power, Energy and Mineral Resources, "Retail electricity tariff, S.R.O. No. 43-Act/2024" (in Bengali), Bangladesh Gazette, Feb. 29, 2024 (copy hosted by DPDC). [Online]. Available: https://objectstorage.ap-dcc-gazipur-1.oraclecloud15.com/n/axvjbnqprylg/b/V2Ministry/o/office-dpdc/2024/12/2d1ad3cbf47f4f9697d2ea29b43950be.pdf (accessed Dec. 19, 2026).

[10] Haier Pakistan, "HSU-18HPM012SDC air conditioner specifications," Haier. [Online]. Available: https://www.haier.com/pk/air-conditioners/hsu-18hpm012sdc-w--t3.shtml (accessed Dec. 19, 2026).

[11] Panasonic India, "CS/CU-XU24YKYF specifications," Panasonic. [Online]. Available: https://www.panasonic.com/in/consumer/air-conditioners/split-ac/cs-cu-xu24ykyf.specs.html (accessed Dec. 19, 2026).

[12] Signify, "Ecofit LEDtube 1200mm 18W 765 T8 G13," product leaflet, Feb. 24, 2026. [Online]. Available: https://www.signify.com/api/assets/v1/file/Signify/content/929003662608_EU.en_AA.PROF.FP/Ledtube_DE__1200mm_18W_765_T8_G13.pdf (accessed Dec. 19, 2026).

[13] Epson, "PowerLite 1224/1284 electrical specifications," Epson support. [Online]. Available: https://files.support.epson.com/docid/cpd4/cpd42653/source/specifications/reference/pl1224_1284/spex_electrical_pl1224_1284.html (accessed Dec. 19, 2026).

[14] Dell, "OptiPlex XE3 product compliance sheet," Dell (copy hosted by the Colorado Secretary of State). [Online]. Available: https://coloradosos.gov/pubs/elections/VotingSystems/DVS-DemocracySuite517/documentation/DellOptiplexXE3Compliance.pdf (accessed Dec. 19, 2026).

[15] University of Pennsylvania Information Systems & Computing, "Computer power usage," ISC. [Online]. Available: https://www.isc.upenn.edu/node/1441 (accessed Dec. 19, 2026).

[16] Dell Technologies, "More compute, fewer watts: the PowerEdge R770 vs. the R760," Dell InfoHub, 2026. [Online]. Available: https://www.dell.com/en-us/infohub/articles/more-compute-fewer-watts-the-poweredge-r770-vs-the-r760 (accessed Dec. 19, 2026).

[17] Cisco, "Cisco Catalyst 2960-X and 2960-XR Series Switches data sheet," Cisco. [Online]. Available: https://www.cisco.com/en/US/prod/collateral/switches/ps5718/ps12995/data_sheet_c78-728232.html (accessed Dec. 19, 2026).

[18] Office for Zero Emission Vehicles, "Residential chargepoints: minimum technical specification," GOV.UK, Aug. 2, 2023. [Online]. Available: https://www.gov.uk/guidance/residential-chargepoints-minimum-technical-specification (accessed Dec. 19, 2026).

[19] A. A. Williams, B. A. Atkinson, K. Garbesi, E. Page, and F. M. Rubinstein, "Lighting controls in commercial buildings," LEUKOS, vol. 8, no. 3, 2012, doi: 10.1582/LEUKOS.2012.08.03.001. [Online]. Available: https://eta-publications.lbl.gov/publications/meta-analysis-energy-savings-lighting-controls-commercial-buildings (accessed Dec. 19, 2026).

[20] J. Zhang, R. G. Lutes, G. Liu, and M. R. Brambley, "Energy savings for occupancy-based control (OBC) of variable-air-volume (VAV) systems," Pacific Northwest National Laboratory, Richland, WA, USA, Rep. PNNL-22072, Jan. 2013. [Online]. Available: https://pnnldoc.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf (accessed Dec. 19, 2026).

[21] W. Wang, J. Zhang, M. R. Brambley, and B. Futrell, "Performance simulation and analysis of occupancy-based control for office buildings with variable-air-volume systems," Energies, vol. 13, no. 15, Art. no. 3756, 2020, doi: 10.3390/en13153756. [Online]. Available: https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable (accessed Dec. 19, 2026).

[22] G. Lin, A. Casillas, M. Sheng, and J. Granderson, "Performance evaluation of an occupancy-based HVAC control system in an office building," Energies, vol. 16, no. 20, Art. no. 7088, Oct. 2023, doi: 10.3390/en16207088. [Online]. Available: https://www.mdpi.com/1996-1073/16/20/7088 (accessed Dec. 19, 2026).

[23] M. D. Sohn et al., "Occupancy-based energy management in buildings: final report to sponsors," Lawrence Berkeley National Laboratory, Berkeley, CA, USA, Rep. LBNL-3693E, Jun. 2010. [Online]. Available: https://eta-publications.lbl.gov/publications/occupancy-based-energy-management (accessed Dec. 19, 2026).

[24] Z. Pang, Z. O'Neill, Y. Chen, J. Zhang, H. Cheng, and B. Dong, "Adopting occupancy-based HVAC controls in commercial building energy codes: analysis of cost-effectiveness and decarbonization potential," Applied Energy, vol. 349, 2023. [Online]. Available: https://www.pnnl.gov/publications/adopting-occupancy-based-hvac-controls-commercial-building-energy-codes-analysis-cost (accessed Dec. 19, 2026).

[25] Sustainable and Renewable Energy Development Authority, "Benchmark energy consumption for government offices in Bangladesh," SREDA, Dhaka. [Online]. Available: https://sreda.portal.gov.bd/sites/default/files/files/sreda.portal.gov.bd/notices/406c33a6_d18f_4e16_82f8_1c0ff09532be/2025-03-27-08-34-b0be481dde5455ef9e0bcc6c799197af.pdf (accessed Dec. 19, 2026).

[26] Ministry of Power, Government of India, "Frequently asked questions on BEE recommendations on temperature setting of air conditioners," Press Information Bureau, Jun. 29, 2018. [Online]. Available: https://pib.gov.in/PressReleasePage.aspx?PRID=1537124 (accessed Dec. 19, 2026).

[27] S. Gokarakonda, C. van Treeck, R. Rawal, and S. Thomas, "Energy performance of room air-conditioners and ceiling fans in mixed-mode buildings," Energies, vol. 16, no. 19, Art. no. 6807, Sep. 2023, doi: 10.3390/en16196807. [Online]. Available: https://mdpi.com/1996-1073/16/19/6807 (accessed Dec. 19, 2026).

[28] T. Hoyt, E. Arens, and H. Zhang, "Extending air temperature setpoints: simulated energy savings and design considerations for new and retrofit buildings," Building and Environment, 2014, doi: 10.1016/j.buildenv.2014.09.010. [Online]. Available: https://escholarship.org/uc/item/13s1q2xc (accessed Dec. 19, 2026).

[29] Siemens, "Desigo CC building management platform," Siemens. [Online]. Available: https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html (accessed Dec. 19, 2026).

[30] Pacific Northwest National Laboratory, "Eclipse VOLTTRON," PNNL. [Online]. Available: https://www.pnnl.gov/volttron (accessed Dec. 19, 2026).

[31] B. Merema, "Open-source energy management systemen" (in Dutch), VOLTA, Jul. 2025. [Online]. Available: https://volta-org.be/media/0einnd13/open-source-ems.pdf (accessed Dec. 19, 2026).

[32] United International University, "Academic calendar, Spring 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/02/Revised-Academic-Calendar-UG-261-12.5.26.pdf (accessed Dec. 19, 2026).

[33] United International University, "Academic calendar, Summer 2026 trimester, undergraduate programs," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/06/Academic-Calendar_262_Undergraduate-Programs.pdf (accessed Dec. 19, 2026).

[34] United International University, "Academic calendar, Fall 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/10/Revised-Academic-Calendar_263_26.10.26.pdf (accessed Dec. 19, 2026).

[35] United International University, "Academic calendar, Fall 2025 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2025/10/Revised-Academic-Calendar-UG-253-3.1.26.pdf (accessed Dec. 19, 2026).

[36] UIU Department of Data Science, "Exam routine template, Spring 2026," UIU, 2026. [Online]. Available: https://datascience.uiu.ac.bd/wp-content/uploads/sites/11/2026/01/Exam-Routine-Template_-Spring-2026.pdf (accessed Dec. 19, 2026).

[37] P. Joshi et al., "Modeling the least-cost operation of Bangladesh's electricity grid with higher levels of renewable energy," National Renewable Energy Laboratory, Golden, CO, USA, NREL/PR-7A40-92309, Jan. 2025. [Online]. Available: https://nrel.gov/docs/fy25osti/92309.pdf (accessed Dec. 19, 2026).

[38] Bangladesh Power Development Board, "Annual report 2022-23," BPDB, Dhaka, 2023. [Online]. Available: https://bpdb.portal.gov.bd/sites/default/files/files/bpdb.portal.gov.bd/page/771c9a89_a06c_4c2f_9b8c_699d17ed769a/2024-01-09-11-54-9f8a57197b00016ccc7cbf5301b83957.pdf (accessed Dec. 19, 2026).

[39] A. M. A. Huq, "Global solar radiation on horizontal surface in Dhaka for April 90 to March 91," Journal of Mechanical Engineering Research and Developments, vol. 16, pp. 41-46, 1993. [Online]. Available: https://jmerd.me.buet.ac.bd/archive/volume_16/JMERD_paper_vol_16_page_41-46.pdf (accessed Dec. 19, 2026).

## Appendix

- **User manual.** The current one is the illustrated PDF,
  [`EcoSync-User-Manual.pdf`](user-manual/EcoSync-User-Manual.pdf) (1 January 2027, 68 pages, 85 pictures). The first one is a
  text manual ([`user-manual.md`](archive/user-manual-2026-12-19/user-manual.md), SCRUM-61), now in the archive: a step-by-step
  guide for the Super Admin, Admins, Users and visitors, with 36 screenshots taken on 19 December 2026 (35 are kept in
  [its picture folder](archive/user-manual-2026-12-19/user-manual/); no page used the other one). Sections added to it on
  20 December 2026: 4.4 device schedules, 4.7 after-hours alerts, 4.8 rooftop solar and 4.10 the yearly summary.
- An early coverage summary (PCOV, 18 December 2026); the current figures are in §5.2:

  ![Coverage summary](screenshots/coverage-summary.png)

  **Figure 7.** Coverage summary of 18 December 2026

- **TO FILL:** Jira sprint board and burndown screenshots.
- **Update history.** Written on 18 December 2026 (SCRUM-45). 19 December: design decisions (§3.3), process (§8), evaluation (§9) and the savings figures after SCRUM-76, 77 and 90. 20 December: the platform features (SCRUM-120 to 125) and the first manual and device results. 21 December: room climate, the Postman run, the audit, the Jira dates, the GitHub counts and the checked references. 22 December: the move to cPanel hosting (ADR-6), CR-003 and the user trial. 23 December: account roles, the UIU building, place plans, account recovery, the Selenium run, the fixes after the trial, and a check of the arithmetic, the test and coverage totals, and the files, tests and commits the report names.
