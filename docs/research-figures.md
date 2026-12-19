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

---

## 1. Bangladesh grid carbon intensity

### What the app uses

| Figure | Value | Where in the app |
|---|---|---|
| Fallback grid intensity (offline demo) | 550 gCO2/kWh | `scenarios/fallback-external.json` (`CARBON.carbonIntensity`) |
| Scenario grid intensity, weekday (SCRUM-89) | 550 gCO2/kWh, 680 from 17:00 to 20:00, 560 after | `scenarios/uiu-weekday.csv` (`carbon` rows). **Illustrative:** the evening-peak window and level need a source (SCRUM-72). |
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

## What to cite in the report

1. **Grid intensity:** Ember, Bangladesh, 2024, about 694 gCO2e/kWh (lifecycle). Cross-check: Climate Analytics, 588 gCO2/kWh (2022, direct). Say the app's 0.55 kg/kWh is a conservative fixed factor, close to the 2019 IFI combined margin (0.565).
2. **Tariff:** BERC, June 2026: Tk 9.05/kWh for educational institutions (low voltage). Note the app uses 8 BDT/kWh, the value between the 2024 rate (7.55) and today's.
3. **Device ratings:** Panasonic/Haier AC datasheets (1.5 ton about 1.45-1.6 kW), Philips 18 W LED tube, Epson projector about 280-300 W, Cisco/Miercom switch about 120 W. Say PC load (150 W each) is a peak value.
4. **Savings evidence:** LBNL meta-analysis (24% lighting, occupancy sensors); PNNL (8-13% whole building with presence sensors, Miami to Chicago); LBNL field test (Lin et al. 2023).
5. **Related work:** Desigo CC, VOLTTRON, Home Assistant, OpenEMS.

## Could not verify

- Ember's own gCO2/kWh value (seen only through MapTheory, EMIZ and LowCarbonPower).
- IEA, IGES and official SREDA/DoE grid emission factors: not found.
- The BERC tariff order itself, and DESCO/DPDC tariff tables: not opened (blocked). Rates come from news reports.
- UIU's actual tariff category and supply voltage.
- 1-ton AC rating, server rack contents, typical lab PC draw.
- Schneider EcoStruxure features.
- Report dates for the UC Merced (LBNL) report and the RIT thesis.

## References

All accessed 2026-12-17.

