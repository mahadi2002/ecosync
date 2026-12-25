# Architecture: EcoSync showcase website

Date: 2026-12-17 · Gate: G2 approved on 2026-12-17 · Playbook: `site/PLAYBOOK.md` · Short version: `site/ESSENTIALS.md`

## Components and data flow

```mermaid
flowchart LR
  subgraph GH["GitHub Actions (site.yml), on PR and on push to main"]
    DB[(MariaDB 10.11\nthrowaway)]
    REC["recorder/record.php\nreal SimulationEngine + services"]
    PROG["recorder/progress.php\nGitHub REST, GITHUB_TOKEN"]
    BUILD["build.php\nallowlist copy + checks"]
    REC <--> DB
    REC -->|recording/*.json| BUILD
    PROG -->|progress.json| BUILD
    SRC["site/src/*.html, css, js"] --> BUILD
    APP["public/*.html + assets/ from main"] --> BUILD
  end
  BUILD -->|site/dist/| DEPLOY["wrangler pages deploy\n(main only, after G3 + production approval)"]
  DEPLOY --> CF["Cloudflare Pages (Direct Upload)\necosync.mahadihasantanmay.com"]
  CF --> V["Visitor browser\ndemo-api.js serves the recording"]
```

Nothing runs on a server. Every page is a static file. The only moving part online is the visitor's browser.

## Folder layout

```
site/
  PLAYBOOK.md PRD.md ARCHITECTURE.md ESSENTIALS.md
  src/                  index.html, how-it-works.html, progress.html, docs.html, faq.html, 404.html, demo/index.html, site.css, site.js,
                        features.json, schedule.json, icons, og-image.png, site.webmanifest, robots.txt
  src/demo/assets/demo-api.js  stand-in for public/assets/js/api.js
  recorder/record.php   writes recording/*.json from a fresh database
  recorder/progress.php writes progress.json from the GitHub API
  build.php             writes dist/ and fails on any check
  tests/                PHPUnit for recorder, progress and build; Playwright smoke test
  dist/                 build output (git-ignored)
```

## What the demo can show today
The engine is wired with `NoRules` until SCRUM-26 lands (`src/Simulation/SimulationEngineFactory.php:9`). Scenario rows only log readings and occupancy, so on the recorded day **devices, active load and KPIs do not change by themselves**. What moves: the clock, zone occupancy, the "Last scenario event" line, and anything the visitor toggles or checks in. When SCRUM-26 swaps in the RuleEngine, the next build records rule decisions and device changes with no change to the site.

## Recording (SCRUM-68)

`record.php` runs on a fresh database loaded with `schema.sql`, the migrations and `seed.sql`, the same as CI. It calls the app's own classes with a fixed clock. No HTTP, no network and no copy of the logic.

