# Bug log (SCRUM-44)

Every problem found by testing, the trial or a review, and what happened to it. It feeds the report's testing
section (§5) and its limitations (§10).

## How bugs are handled

- **Log it:** a Jira issue in the format of [CONTRIBUTING.md §8](../../CONTRIBUTING.md#8-non-code-tickets-testing-research-documents),
  assigned to the page's owner (§9), in the current sprint. Add a row below in the same pull request as the fix, or
  straight away if it will not be fixed.
- **Triage** (Mahadi, every day while testing and the trial run): the Jira filter `type = Bug AND status != Done`.
  The project has no Bug issue type yet, so bugs are Tasks with the label `bug` (CONTRIBUTING §8); until a Bug type
  is added, use `project = SCRUM AND labels = bug AND status != Done`. Set the severity, assign the owner, put it in
  the current sprint, and close duplicates with a link.
- **Severity** (CONTRIBUTING §8): **Blocker** (the demo cannot continue), **Major** (a wrong result), **Minor** (looks wrong).
- **Rule:** Blocker and Major are fixed, by **6 January 2027**. Minor is fixed if time allows; otherwise it goes in
  the report's "Known limitations" (§10), on purpose and in the open.
- **Each fix:** its own small pull request, with a test that fails before the fix and passes after where it can
  be tested. The tester re-tests and comments "verified" on the ticket before it is closed, and their name goes in
  the "Verified by" column.

## Open

| Key | Title | Found by | Severity | Status | PR | Verified by |
|---|---|---|---|---|---|---|
| — | None open | | | | | |

Rows are added as bugs are filed. The student trial (SCRUM-43) and the device, manual and accessibility runs
(SCRUM-71 [device matrix](device-matrix.md), SCRUM-60 [manual test cases](manual-test-cases.md), SCRUM-81
[accessibility audit](accessibility.md)) add them here. The API collection is in [tests/postman](../../tests/postman/README.md). When a bug is fixed and verified, its row moves to "Fixed".

## Fixed

Found before the formal test runs, by code review, the automated checks or the site review.

| Found | Page | Problem | Found by | Severity | Fix |
|---|---|---|---|---|---|
| Sprint 3 | Dashboard, rules | Manual overrides used the real clock (`NOW()`), so in a fast simulation they expired at the wrong time | Code review | Major | Use the simulation clock everywhere; regression test |
| Sprint 3 | Dashboard, zones | Occupancy showed the real time, not the simulated time | Rehearsal (SCRUM-24) | Major | PR #17, PR #20 (SCRUM-65) |
| 18 Dec 2026 | Showcase site home | "Watch a day run" button text failed contrast on the dark band (axe) | Site review | Minor | PR #58 |
| 18 Dec 2026 | Showcase site, demo | The call-to-action and the demo notice were not in a landmark (axe) | Site review | Minor | PR #58 |
| 18 Dec 2026 | Showcase site home | Rules table cramped and scrolled sideways on phones | Site review | Minor | PR #58: one card per rule |
| 18 Dec 2026 | Dashboard (demo) | "Last updated at 12:00" shown next to scenario values, which have no fetch time | Site review | Minor | PR #58: "Set by the scenario." |
| 18 Dec 2026 | Dashboard | Carbon level written "Medium" while the site and docs say "Moderate" | Site review | Minor | PR #58 |
| 18 Dec 2026 | Showcase site | Team roles out of date | Team lead | Major | PR #58 |
| 18 Dec 2026 | Tests | The weekly-report HTTP tests failed on any machine with a local `.env`: the app's `.env` overrode the test database settings | Full test run before the release | Major (every team laptop) | `Env::load` keeps the first value loaded; `EnvTest` fails without the fix |
| 18 Dec 2026 | All app pages | At 1024 to 1440 px the theme button (and on the dashboard Refresh and Log out) wrapped onto a second row on the left | Report screenshots (SCRUM-45) | Minor | The name and buttons wrap as one right-aligned group |
| 18 Dec 2026 | Rules | Rules 1 and 2 fired but changed nothing: no EV charger in the seed and no AC setpoint column | Report draft (SCRUM-45), listed as a known limitation | Not set (was a limitation) | PR #64 (SCRUM-76), merged 19 Dec 2026: EV charger seeded, `devices.setpoint_c`, migration 006 |
| 19 Dec 2026 | Reports (savings) | In the rules-on replay, a device that was off when its scenario reading came lost that reading, so a light switched back on drew nothing | Building rule 5 (SCRUM-77) | Major (overstated saving) | Both replays use the all-on day's readings (PR for SCRUM-77) |
| 19 Dec 2026 | Reports (savings) | Rule 2's setpoint saving never reached the report (0 kWh), and the EV bay's QR code failed check-in | Review of PR #64 | Major | PR #64 |
| 19 Dec 2026 | Dashboard, Live activity | A manual switch showed the laptop's real time while rule decisions showed the simulated time | Rehearsal | Minor | Manual switches log the simulated time (SCRUM-77) |
| 19 Dec 2026 | Rules | Lights did not come back on when a room filled | Rehearsal | Minor | Rule 5 (SCRUM-77) |
| 19 Dec 2026 | API (zones, devices, rules) | A list sent where text belongs gave a 500 instead of a validation message | Manual test TC-11 (SCRUM-60) | Minor | SCRUM-107, PR #71: 400 "<field> must be text"; TC-11 rerun and passed |
| 19 Dec 2026 | API (every signed-in call) | Changing a password (`database/set_password.php`) did not end sessions opened with the old one ([live-site-checks.md](live-site-checks.md) P2) | Security pass (SCRUM-103) | Minor (security) | SCRUM-108: each session keeps a digest of the password hash it logged in with; a changed password gives 401 on the next call. Test `PasswordChangeSessionTest`; P2 rerun and passed |
| 19 Dec 2026 | Dashboard | Switching a device or pressing a simulation button dropped keyboard focus to the top of the page | Accessibility audit (SCRUM-81) | Minor | SCRUM-116: focus goes back to the same switch or button |
| 19 Dec 2026 | Zones, Rules | Closing the zone, device or rule form dropped keyboard focus to the top of the page | Accessibility audit (SCRUM-81) | Minor | SCRUM-117: focus goes back to the button that opened the form |
| 19 Dec 2026 | Zones | The phone-only Details cell in the devices table had no column header | Accessibility audit (SCRUM-81), Lighthouse | Minor | SCRUM-118: a screen-reader-only "Details" header |
| 19 Dec 2026 | Alerts | Read alerts were faded to 70%, so their grey text failed 4.5:1 contrast | Accessibility audit (SCRUM-81), Lighthouse and axe | Minor | SCRUM-119: read alerts keep full contrast; unread ones are bold and labelled |
| 19 Dec 2026 | Rules | A charger paused at high carbon was never restarted, and a raised setpoint was never put back | Report review | Minor | Comfort rules 6 to 8 (SCRUM-90) |
| 20 Dec 2026 | Zones, dashboard (places) | An Operator could move a UIU campus room or device into their own place, and switch devices in a place someone else created | Manual test TC-48 (SCRUM-60) | Major | SCRUM-125: moves into or out of UIU campus are Super Admin only, and manual switching follows the place's edit rule; test `PlaceMovesTest` |
| 20 Dec 2026 | Reports | The "Saved by rule" chart showed only 3 of 8 rule names, so a bar could be read as the wrong rule | Device run (SCRUM-71), live demo at 1280, 1920 and 500 px | Minor | SCRUM-126: the chart shows only the rules that saved something, with short names and no skipped labels; every rule stays in the table |
| 21 Dec 2026 | Dashboard, Reports | Which rule saved the most could not be found | User trial (SCRUM-43) | Major | SCRUM-133: "Carbon saved today" links to the saving per rule |
| 21 Dec 2026 | Dashboard | Nobody could say why the Server Rack stays on | User trial (SCRUM-43) | Minor | SCRUM-134: the device says "Rules never switch this off", and switching it off by hand asks first and explains why |
| 23 Dec 2026 | Every page, live site | People were signed out suddenly, and the set-up wizard said "Please sign in" at the last step | Masud and Rohana, using the live site | Major | PR #129: sessions last 12 idle hours in the app's own folder, an old tab no longer replaces a new sign-in, and the form keeps what was typed. Test `SessionLifetimeTest` |
| 23 Dec 2026 | Reports | An ordinary User saw an error, because the savings run belongs to the building operator | Demo dry run | Minor | PR #129: the page shows the weekly, monthly and yearly summaries only; Selenium `test_rules_and_reports.py` |
| 23 Dec 2026 | `database/schema.sql` | It could not be imported a second time after migration 026 | Demo dry run | Minor | PR #129; test `SchemaDropsTest` |
| 23 Dec 2026 | Report a problem | Nothing told a User that their report was answered; they had to open the page and look | Masud, using the live site | Minor | A number on the menu link and a one-line notice on every page until the User reads the answer (migration 027); `ProblemReportServiceTest::testAnAnswerIsNewUntilTheUserLooks` |
| 23 Dec 2026 | Report a problem | The "What happened?" box was only a few words wide | Seen in Masud's screenshot | Minor | Text boxes use the same style as the other fields |
| 23 Dec 2026 | Every page, shared browser | A tab left open kept one person's name after someone else signed in in another tab, and at 1280 px the name was hidden | Rohana, using the live site | Major | The old tab loads again as the account that is signed in, and the name shows for Users at that width |

## Not faults

| Found | Report | What was found |
|---|---|---|
| 21 Dec 2026 | SCRUM-132: creating a rule fails (user trial) | Could not be repeated on 23 December: the building operator saves the same rule at the first try. At the time of the trial only the Super Admin could add rules. The Priority box is now filled in |
| 23 Dec 2026 | "I made a new account with 3 rooms, but it shows the other account's rooms" (live site) | Two new accounts with 3 rooms each, in separate browsers, saw only their own rooms and devices. The likely cause is one browser shared by two people |
| 23 Dec 2026 | "I signed in, but it shows Rohana's account" (live site) | That browser was signed in to Rohana's account. The database had no sign-in for the reporter's own account. One browser holds one sign-in for all its tabs |

## Accepted (known limitations)

| Problem | Why it stays | Where it is listed |
|---|---|---|
