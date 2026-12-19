# Playbook: EcoSync showcase website

Date: 2026-12-17 · Status: approved (G1 and G2, 2026-12-17), building SCRUM-67 · Source of truth for the showcase site (SCRUM-66)

The EcoSync app itself is planned by `docs/` and the architecture PDF. This playbook covers only the public website in `site/`.

## Goal
Faculty, classmates and anyone with the link can open `ecosync.mahadihasantanmay.com`, understand what EcoSync does in two minutes, try the real dashboard in a demo, and see how far the project has got. No server and no cost.

## Users
- **Faculty and examiners** before or after a review: they need the idea, the design and evidence of progress without installing XAMPP.
- **Classmates and peer-trial users** (SCRUM-43): they need a link that works on a phone.
- **The team** during a presentation: a backup if the laptop demo fails, and a progress view to point at.
- Why they come back: the Progress page and the demo update on every merge to `main`.
- Problem today: the app only runs on one laptop with XAMPP (NFR-07), so nobody can see it outside the lab.

## Interview record
| # | Question | Answer (Mahadi) | Changes what |
|---|---|---|---|
| 1 | Host | Cloudflare (Pages or Workers static assets) | Deploy target, DNS |
| 2 | Showcase only, or a live app too? | Showcase website now; an app at `ecosync-app.` only if needed later | No PHP hosting, no database online |
| 3 | What the site shows | "All of that and some more"; demo mode for now, real backend later | Pages list, demo mode |
| 4 | Branch that deploys | `main` | Deploy trigger |
| 5 | Whose accounts and budget | Mahadi's; everything free | Free tiers only, G3 for each account or token |
| 6 | Subdomain | `ecosync.mahadihasantanmay.com` | DNS, one subdomain level (free Universal SSL) |
| 7 | Progress data | B, GitHub only, no Jira token | Progress page source |
| 8 | Where the site lives | This repo, under `site/` | Folder layout |
| 9 | Team section | Yes ("names and roles" or "photos" left blank) | Home page |
| 10 | Demo | A then B: recorded replay first, then a backup screen recording (SCRUM-63) | SCRUM-68 first, video later |

## Directions and decisions
| Direction | Trade-off |
|---|---|
| A. Static site + recorded demo (real pages, recorded API answers) | $0, nothing to keep running, fast. Writes (toggle, check-in) only change the visitor's own copy and reset on reload. |
| B. Static site + live PHP app on a free host (Render + TiDB) | Fully live, but sleeps after 15 min (about 1 min to wake), needs database changes for TiDB, two more accounts and real logins online. |
| C. Static site with screenshots only | Least work, but it shows nothing the slides don't. |

Pick: **A**, decided by Mahadi. B stays the "app" stage if it is ever needed.

