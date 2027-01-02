<!--
Before submission: paste this text into the official IEEE conference template
(Overleaf "IEEE Conference Template" or the IEEE Word template) of the chosen venue.
This Markdown file only follows the IEEE section layout; it is not the template.
Check the venue's page limit, font and reference rules there. Do not submit without
Mahadi's approval. Items marked [TO ADD] wait for work that has not happened yet.
-->

> **Draft for the team (SCRUM-94).** Paste into the official IEEE conference template (Overleaf or Word) of the chosen venue before submission. Target: 4 IEEE pages, about 2,200 to 2,600 words of body text. Current length, abstract to conclusion: about 2,600 words of text plus two tables (about 2,800 with the tables), counted with `wc -w`. Numbers are from the repository, updated on 22 December 2026; the source file is named in the evidence table at the end of this file, which is not part of the paper.

# EcoSync: Carbon-Aware Rule-Based Energy Management for a University Campus Floor

Mahadi Hasan Tanmay, Rohana, Masud Sarrowar, Nushrat Shormi
*United International University, Dhaka, Bangladesh*

***Abstract*—University classrooms often leave air conditioners, lights and projectors running in empty rooms, and in Bangladesh each wasted kilowatt-hour comes from a grid that runs mostly on fossil fuels. We present EcoSync, a carbon-aware building management web application for one campus floor. EcoSync tracks zones and devices, reads weather and grid carbon intensity, and runs twelve priority-ordered rules: five that save energy when carbon is high, rooms are empty or sunlight is strong, five that restore comfort once the reason for a saving has passed, and two that manage rooftop solar and the grid peak. A device state machine guarantees that no rule can switch off or pause a safety-critical device. To measure the effect, EcoSync replays the same simulated day twice, without and with the rules, and splits the saving per rule. A what-if planner runs the same replay for any rule set before it is switched on. On a modelled UIU weekday with five zones and 13 devices, the rules cut energy from 204.33 kWh, with every device on all day, to 140.72 kWh, of which 43.21 kWh (21.1%), 25.73 kg CO2 and BDT 615.65 are saved. The rest is electric-vehicle charging held back in the high-carbon evening, which we do not count as a saving. An exam-week day saves 8.0%, and a holiday saves nothing. Most of the weekday saving comes from switching off air conditioners in empty rooms. The system is written in plain PHP with MariaDB, is hosted online, and is checked by 1,456 automated tests with full line coverage of the rule engine and state machine. The results come from simulated days, not metered use. A trial with five students gave a mean usability (SUS) score of 74.0; its task record has known gaps.**

***Index Terms*—building energy management, carbon-aware control, occupancy-based control, rule engine, safety-critical devices, simulation, smart campus.**

## I. Introduction

On a university campus, classroom air conditioners (ACs), lights and projectors often stay on after a class ends. Nobody sees, in real time, how much power the floor draws or how carbon-intensive the grid is at that hour. In Bangladesh the second question matters: published estimates put the grid's carbon intensity between about 588 gCO2/kWh (direct emissions, 2022) [9] and about 694 gCO2e/kWh (lifecycle, 2024) [10]. The evening hours are also the system peak [11].

Commercial building management systems target whole buildings and budgets a single department does not have; open-source home platforms are built for a household, not for shared rooms with roles and safety rules. We set out to build a small system that a department could run on one laptop and that answers three questions for a facility manager: what is on now, what should switch off, and how much did the automation actually save.

EcoSync is a web application for one building floor. Its contributions are:

1. a rule engine with twelve priority-ordered rules that act on occupancy, grid carbon intensity, solar power and outdoor temperature: saving rules, comfort rules that undo only what a rule did, and two solar and grid rules;
2. a device state machine through which every change passes, so that no rule can switch off or pause a safety-critical device;
3. a savings measurement that replays the same day with and without the rules and assigns each part of a device's saving to one rule, so the rows add up to the total;
4. a what-if planner that runs the same replay for any rule set and scenario day before anyone switches the rules on.

## II. Related Work

**Savings from occupancy-based control.** A meta-analysis of 240 savings estimates from 88 papers and case studies found that occupancy sensors save on average 24% of lighting energy in commercial buildings [1]. For HVAC, a PNNL simulation study of variable-air-volume systems reported construction-weighted savings of 5.9% with common occupancy sensors and 17.8% with people-counting sensors [2]. A later PNNL study found whole-building savings from presence sensors of 8% in Miami to 13% in Chicago [3]; Miami is the closest of its climates to Dhaka. A two-year field test in a 12-floor office building cut air-handler runtime by 2 h 35 min per unit per weekday and estimated a 6.1% annual whole-building saving [4]. Most HVAC figures come from simulation, and we found no measured saving for a Bangladeshi campus.

