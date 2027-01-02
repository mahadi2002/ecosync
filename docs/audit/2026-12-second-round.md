# EcoSync audit, second round, 24 and 25 December 2026

This was `AUDIT.md` in the root folder until 26 December 2026. The short, current page is [AUDIT.md](../../AUDIT.md). File paths below start at the root folder.

**Commit numbers.** The history of the repository was rewritten on 27 December 2026 to remove tool names from commit messages; no file changed by it. The numbers in the documents are the new ones. Backup files made before keep the old number in their name: f167e4f is now 08e9651, f174406 is now 526dba6. GitHub's own pages of older check runs show the old numbers too.

Base: `main` at cdbf183. The fixes of 24 December went live that evening (d5f3ca5, PR #141). On 25 December 27 of the 31 items left open were taken up as well: 23 were fixed, 4 partly; three of those four were finished the same afternoon (SEC-11, J3-3, REPO-4). Their status names the commit. **Live on 25 December: 3f70e65 (PR #144) at 12:20, 720a91d (PR #146: two clocks, sign-up answer) at about 13:45, d73db71 (PR #147: Start at) at about 14:25, and 1db6f45 (PR #150: caretaker check-in and the team's live test) at about 22:45.**
The first round (103 items, 23 and 24 December) is in git history at cdbf183. Its open items are below under their old IDs.

**Severity:** H = a figure or a main flow is wrong at the show. M = visible quality, security or upkeep cost. L = tidy-up. **Effort:** S = under an hour, M = a few hours, L = a day or more. **When:** DEMO = before 26 December, LATER = can wait.

## 1. Summary

**Since 2 January 2027, about 17:28, the live version is e0d4ab4 (PR #202 and #203), after 7370595 (PR #200) at about 08:58, abfa92a (PR #197 and #198) at about 08:37, c744fad (PR #194) at about 21:14 on 1 January, c525a42 (PR #192) at about 20:46, 73c9f0f (PR #190) at about 20:30, 5214cd2 (PR #188) at about 17:08, 7b472a9 (PR #186) at about 13:58, 683f956 (PR #184) at about 13:16, 8d963f1 (PR #182) at about 11:52, 4fcbafd (PR #181) at about 07:24, 4e25a62 (PR #177 to #180) at about 06:57, 876602d (PR #176) at about 16:27 on 31 December, 132f9ea (PR #175) at about 15:56, f7022d0 (PR #173) at about 14:30, 9c27865 (PR #172), c200a47 (PR #170) at about 15:34 on 28 December, 7a90b52 (PR #168) at about 14:43, 724149e (PR #166) at about 13:25, 1030e90 (PR #164) at about 13:06, 384b37d (PR #162) at about 12:37, 606200d (PR #160) at about 11:25 and 1cbdaee (PRs #157 and #158) at about 10:47; see section 7 of the final report. What follows was written on 26 December.**

**Verdict: READY. The live version (08e9651, PR #154, 26 December about 01:37) is ready for the show.** The UIU day was reset (00:00:00, paused, at 60x) when checked at 01:37. This release fixes the findings of `docs/testing/walkthrough-2026-12-25.md` (B-5 was withdrawn afterwards); the database backup from before is `mahadih5_ecosync-before-f167e4f.sql.gz`, and the version before (526dba6) also works with the new column. The release before it (526dba6) adds several times a day for schedules and working hours, and one appliance box in the wizard; the tests are in section 7 of the final report. The way back is the version 1db6f45; the database backup from before is `mahadih5_ecosync-before-f174406.sql.gz`, and the old version also works with the new columns.

| Judge | First round | This round |
|---|---|---|
| Competition judge | 6.8 | 7.2 |
| Senior CSE professor | 7.2 | 7.3 |
| Industry expert | 6.0 | 6.0 |
| HCI and visual design expert | 6.5 | 7.4 |
| **Mean** | **6.6** | **7.0** |

The judges scored commit 4c39b8c. The judges and testers are simulated review roles that worked from a written brief: no real professor, industry expert or outside person scored the app. "The lead" is the role that checked their work. Their most serious finding, the dashboard that contradicted the report (CALC-3), and nine smaller ones were fixed after that; nobody scored the app again.


|  | High | Medium | Low | Total |
|---|---|---|---|---|
| Fixed | 2 | 35 | 48 | 85 |
| Partly fixed | 0 | 1 | 0 | 1 |
| Open | 0 | 2 | 0 | 2 |
| Kept | 0 | 1 | 8 | 9 |
| **All** | 2 | 39 | 56 | 97 |

Critical: none, on the branch or live.

**What matters most**
1. **The published saving was too high.** 20.40 of the 63.61 kWh was car charging that the rules held back. The car left with less charge, so that is not a saving. The honest figure is **43.21 kWh (21.1%), 25.73 kg CO2 and BDT 615.65** on the simulated weekday. The money was BDT 345.67 until 25 December, at a price of BDT 8 that was out of date. It is corrected in the app, the landing page, the report, the slides and the pitch. The charging is shown apart as "held back".
2. **The other honest comparison:** against people who already switch things off themselves, the rules save 7.73 kWh (5.1%). A timer with perfect closing times would save 37.30 kWh, 86% of our figure. All three comparisons are in the report and on slide 7. The app shows only the first, and says that a place where people switch things off would save less.
3. **The set-up wizard lost rooms and floors** when a person went back a step. Fixed.
4. **Weak screens were rebuilt:** the dashboard has a leading figure, a User's Reports page is no longer empty, the set-up cards have pictures, and the floor names stay readable under the mouse.

**What still worries me**
- Four releases went live on 25 December, one day before the show; the last one after the 18:00 code freeze, on the owner's decision. The way back is in section 2.
- The caretaker check-in, the corrected schedules and the new Reports page of ordinary users were tested on local copies, not on the live site.
- Since the second one every place but UIU follows the real time of day, so its schedules and after-hours questions now act in real time. This was tested on local copies, not with the owners of those places.
- The Eco Board looks dead unless somebody presses Play on the UIU account.
- GitHub runs no checks (billing limit), so these results come from one laptop.
- One Android phone opened the live UIU dashboard and played the day on 25 December. No other phone, no real sensor, no real email and no Safari were tried with this version.
- BDT 11.32 and 15.72 are for education above 80 kW. That UIU is above it is our assumption; its electricity bill would settle it.

## 2. Needs owner action

**The first release of 25 December, done** (all seven steps)
1. Read this page.
2. Back up the live database: phpMyAdmin, Export, Quick, SQL. Keep a copy off the server.
3. Push the branch, open a pull request and merge it. The checks cannot start (billing limit), so that is the owner's decision.
4. Import `035_account_security.sql`, `037_meters_and_check_ins.sql` and `038_tariffs.sql`, in this order, **before** the code. The old code works with them. There is no 036.
5. Build the zip and upload it as in `docs/deploy-cpanel.md`, "Updating later". Copy `.htaccess`, `public/.htaccess` and `public/.user.ini` first and put them back after.
6. As the UIU account: "UIU weekday", **Reset**, then **Run savings comparison**. It must show **43.21 kWh and BDT 615.65**.
7. The nightly job `bin/backup-database.php` runs at 03:30. The copies lie on the same server: download one now and then.

**The two afternoon releases, done.** PR #146 needed `039_signup_echoes.sql` and `040_two_clocks.sql` before the code; the backup before it matched the live tables (35 tables, 9,813 rows). PR #147 needed no database change. After each, all 72 page, script and style files matched the commit and private pages refused visitors. **Start at** was not pressed on the live site by the tester.

**The evening release, done.** PR #150 (it contains #149) needed `041_caretaker_check_in.sql` before the code; the backup before it matched the live tables (36 tables, 528,977 rows). After the upload all 72 page, script and style files matched the commit, private pages refused visitors, no table had lost rows and the error logs were empty. Signed in as UIU, 12 pages opened without an error at one tablet-like width (676 px), and Reports showed 43.21 kWh and BDT 615.65.

**Smoke test by hand, 10 minutes**

| # | Do | Expect |
|---|---|---|
| 1 | Open the start page on a phone, press Menu | 5 links; the result says 43.21 kWh and 21% |
| 2 | Open the sign-in page, type a wrong password | A message near the form, nothing jumps |
| 3 | Sign in as UIU | A yellow "Active load" card with a drawing |
| 4 | Set **Start at** to 11:30 and press **Go**, then **Play** at 60x for one minute | A bar shows the way; the clock stops at 11:30, paused; then it moves about an hour and the figures follow |
| 5 | Switch one light. Then press the Server Rack's switch and choose **Cancel** | The light answers; the rack asks first and stays on |
| 6 | Rooms: open each of the four tabs, hold the mouse over a floor card | Every tab opens; the floor name stays readable |
| 7 | Reports: open Savings and Weekly, download one CSV | 43.21 kWh, BDT 615.65, "held back" in its own line, a file arrives |
| 8 | Eco Board | Same figures, "pilot floor", no error bar |
| 9 | Sign in as a normal User, open Reports | Three picture cards |
| 10 | Sign in as Super Admin, open Accounts | One row per account, the chosen tab is yellow |

**Go back if sign-in or the dashboard fails:** upload `build/ecosync.mahadihasantanmay.com-5d3b977.zip` (the version before the evening release; with it, every visitor with a room's code can check in again), `…-6ca6640.zip` (also without Start at) or `…-05426dd.zip` (also without the two clocks) the same way and restore the same three files. The migrations can stay: the older code works with them. Before going forward again from 3f70e65, run `UPDATE sim_state SET started_at = NULL WHERE id = 2;`.

**Only the owner can do**
- Put real, confirmed email addresses on the Super Admin and UIU accounts.
- Change any password that was printed in the README or pasted in a chat.
- Fix the GitHub billing limit, so that the checks run again.
- Decide on an uptime check.
- Change the host to PHP 8.4 after the show (REPO-6): the host offers it, and the steps are in `docs/deploy-cpanel.md`.

## 3. The fourteen leads

| Lead | What was found | Result |
|---|---|---|
| 1 | Car charging held back was counted as energy saved: 20.40 of the 63.61 kWh. The charger resumes at 20:00, but the car leaves at 21:00 with less charge | Fixed, 149292b |
| 2 | The baseline leaves every device on all day. Against people who switch things off themselves the rules save far less | Fixed, 1712297 |
| 3 | Saved money uses a flat BDT 8 per kWh, while the energy flow and the net bill price the evening at BDT 12 | Fixed, 29a4ce4: one price list for every page, by the hour |
| 4 | The board looked dead at 14:42: the clock was paused at 00:00 after a Reset. It is not stuck and needs no job; the UIU account must press Play | Open: a step for the owner, section 2 |
| 5 | "Last reading 17 Dec 12:00" was the date inside the bundled offline sample, not a reading. There is no Electricity Maps key | Fixed, 0fde8de |
| 6 | Campus counts stood beside one pilot floor's saving | Fixed, 9b48c92 |
| 7 | While counting up, wrong values looked real (AQI 98 beside "Unhealthy") | Fixed, 570ca3b |
| 8 | Empty body and a green dot while connecting; the footer changed its text | Fixed, 570ca3b |
| 9 | The sign-in card first showed as a thin bar and needed JavaScript to appear | Fixed, 570ca3b |
| 10 | Sections below the first screen wait for scrolling | Kept: print shows all 23 blocks, no-JavaScript and reduced motion show everything |
| 11 | The hero card starts as a large blank area | No fault in the final version |
| 12 | On a phone the menu links vanished with nothing in their place | Fixed, 570ca3b |
| 13 | "Create account" and "Create an account" were both used | Fixed, 570ca3b |
| 14 | Empty space above and below the sign-in form | Kept: the owner asked for one card size in both modes |

## 4. Findings

### Repo

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| REPO-4 | No nightly database backup on the live host | deploy/ | Add | M | S | LATER | Fixed, 897a4f8: `bin/backup-database.php` runs every night at 03:30 on the live host; first run 25 December, 12:30, 35 tables | Copy and restore of 32 tables and 615,064 rows, equal checksums; DatabaseBackupTest |
| REPO-6 | PHP 8.1 and MariaDB 10.6 are both out of support (MariaDB since 6 July 2026) | the host | Fix | M | M | LATER | Partly fixed, ac932d7: the code runs on PHP 8.1 to 8.6. The host still runs 8.1 and offers up to 8.4, which was not tested itself. It is changed after the show | Unit tests on 8.1, 8.2, 8.5 and 8.6; 828 database tests on 8.5 (the two of EcoBoardApiTest skip on Windows) |
| REPO-13 | GitHub cannot run the checks (billing limit), so PRs were merged on local results | GitHub Actions | Fix | M | S | DEMO | Fixed on 27 December: the checks run again | gh pr checks |
| REPO-9 | Old commits carry tool names | git history | Keep | L | M | LATER | Fixed on 27 December: the owner rewrote the history | git log |
| REPO-12 | Errors are logged but nobody is told | src/bootstrap.php | Add | L | S | LATER | Fixed, 2e43e15: the clock job looks every ten minutes and mails the managers once a day per problem. It cannot see a server that is down | ServerCheckTest |

### Code

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| J3-2 | Three gaps on the plug path: the sample access list lets no plug read commands, the bridge does not reconnect to the database, and a silent meter's last watts are copied on _(uncertain, read only)_ | deploy/mosquitto/ecosync.acl, bin/mqtt-bridge.php, SimulationRepository.php | Fix | M | M | LATER | Fixed, 79317f4 and e90fa8c: plugs may read their own commands, the bridge comes back after a database break, a silent meter counts nothing | MosquittoAclTest, MqttInboxTest, MeterReadingsTest; no real broker was used |
| J3-3 | Up to 1.89 million readings a day for 1,311 devices, and one clock row for every place | SimulationRepository.php | Fix | M | L | LATER | Fixed, 65347a7 and 906addf: finished minutes are removed and the hourly sums stay. UIU keeps its simulated clock and every other place follows the real time, so UIU's Reset no longer reaches them (`docs/changes/CR-007-two-clocks.md`). Live since 720a91d, with `040_two_clocks.sql`. An estimated minute stays for two days and a meter's for eight, because the host has 1 GB (642cfcf) | ReadingsGrowthTest, TwoClocksTest, TwoClocksApiTest, Migration040Test |
| TEST-2 | Two browser tests and the automatic run of the demo script no longer matched the app | tests/browser/, tests/rehearsal/ | Fix | M | S | DEMO | Fixed, 4cb4d29, 33ee774 | All three pass; the demo run took 206 s |
| TEST-1 | The live-mode test replayed the whole day, so it failed late in the day | tests/Integration/SimulationControlLiveApiTest.php | Fix | L | S | LATER | Fixed, 8295992 | 0 answer at 18:00 before; passes after |

### Functional

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| LEAD-4 | The board looked dead at 14:42: the clock was paused at 00:00 after a Reset. It is not stuck and needs no job; the UIU account must press Play | live /ecoboard.html | Keep | M | S | DEMO | Open: a step for the owner, section 2 | api/public/ecoboard.php; clock state read on live |
| LEAD-5 | "Last reading 17 Dec 12:00" was the date inside the bundled offline sample, not a reading. There is no Electricity Maps key | src/Services/EcoBoardService.php carbonBlock; scenarios/fallback-external.json | Fix | M | S | DEMO | Fixed, 0fde8de | EcoBoardOutsideTest. Rules use the simulated day's own carbon figures |
| UF-01 | Picking "One room" and going back deleted every other room and its appliances | setup.html; setup.js | Fix | M | S | DEMO | Fixed, 88d71c1 | tests/browser/setup-choices.mjs, fails on the old version |
| UF-02 | Passing through "Office floor" removed floors | setup.html; setup.js | Fix | M | S | DEMO | Fixed, 88d71c1 | tests/browser/setup-choices.mjs, fails on the old version |
| AU2-1 | Rule 8 switches an AC on again after a person switched it off | src/Simulation/RuleEngine.php:288 | Keep | M | S | LATER | Kept: intended once the 60 minutes are over; the manual now says so | testRule8WaitsWhileAPersonsOffStillHolds |
| AU2-8 | Reset kept QR check-ins, so a second rehearsal differed from the first | SimulationRepository.php clearDay() | Fix | M | S | DEMO | Fixed, 88d71c1 | AfterHoursFollowupsTest |
| S-1 | Any manager can deactivate the UIU account, which runs the clock | users.html; AuthService.php:263 | Fix | M | S | DEMO | Fixed, 0e8b15e: the server refuses to deactivate or delete the account that runs the clock | AccountSecurityApiTest |
| J3-1 | A real sensor shows "measured" with 0 kWh, because the building runs a simulated day | sensor-keys.js:122 | Fix | M | M | LATER | Fixed, e90fa8c: a real meter counts on the real clock, shown apart from the simulated day | MeterReadingsTest |
| DEMO-1 | The recorded demo on the showcase site still held the old day: 219.5 kWh, the charger drawing 7 kW in an empty bay, and the old saving | site/demo-data/, demo-api.js | Redo | M | M | LATER | Fixed, 2669862 | Recorded again: 107.5 kWh for the day. The load matches the recording at all 61 minutes |
| UF-03 | A search with no match still saved the old appliance without saying so | setup.html step 4 | Fix | L | S | LATER | Fixed, 88d71c1 | The list now says which one stays chosen |
| UF-04 | A name of only spaces left an empty cell | setup.html step 5 | Fix | L | S | LATER | Fixed, 88d71c1 | Catalogue name is shown |
| AU2-3 | "Approve all" stopped at the first account another manager had handled | users.js | Fix | L | S | LATER | Fixed, 88d71c1 | Continues and refreshes the list |
| AU2-4 | Two managers answering one report: the second answer replaces the first | ProblemReportService.php update() | Fix | L | M | LATER | Fixed, e6969a7: the second answer is refused and names who answered | ProblemReportServiceTest |
| AU2-5 | Reset links the mail server refused still used up the 3 per hour (also S-5) | AccountService.php | Fix | L | S | LATER | Fixed, 88d71c1 | AccountServiceTest |
| S-9 | Two tabs editing one room: the last save wins | api/zones.php | Fix | L | M | LATER | Fixed, 9bd7e4e: the second save is refused, lists what changed and keeps what was typed | OpenedWithApiTest |
| UF-07 | On a slow line the wizard jumped back from step 2 to step 1 when its lists arrived | setup.js, last block | Fix | L | S | DEMO | Fixed, 4cb4d29 | tests/browser/setup-choices.mjs, lists delayed by 1.5 s |

### Calculations

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| LEAD-1 | Car charging held back was counted as energy saved: 20.40 of the 63.61 kWh. The charger resumes at 20:00, but the car leaves at 21:00 with less charge | src/Services/SavingsCalculator.php; reports, planner, Eco Board, landing page | Fix | H | M | DEMO | Fixed, 149292b | Independent script pw/recalc.py: car gets 13.6 of 34.0 kWh. New figures 43.21 kWh, 25.73 kg, BDT 345.67. SavingsMathTest, SavingsCalculatorTest |
| CALC-3 | The dashboard contradicted the savings report. The charger counted 7 kW from midnight in an empty bay: 159.96 kWh "used today" by 14:31, more than the whole day in the report | scenarios/*.csv; SimulationRepository.php:210 | Fix | H | S | DEMO | Fixed, f6107d5 | ScenarioLoaderTest fails on the old files, passes now. 57.06 kWh at 14:31. The saving did not move |
| LEAD-2 | The baseline leaves every device on all day. Against people who switch things off themselves the rules save far less | docs/final-report.md section 6; docs/presentation/viva-questions.md | Add | M | S | DEMO | Fixed, 1712297 | A "tidy people" day uses 150.70 kWh; the rules still save 7.73 kWh (5.1%). Both baselines are now published |
| CALC-1 | A holiday saves 0 and an exam week 18.31 kWh (8.0%). The old exam-week figure was 38.71 kWh (16.9%) | docs/final-report.md Table 15 | Fix | M | S | DEMO | Fixed, 1712297 | Three days replayed by the app and by the script, same result |
| CALC-4 | "Active load" used label watts, while the energy flow on the same page used readings | DashboardRepository::devices, EcoBoardService | Fix | M | S | DEMO | Fixed, f6107d5 | EcoBoardServiceTest failed first (12.61), passes now (5.61). Figure, curve and split agree |
| CALC-5 | No comparison with a plain timer. One with perfect closing times would save 37.30 kWh, 86% of the result | docs/final-report.md section 6; slide 7; viva questions | Add | M | S | DEMO | Fixed, 31ac29f | Judge 2's script, run again by the lead |
| J3-4 | BDT 8 per kWh is below today's rates: 9.05 (education) and 15.36 (commercial) _(press report, uncertain)_ | database/seed.sql:64 | Fix | M | S | LATER | Fixed, 29a4ce4: the regulator's prices of June 2026 per kind of place; a home keeps a stated average of BDT 8 | BERC retail order of 3 June 2026, page 2, read by the lead |
| LEAD-3 | Saved money uses a flat BDT 8 per kWh, while the energy flow and the net bill price the evening at BDT 12 | src/Services/SavingsCalculator.php; src/Energy/EnergyFlow.php:201 | Keep | L | M | LATER | Fixed, 29a4ce4: one price list for every page, by the hour | PricesTest, SavingsCalculatorTest: BDT 615.65, kWh and CO2 unchanged |
| CALC-6 | With only the charger rule ticked, the planner said "-0.00 kWh" | SavingsCalculator::savedAndHeldBack | Fix | L | S | DEMO | Fixed, 9111e22 | SavingsMathTest failed first, passes now |
| CALC-7 | Right after Reset, before the first minute, the board shows 12.61 kW: no reading exists yet, so label watts count | DashboardRepository::devices | Keep | L | S | DEMO | Kept: right after one step. Press Play before showing the board | Seen at 00:00 |

### Security

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| AUS-01 | A09:2025. An Admin can take another Admin's name and act under it | AccountService.php changeName() | Fix | M | S | LATER | Fixed, 6a8205d: every name change is in the trail, and the name of another active manager is refused | AccountSecurityApiTest |
| UF-05 | A password of ten spaces was accepted | AuthService::validPassword | Fix | L | S | LATER | Fixed, 88d71c1 | AccountServiceTest |
| AU2-2 | A User made an Admin kept the long User session (also AUS-03) | src/Http/Session.php | Fix | L | S | LATER | Fixed, 88d71c1 | SessionLifetimeTest |
| S-3 | A09:2025. The trail does not keep the text or audience of a removed message | AnnouncementService.php | Add | L | M | LATER | Fixed, 29bacf0 | AccountSecurityApiTest |
| S-4 | A09:2025. After a deletion the trail kept only a name | UserRepository.php | Fix | L | S | LATER | Fixed, 0e098fb: the trail keeps a masked email, and the privacy page says so | AccountSecurityApiTest |
| AUS-02 | A07:2025. A session works again after the account was switched off and on | Session.php, Guard.php | Fix | L | S | LATER | Fixed, 71b1b53: a session counter per account | AccountSecurityApiTest |
| AUS-04 | A01:2025. A door code still worked for a closed account or a room set aside | OccupancyRepository.php | Fix | L | S | LATER | Fixed, 88d71c1 | OccupancyRepositoryTest |
| AUS-05 | A06:2025. Every guest view of the start page left a session file for 7 days | public/index.php | Fix | L | S | LATER | Fixed, f7e077c | GuestSessionTest |
| AUS-06 | A05:2025. A User could put a foreign link in the mail to managers (also S-7) | ManagerMail.php | Fix | L | S | LATER | Fixed, 88d71c1 | ManagerToolsApiTest |
| SEC-10 | A01:2025. 403 against 404 shows which ids exist | SiteService.php | Keep | L | S | LATER | Fixed, 6839833: other people's things answer 404 | SitesApiTest and 15 more classes |
| SEC-11 | A07:2025. Sign-up says that an email is taken | signup.php | Keep | L | M | LATER | Fixed, badec23 and 5710744: sign-up gives one answer after a fixed time, and signing in with that password afterwards gives the same "waiting for approval" for a week. Live since 720a91d, with `039_signup_echoes.sql` | AccountSecurityApiTest |
| SEC-12 | A07:2025. No second factor for managers | sign-in | Add | L | M | LATER | Fixed, 6d3ca7f: an optional code from an authenticator app for managers, off by default | SignInCodeApiTest, TotpTest; a reviewer found no way round it |
| X4 | A07:2025. No sign-in limit per account across many addresses | LoginThrottle.php | Fix | L | M | LATER | Fixed, 331ece8 and 197dc52: a limit per account that never applies to places its owner signed in from | LoginThrottleTest |
| SEC-02 | A01:2025. A guest with a door code can mark a room empty, and the rules then switch its lights off | api/occupancy.php | Keep | L | M | LATER | Fixed, 95d1e60: a guest can end only their own check-in | CheckInRolesApiTest |

### Visual design

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| H-1 | The name on a floor card vanished under the mouse | zones.html, all roles, both themes | Fix | M | S | DEMO | Fixed, cde5087 | HoverContrastTest; pw/hov.mjs over every button in both themes |
| UF-06 | The phone dashboard scrolled sideways when the weather was old (also AD-02, AD-03) | dashboard.html, 375, both themes | Fix | M | S | DEMO | Fixed, 88d71c1 | Overflow 22 px before, 0 after |
| AD-04 | A User's Reports page was one sentence | reports.html, User | Redo | M | S | DEMO | Fixed, 9b48c92 | before/ and after/reports-user-* |
| AD-20 | The dashboard had six equal white cards and no leading figure | dashboard.html | Redo | M | S | DEMO | Fixed, 9b48c92 | before/ and after/dashboard-op-* |
| LEAD-13 | "Create account" and "Create an account" were both used | all public pages | Fix | L | S | DEMO | Fixed, 570ca3b | One wording. The yellow button (landing) and black button (app), and the board opening dark, are deliberate |
| LEAD-14 | Empty space above and below the sign-in form | login.html | Keep | L | S | LATER | Kept: the owner asked for one card size in both modes | Request of 23 December |
| AU2-6 | The report filter lost its label on a phone | users.html, 375 | Fix | L | S | LATER | Fixed, 88d71c1 | Screenshot |
| AD-01 | The set-up cards were out of line and had no pictures | setup.html step 1 | Redo | L | S | DEMO | Fixed, 9b48c92 | before/ and after/setup-op-* |
| AD-05 | Headings and figures lost their word gaps | all pages | Fix | L | S | DEMO | Fixed, 9b48c92 | Screenshots |
| AD-06 | "Floor 3" broke in two and 21 red outlines pulled the eye (also AD-14) | zones.html, UIU | Fix | L | S | DEMO | Fixed, 9b48c92 | after/zones-op-* |
| AD-07 | The planner's rule list was all bold | planner.html | Fix | L | S | DEMO | Fixed, 9b48c92 | after/planner-op-* |
| AD-09 | Small alignments: page bar, account page, plan tag, sign-in message (also AD-10, 11, 15, 18) | app pages | Fix | L | S | DEMO | Fixed, 9b48c92 | after/ |
| AD-12 | A long name was cut although the bar was empty; the chosen tab looked different on the account panel | users.html | Fix | L | S | LATER | Fixed, 4c39b8c | after/users-superadmin-1280-dark.png |
| AD-13 | Green meant computers on the Eco Board and savings everywhere else | ecoboard.css | Fix | L | S | DEMO | Fixed, 9b48c92 | after/ecoboard-guest-* |
| AD-16 | Each page change moves twice | app.css | Keep | L | S | LATER | Kept: the owner wants lively pages; reduced motion switches it off | Read |
| AD-19 | Chart labels were in Arial | reports, planner | Fix | L | S | DEMO | Fixed, 4c39b8c | after/ |
| AD-21 | On the Eco Board the air word and the tile titles were too small to read across a lobby | ecoboard.html, 1920 | Fix | L | S | DEMO | Fixed, 4c39b8c | Lobby test, au-design-lobby-25pct.png |

### UX

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| LEAD-7 | While counting up, wrong values looked real (AQI 98 beside "Unhealthy") | public/assets/js/motion.js countTo | Fix | M | S | DEMO | Fixed, 570ca3b | First value appears at once; later changes still move |
| LEAD-8 | Empty body and a green dot while connecting; the footer changed its text | ecoboard.html | Fix | M | S | DEMO | Fixed, 570ca3b | "Loading the latest figures", grey dot, one footer text |
| LEAD-9 | The sign-in card first showed as a thin bar and needed JavaScript to appear | login.html, signup.html | Fix | M | S | DEMO | Fixed, 570ca3b | AuthPagesTest; a message shows when JavaScript is off |
| LEAD-12 | On a phone the menu links vanished with nothing in their place | home.html, up to 900 px | Fix | M | S | DEMO | Fixed, 570ca3b | Menu button with 5 links, closes with Escape; no overflow at 360 and 390 |
| S-8 | No email says that an account was approved (also UX-04) | api/users.php | Add | M | M | LATER | Fixed, d8a3ab2: one email when an account is approved or rejected | AccountSecurityApiTest; real delivery not tried |
| UX-01 | The switch for automation in a person's own place was behind "Change plan or add floors" | zones.html | Fix | M | S | DEMO | Fixed, 88d71c1 | The button now says "Plan, floors and energy rules" |
| D-12 | The phone dashboard of a large building is very long | dashboard.html, UIU, 375 | Fix | M | M | LATER | Fixed, 2008007: floors start closed on a phone. 23,138 px became 2,842 | tests/browser/dashboard-phone.mjs |
| J4-1 | While loading, the dashboard said "No activity yet", and a User saw links to Rules and Planner for a moment | dashboard.html, api.js | Fix | M | S | DEMO | Fixed, 394568b | Judge 4; checked in the browser |
| J4-2 | "Best rooms today" stood under "Rooms in use", so an empty room looked in use | ecoboard.html | Fix | M | S | DEMO | Fixed, 394568b | after/ and docs/presentation/img/ecoboard.png |
| J4-4 | Rooms holds eight jobs in one page of 4,402 px | zones.html, UIU | Redo | M | M | LATER | Fixed, 305a928: four tabs with their own address | RoomsTabsTest; axe on every tab |
| LEAD-10 | Sections below the first screen wait for scrolling | home.html | Keep | L | S | LATER | Kept: print shows all 23 blocks, no-JavaScript and reduced motion show everything | pw/leads.mjs |
| LEAD-11 | The hero card starts as a large blank area | home.html, 1280 | Keep | L | S | DEMO | No fault in the final version | Filmed at 200 kB/s: the card and its four rows are there after 1.6 s; the rows then replay once |
| S-2 | The trail showed 10 actions, not the 20 promised | users.html | Fix | L | S | LATER | Fixed, 88d71c1 | 20 shown |
| S-6 | Pressing Enter twice deactivated an account | users.js confirmThen | Fix | L | S | LATER | Fixed, 88d71c1 | The dialog starts on Cancel |
| UX-02 | A manual switch cannot be handed back to the rules early | dashboard.js:119 | Add | L | M | LATER | Fixed, 31e4719: "Give back to the rules" beside the badge | HandBackApiTest |
| UX-03 | A rule's on/off wire had no hint | rules.html, UIU | Fix | L | S | DEMO | Fixed, 88d71c1 | Hint line added |
| AD-08 | After a failure the dashboard badge still says "loading" | dashboard.js | Fix | L | S | LATER | Fixed, 912a313: "could not be loaded" with "Try again" | tests/browser/dashboard-phone.mjs |
| AD-17 | The run button's fill ended long before the work | reports.html | Fix | L | S | LATER | Fixed, 9b48c92 | 20 s instead of 6 s |
| J4-5 | The planner shows its result 1,016 px below the button | planner.html | Fix | L | S | LATER | Fixed, 90bb8a2: the result stands beside the choices, 20 px under the button | PlannerLayoutTest |

### A11y

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| UX-05 | A wrong password was not marked beside its field | account.html | Fix | L | S | LATER | Fixed, 88d71c1 | pw/acce.mjs: aria-invalid and focus |
| A11Y-1 | No axe problem on any page tested, both themes | all roles | Keep | L | S | DEMO | Good | 28 scans on the final pages, 0 problems; the testers' own runs also found none. Judge 4 saw 2 contrast hits on Reports while it was still fading in _(uncertain)_ |
| J4-3 | An empty rule name was not marked and got no focus | rules.js | Fix | L | S | LATER | Fixed, 394568b | aria-invalid true, focus on the field |

### Perf

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| PERF-2 | This round did not slow the pages, but their speed on a normal computer or phone is not known: the test browser on this laptop adds a pause of its own | home, login, dashboard, ecoboard | Keep | M | S | LATER | Open: measure the live site with PageSpeed Insights after the upload | Section 7 |
| PERF-1 | One open Eco Board costs about 240 requests and 0.24 MB an hour; memory stays flat | ecoboard.html | Keep | L | S | DEMO | Good | 60 minutes: heap 0.70 to 1.65 MB, 467 nodes, 0 errors, back after a 2-minute network cut |

### SEO

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| SEO-1 | Title, description, sharing picture, sitemap, robots, 404 and favicon are in place | public pages | Keep | L | S | DEMO | Good | au-ux.md; the look in WhatsApp and Facebook was NOT TESTED |

### Content

| ID | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| CALC-2 | Slide 7 said "21% less" beside 204.33 to 140.72 kWh, which is 31% | docs/presentation/slides.html:180, project-show.html:131 | Fix | M | S | DEMO | Fixed, 4c39b8c | Slide rendered after the change |
| LEAD-6 | Campus counts stood beside one pilot floor's saving | ecoboard.html, 1920 | Fix | M | S | DEMO | Fixed, 9b48c92 | Tile title and note now say "pilot floor, not the whole campus" |
| DOC-2 | Two load figures in the demo script counted the charger without a car: 11.85 and 14.11 kW | docs/demo-script.md | Fix | M | S | DEMO | Fixed, 33ee774 | 3.26 and 6.92 kW, now checked by the demo run |
| AU2-7 | An Admin's account page spoke of places and rooms they do not have | account.html, Admin | Fix | L | S | LATER | Fixed, 88d71c1 | Text by role |
| PRIV-1 | The privacy page left out the door code, the team's email and log, and the cookie's age | privacy.html | Fix | L | S | DEMO | Fixed, 8295992 | Text compared with the code |
| DOC-1 | Eight outdated lines: old totals in the demo script, wrong roles in the README, Selenium 4 of 4, "measured" and "real smart plugs" on slides | docs/, README.md, slides | Fix | L | S | DEMO | Fixed, 31ac29f | Judges 1 and 2 |

**Privacy page against the code:** right after PRIV-1. A person can delete their own account and data.

## 5. Visual scorecard

Hi hierarchy, La layout, Sp spacing, Ty typography, Co colour, Cm components, Da data display, Ic icons, Mo motion, Ch character. "Before" was scored by the design auditor. "After" was scored by judge 4, who did not see the first scores. Motion was judged from the code and still pictures, so it is uncertain. Pictures: `.qa/shots/<before or after>/<page>-<role>-<width>-<theme>.png`, on the owner's laptop only.

| Screen | When | Hi | La | Sp | Ty | Co | Cm | Da | Ic | Mo | Ch | Mean | Pictures |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Landing | before | 9 | 8 | 7 | 7 | 9 | 8 | 8 | 8 | 9 | 9 | 8.2 | home-guest-* |
| Landing | after | 9 | 8 | 7 | 9 | 8 | 8 | 8 | 8 | 8 | 8 | 8.1 | home-guest-* |
| Sign in | before | 8 | 8 | 7 | 7 | 8 | 8 | - | 7 | 9 | 8 | 7.8 | login-guest-* |
| Sign in | after | 8 | 8 | 7 | 8 | 8 | 8 | - | 7 | 8 | 9 | 7.9 | login-guest-* |
| Dashboard | before | 5 | 6 | 7 | 7 | 6 | 7 | 7 | 5 | 7 | 5 | 6.2 | dashboard-op-* |
| Dashboard | after | 8 | 6 | 7 | 8 | 8 | 8 | 7 | 8 | 8 | 8 | 7.6 | dashboard-op-* |
| Eco Board | before | 9 | 8 | 8 | 7 | 7 | 9 | 9 | 6 | 9 | 7 | 7.9 | ecoboard-guest-* |
| Eco Board | after | 9 | 8 | 8 | 7 | 7 | 8 | 7 | 7 | 7 | 8 | 7.6 | ecoboard-guest-* |
| Rooms | before | 6 | 6 | 6 | 7 | 6 | 7 | 7 | 5 | 7 | 5 | 6.2 | zones-op-* |
| Rooms | after | 5 | 5 | 6 | 7 | 7 | 7 | 7 | 6 | - | 5 | 6.1 | zones-op-* |
| Set up a place | before | 7 | 5 | 7 | 7 | 7 | 5 | - | 4 | 8 | 5 | 6.1 | setup-op-* |
| Set up a place | after | 8 | 8 | 7 | 8 | 8 | 8 | 8 | 8 | 7 | 8 | 7.8 | setup-op-* |
| Weekly | before | 8 | 6 | 7 | 7 | 7 | 7 | 7 | 5 | 7 | 6 | 6.7 | weekly-op-* |
| Weekly | after | 7 | 6 | 6 | 8 | 7 | 7 | 7 | - | 7 | 6 | 6.8 | weekly-op-* |
| Reports, User | before | 4 | 3 | 5 | 7 | 6 | 6 | 3 | 3 | 7 | 3 | 4.7 | reports-user-* |
| Reports, User | after | 6 | 6 | 7 | 7 | 8 | 8 | 5 | 8 | 7 | 7 | 6.9 | reports-user-* |
| Savings, with a result | before | 7 | 7 | 7 | 7 | 7 | 7 | 7 | 5 | 7 | 6 | 6.7 | reports-op-* |
| Savings, with a result | after | 8 | 7 | 7 | 8 | 7 | 7 | 8 | - | 7 | 6 | 7.2 | reports-op-* |
| Planner | before | 6 | 6 | 7 | 5 | 7 | 7 | 7 | 5 | 7 | 5 | 6.2 | planner-op-* |
| Planner | after | 6 | 5 | 7 | 8 | 7 | 7 | 8 | 6 | 7 | 6 | 6.7 | planner-op-* |
| Rules | before | 7 | 6 | 6 | 7 | 7 | 8 | 8 | 7 | 8 | 7 | 7.1 | rules-op-* |
| Rules | after | 7 | 6 | 6 | 8 | 7 | 8 | - | 7 | 7 | 8 | 7.1 | rules-op-* |
| Account panel | before | 8 | 8 | 7 | 7 | 8 | 8 | 8 | 6 | 7 | 7 | 7.4 | users-superadmin-* |
| Account panel | after | 7 | 8 | 8 | 8 | 8 | 7 | - | 7 | 7 | 6 | 7.3 | users-superadmin-* |

Mean of these 12 screens: 6.8 before, 7.3 after. Two separate reviews scored them, so a change under half a point means little. The clear gains are the User's Reports page, the set-up cards and the dashboard. Rooms, Planner and Weekly are still the weakest; the exact change for each is in judge 4's report, and J4-4 and J4-5 hold the main ones.

Other screens, scored before only (their pages changed little): Create account 7.8, Recover 6.9, Check-in 7.2, Privacy 7.0, 404 7.3, My place 7.5, Monthly 6.6, Yearly 6.7, Savings, OP, no result yet 5.3, Alerts 6.4, Report a problem 7.0, My account 7.2, Account panel, other tabs 7.1, Set up, steps 3 to 5 6.8, Planner and Rules for a User 6.2.

**Token advice** (LATER): the app uses 62 written colours; 12 are within a hair of another. One set is enough: the existing colour variables, radius 12, 18 and 22, spacing in steps of 4, and the three motion lengths in `app.css`. The list with counts is in `.qa/TOKENS.md`.

## 6. Coverage

| What | Tested | Total | Not tested |
|---|---|---|---|
| Permission rows | 50 | 51 | P50, the demo account, is off on this server; the security tester ran it apart |
| Permission checks | 1,220 calls: 1,212 pass | 1,220 | 4 refuse with 400 instead of 403 or 404, with nothing changed; 3 need a mail server; 1 is the new refusal of a second answer |
| Features | 39 tried | 39 | In part: ACC-1 (links from real emails), SET-2 to SET-7 (forms mostly by the API), REP (CSV not opened in a spreadsheet), IOT, JOBS and EXT (no broker, no cron, no carbon key) |
| Pages | 22, every role that opens them, 4 widths, 2 themes | 22 | Error and loading states of about half the pages |

| Role | Permission calls that passed | Main flow tried by hand |
|---|---|---|
| Guest | all | Start page, sign-up, sign-in, reset, check-in, Eco Board |
| User | all but the four refusals above | Wizard (home, flat, office floor and building by hand; society and other by the API), switches, reports, a problem report |
| UIU account | all | Clock, rules, planner, comparison, energy flow |
| Admin | all but one mail | Approvals, replies, messages |
| Super Admin | all but two mails | Add and remove an Admin, delete an account, trail |

**One report through three roles** passed: a User sent it, an Admin answered and closed it, the Super Admin saw who did, and the User read the answer.
**Browsers:** Chrome, Edge and Firefox on 1280 px, phone and tablet sizes in Chrome.

**NOT TESTED**

| Item | Reason |
|---|---|
| Safari, a real phone, a screen reader | Not available |
| Signed-in pages of the live site in this round | No saved sessions |
| Real emails, spam folder, sender name | No mail may be sent from here |
| Real plug, MQTT broker, live carbon feed | No hardware, no key |
| `deploy/backup.sh` and the cron jobs on the real host | Linux only. `bin/backup-database.php` was tried on the laptop |
| The link preview in WhatsApp, Facebook, LinkedIn | Needs a public post |
| Dialogs at 200% zoom, landscape, very large system font | Time. 320 px width was tested |
| 30-minute free exploration per role | Time |
| Two people using one reset link at the same moment; the 2,000-device limit | Time; the code was read |


## 7. Before and after

| Check | Base cdbf183 | 24 December, evening | 25 December |
|---|---|---|---|
| Unit tests | 2 fail, only on Windows | 720 tests, the same 2 fail | 736 tests, the same 2 fail (`EstimateJsTest`, `MosquittoPublisherTest`); also run on PHP 8.1 and 8.5 |
| Database and API tests | 1,456 of 1,460 passed with the unit tests, 2 skipped, 2 failed (only on Windows) | 767 tests, 1 slow, 2 skipped | 828 tests: 2 skipped on Windows (`EcoBoardApiTest`). `GuestSessionTest` failed in the parallel run, because it counts files that the other runs were writing, and passed twice alone |
| Demo and site tests | - | DemoBuildTest 31 of 31, the demo in a browser 134 of 134, the recorder 16 of 17 in a full run (the last one held two outdated checks, wrong for the old recording too; corrected and passed on the saved recording, not recorded again). SiteBuilderTest: 60 of 62, the other 2 need symbolic links, which this Windows account may not make | The demo in a browser: 135 of 135. The demo build tests: 31 of 31. SiteBuilderTest 55 of 62 and ProgressTest 40 of 41 on this Windows setup; the 8 failures are the same with the code of `main`. The recorder tests: 17 of 17, after one unused field was left out of the recording |
| Rehearsal of the demo script | - | passes | passes in 67.7 s |
| Browser tests of the wizard | Both broken | Both pass, with new checks for the lost rooms and floors that fail on the old version. The automatic run of the demo script passes too | Both pass |
| Static analysis (PHPStan) | 0 errors | 0 errors | 0 errors |
| Permission matrix | 1,217 of 1,219 | 1,216 of 1,220 | 1,212 of 1,220 (25 December). 4 refusals answer 400 instead of 403 or 404, with nothing changed; 3 need a mail server; 1 is the new "already answered" refusal |
| axe, WCAG 2.2 AA | 0 problems | 0 problems on 28 page and theme pairs | 0 problems in 100 runs: every page and Rooms tab, two widths, two themes |
| Sideways scroll | Phone dashboard 22 px too wide | 0 at 375, 768, 1280 and 1920 px | 0 at 375 and 1280 px |
| Upgrade of a copy with the live building | - | - | 035, 037 and 038 twice: nothing lost; the old code runs on the new tables; a signed-in browser stays signed in |
| Judges and visual score | 6.6 and 6.8 | 7.0 and 7.3 | not scored again |

**The two afternoon releases of 25 December**, on the same laptop

| Check | PR #146, two clocks and sign-up answer | PR #147, Start at |
|---|---|---|
| Unit tests | 736, the same 2 fail on Windows; also on PHP 8.1 | 736, the same 2 fail on Windows |
| Database and API tests | 851: 2 skipped on Windows; `GuestSessionTest` failed in the parallel run again and passed alone. After the last change (the two days of estimates) only the classes it touches were run again | Not run again: no server code changed |
| Static analysis | 0 errors | Not run again: no server code changed |
| Demo script rehearsal | passes: 42.92 kWh, BDT 612.41 | passes, same figures |
| Permission matrix | 1,212 of 1,220, the same 8 as before | - |
| axe, WCAG 2.2 AA | 0 problems in 88 runs | 0 problems on the simulation card, light and dark |
| Offline demo | not run: it had lost its simulation buttons, found and fixed in #147 | 135 of 135; build tests 31 of 31 |
| Special | A copy with half a day played by the old code was handed over: UIU's rows unchanged | `tests/browser/start-time.mjs` passes; hour, quarter-hour and minute steps to 11:30 give the same 3,578 readings and 45.411 kWh |

**The evening release of 25 December (PR #150),** what the team found on the live site that evening, and one request

| Found or asked | Done | Commit |
|---|---|---|
| A saved schedule did not start when the device had been switched by hand less than an hour before | Saving a schedule ends that hold and says what happens next | 58aeb1c |
| In a mosque, only the imam, muezzin or khadem should update a room | An optional caretaker code per place; "Everyone has left" also switches off the lights, fans and ACs | 3ad1b2a |
| "Set up a place" was hard to find; the small building looked like a control; the room type confused people; the activity list said "Before Reset" in places with a real clock | Button on top of the dashboard; the drawing is named a preview and its floors can be clicked; the type is read from the room's name; real dates and times | 968ab86 |
| Adding appliances was confusing | One box that suggests while typing, one open form, one line per finished appliance | 2b86f47, 9221132 |
| Week and month were plain text boxes in some browsers; the report tabs moved between pages; a list with one choice; "Your email can receive mail" looked like a setting | Lists to pick from; tabs stay still; the list shows with two kinds or more; clearer words | 320125f |
| The Reports page of an ordinary user was nearly empty | The month so far and the five devices that used the most | f25798e |
| Empty space beside floors with one or two rooms | They use the full width | 3074b1a |
| Plain white everywhere | A soft yellow-to-green background on the signed-in pages; print stays white | 2b5dcf0 |

| Check | Result |
|---|---|
| Unit tests | 736, the same 2 fail on Windows |
| Database and API tests | 860 ran after the caretaker check-in: `EcoBoardApiTest` cannot run on Windows, and `GuestSessionTest` failed in the full run and passed alone. The five classes of this release passed again on the released code (45 tests) |
| Static analysis | 0 errors on the released code |
| Demo script rehearsal | passes in 58.5 s |
| Offline demo | 135 of 135 |
| Text contrast on the new background | 0 problems on 12 pages, light and dark |
| Report pages | 18 of 18 checks in Chromium and in Firefox |

**Lighthouse,** 24 December, median of 3, run on the owner's laptop

| Page | Form | Performance | Accessibility | Best practices | SEO | LCP | CLS | TBT | Weight |
|---|---|---|---|---|---|---|---|---|---|
| Start page | mobile | 49 to 52 | 100 | 100 | 100 | 3.3 s to 2.9 s | 0.000 | 11523 ms to 11394 ms | 262 KB to 274 KB |
| Start page | desktop | 60 to 61 | 100 | 100 | 100 | 0.9 s | 0.011 to 0.010 | 2609 ms to 2601 ms | 262 KB to 274 KB |
| Sign-in | mobile | 58 to 60 | 100 | 100 | 100 | 2.8 s to 2.7 s | 0.033 to 0.000 | 7740 ms to 5820 ms | 230 KB to 240 KB |
| Sign-in | desktop | 64 to 63 | 100 | 100 | 100 | 0.6 s to 0.7 s | 0.002 | 1815 ms to 2244 ms | 230 KB to 240 KB |
| Dashboard (UIU) | mobile | 35 | 100 | 100 | 63 | 7.0 s to 6.9 s | 0.004 to 0.015 | 12452 ms to 12827 ms | 911 KB to 942 KB |
| Dashboard (UIU) | desktop | 52 to 53 | 100 | 100 | 63 | 1.5 s to 1.8 s | 0.163 to 0.059 | 2228 ms to 3104 ms | 911 KB to 942 KB |
| Eco Board | mobile | 52 to 58 | 100 | 100 | 100 | 3.6 s to 2.9 s | 0.000 | 2303 ms to 2106 ms | 262 KB to 274 KB |
| Eco Board | desktop | 88 to 77 | 100 | 100 | 100 | 0.7 s to 0.9 s | 0.002 | 194 ms to 167 ms | 262 KB to 274 KB |

**Read the performance numbers and TBT with care.** One pause of 1 to 2.8 s makes most of the loss, before and after alike. In a recorded run it held 1 ms of work in 1,050 ms: the page waited for the test browser's graphics process on this laptop. An empty page does not have it (score 100), and the same sign-in page scored 63 and, an hour later, 84. A second block is real: laying out the start page once took 0.97 s in that run. How a normal computer or phone behaves was not measured _(uncertain)_.

What can be read from it: accessibility, best practices and SEO stay at 100 (the dashboard has 63 for SEO on purpose: it is kept out of search engines). The layout jumps less on the phone's sign-in page (0.033 to 0) and on the computer's dashboard (0.163 to 0.059). The pages grew by 10 to 31 KB. No page became clearly slower: the Eco Board on a computer scored 88 before and 77 after, but its three runs went from 67 to 91.


## 8. Improve, remove, add

**Improve:** the Alerts page (ten equal rows about ten rooms) and the check-in page without a code.
**Remove, after the show:** `site/`, the second copy of the backend, once it no longer counts for marks. Nothing was deleted in this round.
**Add,** ranked by effect over effort. None is worth building before 26 December: each touches a main flow or needs more than three hours.

| # | Addition | Problem | For | What it does | Needs | Effort | Risk | Why this and not a repair |
|---|---|---|---|---|---|---|---|---|
| 1 | Slab tariff estimate | An average of BDT 8 does not match a home bill | User | Choose the customer class, see the month's bill and the next slab | BERC slab table | M | Tariffs change; show the table's date | The other place types have their official price since 25 December |
| 2 | "Left on too long" | A forgotten iron or pump | User | Hours per device, then an alert in the bell | Switch log, exists | S | Alert noise | Uses what is there |
| 3 | Flat-by-flat split | A society argues over one meter | Building manager | Month report per unit, CSV | Units and hourly sums, exist | M | An estimate must not be read as a metered bill | Fits societies, part of the vision |
| 4 | Load-shedding plan | Which loads stay on the battery | Owner | Mark essential loads, see the hours of backup | Battery size, exists | M | A wrong estimate misleads | A daily problem in Dhaka |
| 5 | Share a place | Families have more than one person | Owner | A link or code with chosen permissions (CR-002) | Permissions per place | L | Access mistakes | Asked for by the owner, SCRUM-144 |
| 6 | Prepaid balance | The balance runs out without warning | User | Enter a recharge, see the days left | Recharge amount | M | Drifts without a meter | - |
| 7 | Guided smart plug | A key and an address are too technical | Owner | A wizard step with a test reading | One plug model | L | Hardware support | First step to real devices |

Compared with Sense, Emporia, Home Assistant and tenant billing products (Airmeter, Genea, Leviton): they start from a real meter, and EcoSync starts from a map of rooms and rules with safety and a saving calculated by replaying the same day. Its gap is the meter. Facts were read in search results and vendor pages, not tried: [Sense](https://apps.apple.com/us/app/sense-home/id1024626982), [Emporia](https://emporiaenergy.com/home-energy-management/), [Home Assistant](https://www.home-assistant.io/docs/energy/), [Leviton](https://leviton.com/support/literature/blogs/tenant-billing). Bangladesh slab prices: [TBS](https://www.tbsnews.net/node/1453181), to be checked against BERC.

## 9. The four judges

Each judge worked alone, without seeing the others or this file. Full reports: `.qa/findings/judge2-1.md` to `judge2-4.md`, on the owner's laptop.

| Judge | Scores /10 | Strengths | Weaknesses | Raises the score most |
|---|---|---|---|---|
| 1 Competition, **7.2** | Problem 7.5, originality 6.5, demo 7, completeness 8, credibility 7 | Rebuilt 43.208 kWh from the scenario file with an own script; the team lowered its own number; every rule gives its reason | The dashboard contradicted the report (fixed); a charger running in an empty bay (fixed); no real device | One way of counting for dashboard and report (done after the scoring) |
| 2 Professor, **7.3** | Requirements 8, architecture 8, method 6.5, validity 5.5, testing 7.5, documentation 7, limitations 8.5 | Reproducible to 3 decimals; safety in one tested place; rare honesty | The baseline leaves ACs on until midnight, a timer gets 86% of the saving; no independent check run since 23 December | Three baselines side by side (done in the report and on slide 7, not in the app) |
| 3 Industry, **6.0** | Market 5.5, competitors 5, security 8, scalability 4, real devices 4.5, cost 6, upkeep 8 | 22 tries against another person's place, none got through; a dead broker raises an alert | A real sensor gives a visitor nothing yet; gaps on the plug path (closed on 25 December, not tried with a real plug); flat, low tariff (official prices since 25 December) | One real metered plug in one room, 1 to 2 days and about BDT 1,500 to 2,000 |
| 4 HCI and design, **7.4** | Learnability 8, efficiency 6, errors 7, accessibility 8, trust 8, visual 7 | The wire switch is the product's own idea; the same honest number everywhere; dark and phone are real designs | False states while loading (fixed); Rooms does eight jobs in one page (four tabs since 25 December); the after-hours bar floats over content | Rooms in four tabs, 4 to 6 hours |

**Where they disagree**
- **Validity:** the professor gives 5.5, the competition judge 7 for credibility. Both repeated the sum exactly. The professor marks what it means, the other whether it is told honestly.
- **What to build next:** the industry expert wants a real plug, the HCI expert the Rooms page. For the viva the plug answers more questions.
- **All four:** the live site was worse on the day they scored, because it said 31%. It was corrected that evening.

**Prepared answers**

1. **"Is it 21% or 5%?"** Both, against different days. 21% if nobody switches anything off, 5% if everyone does after a room's last use. A real floor is in between, and we have not measured where.
2. **"A cheap timer would switch the ACs off. What do your rules add?"** With perfect closing times a timer gets 37 of our 43 kWh. The rules add the gaps between classes, need no timetable per room, bring lights and ACs back, and never touch the server.
3. **"Your dashboard and your report give different kWh for one day."** The dashboard counts the day as played, from whichever devices were on: 108 kWh. The report replays it with everything on at midnight: 141 kWh with the rules. Only the replay is used for the saving.
4. **"Nothing was measured. Why believe it?"** Believe the comparison, not the size. Both replays use the same day. The next step is one metered room for two weeks, rules off and then on.
5. **"How does it know a room is empty, and what have you really switched?"** In the pilot the scenario says so; elsewhere a check-in or a sensor. We switched a stand-in plug on a local broker, never a real one.
6. **"I buy a smart plug in Dhaka. What happens?"** Not on the live site: it has no broker. On a laptop with a broker we switched a stand-in for a Tasmota plug, never a real one, and we would set it up by hand. Most cheap plugs use the Tuya cloud, which we do not support yet.
7. **"What does it cost?"** We have not measured it. A rough sum: 13 metering plugs are about BDT 24,500 by shop listings.
8. **"Why not Tuya or Home Assistant?"** For one home, use them. Ours differs in rules that never touch safety devices, a saving split by rule with a stated baseline, and private places under one approval panel.
9. **"Did a real user test this?"** Five students did, on 40 tasks: 20 were right without help, SUS 74 against a target above 75. It was not repeated.


## 10. What next

**What is left** by severity over effort

| # | ID | Item | Severity | Effort | When |
|---|---|---|---|---|---|
| 1 | LEAD-4 | The board looked dead at 14:42: the clock was paused at 00:00 after a Reset. It is not stuck and needs no job; the UIU account must press Play | M | S | DEMO |
| 2 | REPO-13 | GitHub cannot run the checks (billing limit), so PRs were merged on local results | M | S | DEMO |
| 3 | PERF-2 | This round did not slow the pages, but their speed on a normal computer or phone is not known: the test browser on this laptop adds a pause of its own | M | S | LATER |
| 4 | REPO-6 | PHP 8.1 and MariaDB 10.6 are both out of support (MariaDB since 6 July 2026) | M | M | LATER |
| 5 | REPO-9 | Old commits carry tool names | L | M | LATER |

**Plan to 26 December.** Code freeze: 25 December, 18:00.

| When | Who | What |
|---|---|---|
| 25 Dec, early afternoon | Mahadi | The release is done; smoke test by hand on a phone (section 2) |
| Right after | Nushrat | Reads the figures in the pitch and slides aloud: 43.21 kWh, 21%, about 616 taka |
| Until 18:00 | Everyone | Rehearsal on the live site, offline copy tried once. Rohana records the backup video |
| 25 Dec, 18:00 | Everyone | No more changes to the site. One exception: the evening release at about 22:45, for what the team found in its live test |
| 26 Dec, one hour before | Masud | UIU: "UIU weekday", **Reset**, comparison, speed **60x**, **Start at** 11:30 and **Go** (under a minute), as in the pitch. Eco Board on the big screen |

**Five-minute demo.** The show uses the 3-minute pitch in `docs/show/project-show-pitch.md`. This longer version is for a visitor or examiner with five minutes.

| Time | Who | Show | Say | Without internet |
|---|---|---|---|---|
| 0:00 | Nushrat | Start page | Rooms stay on when nobody is there. EcoSync maps the place and switches off what an empty room does not need | Laptop copy |
| 0:30 | Mahadi | Sign up; an Admin approves | Nobody gets in without approval, and the team cannot see anyone's rooms | Laptop copy |
| 1:15 | Mahadi | Wizard: one room, a fan and a lamp | An estimate of energy and cost before anything is connected | Laptop copy |
| 2:00 | Masud | UIU dashboard, Play at 60x from 11:30. After about 30 s the Lab 4 lights go off, after about 40 s the lights and AC of Room 301 | Empty rooms lose their light and AC. The server and its cooling stay on. A person can overrule for 60 minutes | Backup video |
| 3:15 | Masud | Reports, comparison made earlier | 43 kWh less on a simulated weekday, 21%. We do not count 20 kWh of car charging, because the car got less | Slide 7 |
| 4:15 | Rohana | Eco Board | The public sees the building, not people | Backup video |
| 4:45 | Rohana | - | Devices are simulated today. Next is a real plug | - |

Offline fallback: the local copy with its own database on Mahadi's laptop, plus the recorded video on the laptop and a USB stick. Start both once on 25 December.

## 11. Appendix

**Assumptions**
- The brief's session files for the live site (`.qa/live/`) do not exist, so signed-in roles were tested locally. Thirteen signed-in pages were opened on the live site as UIU earlier on 24 December, before this round.
- The database allows one Super Admin, so "remove the last Super Admin" was tested as "cannot be changed by anyone".
- The UIU account counts as its own role between User and Admin.
- A car that leaves with less charge is counted as "held back", never as saved.
- Texts that explain limits were treated as fixes, not as new features.
- Firefox came from the Playwright test kit, installed on the owner's laptop only.

**Review log**

| Work | Result | Checked by the lead |
|---|---|---|
| User tester | Accepted, 6 findings | All 6 reproduced and fixed. No free exploration (time) |
| Admin tester | Accepted, 8 | 7 reproduced; AU2-1 rejected as a fault, it is intended |
| Super Admin tester | Accepted, 9 | S-1, S-2, S-4 to S-7 reproduced; copy and restore of the database read |
| Security tester | Accepted, 6 | AUS-03, 04, 06 with tests; the whole matrix run again on the fixed branch |
| Design critic | Accepted, 19 | All fixed ones seen in the browser; its mock-ups were rebuilt with real text |
| UX tester | Accepted, 5 | All 5 read or reproduced |
| Wizard test repair | Accepted | Both tests run again by the lead; the fault it found (UF-07) fixed |
| Demo test repair | Accepted, one gap closed | It had not run the browser test; the lead did, which found CALC-6 |
| Judge 1 | Accepted | Its charger finding was measured again: 159.96, then 57.06 kWh |
| Judge 2 | Accepted | Its script was run again; the timer figure is 37.30 |
| Judge 3 | Accepted | Prices stay "uncertain", from a press report. The plug gaps were read, not tried |
| Judge 4 | Accepted | Four fixes checked in the browser |
| The lead's own work | Corrected four times | A test run that shared its databases was thrown away and repeated; the first "careful people" figure (5.2) was wrong; the first phone rule had no effect; the first charger fix left the load figure behind |
| Four builders of 25 December (accounts, pages, sensors, prices and server) | Accepted after changes | Their work was joined and all tests run again on it. A separate reviewer of the security part found that the first sign-in limit could have shut out the two main accounts after the update; that was repaired. The lead found a cut-off note on the Eco Board and a wrong load (3.26 instead of 4.76 kW) in the demo script |
| Final reader of the page of 24 December | Accepted: 39 claims checked, 25 right, 12 wrong or too strong, 2 not confirmed | Every must-fix and should-fix point was checked and corrected |


**Test data to remove:** none on the live site. All `QA_` accounts, places and reports are in local databases (`ecosync_au1` to `au6`, `ecosync_qa3`, `ecosync_tests1` to `3`, `ecosync_test5`, `ecosync_test_rec`, `ecosync_upg`, `ecosync_dry`) and can be dropped.

**Proposed Jira tickets** (none created)

| Ticket | Priority | Items |
|---|---|---|
| Real emails and new passwords on the two main accounts | Highest | Section 2 |
| Move the host to a supported PHP version | Medium | REPO-6 |
| Try one real metered plug in one room | Medium | Judge 3 |
