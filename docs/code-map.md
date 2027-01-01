# Code map: from a page to its code

Made for quick reviews and quick fixes. Find the page, then follow the row from left to right: what the browser shows, the
script behind it, the API it calls, and the class that does the work. `tests/Unit/CodeMapTest.php` fails when a page, an
API or a link here is missing, so this page stays true.

**How a request travels:** page (`public/*.html`) → script (`public/assets/js`) → API (`public/api`, checks who you are) →
service (`src/Services` and the folders beside it, all decisions) → repository (`src/Repositories`, the only place with SQL)
→ database (`database/schema.sql`).

## Pages

| Page | File | Its scripts | API it calls |
|---|---|---|---|
| Start page | [home.html](../public/home.html) | [home.js](../public/assets/js/home.js) | - |
| Sign in | [login.html](../public/login.html) | [login.js](../public/assets/js/login.js) [auth-story.js](../public/assets/js/auth-story.js) [signup.js](../public/assets/js/signup.js) | [auth/demo](../public/api/auth/demo.php) [auth/login](../public/api/auth/login.php) [auth/recover](../public/api/auth/recover.php) [auth/signup](../public/api/auth/signup.php) [public/ecoboard](../public/api/public/ecoboard.php) [setup](../public/api/setup.php) |
| Create account | [signup.html](../public/signup.html) | [login.js](../public/assets/js/login.js) [auth-story.js](../public/assets/js/auth-story.js) [signup.js](../public/assets/js/signup.js) | [auth/demo](../public/api/auth/demo.php) [auth/login](../public/api/auth/login.php) [auth/recover](../public/api/auth/recover.php) [auth/signup](../public/api/auth/signup.php) [public/ecoboard](../public/api/public/ecoboard.php) [setup](../public/api/setup.php) |
| Forgotten password | [recover.html](../public/recover.html) | [recover.js](../public/assets/js/recover.js) | [auth/recover](../public/api/auth/recover.php) |
| Dashboard | [dashboard.html](../public/dashboard.html) | [simulation.js](../public/assets/js/simulation.js) [activity-feed.js](../public/assets/js/activity-feed.js) [schedules.js](../public/assets/js/schedules.js) [floors.js](../public/assets/js/floors.js) [device-art.js](../public/assets/js/device-art.js) [dashboard.js](../public/assets/js/dashboard.js) [solar.js](../public/assets/js/solar.js) [power-cut.js](../public/assets/js/power-cut.js) [ready-by.js](../public/assets/js/ready-by.js) [energy-flow.js](../public/assets/js/energy-flow.js) | [activity](../public/api/activity.php) [charge-jobs](../public/api/charge-jobs.php) [dashboard](../public/api/dashboard.php) [devices/hand-back](../public/api/devices/hand-back.php) [devices/room-off](../public/api/devices/room-off.php) [devices/toggle](../public/api/devices/toggle.php) [energy](../public/api/energy.php) [estimated-savings](../public/api/estimated-savings.php) [power-cut](../public/api/power-cut.php) [scenarios](../public/api/scenarios.php) [schedules](../public/api/schedules.php) [setup](../public/api/setup.php) [simulation/control](../public/api/simulation/control.php) [simulation/tick](../public/api/simulation/tick.php) [solar](../public/api/solar.php) |
| Rooms and devices | [zones.html](../public/zones.html) | [floors.js](../public/assets/js/floors.js) [room-tabs.js](../public/assets/js/room-tabs.js) [zones.js](../public/assets/js/zones.js) [qr-codes.js](../public/assets/js/qr-codes.js) [solar-settings.js](../public/assets/js/solar-settings.js) [sensor-keys.js](../public/assets/js/sensor-keys.js) [schedules.js](../public/assets/js/schedules.js) [schedule-list.js](../public/assets/js/schedule-list.js) [after-hours-settings.js](../public/assets/js/after-hours-settings.js) [comfort-settings.js](../public/assets/js/comfort-settings.js) | [after-hours](../public/api/after-hours.php) [comfort](../public/api/comfort.php) [devices](../public/api/devices.php) [readings](../public/api/readings.php) [schedules](../public/api/schedules.php) [sensor-keys](../public/api/sensor-keys.php) [simulation/control](../public/api/simulation/control.php) [sites](../public/api/sites.php) [solar-readings](../public/api/solar-readings.php) [solar](../public/api/solar.php) [zones](../public/api/zones.php) |
| Set up a place | [setup.html](../public/setup.html) | [estimate.js](../public/assets/js/estimate.js) [setup.js](../public/assets/js/setup.js) | [appliances](../public/api/appliances.php) [setup](../public/api/setup.php) |
| My place (plan) | [place.html](../public/place.html) | [place.js](../public/assets/js/place.js) | [plan](../public/api/plan.php) |
| Rules | [rules.html](../public/rules.html) | [rule-words.js](../public/assets/js/rule-words.js) [device-art.js](../public/assets/js/device-art.js) [own-rules.js](../public/assets/js/own-rules.js) [rules.js](../public/assets/js/rules.js) | [place-rules](../public/api/place-rules.php) [plan](../public/api/plan.php) [rules](../public/api/rules.php) |
| Alerts | [alerts.html](../public/alerts.html) | [alerts.js](../public/assets/js/alerts.js) | [alerts](../public/api/alerts.php) |
| Reports, savings | [reports.html](../public/reports.html) | [report-parts.js](../public/assets/js/report-parts.js) [qr-draw.js](../public/assets/js/qr-draw.js) [report-proof.js](../public/assets/js/report-proof.js) [saved-estimate.js](../public/assets/js/saved-estimate.js) [reports.js](../public/assets/js/reports.js) | [estimated-savings](../public/api/estimated-savings.php) [reports/monthly](../public/api/reports/monthly.php) [rules](../public/api/rules.php) [savings](../public/api/savings.php) [savings/certificate](../public/api/savings/certificate.php) [savings/run](../public/api/savings/run.php) |
| Weekly summary | [weekly.html](../public/weekly.html) | [report-parts.js](../public/assets/js/report-parts.js) [weekly.js](../public/assets/js/weekly.js) | [reports/weekly](../public/api/reports/weekly.php) |
| Monthly summary, bill, budget | [monthly.html](../public/monthly.html) | [report-parts.js](../public/assets/js/report-parts.js) [home-bill.js](../public/assets/js/home-bill.js) [monthly.js](../public/assets/js/monthly.js) | [account](../public/api/account.php) [budget](../public/api/budget.php) [home-bill](../public/api/home-bill.php) [reports/monthly](../public/api/reports/monthly.php) |
| Yearly summary | [yearly.html](../public/yearly.html) | [report-parts.js](../public/assets/js/report-parts.js) [yearly.js](../public/assets/js/yearly.js) | [reports/yearly](../public/api/reports/yearly.php) |
| Planner | [planner.html](../public/planner.html) | [rule-words.js](../public/assets/js/rule-words.js) [planner.js](../public/assets/js/planner.js) | [rules](../public/api/rules.php) [savings/whatif](../public/api/savings/whatif.php) [scenarios](../public/api/scenarios.php) |
| Share a place | [share.html](../public/share.html) | [qr-draw.js](../public/assets/js/qr-draw.js) [share.js](../public/assets/js/share.js) | [sharing](../public/api/sharing.php) |
| My account | [account.html](../public/account.html) | [account.js](../public/assets/js/account.js) | [account](../public/api/account.php) |
| Report a problem | [problems.html](../public/problems.html) | [problems.js](../public/assets/js/problems.js) | [problems](../public/api/problems.php) |
| What's new | [whats-new.html](../public/whats-new.html) | [whats-new.js](../public/assets/js/whats-new.js) | The list itself: [whats-new.json](../public/whats-new.json) |
| Account panel | [users.html](../public/users.html) | [rule-words.js](../public/assets/js/rule-words.js) [users.js](../public/assets/js/users.js) [suggested-rules.js](../public/assets/js/suggested-rules.js) | [announcements](../public/api/announcements.php) [problems](../public/api/problems.php) [suggested-rules](../public/api/suggested-rules.php) [users](../public/api/users.php) |
| Eco Board | [ecoboard.html](../public/ecoboard.html) | [ecoboard.js](../public/assets/js/ecoboard.js) | [public/ecoboard](../public/api/public/ecoboard.php) |
| Room check-in by code | [checkin.html](../public/checkin.html) | [checkin.js](../public/assets/js/checkin.js) | [occupancy](../public/api/occupancy.php) |
| Fair bill split | [bill-split.html](../public/bill-split.html) | [bill-split.js](../public/assets/js/bill-split.js) | [public/bill-split](../public/api/public/bill-split.php) |
| Savings certificate | [certificate.html](../public/certificate.html) | [certificate.js](../public/assets/js/certificate.js) | [public/certificate](../public/api/public/certificate.php) |
| Privacy | [privacy.html](../public/privacy.html) | - | - |
| Page not found | [404.html](../public/404.html) | - | - |
| No connection | [offline.html](../public/offline.html) | - | - |