**Platforms.** Home Assistant is an open-source home automation platform under the Apache 2.0 licence [5]. Its energy dashboard tracks grid import, solar, batteries, individual devices, gas and water [6], an Electricity Maps integration provides carbon intensity and fossil share as sensors with an API key [7], and automations are written in a visual editor or in YAML [8]. OpenEMS is an open-source energy management system for batteries, PV inverters, EV chargers and heat pumps, with time-of-use tariff control and simulated components for development [12]. Eclipse VOLTTRON is an open-source platform for distributed sensing and control, written in Python and able to connect to simulation engines to evaluate applications before deployment [13], [14]. Siemens Desigo CC is a commercial platform for centralized monitoring and control of energy use, comfort and building operations, with native fire-system integration [15].

**Gap.** Home Assistant can read grid carbon but is household-oriented; OpenEMS optimises supply and tariffs rather than room-level demand; VOLTTRON is a framework to build on; Desigo CC's public page does not mention carbon. None of the pages we read describes a before-and-after savings replay split per rule, or a what-if check of a rule set. EcoSync combines carbon-aware rules, a hard safety guarantee and that replay in one small application. It is narrower than all four in device support and scale.

## III. System Design

### A. Scope and data

EcoSync models one floor with five zones (two classrooms, a computer lab, a faculty office and an EV parking bay) and 13 devices: four ACs, four light groups, a projector, a bank of 30 lab PCs, a server rack, a network switch and one 7 kW EV charger. The server rack and the network switch are flagged safety-critical. Two roles exist: a Super Admin, who approves accounts, edits rules and alone may switch off a safety-critical device by hand, and an Admin/Operator, who sees the dashboard and switches normal devices. A public lobby screen shows totals only, and a QR code on each room lets anyone mark it in use from a phone.

Devices are simulated by default. A scenario file plays one day minute by minute: occupancy per zone, the watts each device draws while on, and, optionally, grid carbon intensity and solar radiation. Three days ship: a UIU weekday, an exam-week day (rooms busy from 08:00 to 21:00) and a holiday (only the faculty office used, 10:00 to 13:00), modelled from the UIU academic calendar and class routine [16]. The weekday sets carbon at 550 g/kWh except 680 g/kWh from 17:00 to 20:00, and strong sun (620 W/m²) from 11:00 to 14:00. These values are illustrative. Outside the simulation, weather comes from Open-Meteo and grid carbon from Electricity Maps, cached for five minutes, with the last good value shown and dated when an API fails. Real sensors can also post readings over HTTPS with a per-sensor key or over MQTT, and plugs can be switched over MQTT.

### B. Architecture

EcoSync is plain PHP 8 with no framework and MariaDB, chosen so it runs on a laptop with XAMPP and no paid service. It has four layers. Pages use vanilla JavaScript and write user text only with `textContent`. API endpoints check login, role and a CSRF token, read input, call one service and return JSON. Services hold the business rules. Repositories are the only place with SQL and use prepared statements only. Everything time-based reads the simulated clock, never the real one.

### C. Rules

Rules run after every simulation tick in priority order, lowest number first, and the first rule that claims a device owns it for that run. Carbon levels are LOW below 400 g/kWh, MEDIUM from 400 and HIGH from 600. Table I lists the twelve seeded rules.

**TABLE I. The twelve rules, in priority order**

| # | Condition | Action |
|---|---|---|
| 1 | Carbon HIGH | Pause EV chargers |
| 2 | Carbon HIGH | Raise each running AC from 24 °C to 26 °C, once |
| 2 | Peak hours and grid import over the limit | Pause EV chargers |
| 3 | Zone empty for 30 min | Lights off |
| 4 | Solar ≥ 500 W/m² | Restart paused or throttled loads |
| 5 | Zone in use | Lights back on, if a rule switched them off |
| 6 | Carbon LOW or MEDIUM | Resume chargers a rule paused |
| 7 | Carbon LOW or MEDIUM | Restore setpoints a rule raised |
| 8 | Zone in use and ≥ 28 °C outside | ACs on |
| 9 | Own surplus solar covers 80% of a charger | Restart chargers a rule paused |
| 10 | Zone empty for 30 min | ACs off, except beside a running server rack |
| 11 | Zone in use | ACs back on, if a rule switched them off |

