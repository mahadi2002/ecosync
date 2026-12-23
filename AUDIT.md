# EcoSync audit, 23 December 2026

Audited: `main` at 782a22d (the same app code as the live site, version c962020). Fixes: local branch `qa/full-audit`, not pushed.
Every section below is about that branch unless it says "live". The audit of 22 December is in git history.

**Severity:** H = people at the show hit it, or a figure is wrong there. M = visible quality, security or upkeep cost. L = tidy-up.
**Effort:** S = under an hour. M = a few hours. L = a day or more. **DEMO** = matters for 26 December. **LATER** = can wait. In a partly fixed row, DEMO is the fixed part.

## 1. Summary

**Verdict: READY WITH FIXES.** The app does what it claims and no Critical problem was found. The live site still has the old faults until the branch is uploaded and the UIU clock is reset once.

| Judge | Score |
|---|---|
| Competition judge | 6.8 |
| CSE professor | 7.2 |
| Industry expert | 6.0 |
| HCI engineer | 6.5 |
| **Mean** | **6.6** |

All four praised honest and repeatable work. The competition judge and the professor attacked the 15% (mostly a car that charges less) and the missing rule for ACs in empty rooms. The other two said that the home page promised more than a customer's own place gets, and that one building raises too many alerts.

| | High | Medium | Low | Total |
|---|---|---|---|---|
| Fixed | 3 | 22 | 13 | 38 |
| Fixed in part | 0 | 8 | 2 | 10 |
| Open | 0 | 13 | 40 | 53 |
| Kept as good | 0 | 0 | 2 | 2 |
| All | 3 | 43 | 57 | 103 |

Critical: none.

**What was fixed first**
1. **Clock Reset.** After a Reset, scheduled devices were never switched off again, so the UIU building stayed on all night. The live Eco Board shows it now: 356 kW with 0 of 173 rooms in use.
2. **Planner.** It failed as soon as an 11th rule was enabled.
3. **Accounts.** The accounts table was unreadable. It fits now, and only the Super Admin can delete an account.

## 2. Needs owner action

Nothing below was done, because pushing, merging, deploying and live data were out of scope.

1. **Review:** in `F:\ecosync`, `git diff origin/main...qa/full-audit`, or push and read it as a pull request.
2. **Push:** `git push -u origin qa/full-audit`, open a pull request to `main`, wait for the checks. They also run the showcase build tests, which cannot run on Windows.
3. **Prepare:** after the merge, in Git Bash in `F:\ecosync` (it is on an older branch, so name the versions):
   - `git fetch origin`
   - new version: `bash deploy/cpanel/build-zip.sh origin/main ecosync.mahadihasantanmay.com`
   - way back, the version that is live now: `bash deploy/cpanel/build-zip.sh c962020 ecosync.mahadihasantanmay.com`
   - `git show origin/main:database/migrations/029_delete_account.sql > build/029.sql`
   - back up the live database: phpMyAdmin, Export, Quick, SQL. Keep a copy off the server.
4. **Import `build/029.sql` on the live database before uploading the code.** It adds two columns and one list value and changes no row. It can run twice.
5. **Upload the new zip** with the steps under "Updating later" in `docs/deploy-cpanel.md`. Put the server's own `.htaccess`, `public/.htaccess` and `public/.user.ini` back.
6. **On the live site:** sign in as the UIU account, choose the "UIU weekday" day, press **Reset**, then **Play** at 60x. In the first simulated hour the Eco Board should show 30 to 45 kW, not 356 (a full day takes 24 minutes). Then **Pause**, **Reset** again and run the savings comparison: 30.99 kWh. For a lobby screen, choose the "UIU building" day: 140 rooms have people during it, 94 at noon. The weekday has only 5.
7. **Go back if needed:** upload the c962020 zip from step 3 the same way. The new columns can stay.
8. **Passwords, do this first:** confirm that the live Super Admin and UIU accounts do not use the password printed in the README, and change any password that was ever pasted in a chat.
9. **Before the show:** print one QR code for the demo room, with any QR tool, from its **Check-in page** link on Rooms.
10. **Decide:** a nightly database backup and a free uptime check (both need an account or a cPanel job), and a limit on appliances per account (SEC-01).

Finish before the second rehearsal on 25 December, or leave the live site as it is.

## 3. Findings

### Repo

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 1 (REPO-1) | The deploy guide never says to change the UIU account's starting password, which the README prints. The live account was made by the owner's own sign-up, so this is about the guide | docs/deploy-cpanel.md step 6 | Fix | M | S | DEMO | Fixed df18736 | Steps 4, 6 and 9 read before and after; the owner should confirm the live password (section 2) |
| 2 (REPO-3) | "Updating later" had no backup, overwrote the server's own settings files and gave no way back | docs/deploy-cpanel.md, last section | Rewrite | M | S | DEMO | Fixed df18736 | Compared with the steps used in the real deploys |
| 3 (REPO-4) | No scheduled database backup on the live host | deploy/backup.sh is for a VPS | Add | M | S | DEMO | Open: the guide now says to export by hand; a nightly job needs the owner | grep of deploy/ and docs/ |
| 4 (REPO-2) | The guide described old roles and "migrations up to 018" | docs/deploy-cpanel.md | Fix | M | S | LATER | Fixed df18736 | Text compared with src/Auth roles and database/migrations |
| 5 (REPO-6) | PHP 8.1 and MariaDB 10.6 on the host are past or near the end of support | docs/final-report.md:284; confirm in cPanel | Fix | M | M | LATER | Open: test on PHP 8.3 after the viva | Version pages, checked 23 December |
| 6 (REPO-8) | README still describes the roles and features before CR-002 | README.md | Rewrite | M | M | LATER | Open | Read against PERMISSIONS inventory |
| 7 (REPO-5) | Running migration 028 again after an account was deleted fails | database/migrations/028 | Fix | L | S | LATER | Fixed df18736 | Both files run twice on 7 databases without an error |
| 8 (REPO-7) | composer.lock is not committed, so a build may get other versions | .gitignore | Add | L | S | LATER | Open | git ls-files |
| 9 (REPO-9) | 18 old commits and branches, and docs/design/ecosync-redesign-handoff.md:20-22, carry tool names. History rewriting is out of scope | git log | Keep | L | M | LATER | Open: owner's decision | git log --grep |
| 10 (REPO-10) | The old AUDIT.md named a private person whose account was made by autofill | AUDIT.md (22 December) | Remove | L | S | DEMO | Fixed with this file | The name is not in this file; old versions stay in history |
| 11 (REPO-12) | Errors are logged on the host but nobody is told | src/bootstrap.php:46 | Add | L | S | LATER | Open: a free uptime check needs an account | Read |

