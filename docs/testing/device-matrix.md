# Device and browser test run (SCRUM-71)

**Status: partly run.** The Laptop Chrome and Lobby 1920 px columns were run on 20 December 2026 in a cloud Chromium
browser at 1280 x 800 and 1920 x 992, on the public live demo. The phone, Firefox, landscape, lobby-at-3 m and QR
parts are still to run on real devices, and login, signup, users and the Eco Board need the local app. Owner: Nushrat.
Reviewer: Masud (fixes the UI issues).

## What you need

- An Android phone with Chrome; an iPhone with Safari if anyone in the team has one; Chrome and Firefox on a laptop;
  a TV or projector for the lobby view, or a laptop at full screen (1920 px wide).
- **Easiest:** the live app at https://ecosync.mahadihasantanmay.com with a test account of your own. The savings
  comparison and the simulation need the UIU account, on a local copy.
- The results of 20 and 21 December below were made on the old recorded demo, which the domain no longer serves.
- For login, signup and users, use the local app. Ask Mahadi to start it on the lab Wi-Fi so phones can reach it.
  Logins are in [demo-script.md](../demo-script.md).

## The 4 checks for every cell

Open the page on that device and check:

- **(a)** nothing is cut off and there is no sideways scroll;
- **(b)** the text is readable without zooming;
- **(c)** the page's main button works (the table below says which one);
- **(d)** the Back button works.

On a phone, also **rotate to landscape once per page** and repeat (a) and (b).

Write **Pass** when all four pass. Otherwise write **Fail:** and the bug key, for example `Fail: SCRUM-123`. A cell
you could not test (no iPhone in the team, for example) gets **Not tested** and the reason under "Notes".

## Matrix

| Page | Main button for check (c) | Android Chrome | iPhone Safari | Laptop Chrome | Laptop Firefox | Lobby 1920 px |
|---|---|---|---|---|---|---|
| login | Log in | To run | To run | To run: not in demo | To run | To run: not in demo |
| signup | Create account | To run | To run | To run: not in demo | To run | To run: not in demo |
| dashboard | Switch a device ON/OFF; Play in the simulation panel | To run | To run | Pass | To run | Pass |
| zones | Add zone, then Cancel | To run | To run | Pass | To run | Pass |
| reports | Run savings comparison (UIU account) | To run | To run | Pass (rerun 21 Dec) | To run | Pass (rerun 21 Dec) |
| alerts | Mark all read | To run | To run | Pass | To run | Pass |
| rules | Add rule, then Cancel (owner of the place) | To run | To run | Pass, (c) not in demo: see Notes | To run | Pass, (c) not in demo: see Notes |
| users | Approve or Deactivate (Super Admin) | To run | To run | To run: not in demo | To run | To run: not in demo |
| ecoboard | None (read-only); check the numbers show | To run | To run | To run: not in demo | To run | To run: not in demo |
| checkin | The check-in button | To run | To run | Pass | To run | Pass |

The acceptance criterion is all 10 pages on at least 4 of the 5 devices.

## Landscape (phones)

| Page | Android landscape | iPhone landscape |
|---|---|---|
| login | To run | To run |
| signup | To run | To run |
| dashboard | To run | To run |
| zones | To run | To run |
| reports | To run | To run |
| alerts | To run | To run |
| rules | To run | To run |
| users | To run | To run |
| ecoboard | To run | To run |
| checkin | To run | To run |

## Eco Board on the big screen

| Check | Result |
|---|---|
| Open `ecoboard.html` full screen on the TV or 1920 px laptop. Stand 3 m away: can you read every number and room name? | To run (needs a real screen and a person 3 m away; the Eco Board is not in the public demo) |
| Leave it untouched while the simulation plays on another screen. Do the numbers change by themselves within 1 minute? Write the time you saw the first change. | To run: not tested on 20 Dec 2026, because `demo/ecoboard.html` on the live site is a 404 page (the Eco Board is not one of the demo pages). Needs the local app. |

## QR check-in from a phone camera

| Step | Result |
|---|---|
| 1. Super Admin: Zones, press **QR code** in Room 302's row to show the code on screen (or print it). | To run |
| 2. Scan it with the phone's own camera app (not a QR app). Does `checkin.html` open with "Room 302"? | To run |
| 3. Tap the check-in button. Does the page say the room is in use? | To run |
| 4. On the laptop dashboard, does Room 302 show as in use? | To run |

The phone needs the same Wi-Fi as the laptop that runs the app. If it fails, log a bug (acceptance criterion 3).

