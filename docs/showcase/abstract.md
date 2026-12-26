# EcoSync: abstract (SCRUM-94)

For a project show entry, a competition form or the paper. Word count is given at the end. Every number comes from the repository; sources are listed under the text.

**EcoSync: Carbon-Aware Rule-Based Energy Management for a University Campus Floor**

Mahadi Hasan Tanmay, Rohana, Masud Sarrowar, Nushrat Shormi
United International University, Dhaka, Bangladesh

University classrooms often leave air conditioners, lights and projectors running in empty rooms, and in Bangladesh each wasted kilowatt-hour comes from a grid that runs mostly on fossil fuels. We present EcoSync, a carbon-aware building management web application for one campus floor. EcoSync tracks zones and devices, reads weather and grid carbon intensity, and runs twelve priority-ordered rules: five that save energy when carbon is high, rooms are empty or sunlight is strong, five that restore comfort once the reason for a saving has passed, and two that manage rooftop solar and the grid peak. A device state machine guarantees that no rule can switch off or pause a safety-critical device. To measure the effect, EcoSync replays the same simulated day twice, without and with the rules, and splits the saving per rule. A what-if planner runs the same replay for any rule set before it is switched on. On a modelled UIU weekday with five zones and 13 devices, the rules cut energy from 204.33 kWh, with every device on all day, to 140.72 kWh, of which 43.21 kWh (21.1%), 25.73 kg CO2 and BDT 615.65 are saved. The rest is electric-vehicle charging held back in the high-carbon evening, which we do not count as a saving. An exam-week day saves 8.0%, and a holiday saves nothing. Most of the weekday saving comes from switching off air conditioners in empty rooms. The system is written in plain PHP with MariaDB, is hosted online, and is checked by 1,456 automated tests with full line coverage of the rule engine and state machine. The results come from simulated days, not metered use. A trial with five students gave a mean usability (SUS) score of 74.0; its task record has known gaps.

**Word count: 290** (title, authors and this line not counted; counted with `wc -w` on the paragraph).

## Where each number comes from

| Number | Source |
|---|---|
| 12 rules (5 saving, 5 comfort, 2 solar and grid) | `docs/final-report.md` §2.4; `docs/api.md` "The rules and their order" |
| 5 zones, 13 devices | `database/seed.sql`; `docs/final-report.md` §9.1 |
| 204.33, 140.72, 43.21 kWh, 21.1%, 25.73 kg, BDT 615.65 | `docs/final-report.md` §6; `site/demo-data/extras.json` (`baseline_kwh` 204.332, `automated_kwh` 140.724, `saved_kwh` 43.208, `co2_saved_kg` 25.725, `bdt_saved` 615.65); `site/src/index.html` shows the same rounded values |
| Exam week 8.0%, holiday 0 | `docs/final-report.md` §6, "Other kinds of day" |
| ACs in empty rooms are most of the saving (33.82 of 43.21 kWh); EV charging held back 20.40 kWh, apart | `docs/final-report.md` §6, saving per rule |
| 1,456 tests, rule engine and state machine at 100% lines | GitHub Actions CI run 50969941080 on c55d2f9, 22 December 2026: "Tests: 1456, Assertions: 8557, Skipped: 10"; `App\Simulation\RuleEngine` 169/169 lines, `App\Services\DeviceStateMachine` 31/31 lines |
| Hosted online | `docs/final-report.md` §7, ADR-6 |
| SUS 74.0, five students | `docs/final-report.md` §5.7 |

