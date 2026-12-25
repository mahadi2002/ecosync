## Ticket

SCRUM-

## What changed

<!-- 2-4 lines: what the user or the code can now do. -->

## Acceptance criteria

<!-- Copy the numbered criteria from the ticket and tick each one, with where the proof is. -->

- [ ] 1.
- [ ] 2.

## How I tested

- [ ] `vendor/bin/phpunit` passes (number of tests: )
- [ ] New tests: <!-- file names -->
- [ ] UI checked at 390 px and 1280 px, no console errors (screenshots below)
- [ ] Site or demo checks, if `site/` changed

## Screenshots

<!-- For any page change: before / after, phone and desktop. -->

## Checklist (see CONTRIBUTING.md, sections 4 and 6)

- [ ] SQL only in repositories, prepared statements only
- [ ] API checks the role and CSRF with `Guard`
- [ ] `textContent` only, no `innerHTML`
- [ ] Schema change has a migration + `schema.sql` + `seed.sql` (or: no schema change)
- [ ] Docs updated (README, docs/api.md, demo script, report numbers) or not needed
- [ ] No unrelated changes, no secrets, no `vendor/` or `build/`