1. Ember. Bangladesh country profile. https://ember-climate.org/countries-and-regions/countries/bangladesh
2. MapTheory. Carbon Intensity of Electricity (2024). https://maptheory.org/stats/carbon-intensity-of-electricity
3. EMIZ. Ember factors. https://www.emiz.com.au/factors/ember
4. LowCarbonPower. Bangladesh. https://lowcarbonpower.org/region/Bangladesh
5. Climate Analytics. 1.5°C national pathways: Bangladesh, power sector. https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power
6. UNFCCC / IFI TWG. Harmonized Grid Emission Factor data set (July 2019). https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf
7. The Daily Star (Reuters). Bangladesh power system gets dirtier on rapid coal use growth. https://www.thedailystar.net/business/news/bangladesh-power-system-gets-dirtier-rapid-coal-use-growth-3582036
8. IEA. Emissions Factors 2023: methodology. https://www.iea.org/files/bf862218-7fd8-4637-aca6-5a347b6ca4f1/IEA_Methodology_Emission_Factors_2023.pdf
9. IGES. List of Grid Emission Factors. https://www.iges.or.jp/en/pub/list-grid-emission-factor/en
10. The Financial Express. Electricity prices hiked across the board (June 2026). https://thefinancialexpress.com.bd/economy/electricity-prices-hiked-across-the-board
11. Dhaka Tribune. How much does electricity tariff increase per... (June 2026). https://www.dhakatribune.com/bangladesh/power-energy/411666/how-much-does-electricity-tariff-increase-per
12. Bonik Barta. Electricity prices rise 16.68% at consumer level (June 2026). https://en.bonikbarta.com/bangladesh/T3ODBusg0TtWzpST
13. The Business Standard. Power tariff hiked 16.7% as govt moves to cut subsidy burden (June 2026). https://www.tbsnews.net/bangladesh/energy/retail-power-tariff-hiked-tk152-amid-subsidy-cuts-1453181
14. Haier Pakistan. HSU-18HPM012SDC 1.5 ton inverter AC specs. https://www.haier.com/pk/air-conditioners/hsu-18hpm012sdc-w--t3.shtml
15. Panasonic MEA. CS-US18ZKD. https://www.panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us18zkd.html
16. Hitachi India. Fixed-speed split AC spec sheet. https://hitachi.co.in/pdf/resources/consumer-durables/fixed-speed-split-air-conditioners/spe-1456289885.pdf
17. Panasonic India. CS/CU-XU24YKYF specs. https://www.panasonic.com/in/consumer/air-conditioners/split-ac/cs-cu-xu24ykyf.specs.html
18. Panasonic MEA. CS-US24ZKD specs. https://panasonic.com/mea/en/consumer/air-solutions/residential-air-conditioners/wall-type/cs-us24zkd.specs.html
19. Haier Pakistan. HSU-24CFCM/023L specs. https://www.haier.com/pk/air-conditioners/hsu-24cfcm023l-w-.shtml
20. Signify (Philips). LEDtube 1200 mm 18 W T8 leaflet. https://www.signify.com/api/assets/v1/file/Signify/content/929003662608_EU.en_AA.PROF.FP/Ledtube_DE__1200mm_18W_765_T8_G13.pdf
21. Epson. BrightLink BL536Wi electrical specifications. https://files.support.epson.com/docid/cpd4/cpd41714/source/specifications/reference/bl536wi/spex_electrical_bl536wi.html
22. Epson. PL1224/1284 electrical specifications. https://files.support.epson.com/docid/cpd4/cpd42653/source/specifications/reference/pl1224_1284/spex_electrical_pl1224_1284.html
23. Dell. OptiPlex XE3 product compliance sheet. https://coloradosos.gov/pubs/elections/VotingSystems/DVS-DemocracySuite517/documentation/DellOptiplexXE3Compliance.pdf
24. ENERGY STAR. Certified computers product finder entry. https://www.energystar.gov/productfinder/product/certified-computers/details/4016194
25. University of Pennsylvania ISC. Computer power use table. https://www.isc.upenn.edu/node/1441
26. Enterasource. Dell PowerEdge R750 power consumption (2026). https://enterasource.com/blog/r750-power-consumption
27. Dell InfoHub. More compute, fewer watts: PowerEdge R770 vs R760. https://www.dell.com/en-us/infohub/articles/more-compute-fewer-watts-the-poweredge-r770-vs-the-r760
28. Miercom. Cisco Catalyst green switching report. https://www3-realm.cisco.com/en/US/prod/collateral/switches/ps5718/ps6406/miercom_cisco_catalyst_green.pdf
29. Cisco. Catalyst 2960-X data sheet. https://www.cisco.com/en/US/prod/collateral/switches/ps5718/ps12995/data_sheet_c78-728232.html
30. Williams A., Atkinson B., Garbesi K., Page E., Rubinstein F. (2012). Lighting Controls in Commercial Buildings. LEUKOS 8(3). DOI 10.1582/LEUKOS.2012.08.03.001. https://eta-publications.lbl.gov/publications/meta-analysis-energy-savings-lighting-controls-commercial-buildings
31. Zhang J., Lutes R.G., Liu G., Brambley M.R. (2013). Energy Savings of Occupancy-Based Control for VAV Systems. PNNL-22072. https://www.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf
32. Wang J., Zhang J., Brambley M.R., Futrell B. (2020). Performance Simulation and Analysis of Occupancy-Based Control for Office Buildings with VAV Systems. https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable
33. Lin G., Casillas A., Sheng M., Granderson J. (2023). Performance Evaluation of an Occupancy-Based HVAC Control System in an Office Building. Energies 16(20) 7088. https://www.mdpi.com/1996-1073/16/20/7088
34. LBNL. Occupancy-Based Energy Management in Buildings: Final Report to Sponsors. https://eta-publications.lbl.gov/publications/occupancy-based-energy-management
35. RIT. Classroom HVAC scheduling dissertation. https://repository.rit.edu/theses/10158
36. PNNL (2023). Adopting occupancy-based HVAC controls in commercial building energy codes: cost analysis. https://www.pnnl.gov/publications/adopting-occupancy-based-hvac-controls-commercial-building-energy-codes-analysis-cost
37. Siemens. Desigo CC. https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html
38. Buildings.com. Building management systems to improve energy efficiency (VOLTTRON). https://www.buildings.com/smart-buildings/article/33017859/github.com/VOLTTRON/volttron
39. VOLTA. Open-source EMS comparison. https://volta-org.be/media/0einnd13/open-source-ems.pdf
