# EcoSync research figures (SCRUM-72)

Figures with sources for the EcoSync final report. EcoSync is a smart-building energy project for the UIU campus in Dhaka, Bangladesh.

- Accessed: 2026-12-17 (all sources below).
- Method: web search. This session could not open most pages directly. The network blocked ember-climate.org, tbsnews.net, unfccc.int, iges.or.jp, berc.portal.gov.bd, desco.gov.bd, energy.gov and lowcarbonpower.org. So most values below come from search-result text, not from reading the full page. Each row has a confidence label.
- Confidence labels:
  - **High**: a primary source (publisher's own page or paper), and several results agree.
  - **Medium**: a primary source seen only as a search extract, or two or more secondary sources that agree.
  - **Low**: one secondary source, or sources that conflict.
- Rule: no figure is invented. Where nothing was found, the table says "not found".
- Before the report goes out, someone should open each link and check the number.

## Link check (19 December 2026)

A second pass tried to open every link from the build environment. **None could be opened** (the hosts are outside its network). Web search could still confirm some figures from the publishers' own search extracts. So the status below is honest but partial: every row marked "open by hand" still needs a person with a normal browser.

| Status | References | What it means |
|---|---|---|
| Confirmed in a search extract, 19 Dec 2026 | [5] Climate Analytics 580 g (2019); [45] NREL, evening peak 6 pm to 11 pm and the 8 pm peak; [1] Ember, 2% low-carbon electricity in 2025; [49] Ministry of Power, about 6% per °C | The number appears in the publisher's own text. Open the page once to note the page or section. |
| Conflicts with what we cite | [7] The Daily Star (Ember data): a search extract gives about 741 g/kWh for 2023 and 723 for 2022, higher than the 694 (2024) we cite from secondary sites | Open Ember's own Bangladesh page and use its number and year. |
| Not confirmed by search | [10]-[13] Tk 9.05/kWh for educational institutions (June 2026) | No search result showed it. Find the BERC order or one of the cited articles before quoting it. |
| Open by hand | every other reference | Not reached from the build environment and not found in a search extract. |

---

## 1. Bangladesh grid carbon intensity

### What the app uses

| Figure | Value | Where in the app |
|---|---|---|
| Fallback grid intensity (offline demo) | 550 gCO2/kWh | `scenarios/fallback-external.json` (`CARBON.carbonIntensity`) |
| Scenario grid intensity, weekday (SCRUM-89) | 550 gCO2/kWh, 680 from 17:00 to 20:00, 560 after | `scenarios/uiu-weekday.csv` (`carbon` rows). **Illustrative:** the evening peak itself is sourced (NREL [45]: 6 pm to 11 pm), but no hourly carbon level for Bangladesh was found, so 680 g stays an assumption (section 8). |
| Scenario solar, weekday (SCRUM-89) | 0 at night, 150 from 07:00, 420 from 10:00, 620 from 11:00 to 14:00, 380, 60 from 17:00 | `scenarios/uiu-weekday.csv` (`solar` rows). **Illustrative:** a clear December day in Dhaka needs a source (SCRUM-72). |
| Savings factor | 0.55 kg CO2/kWh | `database/seed.sql` (`carbon_factor_kg_per_kwh`); default in `src/Services/DashboardService.php` |
| Banner thresholds | MEDIUM from 400, HIGH from 600 gCO2/kWh | `src/Services/DashboardService.php` |
| Live value | Electricity Maps API, by latitude and longitude | `src/Services/ExternalDataService.php` |

### Published values

| Figure | Value | Source | Data date | Confidence |
|---|---|---|---|---|
| Grid intensity, lifecycle, Ember data shown through Our World in Data | 693.8 gCO2e/kWh | MapTheory ranking, "Carbon Intensity of Electricity (2024)", based on Our World in Data / Ember. https://maptheory.org/stats/carbon-intensity-of-electricity | 2024 | Low (secondary) |
| Grid intensity, lifecycle, Ember dataset | about 696 gCO2e/kWh | EMIZ "Ember factors" page. https://www.emiz.com.au/factors/ember | Labelled 2024 in one place and 2025 in another | Low (secondary, year unclear) |
| Grid intensity, 12-month rolling | 584 gCO2e/kWh (Jun 2025 to May 2026); 591 gCO2e/kWh (Sep 2025 to Aug 2026) | LowCarbonPower, Bangladesh. https://lowcarbonpower.org/region/Bangladesh | 2025-2026 | Low (secondary; two snapshots differ) |
| Power-sector carbon intensity | 580 gCO2/kWh (2019); 588 gCO2/kWh (2022) | Climate Analytics, "1.5°C national pathways: Bangladesh, power". https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power | 2019 and 2022 | Medium |
| Combined-margin grid emission factor (IFI harmonised dataset) | 502 gCO2/kWh (firm energy); 565 gCO2/kWh (intermittent renewables) | UNFCCC / IFI Technical Working Group, "Harmonized Grid Emission Factor data set". https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf | July 2019 | Medium |
| Power-sector CO2, total | just under 60 Mt in 2023 (58.3 Mt in 2022); coal power 17 TWh in 2023, a record | The Daily Star (Reuters, citing Ember), "Bangladesh power system gets dirtier on rapid coal use growth". https://www.thedailystar.net/business/news/bangladesh-power-system-gets-dirtier-rapid-coal-use-growth-3582036 | 2023 | Medium |
| Ember gCO2/kWh for 2023 | not found (the article says intensity "climbed" but the extract gave no clean number) | same as above | 2023 | not verified |
| Ember country page, low-carbon share | 2% of electricity from low-carbon sources in 2025 (world: 43%) | Ember, Bangladesh. https://ember-climate.org/countries-and-regions/countries/bangladesh | 2025 | Medium (page could not be opened; search extract only) |
| IEA emission factor | not found (IEA Emissions Factors is a paid dataset) | IEA, "Emissions Factors 2023" methodology. https://www.iea.org/files/bf862218-7fd8-4637-aca6-5a347b6ca4f1/IEA_Methodology_Emission_Factors_2023.pdf | 2022 (provisional) | not found |
| IGES List of Grid Emission Factors, Bangladesh | not found | IGES. https://www.iges.or.jp/en/pub/list-grid-emission-factor/en | — | not found |
| Official SREDA / Department of Environment grid factor | not found | — | — | not found |
| Electricity Maps yearly average, BD zone | not found (the app reads the live value from the API) | https://app.electricitymaps.com | — | not found |

### Why the values differ

- **Lifecycle vs direct.** Ember and Electricity Maps count lifecycle emissions (fuel supply and plant build, not only the chimney). This gives higher numbers, about 690-700 g. Direct combustion figures, such as Climate Analytics, are about 580-590 g.
- **Average vs margin.** The IFI combined margin (502-565 g) estimates the plants that change output when demand changes. It is meant for crediting projects. It is older (2019) and comes before the coal growth of 2022-2024.
- **Year.** Coal generation more than doubled in 2023. So any value from 2019-2021 is now too low.

### Comparison with the app

- The app's 550 g (0.55 kg/kWh) is **below every recent average figure** (580-696 g). It is close only to the 2019 IFI combined margin (565 g for intermittent).
- So the app's CO2 savings are **conservative** (they understate savings) by roughly 5-20%, depending on the source.
- With 0.55, the banner thresholds mean a typical Bangladesh hour (580-700 g) shows MEDIUM or HIGH. This is reasonable for a gas- and coal-heavy grid.

### What the project should cite

- Cite **Ember (2024, lifecycle, about 694 gCO2e/kWh)** as the headline grid average. Ember is an open, widely used primary dataset. It uses the same lifecycle method as Electricity Maps, the app's live source. Check the exact number on the Ember page first; we only saw it through secondary sites.
- Cite **Climate Analytics (588 g, 2022)** as a direct-emissions cross-check.
- Describe the app's 0.55 kg/kWh as a **conservative fixed factor**, close to the IFI combined margin (0.565, 2019). Do not present it as the current grid average.
- **Conflict to settle first:** a search extract of The Daily Star's Ember article [7] gives about 741 g/kWh for 2023 (723 for 2022). If Ember's own page agrees, cite that instead of the 694 seen only on secondary sites; either way the app's 550 stays conservative.

---

## 2. Electricity tariff (BDT per kWh)

| Figure | Value | Source | Data date | Confidence |
|---|---|---|---|---|
| Educational, religious, charitable institutions and hospitals, low voltage: new rate | Tk 9.05 per kWh | The Financial Express, "Electricity prices hiked across the board". https://thefinancialexpress.com.bd/economy/electricity-prices-hiked-across-the-board ; Dhaka Tribune, "How much does electricity tariff increase per...". https://www.dhakatribune.com/bangladesh/power-energy/411666/how-much-does-electricity-tariff-increase-per | BERC order announced 3 June 2026; applies from June 2026 bills | Medium (several news outlets agree; BERC order not seen) |
| Same category: old rate (Feb 2024 to May 2026) | Tk 7.55 per kWh (one outlet says 7.53) | same as above; Bonik Barta, "Electricity prices rise 16.68% at consumer level". https://en.bonikbarta.com/bangladesh/T3ODBusg0TtWzpST | 29 Feb 2024 order | Medium |
| Commercial and office, low voltage: new flat rate | Tk 15.36 per kWh (old: Tk 13.01) | same news sources | June 2026 | Medium (one source gives a range of Tk 15.36-18.40, so slabs may apply) |
| Average retail tariff | Tk 10.63 per kWh, up from Tk 9.11 (+Tk 1.52) | The Business Standard, "Power tariff hiked 16.7% as govt moves to cut subsidy burden". https://www.tbsnews.net/bangladesh/energy/retail-power-tariff-hiked-tk152-amid-subsidy-cuts-1453181 | 3 June 2026 | Medium |
| Official BERC tariff order (PDF) | not found | BERC. https://berc.portal.gov.bd (blocked in this session) | — | not found |
| DESCO / DPDC published tariff table | not found | DESCO https://desco.gov.bd , DPDC https://dpdc.gov.bd (blocked) | — | not found |
| Medium-voltage (11 kV) rate for institutions | not found | — | — | not found |
| App setting | 8 BDT per kWh | `database/seed.sql` (`tariff_bdt_per_kwh`) | — | — |

### Comparison with the app

- The app's **8 BDT/kWh** sits between the old institutional rate (7.55) and the new one (9.05). It is now about **12% too low** for an educational low-voltage customer.
- If UIU is billed as commercial, the app is about **48% too low** (15.36).
- Not verified: which category and voltage UIU is billed under. A private university campus may take supply at 11 kV (medium voltage), which has a different rate. Check a UIU electricity bill.

### What the project should cite

- Cite **Tk 9.05/kWh (BERC, June 2026, educational institutions, low voltage)**. Quote the BERC order itself once someone can open it. Until then cite The Financial Express or Dhaka Tribune and say so.
- Suggest updating the setting from 8 to 9.05 in a separate task. This research task does not change the seed.

---

## 3. Device power ratings vs `database/seed.sql`

Seed rule: `rated_watt` is the total for the group.

| Seed device | Seed value | Implied per unit | Published typical | Source | Data date | Verdict | Confidence |
|---|---|---|---|---|---|---|---|
| AC-301, AC-302 (1.5 ton assumed) | 1500 W | 1 unit | 1,452 W rated cooling input (Haier 1.5 ton inverter); 1,600 W rated (Panasonic CS-US18ZKD); 1,570 W (Hitachi 1.5 TR fixed speed); Panasonic India 1.5 ton models 1,278-1,835 W | Haier Pakistan HSU-18HPM012SDC https://www.haier.com/pk/air-conditioners/hsu-18hpm012sdc-w--t3.shtml ; Panasonic MEA CS-US18ZKD https://www.panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us18zkd.html ; Hitachi https://hitachi.co.in/pdf/resources/consumer-durables/fixed-speed-split-air-conditioners/spe-1456289885.pdf | current product pages | OK | Medium |
| AC-Lab4 (2 ton assumed) | 2000 W | 1 unit | 1,710 W (Panasonic CS/CU-XU24YKYF); 2,150 W rated (Panasonic CS-US24ZKD); 2,010 W (2 ton inverter spec); 2,730 W (Haier fixed speed) | Panasonic India https://www.panasonic.com/in/consumer/air-conditioners/split-ac/cs-cu-xu24ykyf.specs.html ; Panasonic MEA https://panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us24zkd.specs.html ; Haier https://www.haier.com/pk/air-conditioners/hsu-24cfcm023l-w-.shtml | current product pages | OK for one 2-ton unit. A lab with 30 PCs may need more cooling than one 2-ton unit; not verified. | Medium |
| AC-Faculty (1 ton assumed) | 1200 W | 1 unit | not found (no 1-ton datasheet checked). Scaling the 1.5-ton figures suggests about 1,000 W. | — | — | Plausible, slightly high. Not verified. | Low |
| Lights-301, Lights-302 | 240 W | 12 tubes x 20 W | 18 W per 4 ft (1200 mm) T8 LED tube, replacing a 36 W fluorescent tube. The 20 W Philips tube found is a 5 ft (1500 mm) model. | Signify (Philips) Ecofit / CorePro LEDtube 1200 mm 18W leaflets, e.g. https://www.signify.com/api/assets/v1/file/Signify/content/929003662608_EU.en_AA.PROF.FP/Ledtube_DE__1200mm_18W_765_T8_G13.pdf | 2024-2026 leaflets | About 10% high (20 W vs 18 W). Acceptable. | Medium |
| Lights-Lab4 | 360 W | 18 tubes x 20 W | as above | as above | — | About 10% high. Acceptable. | Medium |
| Lights-Faculty | 160 W | 8 tubes x 20 W | as above | as above | — | About 10% high. Acceptable. | Medium |
| Projector-301 | 300 W | 1 unit | 277 W (Epson PL1224/1284, normal mode, 220-240 V); 291 W (PL-HC2040); 298 W (BrightLink BL536Wi, 220-240 V); eco modes 200-245 W | Epson support spec pages, e.g. https://files.support.epson.com/docid/cpd4/cpd41714/source/specifications/reference/bl536wi/spex_electrical_bl536wi.html ; https://files.support.epson.com/docid/cpd4/cpd42653/source/specifications/reference/pl1224_1284/spex_electrical_pl1224_1284.html | current spec pages | OK | High |
| PCs-Lab4 | 4500 W | 30 PCs x 150 W | Desktop idle about 15-25 W (ENERGY STAR-style short idle 21.4-21.6 W for OptiPlex-class PCs). Monitor not included. Full-load draw not found. | Dell product compliance sheet (OptiPlex XE3) https://coloradosos.gov/pubs/elections/VotingSystems/DVS-DemocracySuite517/documentation/DellOptiplexXE3Compliance.pdf ; ENERGY STAR product finder https://www.energystar.gov/productfinder/product/certified-computers/details/4016194 ; UPenn ISC https://www.isc.upenn.edu/node/1441 | various | **High-side.** 150 W per seat is a peak, not a typical draw. Real lab use is likely 50-100 W per seat with monitor (estimate, not verified). It overstates PC energy. | Low |
| Server Rack | 1200 W | 1 rack | One Dell PowerEdge R750 draws about 90-120 W idle to 850-1,050 W peak (third-party estimate); Dell R760 measured 251 W idle (SPECpower) | Enterasource blog https://enterasource.com/blog/r750-power-consumption ; Dell InfoHub https://www.dell.com/en-us/infohub/articles/more-compute-fewer-watts-the-poweredge-r770-vs-the-r760 | 2026 | Plausible for 2-4 small servers. Depends on what the rack holds. Not verified. | Low |
| Network Switch | 150 W | 1 switch | 119 W idle (Cisco 3560X-48T-S), 125 W (3750X-48T-S), 46 W (2960S-48TS-L), all non-PoE, measured by Miercom. PoE adds up to 740 W of budget on a 48-port PoE+ model. | Miercom report on Cisco Catalyst https://www3-realm.cisco.com/en/US/prod/collateral/switches/ps5718/ps6406/miercom_cisco_catalyst_green.pdf ; Cisco 2960-X data sheet https://www.cisco.com/en/US/prod/collateral/switches/ps5718/ps12995/data_sheet_c78-728232.html | about 2010 (Miercom); current data sheet | OK for a 48-port non-PoE switch. Low if it powers PoE devices. | Medium |
| EV charger | 7000 W rated (EV-Charger-1, SCRUM-76); 6800 W in the scenario, 16:00 to 21:00 | 1 charger | not researched yet | — | — | **Gap.** Added to the seed on 19 December 2026; a typical 7 kW AC wallbox still needs a source. | Medium |

### Seed values that look off

1. **PCs-Lab4 (150 W per PC)** is a peak value. Typical lab use is lower. Energy and savings for this device are likely overstated.
2. **Lights at 20 W per tube.** Datasheets for 4 ft LED tubes say 18 W. A small (about 10%) overstatement.
3. **No EV charger device**, though a seed rule targets EV chargers.
4. AC tonnage is not stated in the seed. The values match 1.5 ton (1500 W), 2 ton (2000 W) and about 1 ton (1200 W). Say this in the report.

---

## 4. Energy savings from occupancy-based control

| Study | Saving | Context | Source | Date | Confidence |
|---|---|---|---|---|---|
| Williams, Atkinson, Garbesi, Page, Rubinstein (LBNL), "Lighting Controls in Commercial Buildings", LEUKOS 8(3) | **24%** average lighting energy saved by occupancy sensors (28% daylighting, 31% personal tuning, 36% institutional tuning, 38% combined) | Meta-analysis of 240 estimates from 88 papers and case studies; commercial buildings | DOI 10.1582/LEUKOS.2012.08.03.001 ; LBNL page https://eta-publications.lbl.gov/publications/meta-analysis-energy-savings-lighting-controls-commercial-buildings ; OSTI https://www.osti.gov/servlets/purl/1051271 | 2012 (LBNL report 2011) | High |
| Zhang, Lutes, Liu, Brambley (PNNL), "Energy Savings of Occupancy-Based Control (OBC) for Variable-Air-Volume (VAV) Systems", PNNL-22072 | **17.8%** with advanced (people-counting) sensors; **5.9%** with common sensors (construction-weighted averages) | Simulation of US commercial buildings with VAV HVAC | https://www.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf | Jan 2013 | Medium (full report not opened) |
| Wang, Zhang, Brambley, Futrell (PNNL), Energies | **8% (Miami, hot) to 13% (Chicago)** whole-building with presence sensors; **11% to 23%** with people counting | Simulation, medium office, US climates. Miami is the closest climate to Dhaka. | https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable | 2020 | Medium |
| Lin, Casillas, Sheng, Granderson (LBNL), "Performance Evaluation of an Occupancy-Based HVAC Control System in an Office Building", Energies 16(20) 7088 | AHU runtime cut by 2 h 35 min per unit per weekday (measured); **6.1%** annual whole-building saving (simulated, fully occupied) | Two-year field test, 12-floor office building | https://www.mdpi.com/1996-1073/16/20/7088 | Oct 2023 | High |
| LBNL / UC Merced, "Occupancy-Based Energy Management in Buildings: Final Report to Sponsors" | **10-14%** HVAC energy reduction possible | Campus classroom and office building, measured occupancy | https://eta-publications.lbl.gov/publications/occupancy-based-energy-management | not found (report date not seen) | Medium |
| RIT dissertation (classroom HVAC scheduled from registrar data) | **39%** electricity and **31%** gas saved for classroom air conditioning | One LEED Platinum campus building; a thesis, not a journal paper | https://repository.rit.edu/theses/10158 | not found | Low |

Notes:
- Most HVAC figures are simulations. Field-measured campus results are rare.
- A 2023 PNNL code study says occupancy-based HVAC may not be cost-effective in office and school buildings, because sensors are expensive. https://www.pnnl.gov/publications/adopting-occupancy-based-hvac-controls-commercial-building-energy-codes-analysis-cost
- No Bangladesh-specific measured saving was found. SREDA publishes office benchmarks (lighting 8.5, air conditioning 20, total 45 kWh/m²/year), but these are not savings. https://sreda.portal.gov.bd (search extract only; PDF not opened).

---

## 5. Similar systems

| System | Type | One-line comparison with EcoSync | Source | Confidence |
|---|---|---|---|---|
| Siemens Desigo CC | Commercial building management | Central monitoring, scheduling, occupancy data and energy reports for mid-to-large buildings. Much wider than EcoSync, but no live grid-carbon rules found. | https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html | Medium |
| Schneider Electric EcoStruxure Building Operation | Commercial building management | Building monitoring and optimisation. Occupancy and dashboard features **not verified**. | not found (no Schneider page in results) | Low |
| Eclipse VOLTTRON (PNNL, DOE-funded) | Open-source platform | Protocol-agnostic agent platform that can control HVAC and EV chargers. A framework to build on, not a ready dashboard like EcoSync. | https://www.buildings.com/smart-buildings/article/33017859/github.com/VOLTTRON/volttron | Medium |
| Home Assistant | Open-source home automation | Energy dashboard and rules, many device protocols (Zigbee, KNX, Modbus). Home-focused; no campus roles, zones by room schedule or carbon savings report. | VOLTA comparison https://volta-org.be/media/0einnd13/open-source-ems.pdf | Medium |
| OpenEMS | Open-source energy management | Modular EMS focused on batteries, PV and EV charging. Optimises supply, while EcoSync targets room-level demand. | VOLTA comparison (above) | Medium |

---

## 6. Scenario days (SCRUM-82)

Two more simulated days sit beside `uiu-weekday.csv`: `scenarios/uiu-exam-week.csv` and `scenarios/uiu-holiday.csv`. Same format and conventions as the weekday file: header line, all five zones empty at 00:00, Server Rack and Network Switch readings through the day, a `carbon` and a `solar` row at 00:00, and a device's readings sent when its zone fills. All sources below accessed 2026-12-19. The UIU calendars are PDFs read through a text extractor that garbled some labels; each date below was checked against its printed weekday.

### What each day contains

| File | Rows | Occupancy | Grid carbon (`carbon,grid`) | Solar (`solar,sky`) |
|---|---|---|---|---|
| `uiu-exam-week.csv` | 53 | Room 301 and Room 302 08:00 to 21:00; Lab 4 08:00 to 22:00; Faculty Office 08:30 to 18:00; Parking EV Bay 17:00 to 21:00 (EV-Charger-1 at 6800 W) | 550, 680 from 18:00 to 21:00 (HIGH), 560 after | Same as the weekday: 0, 150 from 07:00, 420 from 10:00, 620 from 11:00 to 14:00 (HIGH), 380, 60 from 17:00, 0 from 18:00 |
| `uiu-holiday.csv` | 27 | Faculty Office 10:00 to 13:00 only; every other zone empty all day | 550 all day (MEDIUM) | 0, 150 from 07:00, 350 from 09:00, 750 from 11:00 to 15:00 (HIGH), 400, 60 from 17:00, 0 from 18:00 |

On the holiday, AC-Faculty and Lights-Faculty read 0 W from 13:00, so after the office empties only Server Rack and Network Switch draw power. Every reading in both files is at or below the device's `rated_watt` in `database/seed.sql` (checked by `tests/Integration/ScenarioDaysTest.php`).

### Published facts behind the days

| Fact | Value | Source | Confidence |
|---|---|---|---|
| UIU mid-term weeks (undergraduate) | Spring 2026: Apr 18 to 24. Summer 2026: Aug 22 to 29. Fall 2026: Dec 5 to 12 | UIU academic calendars, Spring, Summer and Fall 2026 (undergraduate). https://www.uiu.ac.bd/wp-content/uploads/2026/02/Revised-Academic-Calendar-UG-261-12.5.26.pdf ; https://www.uiu.ac.bd/wp-content/uploads/2026/06/Academic-Calendar_262_Undergraduate-Programs.pdf ; https://www.uiu.ac.bd/wp-content/uploads/2026/10/Revised-Academic-Calendar_263_26.10.26.pdf | High (UIU's own documents) |
| UIU final-exam weeks | Spring 2026: Jun 21 to 28. Summer 2026: Oct 10 to 17. Fall 2026: Jan 25 to Feb 1, 2027 | same calendars | High |
| Classes stop before finals | 3 to 4 days ("Classes will remain suspended", e.g. Jan 21 to 24, 2027 before the Fall 2026 finals) | same calendars | High |
| Exam weeks fall in each trimester | One mid-term week near the middle, one final week at the end, so about 2 of every 13 to 15 weeks | same calendars | High (count is ours, from the dates above) |
| UIU holidays in a trimester | Government holidays such as Victory Day (Dec 16), Christmas (Dec 25), Eid-ul-Fitr (Mar 17 to 27, 2026), Eid-ul-Adha (May 25 to Jun 5, 2026), Durga Puja (Oct 20 to 22, 2026). Religious dates depend on the moon | same calendars | High |
| UIU closes during the trimester break | "Trimester break (University will remain closed)", Fall 2025 calendar | UIU, Revised Academic Calendar UG Fall 2025. https://www.uiu.ac.bd/wp-content/uploads/2025/10/Revised-Academic-Calendar-UG-253-3.1.26.pdf | Medium (label clear, the printed date range is inconsistent) |
| UIU exam slots | 09:00 to 11:00, 11:30 to 13:30, 14:00 to 16:00 | UIU Data Science department, Exam Routine Template, Spring 2026. https://datascience.uiu.ac.bd/wp-content/uploads/sites/11/2026/01/Exam-Routine-Template_-Spring-2026.pdf | Medium (one department's template) |
| Bangladesh grid evening peak | "Daily demand in the Bangladesh grid peaks in the evening, between 6pm and 11pm" (p. 23). Peak demand day in the model: Sept 20 at 8:00 pm, 10,833 MW (p. 16) | NREL (2025). Modeling the Least-Cost Operation of Bangladesh's Electricity Grid with Higher Levels of Renewable Energy. https://nrel.gov/docs/fy25osti/92309.pdf | High (government research lab report) |
| Same, older wording | "Traditionally, the demand for electricity in Bangladesh peaks between 5 pm and 11 pm" (25 Aug 2022) | The Financial Express. Govt sees good result soon as electricity peak time shifting to daytime. https://today.thefinancialexpress.com.bd/print/govt-sees-good-result-soon-as-electricity-peak-time-shifting-to-daytime-1661364914 | Medium (newspaper) |
| Tariff time band | BPDB's tariff table has a 1700 to 2300 hrs band (category G-2); the page does not call it "peak" | BPDB tariff page (effective 1 March 2007). https://bpdb.portal.gov.bd/site/page/518d8598-4038-4283-814c-3e5ffca6a148 | Low (old, unlabelled) |
| Hourly grid carbon intensity for Bangladesh | not found | — | not found |
| Hourly solar radiation for Dhaka (W/m²) | not found (the BUET study found gives only daily totals, about 5 kWh/m²·day in April) | Huq A.M.A. (1993). Global Solar Radiation on Horizontal Surface in Dhaka. JMERD 16. https://jmerd.me.buet.ac.bd/archive/volume_16/JMERD_paper_vol_16_page_41-46.pdf | not found |

### How the days use these facts

- **Exam week.** The high-carbon window, 18:00 to 21:00, lies inside both published evening-peak windows (17:00 to 23:00 and 18:00 to 23:00) and includes NREL's 8:00 pm peak hour. It is one hour later than the weekday's 17:00 to 20:00 window, so the two days test the carbon rules at different times. The EV charger runs from 17:00, so "Pause EV chargers at high carbon" acts at 18:00.
- **Holiday.** Models a day UIU is closed (a government holiday or the trimester break): no classes, so the classrooms and Lab 4 stay empty and the result is the floor's always-on load.

### Assumptions (no source found)

- **Rooms busy 08:00 to 21:00, Lab 4 to 22:00.** Set by the ticket. The published exam slots run 09:00 to 16:00 only. 08:00 is set-up before the first slot; 16:00 to 21:00 (22:00 for Lab 4) stands for make-up exams, study groups and lab practice. Not sourced.
- **Faculty Office in exam week 08:30 to 18:00.** Staff present for invigilation and paperwork. Not sourced.
- **Faculty Office on the holiday 10:00 to 13:00.** A staff member comes in briefly, for example to submit grades (Fall 2026 grades are due Feb 4, 2027, after finals end Feb 1). Not sourced.
- **Carbon levels.** 550, 680 and 560 g/kWh are the weekday's illustrative values (section 1). That carbon intensity rises with evening demand is an assumption: no hourly carbon data for Bangladesh was found. The holiday keeps 550 all day because nothing on the floor can be shifted that day.
- **Solar levels.** "Normal" sun in exam week copies the weekday profile. The holiday's 750 W/m² from 11:00 to 15:00 is a strong-sun value chosen to stay above the app's HIGH threshold (500 W/m²) for exactly those four hours. Both are illustrative, with no hourly Dhaka data found.
- **Device readings** reuse the weekday file's values (and stay at or below each `rated_watt`). PCs-Lab4 is 4200 W in the morning and 3800 W from 16:00 (fewer PCs in use in the evening), 650 W idle after 22:00.

### Descriptions for the report's testing section

**UIU exam week** (`uiu-exam-week.csv`)
Rooms 301 and 302 are busy 08:00 to 21:00 and Lab 4 to 22:00, longer than a teaching day; the Faculty Office is staffed 08:30 to 18:00.
Grid carbon is HIGH from 18:00 to 21:00, inside Bangladesh's evening peak, while the EV charger runs 17:00 to 21:00; solar is the normal weekday profile.
Tests that the carbon rules act at a later time than on the weekday (EV charger paused at 18:00) and that lights-off waits until the rooms empty late.

**UIU holiday** (`uiu-holiday.csv`)
UIU is closed: every room stays empty except the Faculty Office from 10:00 to 13:00.
After 13:00 only the Server Rack and Network Switch draw power; strong sun from 11:00 to 15:00, grid carbon steady at 550 g/kWh.
Tests the floor's always-on baseline (about 31 kWh from the two safety-critical devices) and that strong sun alone starts nothing when no EV charger is paused.

---

## 7. AC saving per °C of setpoint raise (SCRUM-76)

Rule 2 raises each running AC from 24 to 26 °C at high carbon, and `EnergyIntegrator::HVAC_REDUCTION_PER_C` counts 6% less AC power per °C.

| Figure | Value | Source | Confidence |
|---|---|---|---|
| Saving per 1 °C raise | "about 6 per cent of electricity" per 1 °C increase in room temperature | Ministry of Power, Government of India, press release on BEE's 24 °C default AC setting (June 2018) [49] | Medium (official; seen as a search extract) |
| Saving from 20 to 24 °C | about 24% | same [49] | Medium |
| The 6% is a range | an industry expert: about 4-5% per °C in the 24-26 °C range, about 3% from 27 °C | Business Standard, 12 July 2018 [50] | Low (newspaper, one expert) |

**Comparison with the app:** 6% per °C is the official figure, but rule 2 acts exactly in the 24-26 °C range, where the saving is probably 4-5% per °C. So the AC setpoint saving (2.19 kWh on the weekday) may be overstated by up to a third. Either keep 6% and cite [49] with this caveat, or lower the constant to 5% (owner of SCRUM-76 to decide).

## 8. Grid carbon by time of day (savings report)

The savings report counts CO2 at the grid carbon the scenario sets for each hour (PR #81). No hourly or marginal grid carbon figure for Bangladesh was found (web search, 19 Dec 2026). The closest support is NREL [45]: demand peaks from 6 pm to 11 pm, and in its current-grid case oil-fired plants and imports meet the peak, so evening power is likely dirtier than the day's average. The 680 g/kWh evening value therefore stays **illustrative**, and the report should say that the CO2 by hour uses illustrative values.

## Source types (acceptance criterion: 80% official or peer-reviewed)

Of the 50 references: 20 official or peer-reviewed ([1], [5], [6], [8], [9], [30]-[34], [36], [40]-[45], [47]-[49]); 15 manufacturer or government product data used only for device ratings ([14]-[25], [27]-[29]); 7 newspapers ([7], [10]-[13], [46], [50]); 8 secondary or other ([2]-[4], [26], [35], [37]-[39]). Counting product data as allowed for ratings, that is 70%, **below the 80% target**. To pass:

- Replace the tariff news [10]-[13] with the BERC order itself once someone can open berc.portal.gov.bd.
- Drop the secondary grid-intensity sites [2]-[4] once Ember's own page [1] is checked.
- Replace [26] (a reseller blog) with Dell's own data [27], and [38] (an article) with VOLTTRON's own project page.

## What to cite in the report

1. **Grid intensity:** Ember, Bangladesh, 2024, about 694 gCO2e/kWh (lifecycle). Cross-check: Climate Analytics, 588 gCO2/kWh (2022, direct). Say the app's 0.55 kg/kWh is a conservative fixed factor, close to the 2019 IFI combined margin (0.565).
2. **Tariff:** BERC, June 2026: Tk 9.05/kWh for educational institutions (low voltage). Note the app uses 8 BDT/kWh, the value between the 2024 rate (7.55) and today's.
3. **Device ratings:** Panasonic/Haier AC datasheets (1.5 ton about 1.45-1.6 kW), Philips 18 W LED tube, Epson projector about 280-300 W, Cisco/Miercom switch about 120 W. Say PC load (150 W each) is a peak value.
4. **Savings evidence:** LBNL meta-analysis (24% lighting, occupancy sensors); PNNL (8-13% whole building with presence sensors, Miami to Chicago); LBNL field test (Lin et al. 2023).
5. **Related work:** Desigo CC, VOLTTRON, Home Assistant, OpenEMS.
6. **Scenario days:** UIU academic calendars 2026 for exam weeks and holidays; NREL (2025) for the 18:00 to 23:00 evening peak (section 6).
7. **AC setpoint:** Ministry of Power (2018), about 6% per °C, with the 4-5% caveat in the 24-26 °C range (section 7).
8. **CO2 by hour:** say the hourly carbon values are illustrative; no hourly data for Bangladesh was found (section 8).

## Could not verify

- Ember's own gCO2/kWh value (seen only through MapTheory, EMIZ and LowCarbonPower).
- IEA, IGES and official SREDA/DoE grid emission factors: not found.
- The BERC tariff order itself, and DESCO/DPDC tariff tables: not opened (blocked). Rates come from news reports.
- UIU's actual tariff category and supply voltage.
- 1-ton AC rating, server rack contents, typical lab PC draw.
- Schneider EcoStruxure features.
- Report dates for the UC Merced (LBNL) report and the RIT thesis.
- Tk 9.05/kWh for educational institutions (June 2026): not found by web search on 19 Dec 2026.
- Any hourly or marginal grid carbon figure for Bangladesh.
- Every link not listed as confirmed in the link check above.

## References

IEEE style. Items [1]-[39] accessed Dec. 17, 2026; [40]-[48] Dec. 19, 2026; [49]-[50] Dec. 19, 2026. "Accessed" here means found by web search; see the link check at the top for what was confirmed.

[1] Ember, "Bangladesh," country profile, Ember. [Online]. Available: https://ember-climate.org/countries-and-regions/countries/bangladesh (accessed Dec. 17, 2026).

[2] MapTheory, "Carbon intensity of electricity (2024)," MapTheory. [Online]. Available: https://maptheory.org/stats/carbon-intensity-of-electricity (accessed Dec. 17, 2026).

[3] EMIZ, "Ember factors," EMIZ. [Online]. Available: https://www.emiz.com.au/factors/ember (accessed Dec. 17, 2026).

[4] LowCarbonPower, "Bangladesh," LowCarbonPower. [Online]. Available: https://lowcarbonpower.org/region/Bangladesh (accessed Dec. 17, 2026).

[5] Climate Analytics, "1.5°C national pathways: Bangladesh, power sector," Climate Analytics. [Online]. Available: https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power (accessed Dec. 17, 2026).

[6] IFI Technical Working Group, "Harmonized grid emission factor data set," UNFCCC, Jul. 2019. [Online]. Available: https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf (accessed Dec. 17, 2026).

[7] Reuters, "Bangladesh power system gets dirtier on rapid coal use growth," The Daily Star. [Online]. Available: https://www.thedailystar.net/business/news/bangladesh-power-system-gets-dirtier-rapid-coal-use-growth-3582036 (accessed Dec. 17, 2026).

[8] International Energy Agency, "Emissions factors 2023: methodology," IEA, 2023. [Online]. Available: https://www.iea.org/files/bf862218-7fd8-4637-aca6-5a347b6ca4f1/IEA_Methodology_Emission_Factors_2023.pdf (accessed Dec. 17, 2026).

[9] Institute for Global Environmental Strategies, "List of grid emission factors," IGES. [Online]. Available: https://www.iges.or.jp/en/pub/list-grid-emission-factor/en (accessed Dec. 17, 2026).

[10] The Financial Express, "Electricity prices hiked across the board," The Financial Express, Jun. 2026. [Online]. Available: https://thefinancialexpress.com.bd/economy/electricity-prices-hiked-across-the-board (accessed Dec. 17, 2026).

[11] Dhaka Tribune, "How much does electricity tariff increase per...," Dhaka Tribune, Jun. 2026. [Online]. Available: https://www.dhakatribune.com/bangladesh/power-energy/411666/how-much-does-electricity-tariff-increase-per (accessed Dec. 17, 2026).

[12] Bonik Barta, "Electricity prices rise 16.68% at consumer level," Bonik Barta, Jun. 2026. [Online]. Available: https://en.bonikbarta.com/bangladesh/T3ODBusg0TtWzpST (accessed Dec. 17, 2026).

[13] The Business Standard, "Power tariff hiked 16.7% as govt moves to cut subsidy burden," The Business Standard, Jun. 2026. [Online]. Available: https://www.tbsnews.net/bangladesh/energy/retail-power-tariff-hiked-tk152-amid-subsidy-cuts-1453181 (accessed Dec. 17, 2026).

[14] Haier Pakistan, "HSU-18HPM012SDC 1.5 ton inverter AC specifications," Haier. [Online]. Available: https://www.haier.com/pk/air-conditioners/hsu-18hpm012sdc-w--t3.shtml (accessed Dec. 17, 2026).

[15] Panasonic Middle East and Africa, "CS-US18ZKD," Panasonic. [Online]. Available: https://www.panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us18zkd.html (accessed Dec. 17, 2026).

[16] Hitachi India, "Fixed-speed split air conditioner specification sheet," Hitachi. [Online]. Available: https://hitachi.co.in/pdf/resources/consumer-durables/fixed-speed-split-air-conditioners/spe-1456289885.pdf (accessed Dec. 17, 2026).

[17] Panasonic India, "CS/CU-XU24YKYF specifications," Panasonic. [Online]. Available: https://www.panasonic.com/in/consumer/air-conditioners/split-ac/cs-cu-xu24ykyf.specs.html (accessed Dec. 17, 2026).

[18] Panasonic Middle East and Africa, "CS-US24ZKD specifications," Panasonic. [Online]. Available: https://panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us24zkd.specs.html (accessed Dec. 17, 2026).

[19] Haier Pakistan, "HSU-24CFCM/023L specifications," Haier. [Online]. Available: https://www.haier.com/pk/air-conditioners/hsu-24cfcm023l-w-.shtml (accessed Dec. 17, 2026).

[20] Signify, "Philips LEDtube 1200 mm 18 W T8 leaflet," Signify. [Online]. Available: https://www.signify.com/api/assets/v1/file/Signify/content/929003662608_EU.en_AA.PROF.FP/Ledtube_DE__1200mm_18W_765_T8_G13.pdf (accessed Dec. 17, 2026).

[21] Epson, "BrightLink BL536Wi electrical specifications," Epson. [Online]. Available: https://files.support.epson.com/docid/cpd4/cpd41714/source/specifications/reference/bl536wi/spex_electrical_bl536wi.html (accessed Dec. 17, 2026).

[22] Epson, "PL1224/1284 electrical specifications," Epson. [Online]. Available: https://files.support.epson.com/docid/cpd4/cpd42653/source/specifications/reference/pl1224_1284/spex_electrical_pl1224_1284.html (accessed Dec. 17, 2026).

[23] Dell, "OptiPlex XE3 product compliance sheet," Dell. [Online]. Available: https://coloradosos.gov/pubs/elections/VotingSystems/DVS-DemocracySuite517/documentation/DellOptiplexXE3Compliance.pdf (accessed Dec. 17, 2026).

[24] ENERGY STAR, "Certified computers: product details," U.S. EPA. [Online]. Available: https://www.energystar.gov/productfinder/product/certified-computers/details/4016194 (accessed Dec. 17, 2026).

[25] University of Pennsylvania ISC, "Computer power use," University of Pennsylvania. [Online]. Available: https://www.isc.upenn.edu/node/1441 (accessed Dec. 17, 2026).

[26] Enterasource, "Dell PowerEdge R750 power consumption," Enterasource, 2026. [Online]. Available: https://enterasource.com/blog/r750-power-consumption (accessed Dec. 17, 2026).

[27] Dell Technologies, "More compute, fewer watts: the PowerEdge R770 vs the R760," Dell InfoHub. [Online]. Available: https://www.dell.com/en-us/infohub/articles/more-compute-fewer-watts-the-poweredge-r770-vs-the-r760 (accessed Dec. 17, 2026).

[28] Miercom, "Cisco Catalyst green switching report," Cisco. [Online]. Available: https://www3-realm.cisco.com/en/US/prod/collateral/switches/ps5718/ps6406/miercom_cisco_catalyst_green.pdf (accessed Dec. 17, 2026).

[29] Cisco, "Catalyst 2960-X series switches data sheet," Cisco. [Online]. Available: https://www.cisco.com/en/US/prod/collateral/switches/ps5718/ps12995/data_sheet_c78-728232.html (accessed Dec. 17, 2026).

[30] A. Williams, B. Atkinson, K. Garbesi, E. Page, and F. Rubinstein, "Lighting controls in commercial buildings," LEUKOS, vol. 8, no. 3, 2012, doi: 10.1582/LEUKOS.2012.08.03.001. [Online]. Available: https://eta-publications.lbl.gov/publications/meta-analysis-energy-savings-lighting-controls-commercial-buildings (accessed Dec. 17, 2026).

[31] J. Zhang, R. G. Lutes, G. Liu, and M. R. Brambley, "Energy savings of occupancy-based control for variable-air-volume systems," Pacific Northwest National Laboratory, Rep. PNNL-22072, Jan. 2013. [Online]. Available: https://www.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf (accessed Dec. 17, 2026).

[32] J. Wang, J. Zhang, M. R. Brambley, and B. Futrell, "Performance simulation and analysis of occupancy-based control for office buildings with variable-air-volume systems," Pacific Northwest National Laboratory, 2020. [Online]. Available: https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable (accessed Dec. 17, 2026).

[33] G. Lin, A. Casillas, M. Sheng, and J. Granderson, "Performance evaluation of an occupancy-based HVAC control system in an office building," Energies, vol. 16, no. 20, Art. no. 7088, Oct. 2023. [Online]. Available: https://www.mdpi.com/1996-1073/16/20/7088 (accessed Dec. 17, 2026).

[34] Lawrence Berkeley National Laboratory, "Occupancy-based energy management in buildings: final report to sponsors," LBNL. [Online]. Available: https://eta-publications.lbl.gov/publications/occupancy-based-energy-management (accessed Dec. 17, 2026).

[35] Rochester Institute of Technology, "Classroom HVAC scheduling," Ph.D. dissertation, RIT. [Online]. Available: https://repository.rit.edu/theses/10158 (accessed Dec. 17, 2026).

[36] Pacific Northwest National Laboratory, "Adopting occupancy-based HVAC controls in commercial building energy codes: analysis of cost," PNNL, 2023. [Online]. Available: https://www.pnnl.gov/publications/adopting-occupancy-based-hvac-controls-commercial-building-energy-codes-analysis-cost (accessed Dec. 17, 2026).

[37] Siemens, "Desigo CC," Siemens. [Online]. Available: https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html (accessed Dec. 17, 2026).

[38] Buildings.com, "Building management systems to improve energy efficiency (VOLTTRON)," Buildings. [Online]. Available: https://www.buildings.com/smart-buildings/article/33017859/github.com/VOLTTRON/volttron (accessed Dec. 17, 2026).

[39] VOLTA, "Open-source energy management systems: comparison," VOLTA. [Online]. Available: https://volta-org.be/media/0einnd13/open-source-ems.pdf (accessed Dec. 17, 2026).

[40] United International University, "Academic calendar, Spring 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/02/Revised-Academic-Calendar-UG-261-12.5.26.pdf (accessed Dec. 19, 2026).

[41] United International University, "Academic calendar, Summer 2026 trimester, undergraduate programs," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/06/Academic-Calendar_262_Undergraduate-Programs.pdf (accessed Dec. 19, 2026).

[42] United International University, "Academic calendar, Fall 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/10/Revised-Academic-Calendar_263_26.10.26.pdf (accessed Dec. 19, 2026).

[43] United International University, "Academic calendar, Fall 2025 trimester, undergraduate programs (revised)," UIU, 2025. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2025/10/Revised-Academic-Calendar-UG-253-3.1.26.pdf (accessed Dec. 19, 2026).

[44] UIU Department of Data Science, "Exam routine template, Spring 2026," UIU, 2026. [Online]. Available: https://datascience.uiu.ac.bd/wp-content/uploads/sites/11/2026/01/Exam-Routine-Template_-Spring-2026.pdf (accessed Dec. 19, 2026).

[45] National Renewable Energy Laboratory, "Modeling the least-cost operation of Bangladesh's electricity grid with higher levels of renewable energy," NREL, Jan. 2025. [Online]. Available: https://nrel.gov/docs/fy25osti/92309.pdf (accessed Dec. 19, 2026).

[46] The Financial Express, "Govt sees good result soon as electricity peak time shifting to daytime," The Financial Express, Aug. 25, 2022. [Online]. Available: https://today.thefinancialexpress.com.bd/print/govt-sees-good-result-soon-as-electricity-peak-time-shifting-to-daytime-1661364914 (accessed Dec. 19, 2026).

[47] Bangladesh Power Development Board, "Electricity tariff (effective 1 March 2007)," BPDB. [Online]. Available: https://bpdb.portal.gov.bd/site/page/518d8598-4038-4283-814c-3e5ffca6a148 (accessed Dec. 19, 2026).

[48] A. M. A. Huq, "Global solar radiation on horizontal surface in Dhaka for April 90 to March 91," J. Mech. Eng. Res. Dev., vol. 16, pp. 41-46, 1993. [Online]. Available: https://jmerd.me.buet.ac.bd/archive/volume_16/JMERD_paper_vol_16_page_41-46.pdf (accessed Dec. 19, 2026).

[49] Ministry of Power, Government of India, press release on the BEE recommendation of a 24 °C default setting for room air conditioners, Press Information Bureau, Jun. 2018. [Online]. Available: https://pib.gov.in/PressReleasePage.aspx?PRID=1537124 (accessed Dec. 19, 2026).

[50] Business Standard, "AC firms take the sweat out of temp control," Business Standard, Jul. 12, 2018. [Online]. Available: https://www.pressreader.com/india/business-standard/20180712/282256666261521 (accessed Dec. 19, 2026).
