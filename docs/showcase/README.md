# Showcase and competition entry (SCRUM-94)

Material for a project show, a student competition or a short IEEE-style paper about EcoSync. Every number is taken from this repository on `main` (commit f2dc242, 19 December 2026), and each file says which file each number comes from.

## Files

| File | What it is |
|---|---|
| [venues.md](venues.md) | Three kinds of venue (UIU CSE Project Show, inter-university project competitions, IEEE-format paper calls) with deadlines read on the organisers' own pages, or "deadline not published yet" |
| [comparison.md](comparison.md) | EcoSync next to Home Assistant, OpenEMS, Eclipse VOLTTRON and Siemens Desigo CC on cost, carbon awareness, what-if planning, safety, rule editing and open source, with a source URL for every claim and a list of where the others win |
| [abstract.md](abstract.md) | 246-word abstract, with the source of each number |
| [short-paper.md](short-paper.md) | 4-page IEEE-conference-style paper in Markdown (Abstract, Index Terms, I to VI, References in IEEE format), with an evidence table at the end that is not part of the paper |
| [pitch.md](pitch.md) | One-minute stand pitch, 125 words, with the source of each line |

## Numbers used, and where they come from

| Number | Source |
|---|---|
| 204.33 kWh without rules, 173.34 kWh with rules, 30.99 kWh saved (15.2%), 17.05 kg CO2, BDT 247.92 | `docs/final-report.md` §6; `site/demo-data/extras.json`; the live site's `site/src/index.html` shows the same rounded values |
| Exam week 25.23 kWh (11.0%), holiday 0 | `docs/final-report.md` §6 |
| 1,005 PHPUnit tests, 2,758 assertions, 10 skipped; 91.92% lines; RuleEngine and DeviceStateMachine 100% | GitHub Actions CI run 50497118456 on commit f2dc242 |

The showcase site (`site/src/index.html`, `site/src/faq.html`) still says **936** tests and the report draft (`docs/final-report.md` §5.1, §5.2) says **872** tests and 90.84% coverage. Those are older counts; someone should update them to the CI figures above.

## What still needs the team

1. **Choose the venue.** `venues.md` lists options only. Picking and submitting are the team's decision. The UIU Fall 2026 show and the next inter-university competitions have no published deadline yet; ICDRET 2027 closes on 1 March 2027.
2. **SUS score and trial results.** The user trial (SCRUM-43) has not run, so there is no System Usability Scale score. The paper (§IV-C) and the abstract say so; add the score after the trial. Same for the dashboard update time (NFR-02, SCRUM-71).
3. **IEEE template.** `short-paper.md` only follows the IEEE section layout. Paste it into the chosen venue's official IEEE template (Overleaf or Word), add figures (architecture, per-rule chart from `docs/diagrams/`), and check the page limit there.
4. **Check the references.** References taken from `docs/research-figures.md` were mostly read from search extracts; SCRUM-72 checks them. The "not found on the page read" cells in `comparison.md` should also be checked before a judge asks.
5. **Competition rules.** The IIUC inter-university showcase allowed teams of up to 2 in its 2025 edition; EcoSync has 4 members.
6. **Mahadi's approval before any submission.** Nothing in this folder has been sent anywhere.
