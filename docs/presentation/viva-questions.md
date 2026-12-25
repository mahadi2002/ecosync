# Viva question bank (SCRUM-88)

Likely examiner questions, each with a short answer and where to show it in the code. Answer in your own words;
open the file when asked "show me". The owner column says who answers first.

| # | Question | Owner |
|---|---|---|
| 1-4 | Architecture and choices | Mahadi |
| 5-8 | Security | Mahadi |
| 9-12 | Rules, safety and devices | Rohana |
| 13-16 | Dashboard, simulation, reports | Masud |
| 17-20 | Testing and quality | Nushrat (with Mahadi) |
| 21-24 | Process and teamwork | everyone |
| 25-26 | Roles and privacy | Mahadi |

## Architecture and choices

**1. Why plain PHP with no framework?**
The lab runs XAMPP and the whole team knew PHP. A framework adds setup and hidden behaviour we would have to explain
here. Every request reads top to bottom: `Guard` → service → repository → `Response`. (ADR-1 in the report.)

**2. Why a layered design?**
SQL lives only in `src/Repositories`, business logic only in `src/Services` and `src/Simulation`, and `public/api/*.php`
only checks access and calls one service. Services can be unit-tested with small fakes, and four people could
work on different layers without conflicts. (ADR-2.)

**3. Why simulate devices instead of using real ones?**
No budget for smart plugs, and a demo must be repeatable. A scenario CSV plays one weekday minute by minute,
including occupancy, grid carbon and sunshine, so every rule fires at a known time even without internet. (ADR-3.)

**4. What would change to control real devices?**
Only the driver. `src/Devices/DeviceDriver.php` is an interface; `SimulatedDriver` is used today and `MqttDriver`
is a working proof of concept that publishes to an MQTT broker (SCRUM-93, `docs/real-devices.md`). The state machine
and rules do not change. If a real device fails to switch off, it is left on and logged (`LeftOnForSafety`).

## Security

**5. How do you prevent SQL injection?**
Every query is a prepared statement with bound parameters, and SQL exists only in repositories. There is no string
concatenation of user input into SQL. Show any repository, for example `src/Repositories/ZoneRepository.php`.

**6. How do you prevent XSS?**
The pages never use `innerHTML` for data: every value goes in with `textContent` (see the comments in `zones.js`,
`rules.js`, `checkin.js`). The API answers JSON with `X-Content-Type-Options: nosniff` (`src/Http/Response.php`).
The showcase site adds a strict CSP: `default-src 'self'`.

**7. How do you prevent CSRF?**
Every write calls `Guard::requireCsrf()`: the `X-CSRF-Token` header must match the session's token, compared with
`hash_equals` so timing gives nothing away (`src/Http/Guard.php`). The session cookie is HttpOnly and SameSite=Lax,
and the session id is regenerated at login (`src/Http/Session.php`).

**8. How are passwords and logins protected?**
`password_hash` (bcrypt) and `password_verify`. A missing user is checked against a dummy hash, so the answer time
does not reveal which emails exist. After 5 failed logins per email or 30 per IP in 15 minutes, logins are refused
(`src/Services/LoginThrottle.php`). New accounts wait for approval by the Super Admin or an
Admin. A forgotten password is reset by a one-time email link; the database keeps only the link's SHA-256
(`src/Services/AccountService.php`, CR-006).

## Rules, safety and devices

**9. Why can't a rule switch off the Server Rack? Where is that enforced?**
The Server Rack is seeded with `safety_critical = 1`. `DeviceStateMachine::refusal()` refuses any change away from ON
for a safety-critical device unless the source is MANUAL, and a manual switch-off needs the owner of the place. Every device
change goes through this one gate, so no rule can bypass it. A refused rule action is logged as `BLOCKED_SAFETY` and raises a critical `SAFETY_BLOCKED` alert.

**10. What happens when two rules want different things for the same device?**
Rules run in priority order, lower number first. Once a rule has decided a device in a tick, a lower-priority rule
cannot undo it (`src/Simulation/RuleEngine.php`, the "already decided this device" check).

**11. What is a grace period?**
A condition must hold for `grace_minutes` before the rule acts. "Lights off in empty zones" waits 30 minutes of
simulated time, so lights do not flick off when someone steps out briefly.

**12. Why a state machine for devices?**
Rules, people and the scenario all change devices. One class decides which transitions are allowed (for example
THROTTLED and PAUSED exist only for EV chargers) and logs each change with its source in `device_state_log`.

## Dashboard, simulation, reports

**13. How does the dashboard stay up to date?**
It loads `api/dashboard.php`, and while the simulation runs it reloads after every tick that changed a device or a room (one refresh at a time, so no change is missed; NFR-02 asks for under 1 second). During a simulation the grid carbon
and solar values come from the scenario and say so ("Set by the scenario.").

**14. What happens if the carbon or weather API is down?**
`ExternalDataService` caches each answer for 5 minutes and never throws on an API failure. If a call fails, the last
good value is shown with its time ("last known value"). With no value at all and no network, it loads
`scenarios/fallback-external.json`. The demo never depends on the internet.

