# Who built what (SCRUM-88)

Source: the Jira owner of every closed ticket (18 December 2026) and the merged pull requests on GitHub.
Roles as confirmed by the team lead: Mahadi is team lead and project architect and worked on both frontend and
backend, with input on most of the work; Rohana backend; Masud frontend and backend; Nushrat testing and
documentation.

Most pull requests were opened from Mahadi's GitHub account (`mahadi2002`): as team lead he integrated each
member's branch, ran the full test suite and merged it. The PR author is therefore not the feature owner; the
ticket owner below is.

## By member

### Mahadi Hasan Tanmay: team lead, architect, frontend and backend

| Area | Tickets | Main files |
|---|---|---|
| Repository, database and seed | SCRUM-5, 6, 7, 25 | `database/schema.sql`, `database/seed.sql`, `database/migrations/` |
| Security core: bootstrap, Guard, CSRF, JSON responses | SCRUM-8 | `src/bootstrap.php`, `src/Http/Guard.php`, `src/Http/Response.php` |
| Signup, login, logout, user approval, login limit | SCRUM-9, 10 | `src/Services/AuthService.php`, `src/Services/LoginThrottle.php`, `public/api/auth/` |
| Live weather and carbon with cache and fallback | SCRUM-19, 20 | `src/Services/ExternalDataService.php`, `scenarios/fallback-external.json` |
| Simulation engine, weekday scenario, scenario-driven carbon and solar | SCRUM-29, 30, 89 | `src/Simulation/SimulationEngine.php`, `ScenarioLoader.php`, `ScenarioLevels.php` |
| Savings comparison | SCRUM-36 | `src/Services/SavingsCalculator.php`, `src/Simulation/EnergyIntegrator.php` |
| Tests, CI, coverage, PHPStan, Selenium | SCRUM-21, 22, 35, 40, 41, 80 | `tests/`, `.github/workflows/ci.yml`, `phpstan.neon`, `bin/coverage-gate.php` |
| Showcase site hosting and releases | SCRUM-70, 74 | `.github/workflows/site.yml`, `site/DEPLOY.md` |
| Mono Yellow build (site and app, light and dark) | SCRUM-95 | `site/src/site.css`, `public/assets/css/app.css`, `public/assets/js/theme.js` |
| Real-device proof of concept (MQTT) | SCRUM-93 | `src/Devices/` |
| Integration, rehearsals, slides, report | SCRUM-23, 24, 45 | `docs/final-report.md`, `docs/demo-script.md` |

### Masud Sarrowar: frontend and backend

| Area | Tickets | Main files |
|---|---|---|
| Dashboard page, dashboard API, device toggle, KPI maths | SCRUM-15, 17, 18 | `public/dashboard.html`, `public/assets/js/dashboard.js`, `src/Services/DashboardService.php`, `src/Services/DeviceToggleService.php` |
| Zones page and simulated-time occupancy | SCRUM-16, 65 | `public/zones.html`, `public/assets/js/zones.js` |
| Rules page and the sentence-style rule editor | SCRUM-28, 79 | `public/rules.html`, `public/assets/js/rules.js` |
| Simulation panel | SCRUM-31 | `public/assets/js/simulation.js` |
| QR check-in page and occupancy API | SCRUM-32 | `public/checkin.html`, `src/Services/OccupancyService.php` |
| Alerts page and live activity feed | SCRUM-34 | `public/alerts.html`, `public/assets/js/alerts.js` |
| Savings report, per-rule split, weekly report | SCRUM-38, 78, 92 | `public/reports.html`, `public/assets/js/reports.js`, `src/Services/WeeklyReportService.php` |
| Public Eco Board and greenest-rooms leaderboard | SCRUM-39, 86 | `public/ecoboard.html`, `src/Services/EcoBoardService.php` |
| Phone and lobby-screen UI pass | SCRUM-47 | `public/assets/css/app.css` |
| Showcase site skeleton and progress page | SCRUM-67, 69 | `site/src/`, `site/src/progress.html`, `site/recorder/ProgressRecorder.php` |
| Mono Yellow design (the design itself) | SCRUM-95 | `docs/design/` |

