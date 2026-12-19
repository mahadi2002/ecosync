# Accessibility audit (SCRUM-81)

**Status: run on 19 December 2026.** It covers all 14 app pages: the 10 the ticket lists, plus Planner, Weekly summary,
Monthly report and Set up a place, which were added after the ticket was written. Done at Mahadi's request (owner: Nushrat; reviewer: Mahadi).

## How it was run

The run used `main` after Mahadi's SCRUM-110 to 112 merge (sites, floors and units, appliances, the set-up
wizard) with a fresh install of `database/schema.sql` and `database/seed.sql` on
MariaDB, served by `php -S 127.0.0.1:8090 -t public`. Protected pages were opened as the seeded Super Admin, and
Check-in used Room 302's token. The browser was Chrome 158 (headless), driven by Playwright. Three scripts in
[`tests/a11y/`](../../tests/a11y/README.md) repeat the run:

1. **Lighthouse 12.8** (`lighthouse-axe.mjs`): Accessibility only, device "Mobile", signed in. The reports are saved
   as [`a11y/<page>.html`](a11y/).
2. **axe-core 4.14 (WCAG 2.0, 2.1 and 2.2, A and AA)**, in three passes:
   - each page as it loads, in light theme;
   - with the forms open (Add zone and Add device on Zones, Add rule on Rules), and at every step of the set-up
     wizard;
   - in dark theme.

   A separate pass covered the states a page load does not show, in both themes:
   - a wrong login and an empty sign-up;
   - an empty form saved on Zones and on Rules;
   - the Planner result;
   - the Dashboard after a simulation step;
   - Users with pending and approved accounts;
   - Alerts with read alerts.
   - Dashboard, Zones and Rules signed in as the demo account, with its banner (checked before the SCRUM-110 to 112
     merge).
3. **Keyboard only** (`keyboard.js`): each page's main task with Tab, Shift+Tab, Enter and Space only, plus every Tab
   stop on the page checked for a visible focus change.
4. **Zoom 200%** (`zoom.js`): 1280×800 at 200% is a 640×400 CSS-pixel window. The script checks for sideways scroll,
   for text cut off by its box, and for text pushed off the screen. A person looked at the screenshots.

The results are in [`a11y/results.json`](a11y/results.json) (Lighthouse and axe) and
[`a11y/keyboard-results.json`](a11y/keyboard-results.json).

Main task per page for step 3:

| Page | Task |
|---|---|
| login | log in |
| signup | create an account |
| dashboard | switch a device and press Play, then Pause |
| zones | add a zone, then cancel |
| reports | run the savings comparison |
| alerts | mark all read |
| rules | add a rule, then cancel |
| planner | tick all rules and compare |
| users | approve a pending account |
| weekly | reach Print or save as PDF |
| monthly | reach Print or save as PDF |
| setup | set up a place with the sample flat and save it, through every step |
| ecoboard | read the numbers; nothing to press |
| checkin | check in to the room |

## Results

After the fixes below:

| Page | Lighthouse score | Keyboard OK? | Zoom 200% OK? | Problems (bug keys) |
|---|---|---|---|---|
| login | 100 | Yes (5 Tab stops) | Yes | none |
| signup | 100 | Yes (6) | Yes | none |
| dashboard | 100 | Yes (48) | Yes | SCRUM-116, fixed |
| zones | 100 | Yes (120) | Yes | SCRUM-117 and SCRUM-118, fixed |
| reports | 100 | Yes (14) | Yes | none |
| alerts | 100 | Yes (13) | Yes | SCRUM-119, fixed |
| rules | 100 | Yes (28) | Yes | SCRUM-117, fixed |
| planner | 100 | Yes (23) | Yes | none |
| users | 100 | Yes (13) | Yes | none |
| weekly | 100 | Yes (15) | Yes | none |
| monthly | 100 | Yes (15) | Yes | none |
| setup | 100 | Yes (15) | Yes | none |
| ecoboard | 100 | Yes (1: the theme button; a read-only lobby screen) | Yes | none |
| checkin | 100 | Yes (3) | Yes | none |

axe found no WCAG A or AA violations in any pass after the fixes, in either theme. Every Tab stop on every page
changes visibly when focused. The week picker on Weekly shows its outline and highlights the part being edited.

## Problems found and fixed

| Key | Page | Problem | Found by | Fix |
|---|---|---|---|---|
| SCRUM-116 | Dashboard | Switching a device with Space, or pressing Play, Step or a speed button, dropped keyboard focus to the top of the page. The control is disabled while its request runs, and the device list is redrawn afterwards (WCAG 2.4.3 Focus Order) | Keyboard pass | Focus goes back to the same switch or button once the request ends (`dashboard.js`, `simulation.js`) |
| SCRUM-117 | Zones, Rules | Cancel (and Save on Zones) closed the form and dropped focus to the top of the page (2.4.3) | Keyboard pass | Focus goes back to the button that opened the form, or to its Add button if that one was redrawn (`zones.js`, `rules.js`) |
| SCRUM-118 | Zones | In the devices table, the phone-only **Details** cell had no column header (Lighthouse `td-has-header`; weight 0, so the score stayed 100) | Lighthouse | A ninth header, "Details", for screen readers only, hidden on wide screens like its cells |
| SCRUM-119 | Alerts | Read alerts were faded to 70% opacity, which put their grey date and type text under 4.5:1 in light theme (WCAG 1.4.3; Lighthouse 96, 72 elements) | Lighthouse and axe, once alerts had been read | Read alerts keep full contrast; unread ones stand out by the bold message and the "Unread" label |

## Notes

- **No screen reader was used.** The checks above read the accessibility tree and the page's code, not speech.
  A person with NVDA (Windows) or TalkBack (Android) should do the login and check-in tasks once.
- **Not tested:** Lighthouse's "manual" items (logical tab order as a person sees it, offscreen content hidden,
  custom controls' names). The keyboard pass covers the first in part: the order follows the page from top to bottom.
- Real phones and Safari are SCRUM-71's job ([device-matrix.md](device-matrix.md)).
- The showcase site and online demo were audited separately in SCRUM-106 (axe WCAG 2.2 AA, one violation across 13
  pages, since fixed).

## Summary for the report

On 19 December 2026 all 14 app pages were audited with Lighthouse (Accessibility, Mobile), with axe-core for WCAG 2.2
A and AA in light and dark theme with forms open, with a keyboard-only pass of each page's main task, and at 200% zoom.
After the fixes, every page scores 100 in Lighthouse, axe finds no violations, every main task can be done by
keyboard with a visible focus indicator at every stop, and no page scrolls sideways or cuts off text at 200%. Four
Minor problems were found and fixed: SCRUM-116 to SCRUM-119.
- Two were keyboard focus lost after an action: the Dashboard switches and simulation buttons, and closing a form.
- One was a table cell without a header.
- One was a contrast failure on read alerts.

No screen reader was used. That and Safari on a real iPhone (SCRUM-71) remain to be done by a person.
