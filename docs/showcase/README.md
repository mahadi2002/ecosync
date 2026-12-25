# Showcase and competition entry (SCRUM-94)

Material for a project show, a student competition or a short IEEE-style paper about EcoSync. Numbers are from this repository, updated on 22 December 2026 (rules, test figures, hosting and the user trial); each file says which file each number comes from.

## Files

| File | What it is |
|---|---|
| [venues.md](venues.md) | Three kinds of venue (UIU CSE Project Show, inter-university project competitions, IEEE-format paper calls) with deadlines read on the organisers' own pages, or "deadline not published yet" |
| [comparison.md](comparison.md) | EcoSync next to Home Assistant, OpenEMS, Eclipse VOLTTRON and Siemens Desigo CC on cost, carbon awareness, what-if planning, safety, rule editing and open source, with a source URL for every claim and a list of where the others win |
| [abstract.md](abstract.md) | 265-word abstract, with the source of each number |
| [short-paper.md](short-paper.md) | 4-page IEEE-conference-style paper in Markdown (Abstract, Index Terms, I to VI, References in IEEE format), with an evidence table at the end that is not part of the paper |
| [pitch.md](pitch.md) | One-minute stand pitch, 125 words, with the source of each line |

## Numbers used, and where they come from

| Number | Source |
|---|---|
| 204.33 kWh without rules (everything on all day), 140.72 kWh with rules, 43.21 kWh saved (21.1%), 25.73 kg CO2, BDT 615.65, and 20.40 kWh of car charging held back, not counted | `docs/final-report.md` §6; `site/demo-data/extras.json`; the live site's `site/src/index.html` shows the same rounded values |
| Exam week 18.31 kWh (8.0%), holiday 0 | `docs/final-report.md` §6 |
| 1,456 PHPUnit tests, 8,557 assertions, 10 skipped; 89.95% lines; RuleEngine and DeviceStateMachine 100% | GitHub Actions CI run 50969941080 on c55d2f9, 22 December 2026 |
| Trial: 5 students, SUS 74.0; 25 of 40 tasks recorded without help, 20 of 40 correct | `docs/final-report.md` §5.7 |

The showcase site, the report (§5.1, §5.2), the slides, the poster and the viva answers use the same CI figures.

## What still needs the team

1. **Choose the venue.** `venues.md` lists options only. Picking and submitting are the team's decision. The UIU Fall 2026 show and the next inter-university competitions have no published deadline yet; ICDRET 2027 closes on 1 March 2027.
2. **Trial record and timing.** The user trial (SCRUM-43) ran on 21 December 2026, but the tasks in `docs/testing/user-trial.md` do not match the trial script and one recorded answer is wrong (`docs/final-report.md` §5.7). Confirm the record with whoever ran it before a submission. The dashboard update time (NFR-02, SCRUM-71) is still not measured.
3. **IEEE template.** `short-paper.md` only follows the IEEE section layout. Paste it into the chosen venue's official IEEE template (Overleaf or Word), add figures (architecture, per-rule chart from `docs/diagrams/`), and check the page limit there.
4. **Check the references.** References taken from `docs/research-figures.md` were mostly read from search extracts; SCRUM-72 checks them. The "not found on the page read" cells in `comparison.md` should also be checked before a judge asks.
5. **Competition rules.** The IIUC inter-university showcase allowed teams of up to 2 in its 2025 edition; EcoSync has 4 members.
6. **Mahadi's approval before any submission.** Nothing in this folder has been sent anywhere.
