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

---

# Re-audit, 22 December 2026 (evening): the live app with CR-003

Audited on `feat/solar-grid-bems` @ c55d2f9, which is what runs at https://ecosync.mahadihasantanmay.com since the
CR-003 deploy on 22 Dec (migration 019 applied after a database backup). `main` @ 7ced25f is 7 commits behind it.
The 21 and 22 Dec checklists above keep their numbers; new items continue each series (R11, C9, X1 for security,
D9, P6, A4, S4, T5, N1 for data accuracy).

**How this round was run**
- A local copy of the exact live tree (portable PHP 8.2.37, MariaDB 10.6.28, both official builds, checksums
  checked, outside the repo) ran the full role tests and the attack checks; live checks were passive page loads only.
- Five independent reviews, each with its own evidence file: security and correctness (static review of all 37
  endpoint files), live performance, accessibility and SEO (Lighthouse median of 3, axe, scripted WCAG 2.2 checks,
  screenshots at 375/768/1024/1280/1920 light and dark), data accuracy (every published number recomputed from its
  source, including an independent replay of the savings day), repo hygiene (full-history secret scan, DELETE list,
  debt), and a design pass (Eco Board and figures). Every claim below names its evidence.
- No live password was typed by a script. Local tests used the README's local demo account.

## Local role tests (32 checks, 31 passed; the 1 failure was a wrong payload in the test script, rerun passed)

Visitor: 5 protected APIs 401, Eco Board public 200. Sign-up 201; same email again 409; login before approval 403
"Account not active"; Super Admin approves; login 200. User: Users list, clock, sensor keys, savings run and
deactivating someone all 403; setup wizard (home, one room, fan) 201; editing or deleting a pilot device 405/403;
energy flow and weekly report 200. Super Admin: play, tick (00:00 → 00:03:10 at 60x), energy flow recorded.
Sensor readings with no key or a wrong key 401. Six wrong logins → 429 on the sixth. QR check-in with a wrong
token 404 with a neutral message. A missing CSRF token → 403. A user switching a pilot-floor device → 200: by
design (C5, the pilot floor is shared; safety-critical devices refuse OFF for non-Super-Admins,
`DeviceToggleService.php:80,87`).

## Repo

