# Accessibility audit (SCRUM-81)

**Status: to run.** Nothing below has been measured yet. Owner: Nushrat. Reviewer: Mahadi.

## What you need

Chrome on a laptop and the app running locally (README "Setup on XAMPP (Windows)" or "Without Apache"), or a running
copy from Mahadi. Logins are in [demo-script.md](../demo-script.md). Lighthouse guide:
https://developer.chrome.com/docs/lighthouse/overview

## Step by step

1. Open each page: login, signup, dashboard, zones, reports, alerts, rules, users (as Super Admin), ecoboard, and
   checkin (with a token: Zones, Room 302, **Check-in page**).
2. **Lighthouse:** DevTools (F12), Lighthouse tab, tick only "Accessibility", Device "Mobile", **Analyze page load**.
   Write the score and every failed item. Save the report (⋮ menu, Save as HTML) as `docs/testing/a11y/<page>.html`,
   for example `docs/testing/a11y/dashboard.html`.
3. **Keyboard only** (don't touch the mouse): do the page's main task with Tab, Shift+Tab, Enter, Space and the
   arrow keys. Can you reach every button? Can you always see where the focus is? Write the answers.
4. **Zoom:** Ctrl and + until 200%. Is anything cut off or overlapping?
5. Fill in the table below.
6. Every problem gets a Jira Task with the label `bug` for the page's owner, with a screenshot, in the format of
   [CONTRIBUTING.md §8](../../CONTRIBUTING.md#logging-a-bug-found-in-testing). Put the key in the Problems column and
   add a row to the [bug log](bug-log.md). Not sure whether it is a problem? Log it as Minor; the owner decides.

Main task per page for step 3: login (log in), signup (create an account), dashboard (switch a device and press
Play), zones (add a zone, then cancel), reports (run the savings comparison), alerts (mark all read), rules (add a
rule, then cancel), users (approve a pending account), ecoboard (read the numbers; nothing to press), checkin (check
in to the room).

## Results

| Page | Lighthouse score | Keyboard OK? | Zoom 200% OK? | Problems (bug keys) |
|---|---|---|---|---|
| login | To run | To run | To run | To run |
| signup | To run | To run | To run | To run |
| dashboard | To run | To run | To run | To run |
| zones | To run | To run | To run | To run |
| reports | To run | To run | To run | To run |
| alerts | To run | To run | To run | To run |
| rules | To run | To run | To run | To run |
| users | To run | To run | To run | To run |
| ecoboard | To run | To run | To run | To run |
| checkin | To run | To run | To run | To run |

Saved Lighthouse reports go in [`a11y/`](a11y/), one HTML file per page.

## Notes

(Chrome version, the date of the run, anything that could not be tested.)

## Summary for the report

_To fill: the average Lighthouse score over the 10 pages, the 3 most common problems, and how many bugs were logged
and fixed._
