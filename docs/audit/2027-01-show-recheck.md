# Full check before the project show, 1 and 2 January 2027

Every page and action was tried on local copies with every kind of account, then the live site was compared with git
without changing it. No Critical or High problem was found. The fixes (PR #197) are live since `abfa92a`, 2 January 2027,
about 08:37. PR #198 went live with them: no course, section or team names on the website.

| | Medium | Low | Total |
|---|---|---|---|
| Fixed | 16 | 26 | 42 |
| Open, a decision of the owner | 0 | 4 | 4 |
| Kept | 0 | 1 | 1 |
| **All** | 16 | 31 | 47 |

## What was checked

| Part | Checks | Result |
|---|---|---|
| Visitor and ordinary user | 584 | 552 passed, 13 failed (5 findings), 19 not tested |
| UIU account and the pitch | every button of the demo | passed; every figure calculated again by a separate program |
| Admin and Super Admin | 336 | 330 passed (4 findings) |
| Who may open what | 1,115 accesses, 154 form tokens | 1,110 and 154 as expected (3 findings and a note) |
| Design, phone, accessibility | 426 page views | 18 findings; axe (WCAG 2.2 A and AA) found one rule broken on one page |
| All code changes | read by a fresh reviewer | 9 small points, fixed |
| Automatic tests | 1,924 | none failed; on Windows 12 are skipped, 11 of them because Windows forbids symlinks |
| Live site | 120 public files | all equal to `c744fad` |

## Medium findings, all fixed

| ID | What a person saw | Commit |
|---|---|---|
| B1 | The bill splitter read "1,200" as two rooms of 1 and 200 | 7cf2ab2 |
| B2 | A society or mosque made smaller and larger again became an office building, a society with the wrong price | 761f867 |
| B3 | A guest without a place pressed "Make your own rule" and nothing happened | 8990051 |
| C-1 | One lost answer made the energy and power cut cards vanish | 131bf8d |
| D-1 | A refused new password counted as a wrong sign-in try | 7eb7756 |
| E1 | A removed guest could come back with an invitation for several people | d14a053 |
| F-1 | The picture on the start page and the list beside it did not tell the same story | 7a8833c |
| F-2 | The Eco Board cut three tiles in a browser window | c80414d |
| F-3 | During a power cut the top of the dashboard talked only about grid carbon | 131bf8d |
| F-4, F-5, F-7 | "Running..." could not be read, flow figures 7.7 px high on a phone, buttons cut off on a tablet | 5d14919 |
| F-6 | Weekly and Monthly listed all 1,311 devices: 83,000 px on a phone, now about 7,100 | 5d14919 |
| J-1 | "3 of 173 rooms in use" beside 200 kW of computers; people are counted in 5 rooms | 344d253 |
| J-2 | A power cut started while the clock still jumped began at a wrong hour | 344d253 |
| K-1 | After a release a browser could keep the old dashboard for a while and load the new script with it: the power cut box was empty. The server now asks browsers to check pages too | PR #200 |

Found after the release `abfa92a` and fixed in PR #200, not live before the release that AUDIT.md names: K-1 above, and
**H-1** (Low): the sign-in page scrolled a little in many tablet-sized and half-screen windows.

## Open, for the owner to decide

| ID | Severity | What | Advice |
|---|---|---|---|
| D-4 | Low | Reject on a sign-up sends its email at once, without a question | Ask first, like Deactivate |
| E2 | Low | Changing your own email shows whether another address has an account | After the show |
| E3 | Low | An opened invitation stays on a shared computer for the next person who signs in | After the show: let it end after an hour |
| F-17 | Low | The first button is yellow on the start page and black inside the app | After the show |

Kept: **C-4 (LEAD-4)**, the Eco Board is nearly empty right after a Reset. That is true for midnight. Press Go with 14:30 first.

## Not tested

A real phone, Safari and Firefox, a screen reader, a projector, the lamp, and a new sign-up on the live site.
