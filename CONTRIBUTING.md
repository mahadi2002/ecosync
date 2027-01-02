# How we work on EcoSync

Read this once before your first ticket. Every Jira ticket links here for the rules that apply to all work, so the ticket itself only says what is special about that task. Following it is what keeps PR reviews to one round.

## 1. The flow of one ticket

1. **Pick up.** Move the ticket to **In Progress** in Jira. Read the whole ticket, including "Depends on". If something is unclear, ask in a **ticket comment** before you start, not in the PR.
2. **Branch** from the latest `main`:
   ```
   git checkout main
   git pull
   git checkout -b feat/SCRUM-76-ev-and-setpoint
   ```
   Prefixes: `feat/` new behaviour, `fix/` bug, `test/` tests only, `docs/` documents only. Always put the ticket key in the name.
3. **Work in small commits** (see section 3).
4. **Run the checks** in section 5 on your machine. All must pass.
5. **Open the PR** against `main` (section 6). Move the ticket to **In Review** and paste the PR link in a ticket comment.
6. **Answer review comments** within 24 hours. Push new commits; do not force-push once review has started.
7. **Mahadi merges.** The ticket moves to **Done** only when the PR is merged and every acceptance criterion is ticked.
8. **Release:** nothing goes to the live server, not even a one-line fix, before a full backup of the running site is made and proven by restoring it ([docs/deploy-cpanel.md](docs/deploy-cpanel.md#the-full-backup)). The backup never goes into git, a PR or a chat.

Non-code tickets (testing, research, documents) follow the same flow. Their "PR" is either a PR that adds the file under `docs/` or `tests/`, or the finished document linked in the ticket. See section 8.

## 2. Definition of Ready (before you start)

A ticket is ready when it has a user story, numbered acceptance criteria, the files to touch, and every "Depends on" ticket is merged. If one is missing, comment on the ticket and tag Mahadi. Do not guess.

## 3. Commits

[Conventional Commits](https://www.conventionalcommits.org/) with the ticket key at the end:

```
feat(rules): pause EV chargers at high carbon (SCRUM-76)
fix(toggle): record simulated time on manual switches (SCRUM-77)
test(savings): per-rule split adds up to the total (SCRUM-78)
docs(manual): add the alerts page section (SCRUM-61)
```

One logical change per commit. Never commit `.env`, `vendor/`, `build/`, `site/dist/` or passwords.

## 4. Code rules (what reviewers check first)

The structure is layered. Keep each piece in its layer:

| Layer | Folder | Rule |
|---|---|---|
| API endpoint | `public/api/*.php` | Only: `Guard` (login, role, CSRF) → read input → call one service → `Response::ok` / `Response::created`. No SQL, no business logic. |
| Service | `src/Services`, `src/Simulation` | Business rules. Throws `ValidationException` (400), `ForbiddenException` (403), `NotFoundException` (404), `ConflictException` (409). |
| Repository | `src/Repositories` | The **only** place with SQL. Prepared statements with `?` only; never put a variable inside the SQL string. |
| Page | `public/*.html` + `public/assets/js/*.js` | Data goes into the page with `textContent`, never `innerHTML`. Calls go through `Api.get/post/...` in `api.js`, which adds the CSRF header. |

More rules:

- **Roles:** `SUPER_ADMIN`, `ADMIN` and `USER` (CR-002; see "Roles" in the README). The first two manage accounts and never see a place; the owner of the UIU campus runs its clock and rules. Check the role in the API with `Guard`, not only by hiding a button.
- **Safety:** a device with `safety_critical = 1` is never switched off by a rule. Every state change goes through `DeviceStateMachine`.
- **Time:** the app runs on Asia/Dhaka. "Now" in a place is the time of its clock in `sim_state` (`ClockRepository`): the simulated day in the UIU building, the real time everywhere else (CR-007).
- **Schema changes:** a new numbered, re-runnable file in `database/migrations/` (copy the style of `003_sprint3_tables.sql`), the same change in `database/schema.sql`, and seed rows in `database/seed.sql`. Mention it in the PR description.
- **New dependencies** (Composer or JS) need Mahadi's OK in the ticket first. Everything stays free.
- **Phones:** every page must work at 390 px wide with no sideways scroll. Tables use `class="stack"` with `data-label` on each cell.
- **Code map:** a new page or API gets a row in `docs/code-map.md`, a new document a line in `docs/README.md`. `CodeMapTest` fails without the row.
- **What's new:** a change that people notice gets a line in `public/whats-new.json`, in the same pull request. Say what it does for them in one plain sentence. `kind` is `new`, `improved` or `solved`; `"for": "admin"` or `"uiu"` hides it from everybody else. The next `id` is one higher, and `date` is the day it goes live.
- **Copy the nearest example.** For a new endpoint, copy `public/api/rules.php`; for its tests, copy `tests/Integration/RuleServiceTest.php` (service) and `EcoBoardApiTest.php` (HTTP answer). For a page, copy `rules.html` and `rules.js`. Matching the existing style is part of the review.

## 5. Checks to run before opening a PR

```
composer install
vendor/bin/phpunit
```

All tests must pass. The integration tests need MariaDB/MySQL; see `tests/README.md` for the `TEST_DB_*` settings.

Also, depending on what you changed:

| You changed | Also run |
|---|---|
| Any PHP | `composer analyse` (PHPStan level 6) must pass |
| Any PHP | `composer coverage` and check that your new class is covered (aim for 85%+) |
| A page or JS | Open it at 390 px and 1280 px wide in Chrome DevTools: no sideways scroll, nothing in the Console tab |
| `site/` or the demo data | `php site/build.php --out=site/dist`, then `node site/tests/smoke.mjs` and `node site/tests/demo.mjs` (see `site/DEPLOY.md`) |
| The demo flow | `node tests/rehearsal/dry-run.mjs http://127.0.0.1:8090/` (see `docs/demo-script.md`) |
| Schema | A fresh database from `schema.sql` + `seed.sql`, then run your migration twice on an old one: no error the second time |

CI runs the same tests on PHP 8.1, 8.2 and 8.5 for every PR to `main`, except one that changes only documents or pictures. A red CI means the PR is not reviewed yet.

## 6. Pull requests

- **Small:** one ticket per PR, ideally under 400 changed lines (data files like `timeline.json` don't count). Split bigger work; say how in the ticket first.
- **Title:** like a commit, e.g. `feat(rules): make rules 1 and 2 act (SCRUM-76)`.
- **Description:** fill in the template that GitHub shows. It asks for what changed, how you tested, the acceptance criteria ticked one by one, and screenshots for any UI change (390 px and 1280 px).
- **Reviewer:** Mahadi. You may ask a teammate for an early look by commenting on the ticket.

What gets a PR sent back most often, so check these yourself first:

1. A failing or missing test for the new behaviour.
2. SQL outside a repository, or a value placed inside an SQL string.
3. `innerHTML`, or a console error on the page.
4. A role checked only in the page and not in the API.
5. Sideways scroll at 390 px.
6. An acceptance criterion with no proof (test or screenshot).
7. Unrelated changes (reformatting, renamed files) mixed in.

## 7. Definition of Done

A ticket is **Done** when:

- [ ] Every acceptance criterion is met, with proof (a test, a screenshot or a document).
- [ ] New or changed behaviour has tests; `vendor/bin/phpunit` passes locally and in CI.
- [ ] Pages work at 390 px and 1280 px with no console errors.
- [ ] Docs that describe the change are updated in the same PR (`README.md` or `docs/api.md`, `docs/demo-script.md`, `docs/final-report.md` numbers).
- [ ] The PR is merged into `main`, and the ticket has a comment with the PR link.

## 8. Non-code tickets (testing, research, documents)

- **Where files go:**
  - test evidence → `docs/testing/` (e.g. `docs/testing/manual-test-cases.md`, `docs/testing/screenshots/`)
  - research → `docs/research-figures.md`
  - the user manual → `docs/user-manual/` (its `README.md` says which file to edit and how to build the PDF)
  - presentation → `docs/presentation/`
- **Screenshots:** PNG, named `page-device-what.png` (e.g. `zones-android-table-overflow.png`). Full window, with the address bar visible.
- **Sources:** every number has a link and the date you read it.
- You can add files through the GitHub website (Add file → Upload files → "Create a new branch" → Propose changes). That opens the PR for you.

### Logging a bug found in testing

Create a Jira **Task** with the label `bug` (the project has no Bug type), assigned to the page's owner (section 9), in the current sprint, and add a row to `docs/testing/bug-log.md`. Use:

```
Title:    [page] short description, e.g. "[zones] table overflows on Android"
Steps:    1. ... 2. ... 3. ...
Expected: what should happen
Actual:   what happened
Where:    device, browser and version, screen width
Severity: Blocker (demo can't continue) / Major (wrong result) / Minor (looks wrong)
Evidence: screenshot attached
Found by: SCRUM-xx (your test ticket)
```

## 9. Who owns what (who to ask)

| Area | Owner |
|---|---|
| Team lead and architect: setup, security core, CI, live data, simulation, savings, website, report, reviews, final say on scope; frontend and backend | Mahadi |
| Backend: rule engine, state machine, alerts, activity feed, zones and devices API, demo recorder | Rohana |
| Frontend and backend: dashboard, zones, reports, rules and Eco Board pages, QR check-in page, and their services | Masud |
| Testing and documentation: user trial, research, user manual, report evidence, video | Nushrat |

Stuck for more than an hour? Comment on the ticket with what you tried and the exact error, and tag the area owner. A short question early beats a long PR fix later.