## How to log a Fail

Every Fail gets a Jira **Task** with the label `bug`, for the page's owner (Masud for most pages), in the current
sprint, with a screenshot, in the format of [CONTRIBUTING.md §8](../../CONTRIBUTING.md#logging-a-bug-found-in-testing):

```
Title:    [page] short description, e.g. "[zones] table overflows on Android"
Steps:    1. ... 2. ... 3. ...
Expected: what should happen
Actual:   what happened
Where:    device, browser and version, screen width
Severity: Blocker (demo can't continue) / Major (wrong result) / Minor (looks wrong)
Evidence: screenshot attached
Found by: SCRUM-71
```

Save the screenshot as `docs/testing/screenshots/<page>-<device>-<what>.png` (for example
`zones-android-table-overflow.png`), full window with the address bar showing. Put the bug key in the cell, and add
a row to the [bug log](bug-log.md).

## Notes

### Run of 20 December 2026: cloud Chromium on the live demo

**Browser and widths.** Chromium in a cloud browser, version unknown (the page does not show it), time zone UTC.
Laptop Chrome column at 1280 x 800, Lobby 1920 px column at 1920 x 992 (the browser's largest height). One extra
narrow look per page at 500 x 900. The cloud browser cannot go below 500 px wide, so the 500 px look is
**not** a phone result and is not written in the Android or iPhone columns.

**Address tested.** https://ecosync.mahadihasantanmay.com/demo/ (dashboard, zones, reports, planner, alerts, rules and
checkin), reached from the showcase home page and the demo index. Each page was opened from a link, its main button
pressed, then the browser's Back used. The showcase home page was also looked at in all three widths.

**How the four checks were done.** (a) viewport and full-page screenshots, looking for a page-wide horizontal scroll
bar or anything cut off; (b) text read from the screenshots at normal zoom; (c) the main button pressed in the demo
(the demo is a static replay, nothing is sent anywhere); (d) the browser's Back, checking that the previous page came
back. Screenshots were taken but are not added to the repo; what they showed is described here.

**Not tested in this run, and why.**

- Android Chrome, iPhone Safari, Laptop Firefox and the whole landscape table: need real phones and Firefox.
- login, signup and users: not in the public demo (`demo/login.html` is a 404 page; the build copies only dashboard,
  zones, checkin, reports, planner, alerts and rules). Need the local app.
- ecoboard: not in the public demo (`demo/ecoboard.html` is a 404 page), so neither Eco Board row could be run.
- QR check-in from a phone camera: needs a real phone on the lab Wi-Fi.
- reports, check (c): the demo visitor is an Admin/Operator, so **Run savings comparison** (Super Admin only) is not
  shown. The page itself, its numbers and Back were checked.
- rules, check (c): the same reason, **Add rule** is Super Admin only and not shown in the demo. The eight rule cards
  and Back were checked and pass.

**Per page, 1280 and 1920.**

| Page | 1280 x 800 | 1920 x 992 | What was pressed for (c) |
|---|---|---|---|
| dashboard | Pass | Pass | Projector-301 switched ON ("Projector-301 switched ON. Rules leave it alone until 01:00."); Play ran the clock from 00:00 to 00:05, Pause stopped it. At 1920 also Step 15 min (00:00 to 00:15) and Play/Pause, and Server Rack OFF was refused with "Safety-critical devices can only be switched off by the Super Admin" and stayed ON. |
| zones | Pass | Pass | Add zone opened the form, Cancel closed it. |
| reports | Pass (rerun 21 Dec) | Pass (rerun 21 Dec) | 20 Dec: Fail, SCRUM-126. Rerun on 21 Dec 2026 after the production deploy, at 1280 and 1920 px: "Saved by rule" shows the 3 rules that saved, each bar with its full name, and the table lists all 8. The Monthly and Yearly summary buttons link to their pages, which load. (c) not shown in the demo, see above. |
| planner (not in the matrix) | Pass | Pass | Compare showed 30.99 kWh, 20.34 kg, BDT 247.92 and the per-rule table. |
| alerts | Pass | Pass | Mark all read: 17 unread became 0 unread. |
| rules | Pass, (c) not in demo | Pass, (c) not in demo | Nothing to press; read-only in the demo. |
| checkin | Pass | Pass | "I am using this room": status changed to In use and "Thank you. The room is marked as in use." |
| showcase home | Pass | Pass | Try the demo opened the demo index. |

At 1920 every demo page keeps its content in a centred column about 1050 px wide with empty margins on both sides;
nothing is cut off and there is no sideways scroll.

**Narrow 500 px (cloud Chromium, not a phone).**

- dashboard: no sideways scroll. The menu folds into a menu button that opens correctly; key figures sit two per
  row; device switches fit. Pass.
- zones: no sideways scroll. The zones table turns into cards and the device list into folded groups per room. Pass.
- reports: no sideways scroll, but the "Saved by rule" chart label "Start delayed heavy loads at high solar" is cut at
  the left edge ("tart delayed...") and the bars get about half the chart width. Same chart as F1.
- planner: no sideways scroll. Long chart labels are shortened with "...", which is readable. Pass.
- alerts: no sideways scroll; cards wrap well. Pass.
- rules: no sideways scroll; each rule sentence wraps inside its card. Pass.
- checkin: no sideways scroll; the card and both buttons fit. Pass.
- showcase home: no sideways scroll; main links wrap under the logo. Pass.

**Failures.**

**F1, [reports] "Saved by rule" chart hides most rule names** (1280 and 1920; also seen at 500 px). Jira: SCRUM-126, fixed the same day (the chart shows only the rules that saved something, with short names). Severity:
Minor (the table under the chart has the right numbers, but the chart can be misread).

- Steps: 1. Open https://ecosync.mahadihasantanmay.com/demo/reports.html. 2. Wait for the charts to draw.
  3. Look at the "Saved by rule (latest run)" chart.
- Expected: every bar has its rule name beside it.
- Actual: the chart lists all 8 rules in a 200 px high box, so Chart.js skips most labels. Only "Pause EV chargers
  at high carbon", "Lights on when a zone fills" and "Start delayed heavy loads at high solar / nothing to act on yet"
  are shown. The 8.40 kWh bar (Lights off in empty zones) and the 2.19 kWh bar (Raise AC setpoint) have no label, and
  the "Lights on when a zone fills" label sits just under the 2.19 kWh bar, so a reader can take that bar for the
  wrong rule. At 500 px the third label is also cut at the left edge.
- Where: cloud Chromium, version unknown, 1280 x 800 and 1920 x 992 (and 500 x 900).
- Likely cause: `public/assets/js/reports.js` charts every row, including the five 0 kWh rules, in
  `.chart-box-short` (200 px). The planner chart (`planner.js`) drops 0 kWh rules and shortens long names, and it
  reads well at every width.
- Evidence: screenshots taken in the run, not committed; take a fresh one when logging the bug.

**Other observations (not counted as fails).**

- zones: the "Device schedules" section says to add a schedule with the **Schedule** button on a device on the
  Dashboard, but the demo dashboard showed no Schedule buttons. Fixed by SCRUM-128: the demo now answers the schedules
  API, so the dashboard shows the Schedule buttons and the line is true in the demo too.
- alerts: opened straight from a fresh visit (demo clock at 00:00) it shows "0 unread, No alerts yet" and **Mark all
  read** is disabled. Testers must press Play or Step 15 min on the dashboard first; then it shows 17 unread.
- dashboard at 1280 and 1920: the sixth key figure, "Carbon saved today", sits alone on a second row. Looks a little
  unbalanced but nothing is cut off.
- checkin: the demo index lists 4 rooms to try, the check-in page lists 5 (it adds Parking EV Bay). Harmless.
- checkin: Room 301 still showed "In use" after leaving the page and coming back, although the banner says changes
  reset when you reload. Not checked further.

## Summary for the report

1. So far 6 of the 10 pages (dashboard, zones, reports, alerts, rules, checkin) were run on 2 of the 5 columns
   (Laptop Chrome at 1280 px and the 1920 px lobby width), in a cloud Chromium on the public live demo on
   20 December 2026: 10 of those 12 cells passed and 2 failed (reports, both widths); the 2 reports cells passed on the
   rerun of 21 December 2026, so all 12 now pass. On rules and reports the main button
   is Super Admin only and could not be pressed in the demo. Login, signup, users and the Eco Board need the local app,
   and the Android, iPhone and Firefox columns and the landscape table need real devices, so the acceptance
   criterion (10 pages on 4 of 5 devices) is not met yet.
2. One bug found: F1, the reports "Saved by rule" chart hides most rule names at every width (Minor). Logged as SCRUM-126 and fixed
   on 20 Dec 2026 (d93f65a); re-checked on the live demo after the 21 Dec production deploy, and it passes.
3. Still to run: the Eco Board at 3 m and its self-update (the Eco Board is not in the public demo), and the QR
   check-in from a phone camera (needs a real phone).