The # column is the priority. Rows 1 to 4 and 10 save energy; rows 5 to 8 and 11 give comfort back; the two other rows manage solar and the grid peak. A saving rule wins when both want a device. Comfort rules undo only a change whose last source was a rule, never a person's change. With no carbon data, carbon does not count as normal, so nothing restarts on a guess. A manual switch wins over every rule for 60 simulated minutes. Rules are shown and edited as sentences, for example "When a zone is empty for at least 30 minutes, then switch the lights off", built from eight conditions and twelve actions.

### D. Safety

A person, a rule, a schedule, comfort control, an after-hours alert or the scenario can act on a device. Every change passes through one state machine that checks the current and target state, the device category, the safety-critical flag and the source. A rule may never move a safety-critical device away from ON; the attempt is refused, logged as a blocked decision and raised as an alert. Pause and throttle states exist for EV chargers only, and the scenario never changes a device state. The MQTT plug driver adds a second check and never sends OFF to a safety-critical plug.

### E. Savings replay and what-if planner

To measure savings, EcoSync replays the scenario day twice in a throwaway copy of the state: once with no rules (baseline) and once with the rules. Both start at 00:00 with every device on and step through the day in 15-minute steps, running the rules after each step. A reading counts until that device's next reading or midnight; off and paused devices draw nothing, and a throttled charger counts as half. Energy converts to money at 11.32 BDT/kWh, 15.72 from 17:00 to 23:00; CO2 is counted at the grid carbon the scenario sets for each hour (0.55 kg/kWh where it sets none), so a kWh saved in the evening peak counts at 680 g. The hourly values are illustrative. The CO2 factor is close to the 2019 harmonized combined-margin grid factor of 0.565 [17] and below the estimates in [9], [10]; the tariff is the regulator's June 2026 rate for education at 11 kV, above 80 kW (class MT-5); up to 80 kW it is 9.05 BDT/kWh [18]. Afterwards, the original state is restored.

Each device's saving belongs to the saving rule that changed it in the automated replay. A comfort rule's effect is netted into the saving rule it undid, an AC changed by two saving rules is split by time, and what cannot be split is reported as "combined effects", so the per-rule rows always add up to the total. The what-if planner runs the same two replays with any chosen rule set on any scenario day, stores nothing, and shows the kWh, kg CO2 and BDT a rule set would save, next to the rules that are on now.

## IV. Evaluation

### A. Savings on three scenario days

Table II shows one run with the seeded rules on each shipped day. The two solar and grid rules do not act in a replay, which runs without the energy flow.

**TABLE II. Energy with and without rules**

| Day | Without rules | Saved | CO2 avoided |
|---|---|---|---|
| UIU weekday | 204.33 kWh | 43.21 kWh (21.1%) | 25.73 kg |
| Exam week | 228.79 kWh | 18.31 kWh (8.0%) | 10.87 kg |
| Holiday | 35.07 kWh | 0.00 kWh | 0.00 kg |

On the weekday the automated replay uses 140.72 kWh and saves BDT 615.65. In the baseline every device stays on all day and nobody switches anything off by hand, so a floor with careful users would save less. The per-rule split explains the number. Switching off the ACs of empty rooms after 30 minutes gives 33.82 kWh, 78% of the total; the lab's AC stays on because it cools the server rack. Pausing the EV charger from 17:00 to 20:00, until rule 6 restarts it, holds back 20.40 kWh. We report that apart and do not count it as saved: the car leaves at 21:00 with less charge. Switching lights off in empty rooms gives 8.40 kWh (19%), net of rule 5 switching them back on when people return. Raising the AC setpoint from 17:00 to 20:00 gives 0.98 kWh (2%), an estimate based on 6% less AC power per °C above 24 °C. Rule 4 had no delayed load to start and saved nothing. On the holiday only the safety-critical server rack and network switch draw power, so the rules correctly have nothing to save; a test checks that a holiday saves less than an exam week.

The figure moved during development. It first fell as the model became more honest: an earlier version saved 46.92 kWh (23.0%) because lights counted as off even while rooms were in use and chargers and ACs never came back. The comfort rules fixed both and left 30.99 kWh (15.2%). The two empty-room AC rules, added on 23 December 2026, raised it to 63.61 kWh. On 24 December we took out the charging held back, which had been counted since the charger was added; that leaves 43.21 kWh. For context, the meta-analysis in [1] reports 24% average lighting savings from occupancy sensors in real buildings. Our lighting figure comes from a modelled day, so we do not claim the two are comparable.