### Code

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 12 (REPO-11) | Four methods and one style that nothing uses | AfterHours-, Climate-, DeviceRepository; SpaceScope; app.css | Remove | L | S | LATER | Fixed ace78a4 | git grep: definition only; 593 related tests pass after removal |
| 13 (A-2) | A satisfied higher-priority rule does not hold its device, so a lower rule undoes it and the device flaps each minute. The ten shipped rules do not do this | src/Simulation/RuleEngine.php:117-123, 249 | Fix | M | M | LATER | Open: changes rule semantics, so not two days before the show | Two conflicting rules: ON, PAUSED, ON, PAUSED over six minutes |
| 14 (CALC-10) | In live mode the readings table would grow by about 2 GB a month | energy_readings | Add | M | M | LATER | Open. A simulated day is replaced on reset, so the show is not affected | 61.3 MB measured for one building day |
| 15 (A-7) | While a savings run is going, every account sees every device ON | src/Repositories/SavingsRepository.php | Redo | L | L | LATER | Open: replay on a copy | Another user read ON for 6 to 9 s; the state came back |
| 16 (A-12) | A pause rule logs a refused change every minute for a charger that is OFF | RuleEngine.php:241, 264 | Fix | L | S | LATER | Open | Error log of the tick job |
| 17 (CALC-11) | The size of the clock step changes the building's day by up to 8% | SimulationEngine::advance | Fix | L | M | LATER | Open: use 60x or small steps in a demo | 2,426.7, 2,242.6 and 2,287.7 kWh for 240, 60 and 15 minute steps |

