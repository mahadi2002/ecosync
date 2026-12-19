# Essentials: EcoSync showcase website

## Product
A static public site at ecosync.mahadihasantanmay.com: what EcoSync is, its design, a demo on a recorded day, and progress. Details: `site/PRD.md`.

## Stack
- Pages: plain HTML, CSS, vanilla JS (same as the app); no framework, no bundler
- Build and recorder: PHP 8.1+ CLI using the app's own classes (`vendor/autoload.php`), MariaDB 10.11 in the Action
- Docs: a hand-written user guide and sensor API reference in `site/src/docs.html` (the rehearsal script `docs/demo-script.md` is never published)
- Tests: PHPUnit 10.5 (recorder, build); Playwright (smoke test, preinstalled Chromium)
- Host: Cloudflare Pages (Direct Upload) via `wrangler pages deploy` from GitHub Actions (after G3)

## Data
- `site/demo-data/timeline.json`: only minutes where something changed: tick state (clock, occupancy, events, rule decisions) + dashboard, zones, devices answers; demo-api uses the last entry at or before the visitor's minute
- `site/demo-data/refusals.json`: manual change as Admin Operator → null or { status, message }
- `site/demo-data/checkin.json`: fixed demo tokens → zone names, plus the BAD_TOKEN message
- `site/demo-data/extras.json`: rules list, the day's alerts and activity (by sim_time), and the savings answer after one run; demo-api shows alerts/activity as the clock reaches them (other pages use the minute the dashboard last published, or the whole day), never API_DOWN or a waste alert for a safety-critical device; today's kWh moves in a straight line between recorded minutes; alert mark-read lives in memory
- `progress.json`: SCRUM key → merged PR titles (first line, emails/URLs removed) and dates; untagged merges only counted
- `site/src/schedule.json`: sprints (name, start, end, goal) and key dates; the progress page groups merges by sprint and shows them in its summary with the feature statuses from `features.json`

## Modules
- `site/src/`: the site's own pages
- `site/src/demo/assets/demo-api.js`: all 7 members of `Api` in `public/assets/js/api.js` (session, me, get, post, put, patch, delete), serves the recording; visitor check-ins in localStorage
- `site/recorder/`: record.php, progress.php (run in CI only)
- `site/build.php`: allowlist copy to `site/dist/`, icons, canonical and social preview tags, `sitemap.xml`, checks, `_headers`

## Boundaries
- The site never changes files in `public/` or `src/`; it copies them at build time
- demo-api answers only from the recording plus the visitor's in-memory overlay
- Never: a login page, real data, the README, PHP, SQL, `.env`, `vendor/`, demo credentials, links into the private repo or a token in `dist/`
- Never: duplicate app logic in JS except `activeLoadWatts` (parity-tested)

## Rules for every change
- textContent only, never innerHTML with data; CSP without inline script
- Every build check fails closed: a missing recording or blocked file stops the deploy
- Actions pinned to commit SHAs; secrets only in the deploy job on `main`

## Where to look
`site/PRD.md` (stories) · `site/ARCHITECTURE.md` (design, demo-api contract, ADRs) · `site/PLAYBOOK.md` (plan, change log)