### B. Software checks

On 22 December 2026, continuous integration ran 1,456 PHPUnit tests with 8,557 assertions on PHP 8.1 and 8.2 against MariaDB: all passed, with 10 skipped. Line coverage was 89.95% overall and 100% for both the rule engine and the device state machine; CI fails a change that drops below 85% or loses a covered line in either class. PHPStan runs at level 6 with no baseline. A Postman collection of 229 requests covers 35 of the 37 API files, and all 529 checks passed on a fresh install on 21 December. Of 82 manual test cases, 69 were run and passed, two of them after a fix; 13 that need a browser, phone, stopwatch or lab laptop are still to run. Four Selenium tests pass, and the scripted demo runs offline in about 37 seconds.

### C. Usability

Five students who had not seen EcoSync tried it on 21 December 2026. The mean System Usability Scale score was 74.0, below the target of above 75. They are recorded as completing 25 of 40 task attempts without help, but one task's recorded answer was wrong, which makes it 20 of 40. The task list in the results does not match the trial script, so these task figures are indicative only. No participant is recorded as creating a rule, finding the saving per rule or explaining why the safety-critical server rack stayed on. The dashboard's update time after a tick (target: within one second) has not been measured yet.

## V. Limitations

The results describe modelled scenario days, not measured use. Occupancy and loads come from the UIU calendar and routine, and the scenario's carbon and solar values are illustrative. Real sensors and plugs are supported but not installed; MQTT was tested only with a local broker. Live grid carbon needs an Electricity Maps key that the team does not have, so without it the app uses a fixed, labelled estimate of 550 g/kWh; weather stays live. The baseline assumes that nobody switches anything off by hand. The setpoint saving is an estimate, and pausing the EV charger has a cost to the EV user. The rule language has a fixed set of conditions and actions, so a new kind of rule needs code. The system covers one floor, uses one flat tariff, and does not read humidity or light level; room temperature, CO2 and PM2.5 have been tried only with scenario values. The app is hosted online on shared hosting, where its devices are simulated and its clock plays a recorded scenario day. The related-work figures are still being checked by the team.

## VI. Conclusion

EcoSync shows that a small, framework-free web application can combine carbon-aware rules, a hard safety guarantee and an honest before-and-after savings measure for a campus floor. On a modelled UIU weekday the rules save 43.21 kWh (21.1%) and 25.73 kg CO2 against a day with everything on, mostly by switching off air conditioners in empty rooms, while never touching safety-critical equipment. The per-rule split and the what-if planner let a facility manager see where a saving comes from before switching anything on. Next steps are fixes for the problems found in the trial, real sensors on one room and a checked carbon data source. The app is at https://ecosync.mahadihasantanmay.com.

## References

[1] A. Williams, B. Atkinson, K. Garbesi, E. Page, and F. Rubinstein, "Lighting controls in commercial buildings," *LEUKOS*, vol. 8, no. 3, 2012, doi: 10.1582/LEUKOS.2012.08.03.001.

[2] J. Zhang, R. G. Lutes, G. Liu, and M. R. Brambley, "Energy savings of occupancy-based control (OBC) for variable-air-volume (VAV) systems," Pacific Northwest Nat. Lab., Richland, WA, USA, Rep. PNNL-22072, Jan. 2013. [Online]. Available: https://www.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf

[3] J. Wang, J. Zhang, M. R. Brambley, and B. Futrell, "Performance simulation and analysis of occupancy-based control for office buildings with variable-air-volume systems," Pacific Northwest Nat. Lab., 2020. [Online]. Available: https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable

[4] G. Lin, A. Casillas, M. Sheng, and J. Granderson, "Performance evaluation of an occupancy-based HVAC control system in an office building," *Energies*, vol. 16, no. 20, Art. no. 7088, Oct. 2023.

[5] Home Assistant, "The Apache 2.0 license." [Online]. Available: https://home-assistant.io/developers/license/ (accessed Dec. 19, 2026).

[6] Home Assistant, "Energy management." [Online]. Available: https://www.home-assistant.io/docs/energy/ (accessed Dec. 19, 2026).

[7] Home Assistant, "Electricity Maps integration." [Online]. Available: https://www.home-assistant.io/integrations/co2signal (accessed Dec. 19, 2026).

