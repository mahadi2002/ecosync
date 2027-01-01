# Final presentation (SCRUM-87, SCRUM-88)

| File | What |
|---|---|
| `slides.pdf` | 12 slides, 16:9, for a 10-minute talk with the live demo on slide 6 |
| `poster.pdf` | One A3 page: Problem, Solution, Results, How we built it, and the QR code |
| `project-show.html` | 5 slides and a spare one for the 3-minute pitch at the project show on 18 January 2027 (SCRUM-130); the script is `docs/project-show-pitch.md`. Build `project-show.pdf` with the same command |
| `slides.html`, `poster.html` | Their sources. Edit these, never the PDFs |
| `build-pdf.mjs` | Rebuilds both PDFs: `node docs/presentation/build-pdf.mjs` (Playwright with Chromium, as for the dry run) |
| `img/` | Screenshots from the app on the recorded weekday, and the QR code to https://ecosync.mahadihasantanmay.com |
| `who-built-what.md` | Each member's features, tickets and files (SCRUM-88) |
| `viva-questions.md` | 28 likely viva questions with short answers (SCRUM-88) |

The design is Mono Yellow, the same fonts and colours as the app (the ticket's "green theme" predates SCRUM-95).
Every number about EcoSync matches `docs/final-report.md` on 19 December 2026, except the test, coverage, rule, pull request, hosting and trial figures, which were updated on 22 and 23 December 2026 (tests and coverage from CI run 51137950193 on PR #129), and on the poster again on 1 January 2027 (CI run 53111866585 on PR #188); the two published grid figures on slide 2 come from `docs/research-figures.md` (medium-confidence rows).

## Who presents what

9 minutes 55 seconds before questions, each member on their own part.

| Slide | Topic | Presenter | Time |
|---|---|---|---|
| 1 | Title and team | Mahadi | 0:20 |
| 2 | Problem | Nushrat | 0:30 |
| 3 | Solution | Mahadi | 0:30 |
| 4 | Architecture | Mahadi | 0:40 |
| 5 | Rule engine and safety | Rohana | 0:40 |
| 6 | Live demo (`docs/demo-script.md`) | everyone | 5:00 |
| 7 | Results | Masud | 0:35 |
| 8 | Beyond the brief | Masud and Rohana | 0:35 |
| 9 | Quality evidence | Nushrat | 0:25 |
| 10 | How we worked | Mahadi | 0:20 |
| 11 | Limits and next | Mahadi | 0:20 |
| 12 | Thank you, questions | everyone | |

Time it in rehearsal 1 (SCRUM-46) and cut from slides 4 and 8 first if it runs over.

## To update before 8 January

| What | Slide | When | Who |
|---|---|---|---|
| Postman, manual-case, device, accessibility and trial (SUS) results replace the "results in January" card | 9 | after SCRUM-42, 60, 71, 81, 43 | Nushrat |
| Savings across three scenario days, and rules 1 and 2 in the per-rule split | 7, poster | after SCRUM-82 and SCRUM-76 (rerun the savings, retake `img/reports.png`) | Masud |
| The what-if planner and "best time to run" move from "Next" to "Beyond the brief" | 8, 11 | if SCRUM-84 and SCRUM-85 are merged | Masud, Rohana |
| The backup video's file name | 6 | after SCRUM-63 | Nushrat |
| Two published figures, once the sources are checked | 2, poster | after SCRUM-72 | Nushrat |

After each change run `node docs/presentation/build-pdf.mjs` and commit the HTML and the PDFs together.