| # | Item | File:line or page | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| R11 | `main` is behind the live server again: PR #121 (CR-003, green) was not merged | `git log origin/main..origin/feat/solar-grid-bems` (7 commits) | Fix (merge #121 and #120) | H | S | `gh pr checks 121` all pass | 1.0 | Open: the merge was blocked by this session's auto mode; owner to merge |
| R12 | No real secret anywhere in full history (all refs, PR refs, local-only commits); hits are fixtures, placeholders and the documented local demo password | whole history | Keep | — | — | `agents/scan.out`, `scanm.out` (regex scan, not gitleaks; binaries skipped) | 0.85 | Verified |
| R13 | Two methods are never called: `AfterHoursRepository::deleteSiteHours`, `ClimateRepository::recordByZoneName` | `src/Repositories/...` | Remove after the final (9 Jan) | L | S | `git grep -n deleteSiteHours`, `recordByZoneName` (definition only) | 0.9 | Proposed |
| R14 | Two `SolarMath` methods used only by their test; `tests/browser/setup-choices.mjs` run by no workflow or doc | `src/Solar/SolarMath.php`, `tests/browser/` | Check | L | S | `git grep` | 0.7 _(uncertain)_ | Proposed |
| R15 | The VPS/Caddy/MQTT deploy files are still the documented real-plug path (`site/SERVER.md`, report §10) | `deploy/` | Keep until grading ends | — | — | `git grep -n deploy/caddy` | 0.9 | Keep |
| R3 | Demo JavaScript copy of the backend (C2 of 21 Dec): 1,590 lines kept in step by hand, already behind (no energy flow), not linked from the live landing page | `site/src/demo/assets/demo-api.js` | Freeze now, remove after the final | M | M | `wc -l`, `DEMO_JS_REWRITES` in `site/SiteBuilder.php` | 0.9 | Proposed (after 9 Jan) |
| R8 | 7 old upload zips on the PC (ignored) | `build/*.zip` | Keep the last two as rollback, delete the rest locally | L | S | `ls build` | 1.0 | Open (local files, owner's PC) |

## Code

| # | Item | File:line | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| C9 | Reset leaves manual overrides from the earlier run: rules, schedules and comfort skip those devices for most of the replayed day | `src/Simulation/SimulationEngine.php` reset; override = sim time + 60 min | Fix | M | S | new test `AfterHoursFollowupsTest::testResetClearsManualOverridesSetInTheReplayedDay` failed before the fix | 0.9 | Fixed 8422d16 |
| C10 | The after-hours auto switch-off ignored the 60-minute manual override (the only path that did) | `src/Services/AfterHoursService.php` | Fix | M | S | `AfterHoursServiceTest::testAManualOverrideHoldsOffTheAutoSwitchOffUntilItEnds` failed before | 0.9 | Fixed 77f8835 |
| C11 | Savings run / what-if rewrite the shared device table outside one transaction; a 120 s timeout skips the restore | `src/Services/SavingsCalculator*.php` | Rewrite (run replays on a copy) | M | L | security.md M3 (static) | 0.65 _(uncertain)_ | Proposal (after 26 Dec) |
| C12 | Comfort and after-hours fight in a hot, occupied room after hours (on/off every grace period) | `src/Comfort/ComfortRunner.php:134`, `AfterHoursService.php:116` | Fix | L | S | security.md L1 | 0.75 _(uncertain)_ | Proposal |
| C13 | Surplus-solar exception covers every charger once the sun covers 80% of the smallest one | `src/Energy/EnergyRecorder.php` siteStates, `RuleEngine.php` | Fix (allot surplus charger by charger) | L | M | security.md L2 | 0.8 | Proposal |
| C14 | Battery charge resets to its reserve at midnight; a peak window crossing midnight loses stored energy | `EnergyRecorder.php` `lastSoc` same-day only | Fix (carry over from the previous day) | L | S | security.md L3; default window 17:00-23:00 does not cross midnight | 0.8 | Proposal |
| C15 | EV pause rules log a refused change for every OFF charger each tick (log noise for NFR-04) | `RuleEngine.php` | Fix | L | S | security.md L6 | 0.8 | Proposal |
| C6 | The `$` helper is now copied into 21 page scripts | `public/assets/js/*.js` | Fix (one `ui.js`; `ecoboard.html` does not load `api.js`) | L | M | `grep -l "const \$ =" public/assets/js/*.js` | 1.0 | Proposal |
| C16 | CR-003 dispatch maths conserves energy each minute (solar = used + stored + sold + curtailed; load = solar + battery + grid), battery bounded by reserve and capacity, peak window wraps midnight | `src/Energy/EnergyFlow.php` | Keep | — | — | read in full; `tests/Unit/EnergyFlowTest.php` | 0.9 | Verified |

## Security (OWASP Top 10:2025)

Static review of every file in `public/api` (37) plus the local attack checks. Clean: no SQL injection (prepared
statements throughout), no XSS sink, no open redirect, no upload, no SSRF, no error detail with `APP_DEBUG=0`, CSRF
on every state-changing cookie-session endpoint, session id renewed at login and logout, sensor keys stored as
SHA-256 and scoped. No H items.

| # | Item | File:line | OWASP | Attack / failure | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| X1 | Every user received every room's QR check-in token, so anyone could mark another person's rooms occupied or empty (and drive their lights and ACs through the rules) | `src/Services/ZoneService.php` list, `ZoneRepository.php:31` | A01 | user B reads `GET api/zones.php`, posts `occupancy.php` with A's token | Fix | M | S | reproduced locally (all 6 tokens visible to a new user); `ZoneServiceTest::testTheQrTokenGoesOnlyToWhoeverMayManageThePlace` failed before | 0.95 | Fixed 2954e12 |
| X2 | Any user could mark every alert read, critical safety alerts included (shared read flag) | `public/api/alerts.php`, `AlertRepository.php:261` | A01 | user posts `{"all":true}`: 14 marked, CRITICAL too | Fix | M | S | reproduced locally; `AlertServiceTest::testAUserCannotMarkACriticalAlertReadButTheSuperAdminCan` failed before | 0.95 | Fixed ec72ed9 |
| X3 | Sign-up had no rate limit; each request is a bcrypt cost-12 hash and a row | `public/api/auth/signup.php` | A07 / A06 | scripted sign-ups burn CPU and fill `users` | Fix | M | S | `SignupThrottleTest` (20 per address per 15 min; 21st refused; logins unaffected) | 0.9 | Fixed eb23e33 |
| X4 | Login throttle counts per email+address and per address, never per account: guessing from many addresses is unlimited | `src/Services/LoginThrottle.php` | A07 | distributed guessing of one account | Fix (add a per-account cap with a soft lock) | M | M | security.md M5 | 0.9 | Proposal (after 26 Dec) |
| X5 | Live demo account is off, so the "no password" demo path is closed | `api/auth/demo.php` | — | — | Keep | — | — | `curl /api/auth/demo.php` → `available:false` | 1.0 | Verified |
| X6 | Sign-up says whether an email is registered (409) | `AuthService` | A07 | account enumeration | Keep (approval gate makes it low value) | L | S | local test: 409 | 0.9 | Accepted |
| X7 | Sensor keys bind to a device or room by a non-unique name | `SensorRepository.php:17-32` | A01 / A08 | a key for "AC 1" may bind to another place's "AC 1" | Fix (bind by id) | L | M | security.md L4 | 0.75 _(uncertain)_ | Proposal |
| X8 | Any user may rename a pilot-floor device or room, which silently breaks the name-keyed scenario rows and sensor binding | `DeviceService.php:267`, `ZoneService.php:586` | A06 | rename "Room 301" → scenario rows stop matching | Fix (Super Admin only for the pilot floor) | L | S | security.md L5 | 0.8 | Proposal |
| X9 | The Super Admin and the test account share one password, and it was posted in the project chat | live accounts | A07 | anyone with the chat log can sign in | Fix (change the Super Admin password after the show) | M | S | owner's message, 22 Dec | 1.0 | Owner to do |

## Design

| # | Item | Page + viewport | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| D9 | Illustrations look unfinished (wires end mid-shape, parts unlabelled): hero, solar day scene, login aside, Energy flow card | `/`, `/login.html`, dashboard; all widths | Redo | H | L | owner's review; `agents/live/shots/home_1280_light.png` | 0.9 | In progress (branch `design/ecoboard-and-figures`) |
| D10 | Eco Board: unclear purpose, no link back, orphan cards on tablet, 1132 px tall at 1920 (scrolls on a lobby screen), 11.85 kW shown with 0/5 rooms occupied and no explanation | `/ecoboard.html` 768, 1920 | Redo (public "energy and air now" board with live public data) | H | L | `agents/live/shots/ecoboard_768_dark.png`, live.md §4 | 0.9 | In progress (same branch) |
| D11 | Header wraps at 768 ("How it / works", "Log / in"); "Log in" wraps at 320 | `/` 768, 320 | Fix | M | S | `shots/home_768_light.png`, `shots/reflow320_home.png` | 1.0 | In progress (same branch) |
| D12 | Sign in and sign up are two pages with a half-dark/half-light split | `/login.html`, `/signup.html` | Redo as one card with a toggle | M | M | owner's baseline idea | 1.0 | Proposal: `docs/CR-004-ux-proposals.md` |
| D6 | Phone dashboard: banner and simulation panel before any KPI (carried) | `dashboard.html` 375 | Fix | L | M | 22 Dec | 0.8 | Open |
| D7 | Tokens defined in two stylesheets; no type or spacing scale (carried) | `site/src/site.css`, `app.css` | Fix | L | M | 22 Dec | 0.9 | Open |

## Perf

Lighthouse 12.8.2, live, median of 3 (live.md §1): mobile perf `/` 76 (71-79, TBT 1075 ms), login 100,
sign-up 100, Eco Board 100; desktop 99-100 everywhere; accessibility, best practices and SEO 100 on every page.

| # | Item | Page | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| P6 | The landing page never idles: 301 layouts and 1.27 s of task time per 5 s at 1280 (0 with reduced motion); mobile perf 69 with animation vs 99 without (A/B) | `/` | Fix (pause off-screen and hidden-tab loops; no layout-triggering animation) | H | M | live.md §1, `out/ab.log`, `out/g3.log` | 0.9 | In progress (design branch) |
| P3 | Reports page blocks 300 ms while charts draw (carried) | `reports.html` | Fix | L | M | 22 Dec | 0.8 | Open |
| P7 | Slow network, 375 px: `/` and login load within the budget | `/`, login | Keep | — | — | live.md §1 (slow network table) | 0.8 | Verified |

## A11y

| # | Item | Page | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| A4 | 32 infinite animations and no pause control on `/` | `/` | Fix (pause toggle, honoured on every page) | H | S | live.md §3 (judgement; axe does not test WCAG 2.2.2) | 0.8 | In progress (design branch) |
| A5 | Scroll-reveal blocks are invisible in print and full-page captures | `/` | Fix (`@media print` and no-JS fallback) | M | S | live.md §3 "print hidden reveal 23" | 0.9 | In progress (design branch) |
| A6 | axe (WCAG 2.0-2.2 A/AA): 0 violations in 20 runs (5 public pages, 375/1280, light/dark); keyboard reach, visible focus, reflow 320, 200% zoom, reduced motion, contrast spot checks pass | public pages | Keep | — | — | live.md §2-3 | 0.9 | Verified |
| A3 | Keyboard and zoom pass behind login not rerun (carried) | app pages | Check | L | M | 22 Dec | 0.7 _(uncertain)_ | Open |

## SEO

| # | Item | Page | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| S4 | No canonical link on any page; `sitemap.xml` 404; no Sitemap line in `robots.txt` | public pages | Add | L | S | live.md §5 | 1.0 | In progress (design branch) |

## Content

| # | Item | File:line | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| T5 | `docs/deploy-cpanel.md:3` still calls the live site a static showcase | `docs/deploy-cpanel.md:3` | Fix | M | S | repo.md | 1.0 | In progress (branch `docs/audit-final-content`) |
| T6 | CR-003 doc says "proposed, built on a branch" while it is live; its checklist leaves done items unticked | `docs/CR-003-solar-grid.md:3, 119-121` | Fix | M | S | numbers.md A16-A17 | 1.0 | In progress (docs branch) |
| T7 | CR-002 joining flow refined by the owner: create an account first, then enter the Space's security code or scan its QR | `docs/CR-002-three-role-bems.md` | Add | L | S | owner's message, 22 Dec | 1.0 | In progress (docs branch) |

## Data accuracy

Independent replay of the recorded weekday (numbers.md B1-B7): 204.332 → 173.341 kWh, saved 30.991 kWh (15.17%),
20.344 kg CO2, BDT 247.92, split EV 20.400 / lights 8.400 / AC 2.191 kWh: all published figures match.

| # | Item | Where | Verdict | Sev | Effort | Evidence | Conf. | Status |
|---|---|---|---|---|---|---|---|---|
| N1 | Landing feed shows "10:40 Lights off in Room 301, empty for 30 minutes": Room 301 is occupied at 10:40; the first 30-minute empty spell starts 11:40 | `public/home.html:83`, live | Fix | H | S | `scenarios/uiu-weekday.csv`, `agents/replay.py` | 0.95 | In progress (design branch) |
| N2 | Landing feed shows "09:12 Room 302 checked in by QR code": no such event in the scenario | `public/home.html:82`, live | Fix | H | S | `grep -rn 09:12` | 0.9 | In progress (design branch) |
| N3 | "Eight rules" in the landing page, manual, report, demo script and seed comment; there are 10 since CR-003 | `home.html:106` and docs | Fix | M | S | `database/seed.sql:73-86` | 1.0 | In progress (both branches) |
| N4 | User trial: the tasks in `user-trial.md` do not match `trial-script.md`; task 8's recorded answer (UIU holiday) is wrong (holiday saves 0.00 kWh), so 25/40 includes 5 wrong answers (20/40 without) | `docs/testing/user-trial.md` | Check with the teammate who ran it; do not quote until confirmed | H | S | numbers.md A3-A6 | 0.9 | Flagged in the report (docs branch); evidence left unedited |
| N5 | Test totals and coverage in the report are stale: CI on c55d2f9 has 1,456 tests, 8,557 assertions, coverage 89.95%, RuleEngine 169/169 | `docs/final-report.md:271-286`, viva, poster, slides | Fix (and update again from the release commit's CI) | M | S | `gh run view 50969941080 --log` | 1.0 | In progress (docs branch) |
| N6 | Postman "covers every API file": 35 of 37 (not `comfort.php`, `energy.php`) | `docs/final-report.md:335` | Fix | L | S | numbers.md A13 | 1.0 | In progress (docs branch) |
| N7 | Two CI runs quoted with pre-rewrite SHAs (690dece, f9e093d ran as 489ab19, a7f8dd4) | `docs/final-report.md:269-280` | Fix | L | S | `gh run view <id> --json headSha` | 1.0 | In progress (docs branch) |
| N8 | README says all 14.62 kWh is rule 3; it is 30.99 (EV 20.40, lights 8.40, AC 2.19) | `README.md:366` | Fix | M | S | replay | 1.0 | In progress (docs branch) |

## Grades (out of 10) and the hardest examiner question per area

| Area | Grade | Why | Hardest question, honest answer |
|---|---|---|---|
| Architecture | 7 | Clear layers (API → service → repository), one rule engine, pure dispatch maths with tests; shared mutable device table during savings replays (C11) and name-keyed scenario/sensor binding (X7, X8) are the weak joints | "Why does a savings what-if touch the live device table?" It replays the day on the real rows and restores them afterwards; a copy would be safer and is proposed. |
| PHP / MySQL | 8 | Strict types, prepared statements everywhere, PHPStan level 6 clean, migrations idempotent and tested; 1,456 tests | "How do you know migration 019 is safe on real data?" It is idempotent, tested on a copy in CI (`Migration019Test`), and was applied live after a verified backup. |
| Application security | 7 | Two access-control gaps and a missing sign-up limit found and fixed with tests; per-account login lock still missing (X4) | "Can one user affect another user's home?" Until today, through a leaked QR token (X1); fixed and tested. Device switching is limited to the place's owner, except the shared pilot floor by design. |
| Product design | 5 | Consistent tokens and themes, but illustrations look amateur, Eco Board purpose unclear, two-page auth split | "Who is the Eco Board for?" A lobby screen; its redesign around live public data is in progress. |
| Performance | 7 | 100 on most pages; landing page animation costs 23 points on mobile (P6) | "Why is your home page slower than your app?" Its looping animations never pause; the fix pauses them off-screen. |
| Accessibility | 8 | 0 axe violations, keyboard and zoom pass; missing pause control (A4) | "Can a user stop the motion?" Only through the OS reduced-motion setting today; a pause toggle is being added. |
| SEO / content | 7 | Titles, descriptions, OG present; canonical/sitemap missing; several stale or wrong figures (N1-N8) | "Is the activity feed on your landing page real?" Two of its lines did not happen in the recorded day; they are being corrected. |
| SRE / operations | 6 | Backups before migrations, written rollback, cron with empty error log; no uptime check or error alerting, manual zip deploys | "How would you know the site is down at 2 am?" We would not; an uptime check is the first addition. |
| Data accuracy | 7 | Every savings figure reproduces exactly; trial results do not trace to their script (N4) | "Did users really complete 63% of tasks?" The recorded answers include 5 wrong ones; 50% without them, and the task list differs from the script. |

## Top 10 by severity ÷ effort (this round)

| Rank | Item | Sev / Effort | Status |
|---|---|---|---|
| 1 | N1 + N2 false landing feed lines | H / S | In progress |
| 2 | A4 pause control for motion | H / S | In progress |
| 3 | N4 trial results flagged before anyone quotes them | H / S | In progress |
| 4 | R11 merge #121 and #120 so `main` = live | H / S | Owner (blocked here) |
| 5 | X1 QR tokens leaked to every user | M / S | Fixed |
| 6 | X2 critical alerts cleared by any user | M / S | Fixed |
| 7 | X3 sign-up rate limit | M / S | Fixed |
| 8 | C9 reset keeps old overrides | M / S | Fixed |
| 9 | C10 after-hours ignores overrides | M / S | Fixed |
| 10 | X9 change the shared Super Admin password | M / S | Owner |

Just outside: P6 landing-page idle rendering (H / M), D9 and D10 figure and Eco Board redo (H / L).

## Decisions made while the owner was away

1. Merging PR #121 and #120 into `main` was blocked by this session's permission mode; the fixes branch from the
   live commit c55d2f9 instead, so nothing waits on the merge. The owner merges #121, #120 and the release PR.
2. The pilot-floor device switching by any approved user is treated as designed (C5), not as a security bug.
3. Critical alerts: ordinary users can still mark warnings and info read, but only the Super Admin clears a
   CRITICAL alert (the read flag is shared, so one user's click hid it from everyone).
4. Sign-up limit set at 20 per network address per 15 minutes, generous enough for a show booth on one Wi-Fi.
5. QR tokens go to the Super Admin and the place's creator only; pilot-floor QR codes stay a Super Admin task, as
   the Rooms page already showed the link only to the Super Admin.
6. The user-trial evidence was not rewritten (a teammate's record); the report now flags the mismatch instead.
7. Live passwords posted in chat were not used by any script; local tests used the local seed account.
8. Larger rewrites (C11 savings on a copy, X4 per-account lock, R3 demo JS removal, C6 shared `ui.js`) are left as
   proposals until after 26 Dec, as the brief asked.
9. A4 (motion with no pause control), decided by the owner on 22 Dec: no Pause button and no time limit; looping
   animations run whenever they are on screen. They still pause off screen and in a hidden tab, and devices set to
   reduce motion get none. Accepted risk: WCAG 2.2.2 (Pause, Stop, Hide, Level A) is likely not met for the
   looping illustrations.

## Releases on 22 and 23 December 2026

Each one: CI green on the exact commit, a database backup checked, its migration run twice on a copy, then a live check.

| Commit | What | Migration | Live check |
|---|---|---|---|
| f8ddf7d | UIU building: 15 floors and areas, 173 rooms, 1,312 devices; floor picker; visual pass | 024 | A whole day played live: peak near 325 kW, slowest 15-minute step 2.1 s |
| 10319d6 | CR-005: set up a building in one form; room, home, floor, building plans | 025 | `api/plan.php` 44 ms; the UIU campus is locked as a building |
| 98c130c | Sign-in page fits one screen; the card keeps its size; page cross-fade, charge line, drawn building | none | 12 screen sizes from 360x640 to 1920x950: no scrolling |
| 60a06d4 | CR-006: user names, confirmed email, password reset, My account | 026 | Pages, refusals and one answer for unknown names checked; Gmail accepted a real reset email, signed with DKIM |

Open:

- **Email delivery:** done on 23 December. The owner approved the SPF and DKIM records for `ecosync`; both validate in cPanel.
- **Recovery addresses:** the Super Admin and UIU accounts use `@ecosync.local`, which cannot receive email. Each needs a
  real address on My account.
- **Savings run time:** 3.9 s after a reset, 27.6 s with a whole building day stored (limit 120 s). Run it once before the show.
- **Rollback:** the previous zip, and the backup made before its migration (`~/ecosync-backups/ecosync-before-024|025|026.sql.gz`).
  Migrations 025 and 026 only add columns and a table, so the older code also runs on the newer database.
