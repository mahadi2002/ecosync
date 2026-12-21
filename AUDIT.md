# EcoSync audit checklist

Audited on 21 December 2026, on `main` @ c21d3d1 and the live site https://ecosync.mahadihasantanmay.com (built from the same code as `f8705b7`).
Phase 1 was a read-only repo audit; Phase 2 a browser audit of 20 pages at 375, 768, 1280 and 1920 px, in light and dark, on the live site and on CI's build of `main`.
Tools: Chromium 153, Playwright 1.66.1, Lighthouse 12, axe-core 4, git, gh, curl.

**How to read this**
- **Verdict:** Keep / Fix / Rewrite / Remove / Redo / Add.
- **Severity:** H (users hit it, or it's wrong on the live site), M (visible quality or maintenance cost), L (tidy-up).
- **Effort:** S (under 1 hour, 1–2 files), M (a few hours or several files), L (a day or more, or a design decision first).
- **Evidence:** a command to run, or a screenshot. Screenshots and raw JSON were saved outside the repo (in the audit's scratchpad: `shots/`, `crops/`, `lh-live.json`, `a11yseo.json`) and are named here so they can be retaken.
- **Uncertain:** marked _(uncertain, n)_ when confidence is below 0.8.

Nothing in this file has been fixed yet. Phase 4 starts only after this checklist is approved.

## Repo

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| R1 | Two stale Claude worktrees (140 MB on disk); both branches have 0 commits missing from main, but both have uncommitted files | `.claude/worktrees/eloquent-meitner-bb4f8d` (1 file: `HANDOFF-CONTEXT.md`), `.claude/worktrees/zen-mclaren-83d067` (24 files: an abandoned first try at SCRUM-123, replaced by PR #99) | Remove (read the two handoff files first) | L | S | `git worktree list`; `git -C <wt> status --porcelain`; `git cherry origin/main <branch>` → no `+` |
| R2 | 6 local branches with 0 unique commits; their remotes are gone | `backup/old-main`, `feat/auth`, `feat/bootstrap-guard`, `feat/db-schema-seed`, `feat/user-approval`, `fix/login-hardening` | Remove | L | S | `git cherry origin/main <b> \| grep -c '^+'` → 0 for each |
| R3 | Local branches holding an older design that main replaced (Open-Meteo sunrise + Dhaka table vs `date_sun_info()`) | `feat/SCRUM-121-device-schedules` (5), `feat/SCRUM-122-after-hours` (10), `claude/zen-mclaren-83d067` | Remove _(uncertain, 0.8)_ | L | S | `git cherry -v origin/main feat/SCRUM-121-device-schedules` |
| R4 | 23 remote branches already fully on main | `docs/SCRUM-72-sources`, `docs/SCRUM-94-showcase`, `fix/site-hero-contrast`, `test/SCRUM-103-security-checks`, `docs/SCRUM-45-report-sections`, `fix/SCRUM-106-site-review`, `feat/SCRUM-111-appliances-monthly`, `feat/SCRUM-110-sites-floors-units-full`, `feat/device-crud`, `docs/site-plan`, `feat/sprint3-schema-scenario`, `chore/coverage-report`, `feat/SCRUM-112-setup-wizard`, `claude/scrum-112-wizard-test-179770776225263`, `feat/savings-report`, `test/selenium-login-toggle`, `docs/demo-script`, `integration/sprint3`, `feat/SCRUM-124-solar-yearly`, `fix/SCRUM-122-keep-on`, `fix/SCRUM-122-followups`, `fix/SCRUM-124-followups`, `docs/SCRUM-61-new-features` | Remove (a push: needs a separate yes) | L | S | `git cherry origin/main origin/<b>` → 0 `+` each |
| R5 | Remote branches whose work landed through other PRs | `feat/zone-crud` (PR #13 closed), `feat/SCRUM-110-sites-floors-units` (wip), `docs/SCRUM-113-platform-story` (wip), `claude/scrum-72-sources-179769075526886` (PR #83 closed), `claude/quirky-cori-jd19e0` (PR #80 closed), `integration/project-show-check` (PR #103, "check only, do not merge") | Remove _(uncertain, 0.75)_ | L | S | `git cherry -v origin/main origin/<b>`; `gh pr list --state all` |
| R6 | Two branches that may be course evidence | `claude/cool-allen-eim06b` (Masud's individual progress report for the faculty), `claude/handoff-1797829907` (session handoff) | Keep, or move the files into `docs/` | L | S | `git cherry -v origin/main origin/claude/cool-allen-eim06b` |
| R7 | Pre-coding question list, untracked; every question is answered in the final report | `EcoSync/team_questions.txt` (13 KB) | Remove | L | S | `git status` → `?? EcoSync/` |
| R8 | Byte-identical PNG stored twice | `docs/screenshots/ecoboard-lobby-after-run.png` = `docs/presentation/img/ecoboard.png` (406 KB); referenced from `docs/final-report.md` | Remove + repoint 1 link | L | S | `git ls-files -s` → same blob `c27b002` |
| R9 | `.gitkeep` files in folders that now have files | `docs/testing/a11y`, `public/api/public`, `public/api/simulation`, `public/assets/vendor`, `scenarios`, `src/Models`, `src/Services`, `tests/Unit`, `tests/postman` | Remove | L | S | loop over `git ls-files '*.gitkeep'` vs folder contents |
| R10 | Dev dependency used nowhere | `composer.json:18` `league/commonmark` | Remove _(uncertain, 0.75: run the site build after removing)_ | L | S | `git grep -i commonmark` → only composer.json and a note in `site/ARCHITECTURE.md` |
| R11 | Lighthouse HTML reports, 4.5 MB of the repo | `docs/testing/a11y/*.html` | Keep (graded evidence for SCRUM-81) | — | — | `du -cb` → 4,458,907 bytes |
| R12 | No `LICENSE`; composer says proprietary; 4 co-authors | `composer.json:5` | Add, after a team decision (not a default) | L | S | `ls LICENSE*` → none |
| R13 | No secrets; `.env` never committed; no build output in git | whole history | Keep | — | — | `git log --all --diff-filter=A -- .env` → empty; pattern scan → test fixtures only _(0.85: pattern scan, not gitleaks)_ |

## Code

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| C1 | **Live-site bug:** Cloudflare Pages redirects `alerts.html` to `/alerts`, so the "on the Alerts page" check fails and the after-hours list never opens there | `public/assets/js/nav-alerts.js:14` `/(^\|\/)alerts\.html$/` | Fix (match `alerts(\.html)?$`) | H | S | `curl -sI …/demo/alerts.html` → `308`, `Location: /demo/alerts`; shots `live_light_1280_demo-alerts.png` vs `local_light_1280_demo-alerts.png` |
| C2 | Duplicate backend: the demo re-implements login hashing, set-up validation, schedule windows and after-hours in JS, and the site build patches the app JS with 22 text rewrites | `site/src/demo/assets/demo-api.js` (1,588 lines; l.499-543, 649-803, 862-955, 965-1004); `site/SiteBuilder.php` `DEMO_JS_REWRITES` | Rewrite (decision first: host the real app per `docs/deploy-cpanel.md`, then shrink the demo to replay only) | H | L | `grep -c function demo-api.js` → 90; rewrites → 22 |
| C3 | Same helpers copied into every page script | `const $ = (id) => …` in 15 files; `function showMessage` in 14 (12 identical), e.g. `public/assets/js/alerts.js:13`, `checkin.js:7` | Fix (move to `api.js`, which every page loads first) | L | M | `md5sum` of each copy → 12× `85968b9b` |
| C4 | Site fonts duplicated | `site/src/fonts/*` (6 files, 111 KB) = `public/assets/fonts/*`; `site/SiteBuilder.php:998` already copies from `public/` | Remove (copy to `/fonts/` in the build) | L | S | `git ls-files -s` → same blobs |
| C5 | README is 604 lines; about 400 of them are API reference repeated in the report and manual | `README.md:198-604` (from "Dashboard API" on) | Rewrite (move to `docs/api.md`, keep setup + links) | M | M | `grep -n '^## ' README.md` → 27 sections |
| C6 | Interface with one implementation | `src/Repositories/StateChangeListener.php` | Keep (keeps Repositories from importing Devices) _(uncertain, 0.7)_ | — | — | `git grep StateChangeListener -- src` |
| C7 | Factories, own autoloader, own `.env` parser | `src/Services/*Factory.php`, `src/bootstrap.php`, `src/Env.php` | Keep (composition roots; no Composer at run time, NFR-07) | — | — | 3 / 7 / 21 callers |
| C8 | Docs for the dropped live-server plan read as current | `site/SERVER.md`, `site/CR-001-live-app.md` | Fix (a "historical" note at the top) | L | S | final report ADR-5: server dropped 19 Dec |

## Design

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| D1 | App header wraps to 2 rows on every app page at 1024 px, and at 1280 px once the Alerts badge shows a count | `public/assets/css/app.css:137` `.topbar`, `:174` `.nav` (both `flex-wrap: wrap`); all `demo/*` at 1024; `demo/reports` 1280 | Fix (collapse into the menu earlier, or move the theme button into the menu) | H | M | wrap.mjs: theme button y=102 at 1024 vs 58; wrap2.mjs: header 121 px with "Alerts 24" vs 69; crop `demo-reports_1280_light.png` |
| D2 | Orphan 6th KPI card in a 5-column grid | `public/assets/css/app.css:191` `.kpis` `repeat(auto-fit, minmax(190px, 1fr))`; `demo/dashboard` 1280 + 1920 | Fix (3- or 6-column grid) | M | S | crops `demo-dashboard_1280_dark.png`, `demo-dashboard_1920_light.png` |
| D3 | KPI numbers out of line when a label wraps ("Best time to run heavy loads") | `public/assets/css/app.css:193-194` `.kpi h2`, `.kpi .value`; `demo/dashboard` 1280 | Fix (fixed label height or shorter label) | L | S | same crops |
| D4 | Phone dashboard shows no KPI on its first screen (banners + simulation panel fill 812 px) | `public/dashboard.html:78` (`.kpis` after the sim panel); `demo/dashboard` 375 | Redo order (KPIs first on narrow screens) | M | M | crop `demo-dashboard_375_light.png` |
| D5 | Demo warning cut off on phones ("Sensor…"): visitors can't read that reload resets everything | `site/src/demo/assets/demo.css:7` (`white-space: nowrap; text-overflow: ellipsis`); `demo/*` 375 | Fix (wrap onto 2 lines, or shorter text) | M | S | crops `demo-dashboard_375_light.png`, `demo-zones_375_dark.png` |
| D6 | Display tracking on small headings: 16 px banner title at −0.4 px looks squeezed | `public/assets/css/app.css:62` `h1, h2, h3 { letter-spacing: -0.025em }`; after-hours banner, all widths | Fix (tight tracking only at 24 px and up) | L | S | measure.mjs: h2 16px ls −0.4px; crop `demo-dashboard_1920_light.png` |
| D7 | The same 12 tokens are defined separately in two stylesheets | `site/src/site.css:10-30` and `public/assets/css/app.css` `:root` | Rewrite (one shared `tokens.css`) | M | M | `comm` of token names → 12 shared |
| D8 | No type, spacing or motion scale: 17–19 font sizes, 41–42 padding values, 11 radii in each file | `site.css`, `app.css` | Add (scale tokens; adopt gradually) | M | L | `grep -oE 'font-size:…' \| sort -u \| wc -l` → 19 / 17 |
| D9 | Two button naming schemes | `site/src/site.css:72` `.btn/.btn-primary/.btn-ghost` vs `public/assets/css/app.css:72` `button` + `.secondary/.danger/.small` | Fix (after D7) | L | M | grep of the button selectors |
| D10 | No pressed (`:active`) state on any button, and no `:disabled` style on the site | `site/src/site.css:72`, `public/assets/css/app.css:72` | Add (`transform: scale(.97)`, 160 ms ease-out) | L | S | `grep -c ':active'` → 0 / 0 |
| D11 | Six infinite animations at once in the hero (two 80 px-blurred blobs, a floating card, 3 dash flows, a sun spin, a pulse) | `site/src/site.css:152` `.aurora::before/::after`, `:286` `.float`, `:287-288` `.flow`, `:254` `.sun`; `index` all widths | Fix (keep only the power-flow dashes) | M | S | index.html markup l.36-100; emil-design-eng: motion needs a purpose; HIG restraint |
| D12 | Page-load entrance runs 0.8 s plus a 0.24 s stagger | `site/src/site.css:283-285` `.rise` | Fix (300–400 ms, one easing token) | L | S | CSS source |
| D13 | Every element fades its colours for 350 ms when the theme changes | `site/src/site.css:47`, `public/assets/css/app.css:59` | Fix (≤200 ms or none) | L | S | CSS source |
| D14 | Hierarchy, whitespace and one primary action per view on desktop; dark theme on 160/160 pages | all pages 1280/1920 | Keep | — | — | shots `live_*_1280_*`, `live_dark_*` |

## Performance

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| P1 | Dashboard layout shift: KPI cards render with no space reserved | `public/dashboard.html:78`, `public/assets/css/app.css:191`; `demo/dashboard` mobile + desktop | Fix (min-height on `.kpi` / placeholder values) | H | S | Lighthouse CLS 0.645 (m) / 0.327 (d), shift element `section.kpis` |
| P2 | Eco Board layout shift: big numbers resize when values arrive | `public/assets/css/ecoboard.css:13` `.tile .big`, `public/ecoboard.html:28,33,38`; `demo/ecoboard` desktop | Fix (fixed line box, `font-variant-numeric: tabular-nums`) | M | S | Lighthouse CLS 0.473 / 0.305, shift element `p.big` |
| P3 | Home page blocks the main thread on mobile: style, layout and render work, not script | `site/src/site.css:152` (blurred animated blobs) and the other hero animations; `index` mobile | Fix (same change as D11; re-measure) _(uncertain, 0.6: cause not isolated)_ | M | S | Lighthouse TBT 5,870 / 2,960 / 160 ms over 3 runs; Style & Layout 1.3–2.2 s, Script 50–79 ms |
| P4 | Slow on 3G: index FCP 5.7 s, LCP 6.5 s; dashboard LCP 8.9 s | `index`, `demo/dashboard`, 400 ms RTT / 400 kbps / 4× CPU | Fix (preload the 2 main fonts, inline critical CSS; re-measure) _(uncertain, 0.7)_ | M | M | `lh-live.json` slow3g rows |
| P5 | Other pages fast and light: perf 98–100, 80–223 KB | faq, docs, progress, how-it-works, demo/index, setup, reports | Keep | — | — | `lh-live.json` |

## Accessibility

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| A1 | 0 axe violations (WCAG 2.0/2.1/2.2 A+AA) on 20 pages in both themes; Lighthouse a11y 100 on 10 pages | all | Keep | — | — | `a11yseo.json` axe: [] _(automated checks find about a third of issues)_ |
| A2 | 2 of 40 Tab stops show no outline or shadow (may use another focus cue) | `public/monthly.html`; `demo/monthly` 1280 | Fix after a manual check _(uncertain, 0.6)_ | L | S | a11yseo focus[]: monthly 2/40 |
| A3 | Tap targets under 24 px at 375: zones 21, dashboard 12, planner 9, setup 7; some are exempt inline links | `demo/zones`, `demo/dashboard`, `demo/planner`, `demo/setup` at 375 | Fix the non-inline ones _(uncertain, 0.6)_ | M | M | `live-results.json` smallTargets |
| A4 | Two `<h1>` on the login page | `public/login.html:34` and `:51` (`#account-name`) | Fix (second becomes `h2`) | L | S | `grep '<h1' public/login.html` |
| A5 | Reduced motion switches every animation off | `site/src/site.css:302`, `public/assets/css/app.css:374` | Keep | — | — | CSS source |
| A6 | No screen-reader pass yet (NVDA or TalkBack) | all | Add (manual test, one main task per page) | M | M | not run in this audit |

## SEO

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| S1 | Title, description, canonical, OG, Twitter, `lang` and one h1 on every page; 404 is `noindex`; robots.txt and sitemap.xml served | all 20 pages | Keep | — | — | `a11yseo.json` seo[]; `curl /robots.txt`, `/sitemap.xml` → 200 |
| S2 | Home description is 192 characters (cut at about 155–160) | `site/src/index.html:7` | Fix (≤155 characters) | L | S | seo[] `desc(192)` |
| S3 | Two title styles: "FAQ: EcoSync" vs "Dashboard - EcoSync" | `site/src/faq.html:6` vs `public/dashboard.html:7` (14 app pages) | Fix (one separator) | L | S | seo[] titles |
| S4 | 14 demo app pages are indexable, including login, sign-up and check-in | `public/*.html` (0 robots meta) as served under `/demo/` | Fix (`noindex` on the demo copies in the build) _(uncertain, 0.75: product choice)_ | L | S | `git grep '<meta name="robots"' -- public` → 0 |
| S5 | Strong headers: CSP `default-src 'self'`, HSTS 1 year, nosniff, DENY, `no-referrer`, Permissions-Policy | site response headers | Keep | — | — | `curl -sI https://ecosync.mahadihasantanmay.com/` |

## Content

| # | Item | File:line or page+viewport | Verdict | Sev | Effort | Evidence |
|---|---|---|---|---|---|---|
| T1 | Final report still calls room climate (SCRUM-123) "planned" and "not read"; it is merged (PR #99) | `docs/final-report.md:36`, `:538`, `:549` | Fix | M | S | `gh pr view 99` → merged |
| T2 | Eco Board shows a 12-hour real-clock time; every other page shows simulated 24-hour time | `public/assets/js/ecoboard.js:77` (`toLocaleTimeString`); `demo/ecoboard` 1920 | Fix (24 h, or the simulated clock) | L | S | crop `demo-ecoboard_1920_dark.png` |
| T3 | WattTime source link answers 403 to scripts, even with a browser user agent | `site/src/index.html:346` | Fix if it fails in a real browser too _(uncertain, 0.6)_ | L | S | `curl -A Chrome … → 403` |
| T4 | Eco Board ranks a "Greenest" room at 0.00 kWh per occupied hour while 0 of 5 rooms are in use; the README says rooms under 60 occupied minutes are not ranked | `demo/ecoboard` 1920 (demo data path in `site/src/demo/assets/demo-api.js`) | Fix after a check _(uncertain, 0.6)_ | L | M | crop `demo-ecoboard_1920_dark.png`; README "Eco Board leaderboard" |

## Top 10 by severity ÷ effort

Score = severity (H 3, M 2, L 1) ÷ effort (S 1, M 2, L 3). Ties go to the item a user sees first.

| Rank | # | Item | Sev | Effort | Score |
|---|---|---|---|---|---|
| 1 | C1 | Live Alerts page never opens the after-hours list (`nav-alerts.js:14`) | H | S | 3.0 |
| 2 | P1 | Dashboard layout shift 0.645 (`section.kpis`) | H | S | 3.0 |
| 3 | D5 | Demo warning cut off on phones (`demo.css:7`) | M | S | 2.0 |
| 4 | D2 | Orphan 6th KPI card (`app.css:191`) | M | S | 2.0 |
| 5 | D11 + P3 | Six infinite hero animations; likely the home-page blocking time (`site.css:152`) | M | S | 2.0 |
| 6 | P2 | Eco Board layout shift 0.473 (`ecoboard.css:13`) | M | S | 2.0 |
| 7 | T1 | Final report calls SCRUM-123 "planned" (`final-report.md:36, 538, 549`) | M | S | 2.0 |
| 8 | D1 | App header wraps at 1024, and at 1280 with an alert badge (`app.css:137, 174`) | H | M | 1.5 |
| 9 | R1–R10 | Repo clean-up batch (worktrees, branches, duplicate PNG, `.gitkeep`, unused dev dep, old notes) | L | S | 1.0 |
| 10 | D10 | Pressed state for buttons (`site.css:72`, `app.css:72`) | L | S | 1.0 |

Next after these, at 1.0: D3, D6, D12, D13, A4, S2, S3, T2. Large, with a decision first: C2 (retire the JS twin of the backend) and D7/D8 (one token file with type and spacing scales).

## Phase 4 results (top 10, branch `chore/audit-top10`, not pushed)

Checked without PHP on this PC: CI's build of `main` with this branch's changed files laid over it, served the way Cloudflare Pages serves it (`/x.html` → 308 → `/x`), plus the live site with the changed files swapped in for layout-shift runs. PHPUnit, PHPStan and the PHP site build were **not** run here; CI runs them on push.

| # | Status | Measured after the change |
|---|---|---|
| C1 | Fixed | Alerts at `/demo/alerts`: after-hours list closed before ("Show them"), open after ("Hide") |
| P1 | Partly fixed | Dashboard CLS, live timing: 0.608 → 0.169 (375 px), 0.281 → 0.147 (1350 px). Lighthouse local: mobile perf 69 → 93, desktop CLS 0.32 → 0.188. The rest is the after-hours banner, which only appears when devices are on after hours |
| D5 | Fixed | Demo bar at 320/375 px: 2 lines (59 px), Back to site link visible (was cut off) |
| D2 | Fixed (also D3) | Dashboard KPIs 3+3 at 768-1920, 2+2+2 on phones; the 3-card pages fill one row |
| D11 + P3 | Fixed | Home page, Lighthouse mobile, 7 runs each: TBT median 970 → 270 ms (worst 5,730 → 620), perf median 77 → 92. Only the power-flow dashes still loop |
| P2 | Partly fixed | Eco Board CLS, live timing: 0.374 → 0.087 (375 px); 0.52-0.81 → 0.34-0.63 (1350 px, 3 runs). The rest is the greenest-rooms list filling in |
| T1 | Fixed | Report scope, §3.5 table, limitations and done-list now say room climate is built (PR #99) |
| D1 | Fixed | Header one row at 761/1024/1240/1241/1280/1366/1440/1920 with "Alerts 24"; menu button below 1240 px; name shown from 1440 px |
| R1-R10 | Done locally | 2 worktrees (140 MB) and 11 local branches removed (tips and handoff notes saved outside the repo); duplicate PNG, 9 `.gitkeep`s and `league/commonmark` removed. **Not done:** R4/R5 remote branches (a push, waiting for a yes); R6, R11, R13 Keep; R12 is a team decision |
| D10 | Done | App and site buttons read `scale(.97)` while pressed, `none` after |

Whole-site check after the change: 160 screenshots (20 pages × 4 widths × 2 themes), 0 console errors, 0 failed requests, 0 sideways scroll. Lighthouse Accessibility, Best Practices and SEO stay 100 on all 10 audited pages, mobile and desktop.