### Rohana Akter Nisha: backend

| Area | Tickets | Main files |
|---|---|---|
| Zones and devices: repositories, services, API | SCRUM-11, 12 | `src/Services/ZoneService.php`, `src/Services/DeviceService.php`, `public/api/zones.php`, `public/api/devices.php` |
| Device state machine and state log | SCRUM-13 | `src/Services/DeviceStateMachine.php`, `src/Repositories/DeviceStateRepository.php` |
| Rule engine (4 rules, priority, grace, safety) | SCRUM-26 | `src/Simulation/RuleEngine.php` |
| Rules API (Super Admin writes) | SCRUM-27 | `src/Services/RuleService.php`, `public/api/rules.php` |
| Alerts (5 conditions) and activity feed | SCRUM-33, 64 | `src/Services/AlertService.php`, `src/Services/ActivityService.php` |
| Energy readings on every tick, today's carbon | SCRUM-37 | `src/Repositories/DashboardRepository.php`, `SimulationEngine` tick hook |
| Use case and class diagrams | SCRUM-14 | `docs/diagrams/use-case.mmd`, `class-diagram.mmd` |
| Showcase demo recorder and `demo-api.js` | SCRUM-68 | `site/recorder/`, `site/src/demo/assets/demo-api.js` |

### Nushrat Shormi: testing and documentation

| Area | Tickets | Main files |
|---|---|---|
| Showcase site text: explanation, how it works, team, FAQ | SCRUM-73 | `site/src/*.html` |
| Energy and carbon research with sources | SCRUM-72 (in review) | `docs/research-figures.md` |
| Test evidence: Postman, manual cases, device and accessibility runs | SCRUM-42, 60, 71, 81 (Sprint 4) | `docs/testing/` (to come) |
| User trial, user manual, report evidence, backup video | SCRUM-43, 61, 62, 63 (Sprint 5) | `docs/testing/` (to come) |

## Viva walkthrough files (5 January)

Each member explains two of their own files, five minutes each, without notes.

| Member | Files |
|---|---|
| Mahadi | `src/Services/SavingsCalculator.php`, `src/Http/Guard.php` |
| Rohana | `src/Simulation/RuleEngine.php`, `src/Services/DeviceStateMachine.php` |
| Masud | `public/assets/js/dashboard.js` (with `simulation.js`), `public/assets/js/reports.js` |
| Nushrat | the test plan (manual cases and Postman) and the trial results |

The ticket first listed `DeviceStateMachine.php` under Mahadi. Its Jira owner is Rohana (SCRUM-13), so Rohana explains it,
and Mahadi takes `Guard.php`, which is his (SCRUM-8).

## To confirm before the show (compared with git on 2 January 2027)

Nobody's credit was changed here. Each member reads their own part, corrects it and writes the date.

| Member | What does not match | Confirmed on |
|---|---|---|
| Rohana | PR #64 (SCRUM-76: the car charger and the AC setpoint rule, 7 commits on 19 December) is yours but missing above. For SCRUM-13, 14, 26, 27, 33, 37, 64 and 68 every commit is from Mahadi's account | [OWNER: fill in] |
| Masud | For SCRUM-28, 34, 38, 39, 47, 65, 67, 69, 78, 79, 86 and 92 every commit is from Mahadi's account | [OWNER: fill in] |
| Nushrat | For SCRUM-42, 60, 61, 62, 71, 72, 73 and 81 every commit is from Mahadi's account | [OWNER: fill in] |
| Mahadi | Work after 18 December is not listed yet: account roles, place plans, sharing, bill split, power cut, certificate, What's new | [OWNER: fill in] |

A judge can ask about this. The true answer is in the third paragraph above: one account merged the work, and the ticket owner counts.
