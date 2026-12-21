# EcoSync audit checklist, 22 December 2026

Audited on `main` @ 17e1378 and on the live app at https://ecosync.mahadihasantanmay.com, which since
22 December 2026 is the real PHP app on DianaHost cPanel (built from PR #116 @ 816486b, plus two server-side fixes
that are in that PR: b092b84 and ad89c24). The audit of 21 December (the static showcase site) is in git history at
307d3bf; its top 10 were fixed in PR #112.

- **Phase 1** was a read-only repo audit (git, the file tree, a pattern scan for secrets, references between files).
- **Phase 2** used the live app in a browser as every role: a visitor, a pending account, a deactivated account, a
  user (Admin/Operator) and the Super Admin. The 12 app pages and the 4 public pages were taken at 375, 768, 1280 and
  1920 px in light and dark (Super Admin: all four widths; user: 375 and 1280). Lighthouse 12.8.2 (mobile and
  desktop), axe-core 4.14.1 (WCAG 2.0 to 2.2, A and AA), Chrome 159 through playwright-core 1.66.1, a "Slow 3G"
  load (400 ms, 400 kbps), every link on the public pages, and every API endpoint as each role.
- No password was typed by a script: the owner logged in by hand, then the scripts ran in that window. Only refusals
  were tried for writes, so the checks changed no data. Exceptions, done at the owner's request: Nabila Binte Hoque's
  account (made by browser autofill during a test) was deactivated, and the test account `test.resident@ecosync.local`
  ("Test 1") was approved.

**How to read this**
- **Verdict:** Keep / Fix / Rewrite / Remove / Redo / Add.
- **Severity:** H (users or examiners hit it on the live app, or it is wrong there), M (visible quality, privacy or
  maintenance cost), L (tidy-up).
- **Effort:** S (under an hour, 1-2 files), M (a few hours or several files), L (a day or more, or a decision first).
- **Evidence:** a command to rerun, or a screenshot. Screenshots and raw JSON are in the audit's scratchpad
  (`out/shots/<role>_<page>_<width>_<theme>.png`, `out/anon.json`, `out/superadmin.json`, `out/user.json`) and are
  named so they can be retaken with the same scripts.
- **Uncertain:** marked _(uncertain, n)_ when confidence is below 0.8.

Nothing in this file has been fixed yet. Phase 4 starts only after this checklist is approved.