[8] Home Assistant, "Automation editor." [Online]. Available: https://www.home-assistant.io/docs/automation/editor/ (accessed Dec. 19, 2026).

[9] Climate Analytics, "1.5°C national pathways: Bangladesh, power sector." [Online]. Available: https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power (accessed Dec. 17, 2026).

[10] Ember, "Bangladesh country profile." [Online]. Available: https://ember-climate.org/countries-and-regions/countries/bangladesh (accessed Dec. 17, 2026).

[11] National Renewable Energy Laboratory, "Modeling the least-cost operation of Bangladesh's electricity grid with higher levels of renewable energy," Jan. 2025. [Online]. Available: https://nrel.gov/docs/fy25osti/92309.pdf

[12] OpenEMS, "Introduction." [Online]. Available: https://openems.github.io/openems.io/openems/latest/introduction.html (accessed Dec. 19, 2026).

[13] Eclipse VOLTTRON, "VOLTTRON documentation." [Online]. Available: https://eclipse-volttron.readthedocs.io/en/latest/ (accessed Dec. 19, 2026).

[14] VOLTTRON, "volttron," GitHub repository. [Online]. Available: https://github.com/VOLTTRON/volttron (accessed Dec. 19, 2026).

[15] Siemens, "Desigo CC." [Online]. Available: https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html (accessed Dec. 19, 2026).

[16] United International University, "Academic calendar, Fall 2026 trimester, undergraduate programs (revised)." [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/10/Revised-Academic-Calendar_263_26.10.26.pdf

[17] UNFCCC / IFI Technical Working Group, "Harmonized grid emission factor data set," Jul. 2019. [Online]. Available: https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf

[18] The Financial Express, "Electricity prices hiked across the board," Jun. 2026. [Online]. Available: https://thefinancialexpress.com.bd/economy/electricity-prices-hiked-across-the-board

---

## Not part of the paper: evidence and open items

| Claim in the paper | Source in the repository |
|---|---|
| 5 zones, 13 devices, 2 safety-critical, 7 kW charger | `database/seed.sql` |
| Roles, QR check-in, public Eco Board | `docs/final-report.md` §2.1, §2.2; `README.md` "Roles"; `docs/api.md` "QR check-in" |
| Scenario days and their carbon and solar values | `docs/api.md` "Scenario files"; `docs/research-figures.md` §6 |
| Architecture, simulated clock bug | `docs/final-report.md` §3.1, §3.3 ADR-1 to ADR-3, §4 |
| Rules, carbon levels, override 60 min | `docs/final-report.md` §2.4; `docs/api.md` "The rules and their order", "Dashboard API" |
| Six conditions, eight actions | `src/Services/RuleService.php` (`CONDITION_KEYS`, `ACTION_KEYS`) |
| Safety state machine, MQTT check | `docs/final-report.md` §3.2, ADR-4 |
| Replay method, CO2 by hour (0.55 fallback), 11.32 and 15.72 BDT/kWh | `docs/api.md` "Savings report"; `docs/final-report.md` §4 |
| Table II, per-rule split, history of the figure | `docs/final-report.md` §6; `site/demo-data/extras.json` |
| 1,456 tests, 8,557 assertions, 10 skipped, 89.95% lines, RuleEngine 169/169, DeviceStateMachine 31/31 | GitHub Actions CI run 50969941080 on 7f36ffc (22 Dec 2026) |
| Trial figures | `docs/final-report.md` §5.7, `docs/testing/user-trial.md` |
| PHPStan level 6, 85% gate | `docs/final-report.md` §5.2, §8.5 |
| Postman 229 requests, 529/529 | `docs/final-report.md` §5.5 |
| Manual tests 82: 77 passed, 2 failed, 3 to run | `docs/final-report.md` §5.6 |
| Selenium 4 passed, offline dry run about 37 s | `docs/final-report.md` §5.3, §5.4a |
| Limitations | `docs/final-report.md` §9, §10 |
| References [1] to [4], [9] to [11], [16] to [18] | `docs/research-figures.md`. Its own note says most values were read from search extracts; SCRUM-72 checks them. Re-check each before submission |
| References [5] to [8], [12] to [15] | Read for `comparison.md` on 19 December 2026 |

Still missing: a confirmed trial record (SCRUM-43), the NFR-02 stopwatch measurement (SCRUM-71), figures (the IEEE template version should add the architecture diagram from `docs/diagrams/` and the per-rule chart), and the venue's own page limit and template.