**15. How does the savings comparison work, and why is it fair?**
The same scenario day is replayed twice: once with no rules (baseline) and once with the rules. Both replays start
with every device ON, step through the day in 15-minute steps, and use the same occupancy and readings, so the only
difference is the automation. Afterwards everything (device states, readings, clock) is put back.
`EnergyIntegrator` turns watts into kWh; CO2 counts each kWh at the grid carbon of that hour from the scenario (0.55 kg/kWh from `settings` where it sets none), money = kWh × the price of its hour: BDT 11.32, 15.72 from 17:00 to 23:00 (BERC, June 2026, class MT-5: education above 80 kW).
On the weekday: 204.33 → 140.72 kWh. Saved: 43.21 kWh (21%), 25.73 kg CO2, BDT 615.65. Held back, not saved: 20.40 kWh of car charging. The baseline has everything on all
day as recorded, with nobody switching anything off by hand, on a simulated pilot floor. A real floor would save less if
people already switch things off.
**"Which rule switches off the AC in an empty room?"** "AC off in empty zones", after 30 minutes, never in a room whose AC
cools a running server (Lab 4). "AC back on when a zone fills" brings it back.
**"Why did the figure change from 31% to 21%?"** Until 24 December the car charging held back by rule 1 (20.40 kWh) was
counted as saved. The car leaves with 13.6 kWh instead of 34, so it is now shown apart. The replays did not change.
**"What if people already switch things off?"** If lights, ACs and projector went off by hand at the end of each room's last use,
the day would use 150.7 kWh and the rules would still save about 8 kWh (5%), between classes. 43 kWh is against nobody doing it.
A plain timer that switches lights and ACs off at each room's perfect closing time would save 37.3 kWh, 86% of our figure. The rules add the gaps between classes,
need no timetable per room, bring lights and ACs back when people return, and never touch the server rack.

**"Your dashboard and your report give different kWh for the same day."** The dashboard counts the day as it is played, minute by minute,
from whichever devices were on at midnight, with manual switches and check-ins: about 57 kWh by 14:31 and 108 kWh for the day. The report replays the day
twice with every device on at midnight, so it is higher: 140.72 kWh with the rules. Only the replay is used for the saving.

**16. How do you split the saving per rule?**
Each device's saving goes to the rule that changed it. An AC changed by two rules is split by time: the hours it was off go
to one, the hours it ran warmer to the other (`EnergyIntegrator::savedByRule`). What cannot be split is shown as "Combined
effects" instead of being guessed (`SavingsCalculator::splitByRule`). A comfort rule (5 to 8 and 12) is netted into the saving rule it undoes.
On the weekday: rule 11 (AC off in empty rooms, net of rule 12) 33.82 kWh (78% of the saving), rule 3 (lights off, net of rule 5)
8.40 kWh (19%) and rule 2 (AC setpoint, net of rule 7) 0.98 kWh (2%). Rule 1 (EV pause, net of rule 6) holds back 20.40 kWh, shown apart.

## Testing and quality

**17. How did you test the rule engine?**
Unit tests for every rule, the priority order, grace periods and the safety refusal, with small in-memory fakes
instead of the database. The state machine and rule engine have 100% line coverage.

**18. What does 100% coverage mean, and what doesn't it prove?**
Every line ran in at least one test. It does not prove the tests check the right result, or that every combination
of inputs was tried. That is why the tests assert outcomes, and why we also run manual cases and a user trial.

**19. What is checked on every pull request?**
PHPUnit (1,541 tests, 9,192 assertions, 10 skipped; CI run 51137950193 on be6e808, 23 Dec) on PHP 8.1 and 8.2 against MariaDB, PHPStan level 6, and a coverage gate that fails below 85%
(90.73% in that run). The showcase site is also built and smoke-tested. The live app on cPanel hosting is deployed
by hand: a zip built from a commit is uploaded after CI passes and the owner agrees (`docs/deploy-cpanel.md`).

**20. How did you test with real users?**
We ran a trial with 5 students on 21 December 2026 (SCRUM-43). The average SUS score was 74.0, just below our target
of above 75. 25 of 40 tasks are recorded as done without help, but the planner question was answered wrong by all
five, so 20 of 40 is correct. The recorded tasks also differ from the trial script. Three problems were logged
(SCRUM-132 to 134) and were worked on on 23 December (`docs/final-report.md` §5.7).

## Process and teamwork

**21. How did you split the work?**
By layer and feature: Mahadi led and designed the architecture and worked on frontend and backend; Rohana backend
(devices, rules, alerts); Masud frontend and backend (dashboard, reports, rules editor, Eco Board, design);
Nushrat testing and documentation. See `docs/presentation/who-built-what.md`.

**22. How did you review each other's code?**
Every change was a pull request with the template's checklist (tests, 390 and 1280 px check, acceptance criteria
with proof). CI had to pass, and the team lead reviewed and merged. Larger changes also got an automated review.

**23. What was the hardest bug, and how did you find it?**
Manual overrides first used the real clock (`NOW()`) while everything else used the simulated clock, so overrides
expired at the wrong time in a fast-forwarded demo. It was found in review, reproduced with a test, and fixed by
using the simulation clock everywhere time matters.

**24. What would you do next?**
Real sensors and plugs in a real room, then shared Spaces: an owner invites others with a code or QR and decides what
each may do (CR-004). The planner, "best time to run", comfort and anomaly rules are already built.

## Roles and privacy

**25. Why can't the Super Admin see the building?**
Managing accounts and reading someone's home are different jobs. The Super Admin and Admins approve accounts and answer
reported problems; every Space belongs to one User, and every query is limited to that User's places
(`src/Services/SpaceScope.php`). An account manager gets 403 from the dashboard API. The UIU building is run by the
UIU account, an ordinary User that owns that Space (CR-002).

**26. Is the UIU building on the dashboard real data?**
Room numbers and class times come from UIU's public routines and offices list; what is on the ground floor and in each
room comes from the team. The wattages are typical values and the day is simulated. The published saving uses only the
pilot's five zones and thirteen devices (`docs/uiu-building.md`).