## APIs and the classes behind them

| API | Called by | Classes that do the work |
|---|---|---|
| [account](../public/api/account.php) | [account.js](../public/assets/js/account.js) [monthly.js](../public/assets/js/monthly.js) | [AccountService](../src/Services/AccountService.php) [DemoAccountService](../src/Services/DemoAccountService.php) [SignInCodeService](../src/Services/SignInCodeService.php) |
| [activity](../public/api/activity.php) | [activity-feed.js](../public/assets/js/activity-feed.js) | [ActivityService](../src/Services/ActivityService.php) |
| [after-hours](../public/api/after-hours.php) | [after-hours-settings.js](../public/assets/js/after-hours-settings.js) [nav-alerts.js](../public/assets/js/nav-alerts.js) | [AfterHoursService](../src/Services/AfterHoursService.php) [AlertService](../src/Services/AlertService.php) [DemoAccountService](../src/Services/DemoAccountService.php) [DeviceToggleService](../src/Services/DeviceToggleService.php) |
| [alerts](../public/api/alerts.php) | [alerts.js](../public/assets/js/alerts.js) [nav-alerts.js](../public/assets/js/nav-alerts.js) | [AlertService](../src/Services/AlertService.php) [DemoAccountService](../src/Services/DemoAccountService.php) |
| [announcements](../public/api/announcements.php) | [users.js](../public/assets/js/users.js) | [AnnouncementService](../src/Services/AnnouncementService.php) |
| [appliances](../public/api/appliances.php) | [setup.js](../public/assets/js/setup.js) | [ApplianceCatalogue](../src/Devices/ApplianceCatalogue.php) |
| [auth/demo](../public/api/auth/demo.php) | [login.js](../public/assets/js/login.js) | [DemoAccountService](../src/Services/DemoAccountService.php) |
| [auth/login](../public/api/auth/login.php) | [login.js](../public/assets/js/login.js) | [AccountService](../src/Services/AccountService.php) [AuthService](../src/Services/AuthService.php) [SignInCodeService](../src/Services/SignInCodeService.php) [SignupEcho](../src/Services/SignupEcho.php) |
| [auth/logout](../public/api/auth/logout.php) | most pages | SQL only, or sign-in state |
| [auth/me](../public/api/auth/me.php) | [api.js](../public/assets/js/api.js) | [DemoAccountService](../src/Services/DemoAccountService.php) |
| [auth/recover](../public/api/auth/recover.php) | [login.js](../public/assets/js/login.js) [recover.js](../public/assets/js/recover.js) | [AccountService](../src/Services/AccountService.php) |
| [auth/signup](../public/api/auth/signup.php) | [signup.js](../public/assets/js/signup.js) | [AccountService](../src/Services/AccountService.php) [AuthService](../src/Services/AuthService.php) [ManagerMail](../src/Services/ManagerMail.php) [SignupEcho](../src/Services/SignupEcho.php) |
| [budget](../public/api/budget.php) | [monthly.js](../public/assets/js/monthly.js) | [BudgetService](../src/Services/BudgetService.php) |
| [charge-jobs](../public/api/charge-jobs.php) | [ready-by.js](../public/assets/js/ready-by.js) | [ChargeJobService](../src/Services/ChargeJobService.php) |
| [comfort](../public/api/comfort.php) | [comfort-settings.js](../public/assets/js/comfort-settings.js) | [ComfortService](../src/Services/ComfortService.php) [DemoAccountService](../src/Services/DemoAccountService.php) |
| [dashboard](../public/api/dashboard.php) | [dashboard.js](../public/assets/js/dashboard.js) | [DashboardService](../src/Services/DashboardService.php) [ExternalDataServiceFactory](../src/Services/ExternalDataServiceFactory.php) [SimulationEngineFactory](../src/Simulation/SimulationEngineFactory.php) |
| [day](../public/api/day.php) | [day-bar.js](../public/assets/js/day-bar.js) | [EnergyFlowService](../src/Services/EnergyFlowService.php) |
| [devices](../public/api/devices.php) | [sensor-keys.js](../public/assets/js/sensor-keys.js) [zones.js](../public/assets/js/zones.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [DeviceService](../src/Services/DeviceService.php) |
| [devices/hand-back](../public/api/devices/hand-back.php) | [dashboard.js](../public/assets/js/dashboard.js) | [DeviceToggleService](../src/Services/DeviceToggleService.php) |
| [devices/room-off](../public/api/devices/room-off.php) | [dashboard.js](../public/assets/js/dashboard.js) | [DeviceToggleService](../src/Services/DeviceToggleService.php) |
| [devices/toggle](../public/api/devices/toggle.php) | [dashboard.js](../public/assets/js/dashboard.js) | [DeviceToggleService](../src/Services/DeviceToggleService.php) |
| [energy](../public/api/energy.php) | [energy-flow.js](../public/assets/js/energy-flow.js) | [EnergyFlowService](../src/Services/EnergyFlowService.php) |
| [estimated-savings](../public/api/estimated-savings.php) | [dashboard.js](../public/assets/js/dashboard.js) [saved-estimate.js](../public/assets/js/saved-estimate.js) | [EstimatedSavingsService](../src/Services/EstimatedSavingsService.php) |
| [floors](../public/api/floors.php) | see [api.md](api.md) | [DemoAccountService](../src/Services/DemoAccountService.php) [SiteService](../src/Services/SiteService.php) |
| [home-bill](../public/api/home-bill.php) | [home-bill.js](../public/assets/js/home-bill.js) | [HomeBillService](../src/Services/HomeBillService.php) |
| [notifications](../public/api/notifications.php) | [nav-alerts.js](../public/assets/js/nav-alerts.js) | [AnnouncementService](../src/Services/AnnouncementService.php) [BudgetService](../src/Services/BudgetService.php) [ProblemReportService](../src/Services/ProblemReportService.php) |
| [occupancy](../public/api/occupancy.php) | [checkin.js](../public/assets/js/checkin.js) | [AppKey](../src/Services/AppKey.php) [DeviceToggleService](../src/Services/DeviceToggleService.php) [OccupancyService](../src/Services/OccupancyService.php) |
| [place-rules](../public/api/place-rules.php) | [own-rules.js](../public/assets/js/own-rules.js) | [PlaceRuleService](../src/Services/PlaceRuleService.php) |
| [plan](../public/api/plan.php) | [own-rules.js](../public/assets/js/own-rules.js) [place.js](../public/assets/js/place.js) | [PlacePlanService](../src/Services/PlacePlanService.php) |
| [power-cut](../public/api/power-cut.php) | [power-cut.js](../public/assets/js/power-cut.js) | [PowerCutService](../src/Services/PowerCutService.php) |
| [problems](../public/api/problems.php) | [nav-alerts.js](../public/assets/js/nav-alerts.js) [problems.js](../public/assets/js/problems.js) [users.js](../public/assets/js/users.js) | [ManagerMail](../src/Services/ManagerMail.php) [ProblemReportService](../src/Services/ProblemReportService.php) |
| [public/bill-split](../public/api/public/bill-split.php) | [bill-split.js](../public/assets/js/bill-split.js) | [HomeBillService](../src/Services/HomeBillService.php) |
| [public/certificate](../public/api/public/certificate.php) | [certificate.js](../public/assets/js/certificate.js) | [CertificateService](../src/Services/CertificateService.php) |
| [public/ecoboard](../public/api/public/ecoboard.php) | [auth-story.js](../public/assets/js/auth-story.js) [ecoboard.js](../public/assets/js/ecoboard.js) | [EcoBoardService](../src/Services/EcoBoardService.php) [ExternalDataServiceFactory](../src/Services/ExternalDataServiceFactory.php) |
| [readings](../public/api/readings.php) | [sensor-keys.js](../public/assets/js/sensor-keys.js) | [SensorService](../src/Services/SensorService.php) |
| [reports/monthly](../public/api/reports/monthly.php) | [monthly.js](../public/assets/js/monthly.js) [reports.js](../public/assets/js/reports.js) | [MonthlyReportService](../src/Services/MonthlyReportService.php) |
| [reports/weekly](../public/api/reports/weekly.php) | [weekly.js](../public/assets/js/weekly.js) | [WeeklyReportService](../src/Services/WeeklyReportService.php) |
| [reports/yearly](../public/api/reports/yearly.php) | [yearly.js](../public/assets/js/yearly.js) | [YearlyReportService](../src/Services/YearlyReportService.php) |
| [rules](../public/api/rules.php) | [planner.js](../public/assets/js/planner.js) [reports.js](../public/assets/js/reports.js) [rules.js](../public/assets/js/rules.js) | [RuleService](../src/Services/RuleService.php) |
| [savings](../public/api/savings.php) | [report-proof.js](../public/assets/js/report-proof.js) [reports.js](../public/assets/js/reports.js) | [SavingsCalculatorFactory](../src/Services/SavingsCalculatorFactory.php) |
| [savings/certificate](../public/api/savings/certificate.php) | [report-proof.js](../public/assets/js/report-proof.js) | [CertificateService](../src/Services/CertificateService.php) |
| [savings/run](../public/api/savings/run.php) | [reports.js](../public/assets/js/reports.js) | [SavingsCalculatorFactory](../src/Services/SavingsCalculatorFactory.php) |
| [savings/whatif](../public/api/savings/whatif.php) | [planner.js](../public/assets/js/planner.js) | [SavingsCalculatorFactory](../src/Services/SavingsCalculatorFactory.php) |
| [scenarios](../public/api/scenarios.php) | [planner.js](../public/assets/js/planner.js) [simulation.js](../public/assets/js/simulation.js) | [SavingsCalculatorFactory](../src/Services/SavingsCalculatorFactory.php) |
| [schedules](../public/api/schedules.php) | [schedules.js](../public/assets/js/schedules.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [ScheduleService](../src/Services/ScheduleService.php) |
| [sensor-keys](../public/api/sensor-keys.php) | [sensor-keys.js](../public/assets/js/sensor-keys.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [SensorService](../src/Services/SensorService.php) |
| [setup](../public/api/setup.php) | [dashboard.js](../public/assets/js/dashboard.js) [login.js](../public/assets/js/login.js) [setup.js](../public/assets/js/setup.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [SetupService](../src/Services/SetupService.php) |
| [sharing](../public/api/sharing.php) | [share.js](../public/assets/js/share.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [PlaceShareService](../src/Services/PlaceShareService.php) |
| [simulation/control](../public/api/simulation/control.php) | [sensor-keys.js](../public/assets/js/sensor-keys.js) [simulation.js](../public/assets/js/simulation.js) | [ReadyByRunner](../src/Charging/ReadyByRunner.php) [PowerCutService](../src/Services/PowerCutService.php) [SimulationEngine](../src/Simulation/SimulationEngine.php) [Clocks](../src/Simulation/Clocks.php) [PlaceClock](../src/Simulation/PlaceClock.php) [SimulationEngineFactory](../src/Simulation/SimulationEngineFactory.php) |
| [simulation/tick](../public/api/simulation/tick.php) | [simulation.js](../public/assets/js/simulation.js) | [Clocks](../src/Simulation/Clocks.php) |
| [sites](../public/api/sites.php) | [after-hours-settings.js](../public/assets/js/after-hours-settings.js) [solar-settings.js](../public/assets/js/solar-settings.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [SiteService](../src/Services/SiteService.php) [SolarService](../src/Services/SolarService.php) |
| [solar-readings](../public/api/solar-readings.php) | [solar-settings.js](../public/assets/js/solar-settings.js) | [SensorService](../src/Services/SensorService.php) [SolarService](../src/Services/SolarService.php) |
| [solar](../public/api/solar.php) | [solar-settings.js](../public/assets/js/solar-settings.js) [solar.js](../public/assets/js/solar.js) | [SolarService](../src/Services/SolarService.php) |
| [suggested-rules](../public/api/suggested-rules.php) | [suggested-rules.js](../public/assets/js/suggested-rules.js) | [PlaceRuleService](../src/Services/PlaceRuleService.php) |
| [units](../public/api/units.php) | see [api.md](api.md) | [DemoAccountService](../src/Services/DemoAccountService.php) [SiteService](../src/Services/SiteService.php) |
| [users](../public/api/users.php) | [nav-alerts.js](../public/assets/js/nav-alerts.js) [users.js](../public/assets/js/users.js) | [AccountService](../src/Services/AccountService.php) [AuthService](../src/Services/AuthService.php) [ProblemReportService](../src/Services/ProblemReportService.php) [SignInCodeService](../src/Services/SignInCodeService.php) |
| [zones](../public/api/zones.php) | [api.js](../public/assets/js/api.js) [qr-codes.js](../public/assets/js/qr-codes.js) [zones.js](../public/assets/js/zones.js) | [DemoAccountService](../src/Services/DemoAccountService.php) [ZoneService](../src/Services/ZoneService.php) |

## Shared by every page

| What | Where |
|---|---|
| Colours, sizes, every component | [app.css](../public/assets/css/app.css) |
| Calls to the API, sign-in state, messages | [api.js](../public/assets/js/api.js) |
| Menu and account card | The links stand in every page's own HTML (`<nav class="nav">`, 16 pages): add a new page there. [api.js](../public/assets/js/api.js) hides what a role may not see, [menu.js](../public/assets/js/menu.js) opens and closes it on a phone |
| The black day bar | [day-bar.js](../public/assets/js/day-bar.js), [day.php](../public/api/day.php) |
| Light, dark and system theme (the window blind) | [theme.js](../public/assets/js/theme.js) |
| Bell and notices | [nav-alerts.js](../public/assets/js/nav-alerts.js), [notifications.php](../public/api/notifications.php) |
| Background drawing and movement | [scenery.js](../public/assets/js/scenery.js), [motion.js](../public/assets/js/motion.js) |
| Numbers and dates | [format.js](../public/assets/js/format.js) |
| Install on a phone, offline page | [install.js](../public/assets/js/install.js), [sw.js](../public/sw.js) |

## Where a decision is made

| Question | File |
|---|---|
| May this device be switched? (safety) | [DeviceStateMachine](../src/Services/DeviceStateMachine.php) |
| Which rule acts, and in which order? | [RuleEngine](../src/Simulation/RuleEngine.php) |
| Rules of a place, suggested and own | [PlaceRuleService](../src/Services/PlaceRuleService.php) |
| How much was saved? | kWh: [SavingsCalculator](../src/Services/SavingsCalculator.php), [EnergyIntegrator](../src/Simulation/EnergyIntegrator.php). The percent (21%) is saved / without rules, worked out in the page: [reports.js](../public/assets/js/reports.js) |
| What does a kWh cost? | [Prices](../src/Energy/Prices.php) reads the `tariffs` table. First values: [seed.sql](../database/seed.sql). A change of price on the live site is a change in its database, with a migration |
| How long a room is empty before a rule acts | `grace_minutes`: first values in [seed.sql](../database/seed.sql) (`INSERT INTO rules`). On a running site: Accounts, Suggested rules (Admins), or Rules (the place's owner) |
| Solar, battery, grid, each minute | [EnergyFlow](../src/Energy/EnergyFlow.php) |
| What stays on in a power cut? | [PowerCutService](../src/Services/PowerCutService.php) |
| Who may see or switch a place? | [SpaceScope](../src/Services/SpaceScope.php), [PlaceShareService](../src/Services/PlaceShareService.php) |
| Signed in, right role, CSRF | [Guard](../src/Http/Guard.php) |
| Limits on sign-in and sign-up | [LoginThrottle](../src/Services/LoginThrottle.php), [SignupThrottle](../src/Services/SignupThrottle.php) |
| Why was an email not sent? | [PhpMailer](../src/Mail/PhpMailer.php): a failure goes to the PHP error log; with `MAIL_LOG` in `.env` every email is written to that file instead |
| The words in our emails | [AccountService](../src/Services/AccountService.php) (links for accounts), [BudgetAlerts](../src/Services/BudgetAlerts.php), [ManagerMail](../src/Services/ManagerMail.php) |
| What runs without a browser? | [bin/](../bin), started by cron jobs. Live site: [deploy-cpanel.md](deploy-cpanel.md), step 7. Only for a server of our own: [ecosync.cron](../deploy/ecosync.cron) |
| Colours, sizes, light and dark | The variables at the top of [app.css](../public/assets/css/app.css) |
| The signature on a certificate | [CertificateService](../src/Services/CertificateService.php) |
| The simulated day, minute by minute | [SimulationEngine](../src/Simulation/SimulationEngine.php) |

## Numbers and limits

Each number stands at the top of its class as a `const`, with the reason beside it. Change it there, and its test with it.

| Number | Where |
|---|---|
| How long a sign-in lasts | [Session](../src/Http/Session.php) |
| Tries before sign-in or a code is blocked | [LoginThrottle](../src/Services/LoginThrottle.php), [SignupThrottle](../src/Services/SignupThrottle.php) |
| How long an email link works, and how many per hour | [AccountService](../src/Services/AccountService.php) |
| How long an invitation works, how many guests | [PlaceShareService](../src/Services/PlaceShareService.php) |
| From which g CO2 the grid is moderate or high; from which sun solar is high | [DashboardService](../src/Services/DashboardService.php) (`CARBON_HIGH_FROM`, `SOLAR_HIGH_FROM`) |
| Working hours and after-hours minutes | Defaults: [WorkingHours](../src/AfterHours/WorkingHours.php) and `settings` in [seed.sql](../database/seed.sql). Each place sets its own in the app (Rooms, Schedules and after hours) |
| How long a manual switch beats the rules, CO2 and dust warnings, comfort limits | `settings` in [seed.sql](../database/seed.sql); on a running site the same rows in its database |
| Battery: losses, power, reserve for a power cut | [EnergyFlow](../src/Energy/EnergyFlow.php) |
| AC saving per degree | [EnergyIntegrator](../src/Simulation/EnergyIntegrator.php) |
| How much sun becomes power | [SolarMath](../src/Solar/SolarMath.php) |
| When an alert is made (long run, waste, spike) | [AlertService](../src/Services/AlertService.php) |
| Budget warnings | [BudgetAlerts](../src/Services/BudgetAlerts.php) |
| How many floors, rooms and devices one account may have | [PlacePlanService](../src/Services/PlacePlanService.php), [SetupService](../src/Services/SetupService.php), [DeviceService](../src/Services/DeviceService.php) |
| How often weather and air are read | [ExternalDataService](../src/Services/ExternalDataService.php) |
| How long readings and backups are kept | [ReadingsCleanup](../src/Services/ReadingsCleanup.php), [DatabaseBackup](../src/Services/DatabaseBackup.php) |

## Where the tests are

| To check | Look in |
|---|---|
| One class, no database | `tests/Unit/<Class>Test.php` |
| An API or a service with a database | `tests/Integration/<Name>ApiTest.php`, `<Name>ServiceTest.php`. The bill split is in `HomeBillServiceTest.php` |
| A page in a real browser | `tests/browser/<topic>.mjs` |

How to run them: [tests/README.md](../tests/README.md). Every API in words: [api.md](api.md).