## Repo

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| R1 | The live server runs code that is not on `main`: the cPanel upload kit, `bin/sim-tick.php` (the cron that moves the clock) and the two server fixes are only in PR #116 | PR #116, branch `fix/SCRUM-138-cpanel-upload` | Fix (merge after the freeze ends on 26 Dec evening; a teammate approves) | H | S | `git rev-list --count origin/main..origin/fix/SCRUM-138-cpanel-upload` → 8; `crontab` line in `docs/deploy-cpanel.md` |
| R2 | A real person's name and email stay in the live database: the account made by autofill during the sign-up test (now INACTIVE). The app can only deactivate, not delete | live DB `users` id 2 | Remove (one `DELETE FROM users WHERE id = 2` in phpMyAdmin, after checking nothing else points at it; her place "My bedroom" goes first) | M | S | `GET /api/users.php` as Super Admin → id 2 "Nabila Binte Hoque", ADMIN, INACTIVE |
| R3 | The showcase site's demo is a second, JavaScript copy of the backend, and the site build patches the app's JS with text rewrites. With the real app live it is no longer needed | `site/src/demo/` and `site/src/demo/assets/demo-api.js` (1,588 lines); `site/SiteBuilder.php` | Remove, after D1 moves the landing pages into the app | M | M | `wc -l site/src/demo/assets/demo-api.js` → 1588 |
| R4 | The Site workflow deploys to Cloudflare Pages, which no longer serves the domain | `.github/workflows/site.yml:119` (environment URL is the live domain) | Keep until after the show (it is the rollback), then Remove | L | S | `nslookup ecosync.mahadihasantanmay.com` → 103.169.160.90 (cPanel) |
| R5 | Docs for the dropped Oracle server read as current | `site/SERVER.md`, `site/CR-001-live-app.md` | Fix (a "historical, superseded by SCRUM-138" note at the top) | L | S | report §10 line 536: "The server kit (`site/SERVER.md`) is ready" |
| R6 | VPS-only deploy files; the MQTT ones back the real-plug test (SCRUM-114) | `deploy/caddy/`, `deploy/systemd/`, `deploy/setup-server.sh`, `deploy/backup.sh`, `deploy/ecosync.cron` (5 of 7 files, 8.6 KB with the MQTT ones) | Keep (`deploy/mosquitto` is used; the rest is harmless) _(uncertain, 0.7: Remove is also fine)_ | L | S | `git ls-files deploy` |
| R7 | Remote branches already merged or abandoned (PRs closed) | `feat/zone-crud` (#13), `claude/quirky-cori-jd19e0` (#80), `claude/scrum-72-sources-179769075526886` (#83), `integration/project-show-check` (#103), `docs/final-report-gaps` (#115), `feat/SCRUM-110-sites-floors-units` (wip), `docs/SCRUM-113-platform-story` (wip) | Remove (a push: needs its own yes). Not `claude/cool-allen-eim06b` (Masud's progress report) or `test/SCRUM-43-trial` (PR #113 open) | L | S | `git merge-base origin/main origin/<b>`; `gh pr list --head <b> --state all` |
| R8 | Old upload zips on this PC (ignored by git) | `build/ecosync-app-bfcbc86.zip`, `build/ecosync.mahadihasantanmay.com-816486b.zip` (1.2 MB) | Remove | L | S | `du -sh build` |
| R9 | No secrets in git; `.env` never committed; no build output or `node_modules` tracked | whole history | Keep | — | — | `git log --all -- .env` → empty; pattern scan → one fake token in `tests/Site/ProgressTest.php:17` _(0.85: pattern scan, not gitleaks)_ |
| R10 | No `LICENSE` (carried from 21 Dec, R12) | repo root | Add after a team decision | L | S | `ls LICENSE*` → none |

## Code

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| C1 | **Bangla appliance names, which the owner asked to remove.** Shown in the wizard's list ("Ceiling fan (সিলিং ফ্যান)") and matched by its search | `public/assets/js/setup.js:547` (shown), `:484` (searched), `:480` (comment); `src/Devices/appliance-catalogue.json` (93 `name_bn`); `src/Devices/ApplianceCatalogue.php:15,17,125-147` | Remove (English only, shown and searched; drop `name_bn` from the catalogue and its validation; fix the tests that use it). Docs in T2 | H | S | live wizard: `ফ্যান` → "7 matches"; `grep -c name_bn src/Devices/appliance-catalogue.json` |
| C2 | Passwords hashed with bcrypt cost 10 (PHP's default); the guideline is 12 or more | `password_hash(..., PASSWORD_DEFAULT)` in `src/Services/AuthService.php:69` (sign-up), `database/set_password.php:29`, `src/Services/DemoAccountService.php:66` | Fix (`['cost' => 12]`, and `password_needs_rehash` on login so old hashes upgrade) — OWASP A07 | M | S | `database/seed.sql:12` hash starts `$2y$10$` |
| C3 | The role an ordinary account gets is called "Admin/Operator" (the header badge and the Users page), which reads as an admin | header badge, all app pages; `users.html` role column; `docs/final-report.md:35,59` | Fix (show "User"; CR-002 option A, label only) | M | S | `shots/user_dashboard_1280_light.png` header: "Admin/Operator" |
| C4 | The Rooms page asks for sensor keys as every user; a user gets a 403 in the console | `public/assets/js/sensor-keys.js:21` (loaded by `zones.html:14`) | Fix (ask only when `me.role === 'SUPER_ADMIN'`) | L | S | `out/user.json` console.zones → "status of 403" |
| C5 | Every approved user sees every place, and any user switches the shared UIU pilot floor's normal devices | `src/Services/DeviceToggleService.php:80`; report §10 line 542 | Keep for the course (designed and tested, report §2); CR-002 option C after the course | M | L | `docs/CR-002-three-role-bems.md` (PR #118) |
| C6 | The same `$` helper copied into 20 page scripts (15 on 21 Dec) | `public/assets/js/*.js`, e.g. `alerts.js:13` | Fix (one copy in `api.js`, which every page loads first) | L | M | `grep -l "const \$ = (id)" public/assets/js/*.js \| wc -l` → 20 |
| C7 | README is 604 lines; about 400 are API reference also in the report and manual (carried C5) | `README.md:198-604` | Rewrite (move to `docs/api.md`) | L | M | `wc -l README.md` → 604 |
| C8 | Every role check holds on the server: a user gets 403 for the clock, the savings run, the Users list, sensor keys and deactivating the Super Admin; a visitor gets 401 on all 21 protected APIs; sensor APIs need a key | `public/api/*` | Keep | — | — | `out/user.json` api; `out/anon.json` api |

## Design

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| D1 | **No landing page.** `/` sends a visitor straight to the login form; the home page, How it works and FAQ lived on the showcase site, which no longer serves the domain | `public/index.php:9-11`; `site/src/index.html`, `how-it-works.html`, `faq.html` | Add (serve the landing pages to logged-out visitors at `/`, with Log in and Sign up in place of "Try the demo") | H | M | `curl -sI https://ecosync.mahadihasantanmay.com/` → 302 to `login.html` |
| D2 | **Phone login:** the dark intro panel fills the first screen; the form starts below the fold | `login.html` at 375 px, light and dark | Fix (form first on narrow screens, or a shorter intro) | H | S | `shots/anon_login_375_light.png`: the form starts about 450 px down a 812 px screen |
| D3 | The 404 page is Apache's default (Times, no `lang`, no way back) | any unknown URL, all widths | Add (`ErrorDocument 404 /404.html` in `deploy/cpanel/.htaccess`, the site's `site/src/404.html` adapted) | M | S | `shots/anon_nope-404_1280_light.png`; axe `html-has-lang` |
| D4 | No favicon: every page logs a 404 for `/favicon.ico` | all pages | Add (copy `site/src/favicon.svg`, `favicon-32.png`, `apple-touch-icon.png` into `public/` and link them) | M | S | `curl -so /dev/null -w "%{http_code}" …/favicon.ico` → 404 |
| D5 | Weekly, Monthly and Yearly show "No data" on the fresh live database | `weekly.html`, `monthly.html`, `yearly.html`, 1280 | Fix before the show (run the scenario days the reports read from, or explain on stage) _(uncertain, 0.7: which run fills them needs checking)_ | M | M | `out/superadmin.json` pages.weekly.notice → "No data for this week." |
| D6 | Phone dashboard: the banner and simulation panel come before any KPI (carried D4, now the first KPI is about 550 px down) | `public/dashboard.html`, 375 | Redo order (KPIs first on narrow screens) | L | M | `shots/superadmin_dashboard_375_light.png` |
| D7 | The same tokens defined in two stylesheets; no type or spacing scale (carried D7, D8) | `site/src/site.css:10-30`, `public/assets/css/app.css` `:root` | Rewrite with D1 (one `tokens.css`) | L | L | `comm` of the token names → 12 shared |
| D8 | Light and dark, every page, every width: consistent; no sideways scroll; the header stays on one row (61-69 px) | all app pages, both roles | Keep | — | — | `out/*.json` layout: `overflowX` 0 everywhere |

## Perf

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| P1 | **Rooms page jumps while it loads:** CLS 0.363 (good is under 0.1), Performance 82 | `zones.html`, mobile | Fix (reserve the tables' height before the data arrives, like the dashboard's `.reserving`) | H | M | Lighthouse `zones` → CLS 0.363, `cls-culprits-insight` |
| P2 | Login and Eco Board jump on phones: CLS 0.165 and 0.147 | `login.html`, `ecoboard.html`, mobile | Fix (fixed size for the intro drawing and the board's numbers) | M | S | Lighthouse `login.html_mobile`, `ecoboard.html_mobile` |
| P3 | Reports page blocks the main thread for 300 ms while the charts draw | `reports.html` | Fix (draw charts after first paint) _(uncertain, 0.75)_ | L | M | Lighthouse `reports` → TBT 300 ms, `forced-reflow-insight` |
| P4 | Back/forward cache refused on every page | all pages | Keep _(uncertain, 0.6: likely the session's no-store headers, which are correct for logged-in pages)_ | L | S | Lighthouse `bf-cache` failed everywhere |
| P5 | Login on Slow 3G: 3.2 s, 92 KB; LCP 0.8-1.2 s on every page; Performance 93-100 on all but Rooms | live, mobile | Keep | — | — | `out/anon.json` threeG; Lighthouse results |

## A11y

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| A1 | axe-core (WCAG 2.0-2.2 A and AA): 0 violations on all 12 app pages as the Super Admin and as a user, and on login, sign-up, Eco Board and check-in; Lighthouse Accessibility 100 on every page measured | live, 1280 | Keep | — | — | `out/*.json` axe |
| A2 | The 404 page has no `lang` | any unknown URL | Fix (with D3) | M | S | axe `html-has-lang` |
| A3 | Keyboard and 200% zoom passes were not rerun on the live app (they change data: sign-up, approve, run savings) | `tests/a11y/keyboard.js`, `zoom.js` | Add (run on a local copy before the viva; last run is in `docs/testing/a11y/`) | L | M | not run in this audit |

## SEO

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| S1 | No meta description and no social preview (Open Graph) tags on any page, so a shared or QR-scanned link shows no preview; Lighthouse SEO 90 everywhere | all `public/*.html` | Add (description + `og:title`, `og:description`, `og:image` on the public pages; the site's `og-image.png` exists) | M | S | `out/anon.json` pages.*.meta → desc false, og 0 |
| S2 | No `robots.txt` | `/robots.txt` → 404 | Add (allow the public pages, disallow `/api/`) | L | S | `curl` → 404 |
| S3 | Titles are present and distinct; `lang="en"` on every app page | all app pages | Keep | — | — | `out/anon.json` pages.*.title |

## Content

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| T1 | **The final report says there is no live server and the website is the static showcase**; it now is the real app on cPanel | `docs/final-report.md:212-214` (ADR-5), `:393` (§7), `:394`, `:452`, `:530` (CR-001 row), `:536` (§10) | Rewrite (a new ADR for the cPanel deployment, SCRUM-138; §7 and §10 updated). Into PR #114 or a new docs PR | H | M | `grep -n "no live server\|showcase" docs/final-report.md` |
| T2 | Docs promise the Bangla search that C1 removes | `README.md:301`, `docs/final-report.md:25`, `docs/project-show-pitch.md` part 3 (PR #117 types `ফ্যান`) | Fix with C1 (type "fan" in the pitch) | M | S | `grep -n Bangla README.md docs/final-report.md` |
| T3 | The pitch's demo steps for the real app | PR #117 | Keep (merge after the freeze) | — | — | PR #117 |
| T4 | The three-role BEMS proposal | PR #118, `docs/CR-002-three-role-bems.md` | Keep (team review) | — | — | PR #118 |

## Top 10 by severity ÷ effort

Score: H = 3, M = 2, L = 1, divided by S = 1, M = 2, L = 3. Ties are kept in table order.

| Rank | # | Item | Sev / Effort | Score |
|---|---|---|---|---|
| 1 | R1 | Merge PR #116 so `main` matches the live server | H / S | 3 |
| 2 | C1 | Remove the Bangla appliance names (owner's request) | H / S | 3 |
| 3 | D2 | Phone login: form on the first screen | H / S | 3 |
| 4 | R2 | Delete the autofill account's personal data from the live DB | M / S | 2 |
| 5 | C2 | bcrypt cost 12, with rehash on login | M / S | 2 |
| 6 | C3 | Show "User" instead of "Admin/Operator" | M / S | 2 |
| 7 | D3 | A real 404 page (also fixes A2) | M / S | 2 |
| 8 | D4 | Favicon | M / S | 2 |
| 9 | P2 | Layout shift on the phone login and Eco Board | M / S | 2 |
| 10 | S1 | Meta description and social preview tags | M / S | 2 |

Just outside the formula, but needed before the show on 26 December: **D1** (a landing page, H / M), **P1** (the
Rooms page jump, H / M) and **T1** (the report's deployment chapters, H / M). C1 changes docs too (T2); doing them
together keeps the report and the pitch true.

**Phase 4 notes:** R1 waits for the freeze to end. R2 deletes live data and R7 is a push, so each needs its own yes.
Every code fix (C1-C4, D2-D4, P2, S1) needs a new upload zip and a redeploy to cPanel, which needs a yes (G4).

## Phase 4 results (22 December 2026)

Fixed in PR #119 (`fix/audit-22dec`, on top of PR #116), one commit per item; CI green (PHPUnit 8.1 and 8.2,
coverage, PHPStan, site build and its browser tests). Deployed to the live cPanel app from 317eb8b the same night
(upload zip, extract over the app folder, cPanel's PHP handler and log path put back).

| # | Status | Evidence on the live app after the deploy |
|---|---|---|
| C1, T2 | Fixed | server catalogue: 93 items, 0 `name_bn`, 0 Bengali characters; `setup.js` has no `name_bn`; pitch (PR #117) types `fan` |
| D2 | Fixed | phone login form at 150 px instead of 461 px (375 px wide) |
| P2 | Fixed | Lighthouse mobile CLS: login 0.165 → 0, Eco Board 0.147 → 0.045 |
| C3 | Fixed | live `dashboard.js`: `ADMIN: 'User'` |
| C2 | Fixed | cost 12, rehash at login; CI caught that the rehash first broke the session stamp (fixed in 6454efb, with a test) |
| D3, A2 | Fixed | `/nope-404` and `/deep/nope.html` → 404 with the app's page, `lang="en"`; axe: 0 violations |
| D4 | Fixed | `/favicon.svg`, `/favicon-32.png` → 200; no favicon 404 in the console |
| S1, S2 | Fixed | meta description on every page, 8 Open Graph tags on login, sign-up and Eco Board; `/robots.txt` → 200 |
| C4 | Fixed | sensor keys asked for only as the Super Admin |
| R2 | Done (owner's yes, 22 Dec) | live DB: user 2 and her place (site 2: 1 floor, 1 unit, 1 room, 2 devices) deleted in one transaction in phpMyAdmin; no row with her id or name left; totals back to the seeded pilot (1 site, 5 rooms, 13 devices) |
| R7 | Done (owner's yes, 22 Dec) | 7 remote branches deleted, none with an open PR. To restore one: `git push origin <sha>:refs/heads/<name>` with `7ad3308ccdf9c9e3aa3075c0be9bb9ae58f07231 feat/zone-crud`, `b51898706407d9a927a6148cadc2c754591ea8fa claude/quirky-cori-jd19e0`, `09e3f3ad66711c9020e4705fb3bdb6da3bf09009 claude/scrum-72-sources-179769075526886`, `8eac4a4487e9adda66d23a98b7c1243d2c8e9e37 integration/project-show-check`, `495f1b21652a3c843d001759da1072f77a9b5ad1 docs/final-report-gaps`, `2f5ae874e8c72a32772c08cd4dec3afedf507b63 feat/SCRUM-110-sites-floors-units`, `e5300e66ef514cd822a35658e494ff6d3b90271e docs/SCRUM-113-platform-story` |
| P1 | Fixed (55837d7) | Rooms page, live, throttled phone: CLS 0.594-0.689 → 0.000 (4 runs, light and dark); the panels wait, in place, for the first rows and the fonts |
| D1 | Fixed (efa04c9) | landing page at `/` for visitors; Lighthouse mobile 99/100/100/100, desktop 100 in all four |
| Lighthouse | — | login, sign-up, Eco Board, mobile and desktop: Performance, Accessibility, Best practices and SEO **100** each (were 93-100 / 100 / 96 / 90) |

**R1 done:** #116 (with #119 in it), #114, #117 and #118 were merged into `main` on 22 December 2026 at 04:11-04:12 Dhaka time; `main`'s app code is identical to the live server (`55837d7`).

**Still open:** D5, D6, D7, C6, C7, P3,
A3. New, low: opening `/dashboard.html` logged out logs one or two 401s (`alerts.php`, `solar.php`) while the page is
already redirecting to the login; a timing race in `nav-alerts.js` and `solar.js`, not from this deploy.
T1 (the report's deployment chapters) is done in PR #114 (0d8fb43).