### Functional

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 18 (CALC-1) | A clock reset did not bring back the same day. Scheduled switch-offs were skipped in every replay, so the building stayed on all night. The live Eco Board shows this now: 356 kW with 0 of 173 rooms in use | src/Simulation/SimulationEngine.php:211 | Fix | H | S | DEMO | Fixed 09961cb, 129b07c. Live needs the upload and one Reset | Before: 2,608, 4,176, 7,922 kWh for the same day. After, on the final code: 2,769.2, then 2,767.6 and 2,767.6 kWh. The first can differ, because a device without a schedule keeps the state it had at the Reset (an earlier copy gave 3,680.2, then 2,437.5 twice, at 09961cb). SimulationEngineTest::testAResetDayPlaysTheSameWithSchedules failed before, passes now |
| 19 (A-1) | The planner fails with "at most 10 rule ids" as soon as an 11th rule is enabled | src/Services/SavingsCalculatorFactory.php:33 | Fix | H | S | DEMO | Fixed 1314efe | WhatIfTest::testAnElevenRuleListIsCompared |
| 20 (NEW-1) | Accounts table: columns ran into each other and the buttons needed a sideways scroll (owner's screenshot) | users.html, Admin and Super Admin | Redo | H | S | DEMO | Fixed 7f2f670 | No table overflow at 1920, 1280, 1024, 768 and 375 |
| 21 (NEW-2) | The Super Admin can delete an account; an Admin cannot (owner's request) | public/api/users.php, users.js | Add | M | M | DEMO | Fixed 7f2f670 | DeleteAccountApiTest, 5 tests: guest 401, User and Admin 403, typed email, places go, others stay |
| 22 (U-04) | The app makes no QR image, only a link to each check-in page | zones.js:134 | Add | M | S | DEMO | Open: a new feature. For the show, make one code for the demo room with any QR tool | Rooms page read |
| 23 (U-05) | An empty "Wait for an answer" was saved as 0 and turned the automatic switch-off off | after-hours-settings.js:90 | Fix | M | S | LATER | Fixed 4514414, 4333298 | AfterHoursServiceTest (empty wait); browser recheck U-05. The first fix was incomplete and the recheck caught it |
| 24 (U-06) | Refresh or Back in the set-up wizard lost every answer without a warning | setup.js | Fix | L | S | DEMO | Fixed 4514414 | Browser recheck U-06 |
| 25 (A-6) | Double-clicking "Create key" made two sensor keys, one never shown | sensor-keys.js | Fix | L | S | LATER | Fixed 4514414 | Browser recheck A-6: two clicks, one request |
| 26 (U-07) | A disabled account is told its sign-in "ended after a long break" | api.js:61 | Fix | L | S | LATER | Open | Seen in the browser |
| 27 (U-11) | "Cannot reach the server" stays after a good Refresh | dashboard.js | Fix | L | S | LATER | Open | Seen in the browser |
| 28 (U-12) | Refresh after the session ended shows "Please sign in" without a link | dashboard.js | Fix | L | S | LATER | Open | Seen in the browser |
| 29 (U-13) | Waiting and rejected accounts get the same "Account not active" | login | Fix | L | S | LATER | Open | Seen in the browser |
| 30 (U-17) | The building preview offers more rooms than the server's 400 | place.html | Fix | L | S | LATER | Open | 1,080 rooms previewed |
| 31 (U-21) | Refreshing the reset page silently falls back to "send me a link" | recover.html | Fix | L | S | LATER | Open | Seen in the browser |
| 32 (A-5) | A typed reply is lost when another report is resolved | users.js | Fix | L | S | LATER | Open | Seen in the browser |
| 33 (A-8) | A hanging weather or carbon service can hold one page load for 15 s, once | ExternalDataService.php:55-86 | Fix | L | M | LATER | Open | Three stubs answering after 7 s |
| 34 (A-9) | Impossible values from a provider are stored and shown | ExternalDataService.php:178-270 | Fix | L | S | LATER | Open | Stub with AQI 999999 was saved |
| 35 (A-13) | A demoted Admin's open page shows an error instead of moving on. No access remains | users.html | Fix | L | S | LATER | Open | Seen in the browser |
| 36 (A-14) | A failed reset mail is always blamed on "several already" | AccountService.php:69-71 | Fix | L | S | LATER | Open | Seen in the browser |
| 37 (NEW-4) | After a Reset at midday the simulated night started with the midday load, so the Eco Board showed "peak 328 kW at 00:00" | SimulationEngine.php reset() | Fix | M | S | DEMO | Fixed 129b07c | Before: 328.7 kW from 00:00 to 03:00. After: 32.0 kW. SimulationEngineTest::testAResetInsideAWindowStartsTheDayWithTheDeviceOff failed before, passes now |
| 38 (J-1) | No rule switches an AC off in an empty room, although the report opens with that waste | database/seed.sql:84-94, RuleEngine.php | Add | M | M | LATER | Fixed ea6fcbc, dd9aeef (report limitation, pitch opening and answer). Open: the rule itself | 56.90 of 204.33 kWh on the UIU weekday, computed three times from the scenario file |
| 39 (J-2) | The automatic rules act on the UIU building only, while the home page promised them to every office | RuleEngineRepository.php:62-69; home.html | Rewrite | M | L | DEMO | Fixed ea6fcbc (home page, README, report). Open: rules for every place | Query limited to the default site |
| 40 (J-3) | Only the UIU account can make a sensor key, so a customer cannot connect a device | public/api/sensor-keys.php | Add | M | M | LATER | Open: a new feature | 403 for a User |

### Security

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 41 (SEC-01) | A06:2025. One approved User can add unlimited appliances and slow the shared clock for everyone | SetupService.php:47 | Add | M | S | LATER | Open: needs a limit the team agrees on (a real building has over 1,300 devices) | 10,000 appliances: a 15-minute step went from 1.0 to 7.3 s |
| 42 (SEC-02) | A06:2025. A photographed door code works for ever and check-ins had no limit | OccupancyService.php | Fix | M | M | LATER | Fixed e25da7f (limit of 10 a minute per room). Open: a "New QR code" button | Before: 120 posts in 3 s accepted. OccupancyRepositoryTest::testAScriptWithADoorCodeIsStopped |
| 43 (SEC-03, A-3) | A09:2025. Deleting an account took the names out of the audit trail | UserRepository::deleteWithPlaces, migration 029 | Fix | M | S | DEMO | Fixed 8fa882d | DeleteAccountApiTest::testTheTrailStillNamesADeletedAdmin |
| 44 (SEC-04) | A07:2025. "password" and "12345678" were accepted | AuthService.php | Fix | M | S | LATER | Fixed 8fa882d (55 most used passwords and the own email) | AuthServiceTest::testSignupRefusesPasswordsAndNamesThatHelpAnAttacker |
| 45 (SEC-05) | A05:2025. The sign-up name could carry a stranger's text and link into an EcoSync mail | AuthService::signup | Fix | M | S | LATER | Fixed 8fa882d for links with :// or www. Open: a bare domain or free text in the name still passes | Same test |
| 46 (SEC-06) | A09:2025. Two deletions at once wrote two audit rows | AuthService::deleteAccount | Fix | L | S | LATER | Fixed 8fa882d | DeleteAccountApiTest::testASecondDeletionOfTheSameAccountDoesNothing |
| 47 (SEC-07) | A01:2025. The demo account can mark the building's alerts read (demo sign-in is off on live) | alerts.php, account.php | Fix | L | S | LATER | Open | 5 of 34 writes not refused |
| 48 (SEC-08) | A01:2025. The demo account could be made an Admin (demo sign-in is off on live) | AuthService::changeRole | Fix | L | S | LATER | Fixed 8fa882d | DemoAccountServiceTest::testTheDemoAccountCannotBeMadeAnAdmin |
| 49 (SEC-09, A-10) | A09:2025. Announcements are not in the audit trail and a rejected sign-up reads "deactivated" | announcements.php, AuthService.php:29 | Add | L | M | LATER | Open | 14 events before and after |
| 50 (SEC-10) | A01:2025. 403 against 404 shows which ids exist | SiteService.php | Fix | L | S | LATER | Open | No name or value leaks |
| 51 (SEC-11, U-14) | A07:2025. Sign-up says that an email is taken; recovery is 9 ms slower for a known one _(uncertain, 0.6)_ | signup.php, AccountService.php | Keep | L | M | LATER | Open: accepted trade-off | 35 ms against 26 ms, median of 15 |
| 52 (SEC-12) | A07:2025. Sessions end after 12 idle hours but have no total limit, and there is no second factor | src/Http/Session.php | Add | L | M | LATER | Open | Read; the 12 hours were not waited out |
| 53 (X4) | A07:2025. No sign-in limit per account across many addresses (known since 22 December) | LoginThrottle.php | Fix | L | M | LATER | Open: a plain limit would let anyone lock another person out | 24 wrong sign-ins from 12 addresses, no 429 |
| 54 (J-4) | A06:2025. MQTT topics carry no place name. Two places with a device of the same name would share its readings | SensorRepository.php:25-33 | Fix | M | M | LATER | Open: MQTT is not used on the live host | Read: lowest id wins; no broker here |

### Design/HCI

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 55 (D-01, D-15) | The room check-in and the 404 page had a broken layout: card in the corner, message over the logo. Also on live | checkin.html, 404.html, guest, all widths | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-01, D-15 |
| 56 (D-02) | After sign-up the card was empty | signup.html, 1280 | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-02 |
| 57 (D-03) | The result of switching a device was off screen, and nothing marked a manual switch | dashboard.html, User and UIU, 1280 | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-03; DashboardEnergyBasisTest::testAHandSwitchIsShownOnlyWhileItHolds |
| 58 (D-04) | The Eco Board cut off "Rooms in use" on a lobby screen. Also on live | ecoboard.html, 1920x1080, 1440x900, 1280x900 | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-04 at three sizes |
| 59 (D-09) | One click by any Admin deactivated an account, the UIU building's included | users.html, Admin | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-09 |
| 60 (D-08) | The building account got about 1,190 alerts by midday, 176 of 325 long-runtime ones for cameras and servers that must stay on | AlertService.php:88 | Fix | M | M | DEMO | Fixed ef56878 (devices that must stay on). Open: group alerts by room | AlertServiceTest::testSafetyCriticalDeviceStillGetsOverRatedButNoLongRuntime |
| 61 (D-07) | Rooms showed "0.00 hours, 0.000 kWh" that never changed | zones.html | Remove | M | S | DEMO | Fixed 4514414 | Browser recheck D-07 |
| 62 (D-12) | Building reports print on about 20 pages and the phone dashboard is very long | weekly, monthly, zones, UIU | Redo | M | M | LATER | Open | 32,062 px tall Rooms page at 375 |
| 63 (D-13, A-11, U-08, A-4) | Long names pushed pages or buttons sideways | alerts, rules, problems, users; 1280, 375, 320 | Fix | M | S | LATER | Fixed 4514414 | Browser recheck D-13, A-11, U-08, A-4 |
| 64 (U-09) | A 100-character room name without spaces widens the Comfort table and the room list | zones.html, 1280 | Fix | L | S | LATER | Fixed 4514414 for the Rooms table. Open: Comfort table and the list | Seen in the browser |
| 65 (U-10) | The after-hours banner was printed on reports | monthly.html, print | Fix | L | S | DEMO | Fixed 4514414 | Browser recheck U-10 |
| 66 (D-14) | A floating message lies over the sign-in tabs | login.html, 1280 | Fix | L | S | LATER | Open. Fixed on the check-in page | Screenshot |
| 67 (D-19, U-20) | "Peak grid draw 0.00 kW" beside bought energy confused testers | Energy flow card | Fix | L | S | DEMO | Fixed 4514414 (now "Highest draw in peak hours") | Browser recheck D-19 |
| 68 (D-20) | The board's peak can be lower than the power now | ecoboard.js:101-109 | Fix | L | S | LATER | Open | 328.04 kW now, peak 304.6 |
| 69 (D-17) | One thing has several names: Space, place, site; zone, room | many pages | Rewrite | L | S | LATER | Open | Read page by page |
| 70 (D-18) | Dates and decimals differ between pages | users, reports, alerts | Fix | L | S | LATER | Open | Read page by page |
| 71 (D-23) | Reports load on a blank page with only a thin bar | weekly, monthly, yearly | Add | L | S | LATER | Open | 4 to 6 s for the building |
| 72 (D-28, D-29) | A User who opens the rules or planner address gets a form that cannot work, and reports mention a comparison a User cannot run | rules, planner, reports, User | Fix | L | S | LATER | Open: the links are hidden | Screenshot |
| 73 (D-30) | A User saw a clock without knowing why | dashboard.html, User | Fix | L | S | DEMO | Fixed 4110232 | Browser recheck D-30 (the heading names it) |
| 74 (D-32) | The Energy flow heading touched its text | dashboard.html | Fix | L | S | DEMO | Fixed 4514414 | Browser recheck D-32 |
| 75 (D-33, D-34, D-35) | Too many near-equal sizes; the accounts list is far down; rule priority shown twice | app.css, users.html, rules.html | Fix | L | M | LATER | Open | Read |
| 76 (J-5) | Playing the building through its first night hour raises about 100 after-hours questions and 320 other alerts, with no way to answer them together | alerts.html, UIU | Redo | M | M | LATER | Open: group by floor with one answer. For the demo, do not step through the night | At 129b07c, 01:00: 98 open questions, 160 empty-room and 159 unusual-use alerts. Judge 4 saw 149 questions before NEW-4 |
| 77 (J-6) | The activity feed names the rule but not its reason | ActivityService.php:95 | Add | L | S | LATER | Open | Comfort actions give the reason, rules do not |

### Perf

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 78 (CALC-6, D-10) | A savings run or comparison takes up to a minute once the building's day has played, not "a few seconds" | SavingsRepository.php:51-116 | Redo | M | M | DEMO | Fixed 4514414, 41db876 (texts and pitch). Open: replay in memory | 6.9 s after a reset, 26 to 58 s with a full day; one shared laptop |
| 79 (U-02, CALC-7) | Monthly and yearly reports read every place's energy, also for a person with no place | SolarRepository.php:113 | Fix | M | S | DEMO | Fixed 3d83b5c. Open: an hourly table for the building | Monthly report for one home: 2,879 ms before; 78 and 128 ms after, 861 ms while other tests ran |
| 80 (NEW-3) | When a notice waits (an answered report, a device left on), its bar appears late and pushes the whole dashboard down: layout shift 0.34 to 0.42 on desktop, limit 0.1 | dashboard.html, User with a waiting notice, 1350 | Fix | M | S | LATER | Open: there before this audit too (old version 0.07 to 0.36) | Lighthouse layout-shifts: main.page moves |

### A11y

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 81 (AXE) | axe finds nothing in 148 page runs, all roles, both themes | all pages | Keep | L | S | DEMO | Kept | axe-core, WCAG 2.0 to 2.2 A and AA; new and changed pages checked again: 0 |
| 82 (D-24) | On a phone, Tab leaves the opened menu | app pages, 375 | Fix | L | S | LATER | Open | Keyboard walk |
| 83 (D-25) | No skip link in the app pages (11 to 13 stops). Landmarks exist, so 2.4.1 passes | app pages | Add | L | S | LATER | Open | Keyboard walk |
| 84 (D-26, D-27) | Focus is lost after an action on Users and reports; empty-field errors are not tied to the field | users, problems | Fix | L | S | LATER | Open | Keyboard walk |
| 85 (D-31) | A small mark is left in Energy flow with reduced motion | app.css:918 | Fix | L | S | LATER | Open | Screenshot |

### SEO

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 86 (CALC-14) | 18 of 21 pages share one description; signed-in pages lack noindex | page heads | Fix | L | S | LATER | Open | Head scan |
| 87 (LINKS) | No broken link, console error or failed request on 29 page views; the 404 page answers 404 | all pages | Keep | L | S | DEMO | Kept | 93 links and files checked |

### Content

| # | Item | Where | Verdict | Severity | Effort | When | Status | Evidence |
|---|---|---|---|---|---|---|---|---|
| 88 (CALC-2, D-11, U-01) | Reports and the budget count all energy at BDT 8, while the Energy flow card shows the net bill, and nothing said so | weekly, monthly, yearly | Fix | M | M | DEMO | Fixed 4514414 (labels say "all energy used, before solar"). Open: a net bill in the reports | One home: 43.20 against 4.07 BDT; both reproduced from raw rows |
| 89 (CALC-3) | The landing page called a modelled day "recorded" and did not say where the 15% comes from | home.html:59, 131, 249 | Rewrite | M | S | DEMO | Fixed 4514414 | Browser recheck CALC-3 |
| 90 (CALC-4, D-05, D-21) | The Eco Board called the whole campus a "pilot floor", a simulated day "meters", and printed "computers and it" | ecoboard.html | Rewrite | M | S | DEMO | Fixed 4514414 | Browser recheck D-05 |
| 91 (CALC-5) | "Carbon saved today" was the last comparison, not today | dashboard.html:128 | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck CALC-5 |
| 92 (CALC-8) | No privacy notice, although sign-up is open | all pages | Add | M | S | DEMO | Fixed 1932204, 4514414 | Browser recheck CALC-8; each line checked against the schema |
| 93 (D-06) | Several texts said the Super Admin approves or can switch devices. Admins approve too, and only the owner switches | home, sign-up, Rooms, dashboard, rules | Fix | M | S | DEMO | Fixed 4514414 | Browser recheck D-06 |
| 94 (D-16, U-22) | Developer words: "come in a later release", "APIs", a Connect sensors button that leads nowhere for a User | setup, dashboard | Fix | L | S | DEMO | Fixed 4514414. Open: "Sim time" in alerts | Read on the page |
| 95 (U-16) | Comfort errors said "hot_c" | ComfortService.php:89 | Fix | L | S | DEMO | Fixed 4514414 | Browser recheck U-16 |
| 96 (U-19) | The check-in page said "Floor 0" for "Main floor" | checkin.js:15 | Fix | L | S | DEMO | Fixed e25da7f | OccupancyServiceTest |
| 97 (U-15) | A long Bangla password is refused with "72 characters" (the limit is 72 bytes) | sign-up | Fix | L | S | LATER | Open | 30 Bangla letters refused |
| 98 (CALC-9, CALC-12) | The solar part of the reports uses another battery model than the Energy flow card | SolarMath.php | Redo | M | M | LATER | Open | 3.83 against 3.60 kWh for one home |
| 99 (CALC-13) | A savings run on the "UIU building" day counts only the devices with scenario data | reports, planner, UIU | Fix | L | S | DEMO | Open: use "UIU weekday" in the show, as the pitch says | 511.6 against 2,608 kWh |
| 100 (CALC-15) | The report names an old live version, old test totals and 28 migrations | docs/final-report.md | Fix | L | S | LATER | Open: update once, after the deploy | Read |
| 101 (J-7) | Reports did not say what the 15% is compared with, or which devices count | reports.html, UIU | Add | M | S | DEMO | Fixed ea6fcbc, cf4a91f | Seen on the page with a stored run |
| 102 (J-8) | The Eco Board showed 328 kW beside "2 of 173 rooms in use". Only five rooms have people on the UIU weekday | ecoboard.html, UIU weekday, noon | Fix | M | S | DEMO | Fixed 99874ba (note). For the lobby screen, play the "UIU building" day: 94 of 173 at noon | Both days viewed at 12:00 |
| 103 (J-9) | The AC setpoint rule shows 312 decisions; Table 14 of the report says 4. The kWh is the same | docs/final-report.md:501 | Fix | L | S | LATER | Open: with CALC-15 | Stored run: 312 decisions, 2.191 kWh |

## 4. Coverage

**Permissions:** 50 of 51 actions, 1,219 calls to the API at 129b07c, each refused call also checked for changes in the database. All pass.

| Role | Allowed | Refused | Rows that apply | Tested |
|---|---|---|---|---|
| Guest | 7 | 44 | 51 | 50 |
| User, own data | 27 | 22 | 49 | 49 |
| User, another person's data | 1 | 13 | 14 | 14 |
| UIU account | 31 | 18 | 49 | 49 |
| Admin | 15 | 34 | 49 | 49 |
| Super Admin | 21 | 28 | 49 | 49 |

The missing one is P50 (the demo account). It was tested only before the fixes: 29 of 34 writes refused, see SEC-07.

**Features:** 39 rows. 35 tested, 4 tested in part: the demo sign-in (off), sensors and the MQTT bridge (no hardware or broker), the scheduled jobs (`backup.sh` and the real cron), and account emails (never sent).

**Cross-role flow** (User reports a problem, Admin answers, Super Admin sees it, announcement, deactivation, deletion): 9 of 9 pass.

**NOT TESTED**

| What | Why |
|---|---|
| Any signed-in page on the live site | No saved live sessions were on this computer. Only public pages were opened |
| Which passwords the live accounts use | No sign-in was allowed. The owner must check |
| Real mail delivery | No mail may be sent. Links were tested with self-made tokens |
| Safari, a real phone, a real screen reader, paper printing | Not available here. Chromium at phone sizes, and Edge for a short check |
| Firefox | Not installed for the test tools |
| Real sensors, smart plugs, an inverter, an MQTT broker | No hardware |
| Deleting a room, device or schedule by clicking | A safety check refused the test command. The API calls behind them pass |
| The 12-hour sign-out, a month or year change with data on both sides, live-clock mode, a battery without solar | Time or data. Read in the code only |
| A savings run on the live server | Needs a sign-in |
| PHP showcase build tests on this computer | They need Linux. The same build was run by hand without errors and its 134 browser checks pass |
| Known security notices for Chart.js 4.4.7 | Not looked up |

## 5. Before and after

| Check | Before (782a22d) | After (129b07c) |
|---|---|---|
| Browser recheck of the page fixes, same script and data | 1 of 29 | 29 of 29 |
| UIU building, same day played three times with a Reset between | 2,608, 4,176, 7,922 kWh | 2,769.2, 2,767.6, 2,767.6 kWh |
| UIU building, load after 21:00 | 356 kW (live) | 29 to 35 kW |
| Monthly report, one home | 2,879 ms | 78 and 128 ms; 861 ms while other tests ran |
| Permission matrix | 1,219 of 1,219 | 1,219 of 1,219 |
| PHPUnit on this computer | not run | 1,390 tests at 129b07c: 1,385 pass, 3 skipped (they need a web server or a broker), 2 fail. The 2 start outside programs in a way that does not work on Windows; they passed in CI for `main` |
| PHPStan | no errors | no errors |
| Selenium | 8 of 8 earlier that day | 8 of 8, one run at 129b07c |
| axe | 0 problems in 148 page runs | 0 on the changed pages |

**Lighthouse**, median of 3, both versions on this laptop with the same data. Scores are performance only: accessibility, best practices and SEO are 100 on every page in both versions.

| Page | Form | Before | After | LCP before, after (ms) | CLS before, after | TBT before, after (ms) |
|---|---|---|---|---|---|---|
| Landing | mobile | 92 | 93 | 2,569, 2,574 | 0.073, 0.004 | 43, 89 |
| Landing | desktop | 99 | 98 | 617, 685 | 0, 0 | 0, 89 |
| Sign in | mobile | 91 | 95 | 2,619, 2,486 | 0.033, 0 | 182, 0 |
| Sign in | desktop | 100 | 100 | 631, 622 | 0.002, 0.002 | 0, 0 |
| Eco Board | mobile | 86 | 90 | 2,573, 2,590 | 0, 0 | 0, 0 |
| Eco Board | desktop | 94 | 93 | 611, 574 | 0.001, 0.001 | 0, 0 |
| Dashboard | mobile | 83 | 84 | 3,724, 3,538 | 0.131, 0.128 | 35, 28 |
| Dashboard | desktop | 82 (80 to 98) | 80 (80 to 97) | 845, 751 | 0.357, 0.409 | 0, 0 |

One-point differences are noise: the laptop was in use. The dashboard on desktop varies a lot between runs in both versions: about 98 when the notice bar is early, about 80 when it is late (NEW-3). An earlier series gave 95 before and 80 after. A load on throttled 3G was not repeated.

## 6. Suggestions

**Improve:** one name for each thing (place, room), one date style, reports with a net bill, a replay that does not touch the live tables.
**Remove:** the showcase copy of the backend (`site/`) after the final, once nobody needs it for marks.
**Add**, ranked:

| # | Idea | Problem it solves | For | Effort |
|---|---|---|---|---|
| 1 | Printable QR sheet per floor | Check-in exists, but nobody can make the codes in the app | Owner | S |
| 2 | "New QR code" button | A photographed code works for ever | Owner | S |
| 3 | Share a place with chosen permissions (already designed in CR-002) | Families and offices have more than one person | Owner | L |
| 4 | Connect a smart plug from the set-up wizard | Real sensors work for the UIU account only | Owner | L |
| 5 | Net bill with solar in reports and budget | The report's cost differs from the energy card | Owner | M |
| 6 | Alerts grouped by room | One building raises hundreds a day | UIU account | M |
| 7 | One page for several buildings | The vision is homes, offices and societies in one centre | Building manager | L |

## 7. The four judges

Each judge worked alone, did not see the others or the findings above, and used the fixed branch at 4333298. Their points about texts were fixed after that. Full reports are in `.qa/findings/judge-1.md` to `judge-4.md` on the owner's laptop.

### Judge 1, competition: 6.8

| Criterion | /10 | Evidence |
|---|---|---|
| Problem | 7 | Clear in 30 seconds, but opened with an AC no rule switches off |
| Originality | 6 | The parts are known; two replays with the saving credited to each rule are less common |
| Demo impact | 6 | Sign-up, approval, the lights rule after about 35 s and the comparison worked. 200 alerts by 11:30 distract |
| Completeness | 8 | Accounts, wizard, 173 rooms, rules, reports, planner, board. No real sensor or live carbon key |
| Credibility | 7 | 204.332 to 173.341 kWh repeated exactly in the app, and within 0.02 kWh by a separate script |

Strengths: a repeatable result; limits said aloud; the core demo runs. Weaknesses: no empty-room AC rule; a confusing Eco Board; alert noise. Raises the score most: the AC rule, with all numbers published again (about a day).

### Judge 2, senior CSE professor: 7.2

| Criterion | /10 | Evidence |
|---|---|---|
| Requirements | 7.5 | 29 FRs and 7 NFRs mapped to files and tests; the 1-second target (NFR-02) was never measured |
| Architecture | 8 | Clear layers; the comparison reuses the real engine; three classes break the "SQL only in repositories" rule |
| Method | 5.5 | Good pull requests and CI, but all 590 commits are from 16 to 23 December and most lines are by one author |
| Validity of the saving | 6 | Arithmetic right, meaning weak: the baseline leaves everything on, one modelled day, no error range |
| Testing | 8.5 | 974 test methods, a real database in CI, coverage gate |
| Documentation | 7 | Tables agree with the code; still marked "draft", with TO FILL places |
| Limitations | 8 | Unusually honest; the AC gap was missing |

Strengths: reproducible by rule; the team lowered its own figure from 23.0% to 15.2%; safety is designed in and tested. Weaknesses: ACs in empty rooms; the scope of the number was unclear in the app; teamwork is hard to prove from git. Raises the score most: the AC rule and two figures, energy avoided and charging deferred.

### Judge 3, industry expert: 6.0 (an overall judgement; the criteria average 5.9)

| Criterion | /10 | Evidence |
|---|---|---|
| Market fit | 5 | The need is real, but the energy rules do not reach a customer's own place |
| Competitors | 5 | The report compares four systems and leaves out Tuya and local installers |
| Security | 8 | Every cross-account, no-login and wrong-token request was refused |
| Scalability | 4 | One clock for all customers, one reading a minute per device, no clean-up job |
| Real devices | 5 | A sensor key, a reading and a revoke worked over HTTPS; no real plug was ever tried |
| Cost | 6 | Very cheap to run; no hardware price or payback anywhere |
| Maintainability | 8 | 127 PHP files, static analysis, two PHP versions in CI; "the default site" is special in more than ten classes |

Strengths: privacy between customers; safety and tests; honest numbers. Weaknesses: the home page promised more than a customer gets; a customer cannot connect a device; MQTT names collide. Raises the score most: sensor keys for every owner (half a day), then rules per place (3 to 5 days). Its market facts come from search summaries and were not opened (uncertain).

### Judge 4, senior HCI engineer: 6.5

| Criterion | /10 | Evidence |
|---|---|---|
| Learnability | 7 | A five-step set-up with a sample flat. In the team's own trial 25 of 40 tasks were done, and it was not repeated |
| Efficiency | 5 | One flat is quick. Four clicks as UIU gave 149 questions and a page 37,025 px tall |
| Error handling | 7 | An offline switch flips back and says why; an empty report form marks no field |
| Accessibility | 8 | No axe problem on 10 pages; 18 keyboard stops, all named and visible |
| Trust in automation | 6 | Figures are labelled; the feed does not give a rule's reason |
| User control | 6 | A manual switch holds for 60 minutes and says so; no undo, no early hand-back, no way to delete a rule |

Strengths: real accessibility; the override is explained where it happens; it admits what it does not know. Weaknesses: the alert flood; the promise wider than the product; the baseline not stated on Reports. Raises the score most: after-hours questions grouped by floor (1 to 2 days).

**Where the live site is still worse** (all four): it calls the simulated day "recorded", does not say that most of the saving is the EV charger, has no privacy page, and heads the whole building "pilot floor".

**Where they disagree**

- **Documentation and honesty:** the professor gives limitations 8, the industry expert says the first page over-promised. Both are right: the report was honest and the home page was not. Fixed.
- **Efficiency:** the competition judge saw a smooth demo, the HCI engineer an unusable alerts page. The difference is the clock: midday is calm, the first night hour is not.
- **What to build first:** two judges want the AC rule, one wants rules and keys for every customer, one wants grouped alerts. For the viva the AC rule comes first, because it answers the hardest question.
- **Without the EV:** 5.2% of the full baseline, or 6.2% when the charger is left out of both sides. Use 5.2% and say how it was worked out.

**Prepared answers to the hardest questions**

1. **"You open with waste in empty rooms. Which rule switches the AC off?"** None yet. Lights go off after 30 minutes, and ACs are only set 2 °C warmer at high carbon. In our modelled day the ACs use about 57 kWh in empty rooms, so that rule is next. An owner can already use a schedule or the after-hours switch-off.
2. **"What is left of the 15% without the car charger?"** 10.59 kWh, about 5%, mostly lights. The charger part moves energy away from dirty hours, and the car gets less charge.
3. **"15% against what?"** The same simulated weekday with every counted device left on, 13 devices on one floor. It is a repeatable model, not a forecast. A real figure needs metered weeks with the rules off and on.
4. **"I sign up today and buy a smart plug. What happens?"** You get your map, estimates, schedules, after-hours switch-off and reports, on simulated devices. The automatic rules and sensor keys work for the UIU building only. We tested the reading API and a stand-in plug on a local broker, never a real plug.
5. **"Who built what?"** Answer with the pull requests and tickets each member can explain. Do not claim that git shows equal work; it does not.

## 8. What next

**Top 10 open items.** The first three matter most for the show and the viva; the rest are by severity, then effort. Partly fixed items list only what is left

| # | Item | Severity | Effort | When |
|---|---|---|---|---|
| 3 (REPO-4) | A nightly database backup on the live host | M | S | DEMO |
| 22 (U-04) | No QR image in the app: make one code by hand for the show | M | S | DEMO |
| 38 (J-1) | A rule that switches the AC off in an empty room, with every number published again | M | M | LATER |
| 41 (SEC-01) | A06:2025. One approved User can add unlimited appliances and slow the shared clock for everyone | M | S | LATER |
| 80 (NEW-3) | When a notice waits (an answered report, a device left on), its bar appears late and pushes the whole dashboard down: layout shift 0.34 to 0.42 on desktop, limit 0.1 | M | S | LATER |
| 60 (D-08) | Group the building's alerts by room | M | M | LATER |
| 78 (CALC-6, D-10) | Savings comparison: replay in memory, so it takes seconds | M | M | LATER |
| 79 (U-02, CALC-7) | An hourly table for the building's reports | M | M | LATER |
| 88 (CALC-2, D-11, U-01) | A net bill in the reports | M | M | LATER |
| 5 (REPO-6) | PHP 8.1 and MariaDB 10.6 on the host are past or near the end of support | M | M | LATER |

**Plan to 26 December**

| When | Who | What |
|---|---|---|
| 24 Dec, morning | Mahadi | Section 2: passwords (step 8) first, then steps 1 to 6 |
| 24 Dec | Nushrat | Reads the user pages and the pitch for wording |
| 24 Dec, afternoon | Everyone | First timed rehearsal on the live site. Rohana records the backup video |
| 25 Dec, morning | Mahadi | QR code printed, last fixes only if a rehearsal found one |
| 25 Dec, afternoon | Everyone | Second rehearsal. Then no more changes to the site |
| 26 Dec, one hour before | Masud | UIU account: "UIU weekday", **Reset**, savings comparison, **Play** at 60x, **Pause** at 11:30 (about 12 minutes), Floor 4. Open the slides and three browser windows: Visitor (private window), Admin, UIU. Mark the night's alerts as read. Check the internet, keep the video ready |

**Five-minute demo.** For a judge who stays longer. On stage use the 3-minute pitch in `docs/project-show-pitch.md`; the speakers are the same.

| Time | Who | Show | Say | If the internet fails |
|---|---|---|---|---|
| 0:00 | Nushrat | Landing page | Rooms stay on when nobody is there. In the UIU building, EcoSync switches off the lights in empty rooms | Same page on the laptop copy |
| 0:30 | Mahadi | Sign up in a private window, Admin approves | Nobody gets in without approval, and the team cannot open anyone's rooms | Laptop copy |
| 1:15 | Mahadi | Wizard: one room, a fan and a lamp | It estimates the energy and the bill before anything is connected | Laptop copy |
| 2:00 | Masud | UIU dashboard, Play at 60x from 11:30 | The room is empty, so a rule switches the light off. The server stays on. A person can always overrule for 60 minutes | Backup video |
| 3:15 | Masud | Energy flow | Sun first, then the battery in the evening, the grid last | Backup video |
| 3:45 | Masud | Reports, the comparison made before the show | 15% less on a simulated weekday, 31 kWh. Two thirds is car charging moved away from dirty hours. No real meter yet | Screenshot in the report |
| 4:30 | Rohana | Eco Board | The public sees the building, not people | Backup video |

Do not start a savings comparison live: it can take up to a minute. The night raises hundreds of alerts, so play it before the audience arrives. Say "simulated" before anyone asks.

## 9. Appendix

**Assumptions**
- "Live" means the public site at version c962020. It runs a simulated day, not live-clock mode.
- The database allows one Super Admin by design, so there was no second one to test.
- The UIU account counts as its own role, between User and Admin: it owns the building and runs the clock.
- A privacy page and the 10-a-minute check-in limit were treated as fixes, not new features.
- The savings result was judged as a model. It was recomputed from the scenario file, not measured.
- Nothing was deleted except code that nothing uses. The rest of the clean-up list waits until after the final on 9 January.

**Clean-up list, not done**

| Path | Size | Why | Safe |
|---|---|---|---|
| `site/` and `.github/workflows/site.yml` | 1 MB | Second copy of the backend for the showcase | check: the report cites it |
| `docs/design/` | 134 KB | Mock-ups of a finished redesign | check: course evidence |
| `tests/browser/setup-choices.mjs` | 7.5 KB | No workflow runs it | check |
| `deploy/caddy`, `deploy/backup.sh` and other server files | under 10 KB | That server was never used | check: keep until graded |
| Old upload zips in `build/` (ignored by git) | about 1 MB each | Keep the newest two | check |

**Review log**

| Report | Result | Why |
|---|---|---|
| Repo and code | Accepted | One High lowered to Medium: only the guide was wrong. All dead code checked again |
| Guest and User | Accepted | Its High (cost labels) lowered to Medium: the figures are right. The live board figure confirmed |
| Admin, Super Admin, UIU | Accepted | High confirmed with a failing test |
| Security | Accepted | The full matrix was run again on the fixed branch |
| Design, HCI, accessibility | Accepted | Each fixed item was reproduced on the old version |
| Calculations, SEO, speed | Accepted | High confirmed with a failing test and three replays of the building |
| Own fixes | Three redone | The first fix for the empty wait (U-05) did not work; the privacy link made the sign-in page scroll on a small phone (fixed in 3a16084); the first Reset fix still began the night with the midday load (NEW-4) |
| Judge 1, competition | Accepted | Its sum was repeated. The odd board figure was traced (J-8) and led to NEW-4 |
| Judge 2, professor | Accepted | 56.90 kWh recomputed; rules and requirement IDs checked in the code |
| Judge 3, industry | Accepted | Rule scope and MQTT lookup read in the code. Its web facts stay "uncertain" |
| Judge 4, HCI | Accepted | 154 and 159 alert rows counted in its database |
| Final reader | Accepted | 28 points on this file. Every figure it questioned was measured again; the wrong ones were corrected |

**Test data to remove:** none on the live site; nothing was written there. All QA_ accounts are in local test databases (`ecosync_qa1` to `ecosync_qa6`, `ecosync_dry`) on the owner's laptop and can be dropped.

**Proposed Jira tickets** (none created)

| Ticket | Priority | Items |
|---|---|---|
| Upload the audit fixes and reset the live clock | Highest | section 2 |
| Nightly database backup and an uptime check | High | REPO-4, REPO-12 |
| Rule: AC off in an empty room, new savings figures | High | J-1 |
| Sensor keys for every owner, then rules per place | Medium | J-3, J-2 |
| After-hours questions and alerts grouped | Medium | J-5, D-08 |
| QR sheet and "New QR code" | Medium | U-04, SEC-02 |
| Savings replay that does not touch the live tables | Medium | CALC-6, A-7 |
| Net bill and one battery model in the reports | Medium | CALC-2, CALC-9 |
| A limit on appliances per account | Medium | SEC-01 |
| Rule priority holds its device | Medium | A-2 |
| Notice bar without a page jump | Medium | NEW-3 |
| README and final report brought up to date | Medium | REPO-8, CALC-15 |
