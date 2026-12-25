# EcoSync compared with similar systems (SCRUM-94)

Starting point: `docs/research-figures.md`, section 5 "Similar systems". Schneider EcoStruxure is left out because that section could not verify its features.

How to read this file:
- EcoSync facts come from this repository, with the file named.
- Every claim about another system has a source URL. All pages were read on 19 December 2026 through a web fetch, not in a browser.
- "Not found on the page read" means the page we read did not mention it. It does **not** mean the product lacks it. Someone should check those cells before a judge asks.

## The table

| | EcoSync | Home Assistant | OpenEMS | Eclipse VOLTTRON | Siemens Desigo CC |
|---|---|---|---|---|---|
| What it is | Web app for one campus floor: zones, devices, rules, savings report | Open-source home automation | Open-source energy management system (Edge, Backend, UI) | Open-source platform for distributed sensing and control | Commercial building management platform |
| Cost | Free software stack: PHP and MariaDB on XAMPP, no paid service (NFR-07, `docs/final-report.md` §2.3). Live grid carbon needs an Electricity Maps key the team does not have (§9.2, FR-09) | Free, Apache 2.0 [1] | Free, EPL 2.0 (Edge, Backend) and AGPL 3.0 (UI) [3] | Free, Apache 2 [5] | Price not listed; "Contact us" [6] |
| Carbon awareness | Rules 1, 2, 6, 7 act on grid carbon level; savings shown in kg CO2 (§2.4, §6). In the demo, carbon comes from the scenario file; live carbon is a fixed estimated sample without a key (§9.2) | Electricity Maps integration gives carbon intensity and fossil share as sensors; needs an API key [2]. The energy dashboard page does not mention carbon [8] | Tariff-aware: Time-of-Use tariff API and controller [3]. Carbon-aware control not found on the page read [3] | Grid or carbon signals not found on the page read [4] | Carbon or emissions not found on the page read [6] |
| What-if planning | Planner page: pick rules and a kind of day, see kWh, kg CO2 and BDT saved before turning rules on (`docs/api.md` "What-if API", SCRUM-83, SCRUM-84) | Forecasts or comparisons not found on the energy page read [8] | Simulated components, "Real-Time Simulation" and a Gitpod live demo [3] | "Capability to interface with simulation engines and applications to evaluate applications prior to deployment" [4] | Not found on the page read [6] |
| Safety guarantees | A rule can never switch off or pause a safety-critical device; one state machine enforces it, with 100% line coverage and a CI gate (ADR-4, §5.2, §9.3 NFR-03) | Not checked | Not found on the page read [3] | Not found on the page read [4] | Native integration of fire subsystems with automated actions [6] |
| Ease of rule editing | Rules read as sentences with a live preview (§3.4). Only 8 conditions and 12 actions exist (`src/Services/RuleService.php`), and only the Super Admin edits | Visual editor and YAML editor, switchable [7] | Not described on the page read [3] | Agents are software components [4], written in Python [5] | Not described on the page read [6] |
| Open source | No. `composer.json` says `"license": "proprietary"` and the repository is private | Yes [1] | Yes [3] | Yes [5] | Not stated; "open" there means integration, not licence [6] |

## Where the others win

Being honest about this matters more than the table.

- **Devices and real use.** OpenEMS lists real batteries, PV inverters and EV chargers from named vendors [3]. Home Assistant tracks grid, solar, battery, devices, gas and water [8]. EcoSync has run only with a scenario file and a local MQTT broker; no real device is installed (`docs/final-report.md` §10).
- **Rule flexibility.** Home Assistant has a visual editor and YAML [7]. EcoSync can only combine its fixed 8 conditions and 12 actions. A new kind of rule needs a code change.
- **Live carbon data.** Home Assistant has a ready integration for Electricity Maps [2]. EcoSync has the same dependency and no key, so its live carbon is a fixed estimate (FR-09 "Partly met").
- **Simulation tooling.** OpenEMS ships simulated components and a hosted demo [3], and VOLTTRON is built to plug into simulation engines [4]. EcoSync's what-if is narrower: one floor, three scenario days.
- **Scale and building safety.** Desigo CC is built for whole buildings and integrates fire systems [6]. EcoSync only protects devices flagged safety-critical from its own rules; it has no fire or alarm integration.
- **Open source and community.** Home Assistant, OpenEMS and VOLTTRON are open source [1][3][5]. EcoSync is private and proprietary today.
- **Tariffs.** OpenEMS reads time-of-use tariffs [3]. EcoSync prices each kWh by the hour with a fixed off-peak and peak price per customer class (§4); it does not read live tariffs.

## Where EcoSync is different

- It puts carbon, safety and a before/after savings report in one small app that runs on one laptop.
- The savings number is a replay of the same day with and without rules, split per rule so the rows add up (§6).
- The what-if planner shows the saving of a rule set before anyone switches it on.
- It is scoped for a campus floor in Dhaka: UIU class routine, exam week and holiday scenario days (`docs/research-figures.md` §6).

These are design choices, not proof that EcoSync is better. None of the other systems was installed or tested by the team.

## Sources

1. Home Assistant. The Apache 2.0 License. https://home-assistant.io/developers/license/
2. Home Assistant. Electricity Maps integration. https://www.home-assistant.io/integrations/co2signal
3. OpenEMS. Introduction (latest docs). https://openems.github.io/openems.io/openems/latest/introduction.html
4. Eclipse VOLTTRON documentation (latest). https://eclipse-volttron.readthedocs.io/en/latest/
5. VOLTTRON on GitHub. https://github.com/VOLTTRON/volttron
6. Siemens. Desigo CC. https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html
7. Home Assistant. Automation editor. https://www.home-assistant.io/docs/automation/editor/
8. Home Assistant. Energy management. https://www.home-assistant.io/docs/energy/

All read on 19 December 2026.