1. **Setup:**
   - Set each zone's `qr_token` to a fixed demo token: `demo` + the zone id zero-padded to 32 characters in all (`demo0000000000000000000000000001`). Letters and digits only, because `OccupancyService` accepts nothing else (a `-` would be refused as BAD_TOKEN). Links stay the same across builds and never match the lab laptop's real tokens. `created_at` is also fixed, so two runs give the same bytes.
   - Load `scenarios/fallback-external.json` into `external_cache` as **STALE** sample data (`ok = 0`, fetched at the file's `recorded_at`). The dashboard shows "APIs: last known values" with the sample's time. A LIVE row would turn STALE after 10 simulated minutes and add a spurious change.
   - Call `reset()`, then `setSpeed(60)` (the seed speed is 1).
2. **Record changes only:** step one simulated minute at a time through the day. Save an entry to `timeline.json` only when something changed: `events` or `rule_decisions` not empty, or the dashboard/zones/devices answers differ from the last saved ones (compared with `generated_at` removed). Each entry holds the minute, the tick state (clock, occupancy, events, rule decisions) and the three answers. demo-api uses the **last entry at or before** the visitor's minute. With today's 49 scenario rows that is about 20–50 entries. Every entry stays under 300 kB in total.
3. **`refusals.json`:** run `DeviceToggleService::checkManualChange()` for every from × to × safety-critical × category as an Admin Operator (role `ADMIN`), keyed `FROM>TO|safety(0/1)|CATEGORY` (e.g. `ON>OFF|1|IT_LOAD`), storing `null` or `{ status, message }` from the exception. `from = to` is `null` (the app answers "already in that state" before checking). The category is passed only if the method takes it (a branch adds a 5th parameter); the key keeps it either way (403 for the safety rule, 409 for moves that aren't allowed). Toggle answers also return `override_until` = visitor time + 1 hour, as the app does.
4. **`checkin.json`:** `{ tokens: { <demo token>: <zone name> }, bad_token: { status: 404, message } }`, the message from `OccupancyService::BAD_TOKEN`.
5. **Committed copy:** `record.php --out=site/demo-data` writes the four files (`extras.json` holds rules, alerts, activity and the savings answer); they are committed and the build copies them to `dist/demo/data/`. The build fails if one is missing, is not JSON or contains an `@`.

## demo-api.js contract

`demo-api.js` mirrors **all members** of `Api` in `public/assets/js/api.js`: `session`, `me`, `get`, `post`, `put`, `patch`, `delete`. Errors are thrown the same way (`Error` with `.message` and `.status`).

| Call from the pages | Demo answer |
|---|---|
| `session` | `{ user: Demo visitor, ADMIN_OPERATOR, csrf_token: "demo", super_admin_exists: true }` |
| `me` | the same user (never redirects) |
| GET `simulation/control.php` | the visitor's clock: starts at 00:00, paused, speed 60 |
| POST `simulation/control.php` play, pause, speed, step, reset | the `SimulationEngine` rules (speeds 1/10/60, step 1–240, the same validation messages), applied to an in-memory clock |
| POST `simulation/tick.php` | clock += real seconds × speed (same cap as the engine); returns the state at that minute, merging `events` and `rule_decisions` from the minutes passed, with the visitor's check-ins laid over `occupancy` by zone name |
| GET `dashboard.php`, `zones.php`, `devices.php` | the entry at or before the visitor's minute, with the visitor's toggles and check-ins laid on top; `generated_at` set from the visitor's clock; active load recomputed with a JS copy of `activeLoadWatts` (5 lines, parity test) |
| POST `devices/toggle.php` | `refusals.json` decides: a refusal returns its own status and message; an allowed move changes the visitor's copy and returns the device with `override_until` |
| GET/POST `occupancy.php?token=` | `checkin.json`; check-in state stored in `localStorage`; the dashboard listens to the `storage` event, so another tab updates too |
| zones/devices POST, PUT, DELETE | 403 "Not available in the demo" |
| auth `signup`, `login`, `logout`, `demo` (SCRUM-127) | accounts in `localStorage` (`ecosync-demo-accounts`, a SHA-256 of the password, never the password); approved at once; `ecosync-demo-session` holds who is logged in; nobody logged in = the demo account |
| GET/POST `setup.php`, GET `appliances.php`, GET `sites.php` (SCRUM-127) | `SetupService`'s checks in JS; options and catalogue from `data/setup.json`, which the build writes from the app's classes; the place is kept in `localStorage` (`ecosync-demo-places`) and its rooms join the dashboard, Zones and the device list |
| `schedules.php`, `after-hours.php`, `solar.php`, PATCH `sites.php` (SCRUM-128) | `ScheduleService`, `AfterHoursService` and `SolarService` rules on the visitor's clock; schedules and settings in `localStorage`; dawn 06:34 and dusk 17:17 (the app's `SunTimes` for the recorded day); in the demo the visitor may change the pilot floor's settings too |
| GET `reports/monthly.php`, `reports/yearly.php`, the Eco Board's `api/public/ecoboard.php` (SCRUM-128) | built from the recorded day: its energy counted like `kwhOfDay` (one reading per ON device per minute), so the month equals the dashboard's day; the page says so; the Eco Board follows the dashboard's published minute |
| anything else | 404 plus `console.error`; the Playwright test fails on any console error |

Visitor changes last until reset, reload or the next recorded change to the same device. The banner says changes are local and reset on reload.

## Build (`build.php`)

1. Copy `site/src/` into `dist/`.
2. **Copy the app pages** from an allowlist (`dashboard.html`, `zones.html`, `checkin.html`, `reports.html`, `planner.html`, `alerts.html`, `rules.html`, and since SCRUM-127/128 `login.html`, `signup.html`, `setup.html`, `monthly.html`, `yearly.html`, `ecoboard.html`) into `dist/demo/`, with only the scripts and style sheets those pages name (never `api.js`, `login.js`, `signup.js` or `users.js`). Vendored libraries are copied only from an allowlist (Chart.js, with its licence) into `assets/lib/`, because the output check refuses a `vendor` folder.
   - Swap the `api.js` script tag for `assets/demo-api.js` (from `site/src/demo/assets/`, next to `demo.css` for the banner; CSP forbids inline style).
   - Insert a static banner (`role="note"`, no script), one line on a phone (SCRUM-105).
   - Reword the empty states for the replayed day (`DEMO_TEXTS`: the feed's "No activity yet", the carbon-saved KPI's `data-empty`), drop `#weekly-note` (the weekly report is not in the demo), and list the rooms of `checkin.json` as links on the check-in page.
   - Point the brand link (`./`) at `../`, drop the `href` of the hidden `users.html` link (the page script still needs the element), and turn Logout into a link to `../` labelled "Leave demo" (it keeps `id="logout"`; the page's click handler then gets the demo's 403 and the link navigates).
   - A page on the allowlist that doesn't exist yet is skipped.
3. Copy `site/demo-data/` into `dist/demo/data/`, `progress.json` into `dist/`, and `docs/diagrams/*.png` into `dist/img/`.
   - The build **fails with a clear message** if the diagrams are missing (they arrive with PR #19).
4. **Docs:** `site/src/docs.html` is a hand-written user guide and sensor API reference, copied as it is (SCRUM-106). Nothing from `docs/` is rendered: the rehearsal script `docs/demo-script.md` is internal, and the README holds the demo admin password and links to the private repo.
4a. **Head tags (SCRUM-106):** every page gets the favicon, apple-touch icon, manifest and theme colour; every page with a title and a description gets Open Graph and Twitter card tags (image `og-image.png`, 1200×630); indexable pages get a canonical link on `https://ecosync.mahadihasantanmay.com` (Pages serves `x.html` as `/x`). Demo copies of app pages get a description from `DEMO_DESCRIPTIONS`; the app's own pages are not changed. `sitemap.xml` lists the site's own pages. A canonical link is the only absolute URL allowed outside an `<a>`, and it must name this site and a page in the build.
5. **Fail the build if `dist/` contains:**
   - a `.php`, `.sql`, `.env`, `.git`, `config/` or `vendor/` path;
   - the strings `superadmin@` or `EcoSync@2026`;
   - a link to `github.com/mahadi2002/ecosync`;
   - a token pattern (`ghp_`, `ghs_`, `github_pat_`, the Cloudflare token);
   - an `<a href>` to a missing file;
   - an `Api.<member>('api/...')` call in a copied page's JS that demo-api doesn't answer.
6. **Write `_headers`:**
   - CSP `default-src 'self'; img-src 'self' data:; frame-ancestors 'none'`
   - `X-Content-Type-Options: nosniff`
   - `Referrer-Policy: no-referrer`
   - `Strict-Transport-Security: max-age=31536000` (SCRUM-106: HSTS from the site itself, no dashboard setting needed)
   - `X-Frame-Options: DENY` (SCRUM-103: the same as the CSP's `frame-ancestors 'none'`, for browsers that ignore it)
   - `Permissions-Policy: accelerometer=(), camera=(), geolocation=(), gyroscope=(), magnetometer=(), microphone=(), payment=(), usb=()` (SCRUM-103: the site uses none of these; the QR check-in uses the phone's own camera app, not the page)

   Cloudflare Pages reads `_headers` (⚠ to confirm on the first preview deploy); if it's missing, the fallback is a `<meta>` CSP.

## Progress (SCRUM-69)

- `progress.php` reads `GET /repos/{repo}/pulls?state=closed&base=main`: 100 per page, at most 5 pages, using the Action's `GITHUB_TOKEN`, and keeping **only PRs with `merged_at`**. It doesn't read commits, because they carry trailers, emails and branch names.
- For each PR it keeps the first line of the title, with emails and URLs removed by regex, plus the merge date.
- It groups PRs by `SCRUM-\d+`. PRs with no key are only **counted** ("+N other merges"); their titles aren't shown.
- It writes `{ built_at, tickets: [{ key, last_merged, titles: [...] }], other_count, merges: [...] }`.
- The build renders it with escaping only, never raw HTML, and no links to GitHub. Since SCRUM-106: a summary on top (pull requests merged, features working, in progress and next from `features.json`, key dates from `site/src/schedule.json`), merges grouped by the sprint they were merged in (the last sprint that started before the merge), each as one plain line with its conventional-commit prefix and "(SCRUM-…)" note removed, and each key linked to `https://ecosync-se262.atlassian.net/browse/<key>` (the Jira project may ask for a login).

## Workflow (`.github/workflows/site.yml`)

- **Triggers:**
  - `pull_request`: build and test, then upload `dist/` as an artifact.
  - `push` to `main`: build, test, deploy.
  - Both only when `public/`, `src/`, `site/`, `docs/`, `database/` or `scenarios/` change, to save Actions minutes.
- **Permissions:** `contents: read`, `pull-requests: read`.
- **Deploy job:** runs only on `main` and only when the secrets exist. It uses `cloudflare/wrangler-action` pinned to a commit SHA. It stays off until G3. It deploys assets only, with no Worker script.
- **No git tags:** the workflow run log and Cloudflare's version list identify each deploy.
- `concurrency: site-deploy` stops two deploys from overlapping.

## ADR-1 Recorded demo instead of a live backend
- **Context:** free PHP + MySQL hosting means sleep after idle, card checks or database changes (hosting research, 2026-12-17).
- **Decision:** record the real engine's output on every build and replay it in the browser.
- **Trade-off:** writes stay in the visitor's browser, and what isn't recorded can't be shown. Until SCRUM-26 merges, the recording shows occupancy and scenario events, not automation.
- **Revisit:** if faculty need a shared live state (direction B: Render + TiDB).

## ADR-2 Cloudflare Pages (Direct Upload), deployed from GitHub Actions
- **Context:** DNS is already on Cloudflare. The recorder needs PHP and MariaDB, which the Actions runner has.
- **Options:**
  - Pages with Git integration: can't run the recorder.
  - Pages via wrangler.
  - Workers static assets via wrangler.
- **Decision (revised 2026-12-18, SCRUM-70):** Pages via `wrangler pages deploy` (Direct Upload). The site is assets only, Pages serves `_headers` and custom domains without a Worker script, and a rollback is one click in the dashboard. Workers static assets stays the alternative. Confirmed by the owner at G3.
- **Trade-off:** one Cloudflare API token stored as a GitHub secret (G3). No Cloudflare preview URL per PR; the PR artifact takes that role.

## ADR-3 Progress from GitHub, not Jira
- **Decision:** Mahadi chose GitHub as the source; there is no Jira token.
- **Trade-off:** tickets without merged work don't appear. The page title says "Work merged so far".

## Demo user: Admin Operator, not Super Admin
As Super Admin, the manual safety refusal never fires (`DeviceToggleService.php:60`). As Admin Operator, a visitor who switches off a safety-critical device gets the app's real 403 message, which shows NFR-03 in action. The only things an Admin Operator can't see are the users page and zone/device delete, which the demo blocks anyway.

## Threat model (STRIDE, short)
| Threat | Handling |
|---|---|
| Spoofing: a look-alike login | No login page is copied; the banner states demo mode |
| Tampering: a fork PR, or a changed third-party Action | Deploy only on `push` to `main`; PR jobs get no secrets; Actions pinned to SHAs |
| Information disclosure: PHP, `.env`, SQL, credentials, real QR tokens, tokens or private links in `dist/` | Allowlist copy, fixed demo tokens, README not published, build fails on the patterns in Build step 5 |
| Information disclosure: private PR text | Merged PR titles only, first line, emails and URLs removed, untagged titles only counted |
| Denial of service | Static files on Cloudflare's CDN; no origin |
| Elevation of privilege: XSS through titles | Escaped rendering, no Markdown rendered at all (SCRUM-106), CSP without inline script |

## Cost
| | Expected (≈50 visitors/day) | 10x |
|---|---|---|
| Cloudflare Pages (free plan) | $0 (static requests free; ⚠ limits to re-check before G3, see site/DEPLOY.md) | $0 |
| GitHub Actions, private repo | $0 within the free minutes (⚠ 2,000/month, checked at SCRUM-70). CI runs 3 jobs per PR and per push, and the site adds about 4 min per run; with path filters, about 60 merges/month ≈ 500–700 min in total | builds scale with merges, not visitors |
| Domain | already owned | — |

## What breaks first
1. **Actions minutes**, if PRs and pushes become frequent (CI + site). Fix: path filters, build on `main` only.
2. **Recording drift:** a new page or API call that demo-api doesn't know fails the build (by design).
3. **Missing diagrams:** the build fails until PR #19 merges.

## Plan critique (independent review, 2026-12-17)
Applied:
1. No rules yet (`NoRules`): US-3 reworded, recording simplified.
2. Copied pages link to `./`, `users.html` and `login.html`: links rewritten at build, demo index page added.
3. Check-in uses `?token=` and `BAD_TOKEN`: fixed.
4. `sessionStorage` is per tab: switched to `localStorage` plus the `storage` event; US-4 is now a same-device link, not a cross-device QR code.
5. Check-ins must also change the tick's `occupancy` map: added to the contract.
6. Refusals are 403 or 409 and never fire for Super Admin: status recorded, demo user is Admin Operator, `override_until` returned.
7. `generated_at` broke the dedupe: removed before comparing, fixed clock.
8. "Fallback" is not a dashboard status: `external_cache` seeded from the fallback JSON and labelled sample data.
9. `delete` and the full session shape were missing: all 7 members mirrored; the API check uses `Api.<member>` calls.
10. The README holds demo credentials and private links: not published; the build fails on them.
11. 1,440-row recording was overkill: changes-only timeline.
12. Deploy tags needed write permission: tags dropped; progress uses PRs only; CommonMark instead of a hand-written converter.
13. Commit trailers and untagged titles could leak: commits dropped, untagged titles only counted, emails and URLs removed.
14. Empty diagrams, QR generator, random tokens, seed speed: build fails clearly on missing diagrams, QR codes dropped from the MVP, fixed demo tokens, `setSpeed(60)`.
15. Minutes estimate left out CI; `_headers` and free-tier claims unverified: estimate redone with path filters; both marked ⚠ for SCRUM-70; banner uses `role="note"`.

Rejected: "drop the STRIDE table". build-studio requires a short threat model, so it was shortened instead.
