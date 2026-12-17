# PRD: EcoSync showcase website

Version: 0.1 · Date: 2026-12-17 · Gate: G1 pending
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
As a visitor, I want to use the real dashboard on a simulated day so that I can see automation work.
- Given I open `/demo/dashboard.html`, then the real dashboard loads as "Demo visitor" (Super Admin) with no login, and a banner says "Demo: recorded simulation, changes reset on reload".
- Given I press Play at 60x, then the clock, KPI cards, banner, zone occupancy and devices follow the recorded day, and the panel shows the last scenario event, as in the app.
- Given I switch a normal device ON/OFF, then its state changes in my copy, the same way the app allows it.
- Given I try a change the app refuses (for example an automatic switch-off of a safety-critical device), then I see the same refusal message as the app.
- Given I reload, then everything resets to the recording.

### US-4 Check in to a room (demo QR)
As a classmate on a phone, I want to try QR check-in so that I see occupancy come from a phone.
- Given I open `/demo/checkin.html?zone=<token>` from a QR code on the How it works page, then I can check in and out.
- Given I then open the dashboard in the same browser, then that room shows Occupied or Empty to match.
- Given a token that is not in the recording, then I see the app's "room not found" message.

### US-5 See progress (Progress)
As a faculty member, I want to see what is done so that I can follow the project between reviews.
- Given I open `/progress.html`, then I see each SCRUM ticket mentioned in merged PRs or commits on `main`, with the latest merge date, newest first, and the date the site was built.
- Given a merge with no `SCRUM-xx` in its title or message, then it appears under "Other".
- The page shows no links into the private repo and no token.

### US-6 Read the docs (Docs)
As a team member, I want the demo script and README on the site so that I can read them on my phone before presenting.
- Given I open `/docs.html`, then I see the demo script and README rendered as HTML, from the same files on `main`.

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
- No real login, accounts, passwords or user data on the site.
- No PHP, database or server online (that is the later "app" stage).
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
| Unknown or long check-in token, non-English text in the URL | "Room not found", no crash, nothing shown as HTML | US-4 |
| GitHub API down or rate-limited during build | The build fails and the live site stays on the previous version | US-5, US-7 |
| A new page in `public/` calls an API the recording lacks | The build fails with the page and API named | US-7 |
| `.php`, `.env`, `.sql` or `config/` files in the output | The build fails | US-7 |

## Data and privacy
- Personal data collected: none. Recordings come from the seed data and the UIU scenario CSV on a throwaway test database.
- Shown publicly: team names and roles; merged PR titles and dates from a private repo (needs Mahadi's OK at G1); the app's client-side HTML/CSS/JS.
- Retention and deletion: each deploy replaces the last; Cloudflare keeps old versions for rollback.

## Open questions (G1)
1. The repo is private. Is it OK that the site makes the app's HTML/CSS/JS public and shows merged PR titles on the Progress page?
2. Team: names and roles only (my default), or photos? Full names as in the README ("Nushrat Shormi"), or as you want them shown?
3. Merge PRs #17/#18/#19 before SCRUM-67 so the diagrams and occupancy fix are on the site from the start?
