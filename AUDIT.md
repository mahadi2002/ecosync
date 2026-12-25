# EcoSync audit: where it stands

The app was audited in rounds between 21 and 26 December 2026: code, functions, calculations, security, design, use,
accessibility and speed. This page holds the verdict and what is still open. Every finding with its evidence, the
releases, the way back, the scores and the test results are in the full history:
[docs/audit/2026-12-second-round.md](docs/audit/2026-12-second-round.md).

**Verdict: READY.** The live version is `f167e4f` (PR #154, 26 December 2026, about 01:37). No critical problem was
found, on the branch or live.

| Second round | High | Medium | Low | Total |
|---|---|---|---|---|
| Fixed | 2 | 34 | 47 | 83 |
| Partly fixed | 0 | 1 | 0 | 1 |
| Open | 0 | 3 | 1 | 4 |
| Kept | 0 | 1 | 8 | 9 |
| **All** | 2 | 39 | 56 | 97 |

## Still open

| ID | Severity | Status | Item | What to do |
|---|---|---|---|---|
| LEAD-4 | Medium | Open | The Eco Board looks dead when the clock is paused at 00:00 after a Reset. It is not stuck and needs no job | The UIU account presses **Play** before the board is shown |
| REPO-13 | Medium | Open | GitHub cannot run the checks (billing limit), so pull requests were merged on local results | Fix the limit on GitHub's billing page |
| PERF-2 | Medium | Open | The speed of the pages on a normal computer or phone is not known: the test browser on the laptop adds a pause of its own | Measure the live site with PageSpeed Insights |
| REPO-6 | Medium | Partly fixed | PHP 8.1 and MariaDB 10.6 are both out of support. The code runs on PHP 8.1 to 8.6; the host still runs 8.1 and offers up to 8.4 | After the show, change the version as in [docs/deploy-cpanel.md](docs/deploy-cpanel.md#a-newer-php-and-mariadb), and ask the host about MariaDB |
| REPO-9 | Low | Open | Old commits carry tool names | The owner's decision; the history is not rewritten |

## Only the owner can do

- Put real, confirmed email addresses on the Super Admin and UIU accounts.
- Change any password that was printed in the README or pasted in a chat.
- Fix the GitHub billing limit, so that the checks run again.
- Decide on an uptime check.
- Change the host to PHP 8.4 after the show (REPO-6).

## Kept on purpose

- **AU2-1:** rule 8 switches an AC on again after a person switched it off, once the 60 minutes are over.
- **CALC-7:** right after Reset the board shows 12.61 kW, because no reading exists yet; it is right after one step.
- **LEAD-10:** sections of the start page wait for scrolling; print, no JavaScript and reduced motion show everything.
- **LEAD-14:** there is empty space around the sign-in form, because the card has one size in both modes.
- **AD-16:** each page change moves twice; reduced motion switches it off.
- **LEAD-11, A11Y-1, PERF-1, SEO-1:** checked and found good, nothing to change.

## Older rounds

They are in git history, as `AUDIT.md` at these commits: 21 December `307d3bf`, 22 December `d65cc4b`, 23 and
24 December (first round, 103 items) `f4c2ec2`. Comments in the code such as "AUDIT.md D10" mean the version of 21 December.
