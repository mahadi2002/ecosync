# PRD: EcoSync showcase website

Version: 0.2 · Date: 2026-12-17 · Gate: G1 approved on 2026-12-17
Playbook: `site/PLAYBOOK.md` · Jira: SCRUM-66 (epic), SCRUM-67/68/69/70

## Problem and goal
EcoSync runs only on one laptop with XAMPP, so faculty and classmates can't see it outside a scheduled demo. The site lets anyone open one link, understand the project, try the real dashboard on a recorded day and see progress, all for free.

## Users
- **Faculty / examiner:** the idea, the design and proof that it works, in a few minutes, on any device.
- **Classmate / trial user:** a link that works on a phone, including the QR check-in page.
- **Team member presenting:** a working backup demo and a progress view.

## User stories and acceptance criteria

### US-1 Understand the project (Home)
As a faculty member, I want a short explanation of EcoSync so that I know what it does before the demo.
- Given I open `/`, then I see the problem, what EcoSync does, the 4 automation rules in one line each, the team names and roles, and links to Demo, How it works, Progress and Docs.
- Given a phone 360 px wide, then nothing scrolls sideways and text is readable without zooming.

### US-2 See the design (How it works)
As an examiner, I want the diagrams and rules so that I can judge the design.
- Given I open `/how-it-works.html`, then I see the use case, class and device state diagrams (from `docs/diagrams/`), the 4 rules with their priority order, and the safety rule (NFR-03).
- Given a diagram image fails to load, then its alt text describes it.

### US-3 Try the dashboard (Live demo)
As a visitor, I want to use the real dashboard on a simulated day so that I see how EcoSync reacts.
- Given I open `/demo/dashboard.html`, then the real dashboard loads as "Demo visitor" (Admin Operator) with no login, and a banner says "Demo: recorded simulation, changes stay in your browser and reset on reload".
- Given I press Play at 60x, then the clock, zone occupancy and the "Last scenario event" line follow the recorded UIU weekday, as in the app. Once the rule engine (SCRUM-26) is merged, the next build also shows rule decisions and the devices they change.
- Given I switch a normal device ON or OFF, then its state and the active load card change in my copy, the way the app allows it.
- Given I try to switch off a safety-critical device, then I see the app's own refusal message (NFR-03).
- Given I reload, then everything resets to the recording.

### US-4 Check in to a room (demo)
As a visitor, I want to try room check-in so that I see occupancy coming from a phone.
- Given I open a room's check-in link from the demo index (`/demo/checkin.html?token=<demo token>`), then I can check in and out.
- Given the dashboard is open in another tab of the same browser, then that room shows Occupied or Empty to match, within a second.
- Given a token that is not in the recording, then I see the app's message "This QR code is not valid. Scan the code on the room door again."

### US-5 See progress (Progress)
As a faculty member, I want to see what is done so that I can follow the project between reviews.
- Given I open `/progress.html`, then I see a summary (done, in progress, next, key dates), then "Work merged so far": each merged PR on `main` that names a SCRUM ticket, as one plain line, grouped by sprint, newest first, with its ticket keys linked to Jira, and the date the site was built.
- Given merged PRs with no `SCRUM-xx` in the title, then only their number is shown ("+N other merges"), not their titles.
- The page shows no links into the private repo and no token. (Jira links added by SCRUM-106.)

### US-6 Read the docs (Docs)
As a user, I want a short guide and the sensor API so that I can use EcoSync or connect a sensor without asking the team.
- Given I open `/docs.html`, then I see a guide for staff, the Super Admin and students checking in, and the reference for `POST api/readings.php` (key, payload, answers), taken from the app's code.
- The team's rehearsal script (`docs/demo-script.md`) is not published, and neither is the README (it holds the demo admin password and private links). (SCRUM-106)

### US-7 Stay current
As the team, we want the site rebuilt on every merge to `main` so that the demo and progress are never stale.
- Given a PR merges to `main`, when the workflow finishes, then the live site shows the new build date.
- Given the build fails (a test, a missing recording, a blocked file), then nothing is deployed and the previous site stays up.
- Given a PR is opened, then the site is built and its check passes or fails, but nothing is deployed.

## MVP vs later
| Story | MVP | Later |
|---|---|---|
| US-1 Home | yes | team photos |
| US-2 How it works | yes | |
| US-3 Live demo (dashboard, zones) | yes | rules, alerts, reports, Eco Board when their pages merge |
| US-4 QR check-in | yes | |
| US-5 Progress | yes | sprint burn-down |
| US-6 Docs | yes | user manual (SCRUM-61) |
| US-7 Auto rebuild | yes | per-PR preview URLs |
| Backup video (SCRUM-63) | | embedded on Home |

## Non-goals
- ~~No real login, accounts, passwords or user data on the site~~: lifted by CR-001. Real accounts and a public demo account (Operator, reset nightly).
- ~~No PHP, database or server online~~: lifted by CR-001 (approved 2026-12-18). The site becomes the live app on an Oracle Always Free VM; see `site/CR-001-live-app.md`.
- No Jira data, no analytics, no cookies, no trackers.
- No separate copy of the app's pages: the demo uses the files from `main`.
- No paid plan, add-on or domain.

## Success metrics
- Faculty can open the demo and play a full day on a phone with no help (checked in the peer trial, SCRUM-43).
- 0 console errors on every page (Playwright check on each build).
- Home page under 2 s to first content on a mid-range phone profile (Lighthouse, at SCRUM-70).
- Live site updated within 15 minutes of a merge to `main` (workflow time).
- $0 monthly cost (Cloudflare and GitHub dashboards at SCRUM-70).

## Likely to break
| Input or situation | Expected behavior | Story |
|---|---|---|
| Demo opened with JavaScript off | A message says the demo needs JavaScript; other pages still read fine | US-3 |
| Slow or lost network after load | The demo keeps playing (recording already loaded); a failed load shows the app's "Cannot reach the server" message | US-3 |
| Play pressed twice, or Step while playing | Same behavior as the app's simulation panel | US-3 |
| Many toggles, then reload | Resets to the recording; nothing is saved | US-3 |
| Unknown or long check-in token, non-English text in the URL | The app's invalid-QR message, no crash, nothing shown as HTML | US-4 |
| Check-in in one tab, dashboard in another | The dashboard updates through the `storage` event | US-4 |
| Diagrams not merged yet (PR #19) | The build fails with a clear message; the live site stays on the previous version | US-2, US-7 |
| GitHub API down or rate-limited during build | The build fails and the live site stays on the previous version | US-5, US-7 |
| A new page in `public/` calls an API the recording lacks | The build fails with the page and API named | US-7 |
| `.php`, `.env`, `.sql` or `config/` files in the output | The build fails | US-7 |

## Data and privacy
- Personal data collected: none. Recordings come from the seed data and the UIU scenario CSV on a throwaway test database.
- Shown publicly: team names and roles; merged PR titles and dates from a private repo (approved by Mahadi at G1); the app's client-side HTML/CSS/JS.
- Retention and deletion: each deploy replaces the last; Cloudflare keeps old versions for rollback.

## Open questions
1. (Answered at G1: yes.)
2. Team: names and roles only (my default), or photos? Full names as in the README ("Nushrat Shormi"), or as you want them shown?
3. Merge PRs #17/#18/#19 before SCRUM-67 so the diagrams and occupancy fix are on the site from the start?