**Defaults I filled in (reject any):**
1. **Team section: names and roles only**: Mahadi Hasan Tanmay (team lead and project architect, frontend and backend), Rohana Akter Nisha (backend), Masud Sarrowar (frontend and backend), Nushrat Shormi (testing and documentation). Roles confirmed by Mahadi on 2026-12-18. Photos only if you send them.
2. **Cloudflare Pages (Direct Upload).** First pick was Workers static assets; revised at SCRUM-70 (2026-12-18) to Pages: assets only, `_headers` and custom domain without a Worker script, one-click rollback. Both are free. **Confirmed: G3 approved by Mahadi on 2026-12-18 for Cloudflare Pages.**
3. **Build and deploy from GitHub Actions** with `wrangler deploy`, not Cloudflare's own Git build. The recorder needs PHP + MariaDB, which the Actions runner has like CI, and Cloudflare's build image does not. This needs one Cloudflare API token as a GitHub secret (G3).
4. **Progress data from the GitHub REST API at build time**, with the Action's built-in `GITHUB_TOKEN`. No new token. The page is plain HTML, so no token reaches the browser.
5. **The demo is the real `public/*.html` and `assets/js` from `main`**, copied at build time with `api.js` replaced by `demo-api.js`. No second copy of the pages to keep in sync.
6. **The visitor is a "Demo visitor" Admin Operator** (changed at G2 from Super Admin, so the app's safety refusal shows). There is no login page on the site.
7. **The recording keeps only the minutes where something changed** (about 20–50 entries today, under 300 kB). The simulation panel plays them at 1x/10x/60x.

**Decisions:** 2026-12-17, the ten answers above, Mahadi. 2026-12-17: **G1 approved** by Mahadi ("Approve G1"), including the defaults above and publishing the app's client files and merged PR titles.

## Scope
- **MVP:** Home (problem, what it does, team), How it works (diagrams, state machine, 4 rules), Live demo (dashboard, zones, check-in on recorded data), Progress (merged work by SCRUM ticket), Docs (demo script). Deployed on the subdomain, rebuilt on every merge to `main`.
- **Later:** QR codes on How it works (needs a build-time QR generator), rules, alerts, reports and Eco Board pages in the demo once SCRUM-28/34/38/39 merge (they join automatically when their pages land in `public/`); photos; the backup video embedded (SCRUM-63); a live app at `ecosync-app.` (direction B).
- **Not in scope:** real logins, real user data, any server or database online, Jira data, analytics or cookies, paid anything.
- **Weak points and risks:**
  - **The repo is private.** Publishing the site makes the app's HTML/CSS/JS public (no PHP, SQL or `.env`), and the Progress page shows merged PR titles and dates. Links to GitHub would 404 for visitors, so the page shows no links into the repo. Approved at G1.
  - **PRs #17/#18/#19 are not merged yet.** The diagrams (SCRUM-14) and the occupancy fix (SCRUM-24) reach the site only after they merge.
  - **Demo honesty.** Every demo page shows a banner: "Demo: recorded simulation, changes reset on reload".
  - **Leaking build files.** The build copies an allowlist of files only, and a check fails the build if any `.php`, `.env`, `.sql` or `config/` file is in the output.
  - **The demo drifts from the app.** It is rebuilt from `main` on every merge, and the build fails if a page calls an API the recording does not have.

## Plan
Links: `site/PRD.md`. `site/ARCHITECTURE.md`, `site/ESSENTIALS.md`. Stages, each ending in something you can open:
1. **SCRUM-67 Skeleton:** `site/src/` pages Home, How it works, Docs and a build script that writes `site/dist/` · check: `php -S 127.0.0.1:8098 -t site/dist` and a Playwright run that opens every page with no console errors and no broken links.
2. **SCRUM-68 Recorder + demo:** `site/recorder/record.php` (runs the real SimulationEngine on a test database, saves JSON), `site/src/demo/demo-api.js`, the build step that copies `public/` pages · check: a Playwright run that plays a full day at 60x, toggles a device, sees the safety block, checks in a room, with no console errors; plus a test that every API the pages call is in the recording.
3. **SCRUM-69 Progress:** `site/recorder/progress.php` reads merged PRs and commits on `main` and groups them by `SCRUM-xx` · check: a unit test on sample API JSON and the page renders.
4. **Workflow:** `.github/workflows/site.yml` builds on every PR (artifact only) and builds and deploys on `main` · check: a green run on the PR. The deploy step stays off until G3.
5. **SCRUM-70 Deploy:** Cloudflare project and token (**G3**), preview smoke test, then the subdomain (**G4**) · check: the main flow on the live URL.

## Task split
Roles active: frontend (static pages), devops (build script, later the workflow), appsec (build leak checks, CSP). Not active: backend (no server), sre (no uptime target; static CDN).

| Task | Files (owned by this agent only) | Model | Check command | Status |
|---|---|---|---|---|
| 67a build script + tests | `site/build.php`, `site/SiteBuilder.php`, `site/tests/`, `tests/Site/`, `phpunit.xml`, `composer.json`, `.gitignore` | Sonnet (leak checks are security-relevant) | `vendor/bin/phpunit --testsuite Site` and `node site/tests/smoke.mjs <url> <dist>` | done |
| 67b pages and style | `site/src/**` | Haiku (LOW: static HTML/CSS) | opened by the smoke test, 0 console errors, no broken links | done |
| 68 recorder + demo-api | `site/recorder/`, `site/demo-data/`, `site/src/demo/assets/`, `site/SiteBuilder.php`, `site/tests/demo.mjs`, `tests/Site/` | Sonnet | `vendor/bin/phpunit --testsuite Site` and `node site/tests/demo.mjs <url>` | done |
| 69 progress | `site/recorder/progress.php`, `site/src/progress.html` | Haiku | `vendor/bin/phpunit --testsuite Site` | done |
| 70 workflow + deploy runbook | `.github/workflows/site.yml`, `site/DEPLOY.md` | Sonnet | `actionlint`; local run of the build steps | prepared 2026-12-18; **G3 approved 2026-12-18**; owner setup (DEPLOY.md steps 1-6) and preview next; waiting for G4 (production + domain) |

Interface between 67a and 67b: `docs.html` holds `<!-- DOCS:demo-script -->` once, which the build replaces; diagrams are `img/use-case.png` and `img/class-diagram.png`; `progress.html` and `demo/index.html` are "coming soon" stubs until 68/69.

Research and review: Opus. Fixes go back to the same agent; after two failed fixes, Opus takes the task over.

## Deploy and rollback
- Host: Cloudflare Pages (Direct Upload), URL `https://ecosync.mahadihasantanmay.com`. GitHub secrets (names only): `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ACCOUNT_ID`.
- Rollback: "Rollback to this deployment" in the Pages dashboard, or revert on `main`, or re-run an older Site workflow (artifacts kept 14 days). See `site/DEPLOY.md`.
- Triggers: a page is blank or 404, the demo throws console errors, or any file that is not in the allowlist is served.

## Progress
- Done: G1 approved; ARCHITECTURE.md and ESSENTIALS.md drafted.
- Done: plan critique by a fresh Opus reviewer; 15 findings, 14 applied, 1 shortened (see ARCHITECTURE.md).
- 2026-12-17: **G2 approved** by Mahadi ("Approve G2").
- 2026-12-17: SCRUM-67 done on `feat/site-skeleton`. Checks: Site suite 61 OK, Unit 75 OK; real build (with the PR #19 diagrams) exit 0; smoke test 10/10 (5 pages at 390 and 1280 px), 0 console errors. Three Opus reviews; the last approved. Regression proofs: leak check, output guard (`..` bypass needs both guards removed to fail), deploy-token blanking, demo-login redaction.
- Accepted trade-offs: diagrams are 1.3 MB PNGs (compress later); the build fails until PR #19 merges (by design); `composer.lock` stays ignored like the rest of the repo.
- Next step: SCRUM-68 (recorder + demo-api).

## Change log
- 2026-12-17: playbook and PRD drafted from Mahadi's answers.
- 2026-12-17: G1 approved. Architecture and essentials drafted for G2.
- 2026-12-17: plan critique applied. Demo user is Admin Operator; changes-only recording; README not published; progress from merged PRs only; QR codes moved to later; US-3/4/5/6 reworded (no rules until SCRUM-26).
- 2026-12-17: G2 approved; task split for SCRUM-67 added.
- 2026-12-17: SCRUM-67 built. Review fixes: the build only writes to site/dist inside the repo, refuses symlinks, scans every file and URL, redacts all demo logins in docs, and never prints the deploy token.
- 2026-12-17: SCRUM-68 built. Demo QR token is `demo` + zone id zero-padded to 32 characters (letters and digits only: the app's check-in regex refuses `-`). Sample weather and carbon are recorded as STALE (`ok = 0`) so the dashboard says "last known values" and no spurious change appears at minute 11. Recording committed in `site/demo-data/`; `demo-api.js` lives in `site/src/demo/assets/`.
- 2026-12-18: SCRUM-70 prepared (no account, token or deploy). `site.yml` builds and tests on PR, deploys to Cloudflare Pages (Direct Upload, `wrangler@4.176.0`) from `main` behind the `production` environment; Actions pinned to SHAs. Setup steps and rollback are in `site/DEPLOY.md`. ARCHITECTURE.md ADR-2, ESSENTIALS and this playbook now say Pages (was Workers static assets); other differences: path filters per the task brief, deploy gated by an environment instead of a secrets check. Pages free limits could not be verified online.
- 2026-12-18: **G3 approved** (Mahadi, in chat): Cloudflare Pages project and API token on his account. site.yml gains a `target` input (preview/production) so the first deploy is a preview URL for the G4 smoke test; DEPLOY.md adds the custom domain only after G4.
- 2026-12-18: demo adds Reports, Alerts and Rules. Recorder writes `extras.json` (rules, alerts, activity, savings after one run); demo-api answers their GETs, refuses writes with 403 except alert mark-read (in memory); Chart.js is copied with its licence to `demo/assets/lib/`.
- 2026-12-18: team roles corrected everywhere (site, README, report, CONTRIBUTING) as confirmed by Mahadi; site review fixes (CTA contrast, landmarks, phone layouts, stale facts).
- 2026-12-18: **CR-001 approved (G2)** by Mahadi, with the "grid to home" redesign: the site becomes the live, fully working app at `ecosync.mahadihasantanmay.com` on an Oracle Always Free VM (Caddy, PHP-FPM, MariaDB, Mosquitto, cron), sensor data over HTTPS with device keys plus MQTT, the simulated day for devices without a sensor, and a demo Operator account reset nightly. The Pages site stays as the fallback. Pending: G3 (Oracle account, Mahadi only) and G4 (DNS switch). Details and tickets: `site/CR-001-live-app.md`.
- 2026-12-19: **CR-001 amended: no live server.** Oracle Always Free had no capacity in Mumbai (A1.Flex and E2.1.Micro both "Out of capacity"), and Mahadi chose to skip a live server rather than pay or keep a laptop online. `ecosync.mahadihasantanmay.com` stays the static Pages site with the recorded demo. The live-mode, sensor, MQTT and demo-account code stays in the app (built and tested; runs on the laptop for the demo). The server kit in `deploy/` and `site/SERVER.md` is kept, unused, for anyone who hosts it later.
- 2026-12-19: site review 3 (SCRUM-106). One story everywhere: no live server, the app runs on the team laptop (MariaDB), the online demo replays a recorded day; the live-app feature card shows "Runs locally". Docs is now a user guide plus the sensor API reference written into `site/src/docs.html`; the rehearsal script `docs/demo-script.md` stays in the repo and is no longer built into the site, so the build no longer needs league/commonmark. The comparison table's rows say "ready to use", Home Assistant's cells are corrected and sources are linked. The architecture, rules and roles moved from Home to How it works, which also shows the ER and device-state diagrams with a full-size viewer. Project status is grouped by sprint (`site/src/schedule.json`), one plain line per change, ticket keys link to Jira, with a summary on top. The build adds icons, canonical links, social preview tags and demo page descriptions to every page, and writes `sitemap.xml`.
