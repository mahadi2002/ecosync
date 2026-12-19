# Device and browser test run (SCRUM-71)

**Status: to run.** Nothing below has been tested yet. Owner: Nushrat. Reviewer: Masud (fixes the UI issues).

## What you need

- An Android phone with Chrome; an iPhone with Safari if anyone in the team has one; Chrome and Firefox on a laptop;
  a TV or projector for the lobby view, or a laptop at full screen (1920 px wide).
- **Easiest:** the live demo at https://ecosync.mahadihasantanmay.com/demo/ for dashboard, zones, reports, alerts,
  rules and check-in (no install).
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
| login | Log in | To run | To run | To run | To run | To run |
| signup | Create account | To run | To run | To run | To run | To run |
| dashboard | Switch a device ON/OFF; Play in the simulation panel | To run | To run | To run | To run | To run |
| zones | Add zone, then Cancel | To run | To run | To run | To run | To run |
| reports | Run savings comparison (Super Admin) | To run | To run | To run | To run | To run |
| alerts | Mark all read | To run | To run | To run | To run | To run |
| rules | Add rule, then Cancel (Super Admin) | To run | To run | To run | To run | To run |
| users | Approve or Deactivate (Super Admin) | To run | To run | To run | To run | To run |
| ecoboard | None (read-only); check the numbers show | To run | To run | To run | To run | To run |
| checkin | The check-in button | To run | To run | To run | To run | To run |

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
| Open `ecoboard.html` full screen on the TV or 1920 px laptop. Stand 3 m away: can you read every number and room name? | To run |
| Leave it untouched while the simulation plays on another screen. Do the numbers change by themselves within 1 minute? Write the time you saw the first change. | To run |

## QR check-in from a phone camera

| Step | Result |
|---|---|
| 1. Super Admin: Zones, open Room 302's **Check-in page** link and show its QR code on screen (or print it). | To run |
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

(Devices and browser versions used, cells not tested and why.)

## Summary for the report

1. _To fill: how many pages and devices were tested, and how many cells passed._
2. _To fill: the bugs found (keys) and which are fixed._
3. _To fill: the Eco Board at 3 m and its self-update, and the QR check-in from a phone camera._
