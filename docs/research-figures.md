# EcoSync research figures (SCRUM-72)

Figures with sources for the EcoSync final report. EcoSync is a smart-building energy project for the UIU campus in Dhaka, Bangladesh.

- Checked: 2026-12-19. Every link in the References was opened on this date and the quoted value compared with the page (see the verification log near the end).
- Method: each page was fetched and read. Where a page is a scanned PDF or needs JavaScript, the table says so. Sources that were weak (blogs, aggregators, news) were replaced by official reports, datasets or peer-reviewed papers where one was found. Vendor pages are kept only for device ratings and for describing a commercial product.
- Confidence labels:
  - **High**: a primary source (publisher's own page, dataset or paper) that was opened and says what we quote.
  - **Medium**: a primary source with a caveat (garbled text, a value we derived), or a secondary source that was opened.
  - **Low**: one secondary source, or sources that conflict.
- Rule: no figure is invented. Where nothing was found, the table says "not found". Values we calculated from a source are marked "(our calculation)".
- Citations in brackets, such as [1], point to the References at the end (IEEE style).

---

## 1. Bangladesh grid carbon intensity

### What the app uses

| Figure | Value | Where in the app |
|---|---|---|
| Fallback grid intensity (offline demo) | 550 gCO2/kWh | `scenarios/fallback-external.json` (`CARBON.carbonIntensity`) |
| Scenario grid intensity, weekday (SCRUM-89) | 550 gCO2/kWh, 680 from 17:00 to 20:00, 560 after | `scenarios/uiu-weekday.csv` (`carbon` rows). The 17:00 to 20:00 window lies inside the official 17:00 to 23:00 peak (section 6). The 680 level is still **illustrative**: no hourly carbon data for Bangladesh was found. |
| Scenario solar, weekday (SCRUM-89) | 0 at night, 150 from 07:00, 420 from 10:00, 620 from 11:00 to 14:00, 380, 60 from 17:00 | `scenarios/uiu-weekday.csv` (`solar` rows). **Illustrative:** no hourly Dhaka irradiance source found. |
| Savings factor (fallback) | 0.55 kg CO2/kWh, used only for hours the scenario gives no grid carbon; savings otherwise count each kWh at its hour's carbon | `database/seed.sql` (`carbon_factor_kg_per_kwh`); default in `src/Services/DashboardService.php` |
| Banner thresholds | MEDIUM from 400, HIGH from 600 gCO2/kWh | `src/Services/DashboardService.php` |
| Live value | Electricity Maps API, by latitude and longitude | `src/Services/ExternalDataService.php` |

### Published values

| Figure | Value | Source | Data date | Confidence |
|---|---|---|---|---|
| Grid intensity, lifecycle (Ember yearly data) | **696.13 gCO2e/kWh (2025)**; 695.7 (2024); 682.72 (2023); 676.48 (2022); 675.24 (2019) | Ember via Our World in Data, "Carbon intensity of electricity generation" [1] (values read from the chart's CSV download) | 2019-2025 | High |
| Power-sector carbon intensity (direct) | 588 gCO2/kWh | Climate Analytics, 1.5°C National Pathway Explorer, Bangladesh power sector [2] | 2022 | High |
| Combined-margin grid emission factor (IFI harmonised dataset v2.0) | 502 gCO2/kWh (firm energy); 565 gCO2/kWh (intermittent renewables) | IFI Technical Working Group, hosted by UNFCCC [3] | July 2019 | High |
| Low-carbon share of electricity | 2% in 2025 (world 43%); fossil share 98% | Ember, Bangladesh country page, updated 21 Apr 2026 [4] | 2025 | High |
| IEA emission factor | not found (IEA lists Bangladesh in its database, but the values are in a paid dataset) | IEA, Emission Factors 2023 documentation [5] | provisional 2022 | not found |
| IGES List of Grid Emission Factors, Bangladesh | not found on the page (database v11.5, Oct 2024; country list not shown) | IGES [6] | — | not found |
| Official SREDA / Department of Environment grid factor | not found | — | — | not found |
| Electricity Maps yearly average, BD zone | not found (the app reads the live value from the API; the web app shows no values without JavaScript) | — | — | not found |

### Why the values differ

- **Lifecycle vs direct.** Ember and Electricity Maps count lifecycle emissions (fuel supply and plant build, not only the chimney). This gives higher numbers, about 680-700 g. The direct figure from Climate Analytics is 588 g (2022).
- **Average vs margin.** The IFI combined margin (502-565 g) estimates the plants that change output when demand changes. It is meant for crediting projects. It is from 2019.
- **Year.** Ember's series rose from 675 g (2019) to 696 g (2025) [1], so older values are slightly low.

### Comparison with the app

- The app's 550 g (0.55 kg/kWh) is **below every recent average figure** (588-696 g). It is close only to the 2019 IFI combined margin (565 g for intermittent).
- So the app's CO2 savings are **conservative** (they understate savings) by about 6-21%, depending on the source (our calculation: 550/588 and 550/696). This is the fixed factor. The simulated UIU weekday counts 680 g from 17:00 to 20:00, so its 25.73 kg for 43.21 kWh is 595 g/kWh on average: inside the published 588 to 696, not below it.
- With 0.55, the banner thresholds mean a typical Bangladesh hour (588-696 g) shows MEDIUM or HIGH. This is reasonable for a gas- and coal-heavy grid.

### What the project should cite

- Cite **Ember (2025, lifecycle, 696 gCO2e/kWh)** [1] as the headline grid average. It uses the same lifecycle method as Electricity Maps, the app's live source.
- Cite **Climate Analytics (588 g, 2022)** [2] as a direct-emissions cross-check.
- Describe the app's 0.55 kg/kWh as a **conservative fixed factor**, close to the IFI combined margin (0.565, 2019) [3]. Do not present it as the current grid average.

---

## 2. Electricity tariff (BDT per kWh)

| Figure | Value | Source | Data date | Confidence |
|---|---|---|---|---|
| LT-D1: educational, religious and charitable institutions and hospitals (low voltage), current | **Tk 9.05 per kWh**, demand charge Tk 60/kW/month, flat (no peak/off-peak split) | DPDC tariff page [7]; DESCO tariff page [8] | from the June 2026 billing month | High (two distribution companies' own pages agree) |
| LT-D1, previous rate | Tk 7.55 per kWh, demand charge Tk 60/kW/month | Government gazette S.R.O. No. 43-Act/2024 (retail tariff), hosted by DPDC [9] | from the February 2024 billing month (order of 29 Feb 2024) | Medium (official document; its Bengali text extracts with encoding errors, numbers read clearly) |
| LT-E: commercial and office (low voltage), current | Tk 15.36 flat; Tk 13.82 off-peak; Tk 18.43 peak | DESCO tariff page [8] | June 2026 | High |
| MT-2: commercial and office (11 kV), current | Tk 13.93 flat; Tk 12.54 off-peak; Tk 17.41 peak | DESCO tariff page [8] | June 2026 | High |
| Medium-voltage (11 kV) rate for educational institutions | not listed on the DESCO page | [8] | — | not found |
| Official 2026 tariff order (PDF) | could not open from here (both DESCO and DPDC copies are scanned PDFs with no text) | linked from [7], [8] | — | needs a person to check |
| App setting | campus 11.32, and 15.72 from 17:00 to 23:00; home 8.00 | `database/seed.sql` (table `tariffs`) | — | — |

### Comparison with the app

- The app prices a campus at **MT-5** (11 kV, education above 80 kW): 12.58 flat, 11.32 off-peak and 15.72 from 17:00 to 23:00, before VAT and the demand charge (BERC retail order of 3 June 2026, page 2). That UIU is above 80 kW is our assumption from its size; its bill would settle it.
- If UIU is billed as low-voltage commercial, the app's flat price is about **18% too low** (12.58 against 15.36).
- Not verified: which category and voltage UIU is billed under. A private university campus may take supply at 11 kV (medium voltage), which has a different rate. Check a UIU electricity bill.

### What the project should cite

- For a customer up to 80 kW, cite **Tk 9.05/kWh (LT-D1, from the June 2026 billing month)** from the DPDC or DESCO tariff page [7], [8].
- Done: on 25 December 2026 the setting changed from 8 to class MT-5 (see the decision below).

---

## 3. Device power ratings vs `database/seed.sql`

Seed rule: `rated_watt` is the total for the group. Vendor pages are used here because they are the primary source for a device rating.

| Seed device | Seed value | Implied per unit | Published typical | Source | Data date | Verdict | Confidence |
|---|---|---|---|---|---|---|---|
| AC-301, AC-302 (1.5 ton assumed) | 1500 W | 1 unit | 1,452 W rated cooling input (range 450-2,600 W), 18,000 BTU/h inverter | Haier HSU-18HPM012SDC [10] | current product page | OK | High |
| AC-Lab4 (2 ton assumed) | 2000 W | 1 unit | 1,710 W rated cooling input (range 517-1,924 W) at 6.2 kW (21,155 BTU/h) cooling, inverter | Panasonic CS/CU-XU24YKYF [11] | current product page | OK for one 2-ton-class inverter unit. A lab with 30 PCs may need more cooling than one unit; not verified. | Medium |
| AC-Faculty (1 ton assumed) | 1200 W | 1 unit | not found (no 1-ton datasheet checked). Scaling the 1.5-ton figure suggests about 1,000 W (our estimate). | — | — | Plausible, slightly high. Not verified. | Low |
| Lights-301, Lights-302 | 240 W | 12 tubes x 20 W | 18 W per 1200 mm (4 ft) T8 LED tube, replacing a 36 W TL-D fluorescent tube | Signify (Philips) Ecofit LEDtube 1200mm 18W leaflet [12] | leaflet dated 24 Feb 2026 | About 10% high (20 W vs 18 W). Acceptable. | High |
| Lights-Lab4 | 360 W | 18 tubes x 20 W | as above | [12] | — | About 10% high. Acceptable. | High |
| Lights-Faculty | 160 W | 8 tubes x 20 W | as above | [12] | — | About 10% high. Acceptable. | High |
| Projector-301 | 300 W | 1 unit | 277 W normal mode, 207 W eco mode (220-240 V) | Epson PL1224/1284 electrical specifications [13] | current spec page | OK | High |
| PCs-Lab4 | 4500 W | 30 PCs x 150 W | Dell OptiPlex XE3 (no monitor, 230 V lab test): 12 W short idle, 48.4 W CPU stressed. Dell OptiPlex 7440 / 9010 with 23-23.5 in monitor: 48-68 W in moderate use, 38-54 W idle | Dell compliance sheet [14]; University of Pennsylvania ISC measurements [15] | various | **High-side.** 150 W per seat is well above these readings. Real lab use is likely 50-100 W per seat with monitor (estimate from [14], [15]). It overstates PC energy. | Medium |
| Server Rack | 1200 W | 1 rack | One Dell PowerEdge R760 measured 251 W idle; about 750 W at 8 million ssj_ops (SPECpower_ssj2008) | Dell InfoHub, R770 vs R760 [16] | SPECpower results April 2026 | Plausible for 2-4 small servers. Depends on what the rack holds. Not verified. | Medium |
| Network Switch | 150 W | 1 switch | 44-50 W typical for current 48-port non-PoE Catalyst 2960-X models; 48-port PoE+ models have a 740 W PoE budget | Cisco Catalyst 2960-X data sheet [17] | current data sheet | **High for a non-PoE switch** (about 3x). Fits only if the switch powers PoE devices (phones, access points). | Medium |
| EV charger | 7000 W rated (EV-Charger-1, SCRUM-76); 6800 W in the scenario, 16:00 to 21:00 | 1 charger | "Standard AC" home chargepoints: output greater than 3.5 kW and not greater than 7 kW | UK Office for Zero Emission Vehicles, minimum technical specification [18] | updated 2 Aug 2023 | OK: 7000 W is the top of the standard AC class. (A UK rule, used here only to show 7 kW is a normal AC charger size.) | Medium |

### Seed values that look off

1. **PCs-Lab4 (150 W per PC)** is above measured desktop draw, even with a monitor. Energy and savings for this device are likely overstated.
2. **Network Switch (150 W)** is about three times a current 48-port non-PoE switch. Reasonable only with PoE load.
3. **Lights at 20 W per tube.** The 4 ft LED tube leaflet says 18 W. A small (about 10%) overstatement.
4. AC tonnage is not stated in the seed. The values match 1.5 ton (1500 W), 2 ton (2000 W) and about 1 ton (1200 W). Say this in the report.

---

## 4. Energy savings from occupancy-based control

| Study | Saving | Context | Source | Date | Confidence |
|---|---|---|---|---|---|
| Williams, Atkinson, Garbesi, Page, Rubinstein (LBNL), "Lighting Controls in Commercial Buildings", LEUKOS 8(3) | **24%** average lighting energy saved by occupancy sensors (28% daylighting, 31% personal tuning, 36% institutional tuning, 38% multiple approaches) | Meta-analysis of 240 estimates from 88 papers and case studies; commercial buildings | [19] | 2012 (LBNL report LBNL-5095E, Sept 2011) | High |
| Zhang, Lutes, Liu, Brambley (PNNL), PNNL-22072 | **17.8%** with advanced (people-counting) sensors; **5.9%** with common sensors (construction-volume-weighted averages) | Simulation of US commercial buildings with VAV HVAC | [20] | Jan 2013 | High |
| Wang, Zhang, Brambley, Futrell (PNNL), Energies 13(15) 3756 | **8% (Miami, hot) to 13% (Chicago)** whole-building with presence sensors; **11% to 23%** with people counting (all locations) | Simulation, medium office, US climates. Miami is the closest climate to Dhaka. | [21] | 2020 | High |
| Lin, Casillas, Sheng, Granderson (LBNL), Energies 16(20) 7088 | AHU run time cut by 2 h 35 min per AHU per weekday (measured); **6.1%** annual whole-building saving when fully occupied with early shutdown (2.8% with end-of-day ramp-down) | Field test in an office building | [22] | Oct 2023 | High |
| Sohn et al. (LBNL / UC Merced), "Occupancy-Based Energy Management in Buildings: Final Report to Sponsors", LBNL-3693E | **10-14%** HVAC energy reduction possible when occupancy is known | Campus building, measured occupancy | [23] | June 2010 | High |

Notes:
- Most HVAC figures are simulations. Field-measured campus results are rare.
- A 2023 Applied Energy paper (Pang et al.) says occupancy-based HVAC "may not be cost-effective in office and school buildings due to the current high cost of occupancy sensors" [24].
- No Bangladesh-specific measured saving was found. SREDA's benchmark for government offices gives lighting 8.5, air conditioning 20, fans 3.5, office equipment 10.2 and total 45 kWh/m²/year [25]. These are benchmarks, not savings.

### AC energy saving per °C of setpoint raise (rule 2)

The app's rule 2 raises the AC setpoint and lowers its draw by **6% per °C above 24 °C** (`src/Simulation/EnergyIntegrator.php`, `HVAC_REDUCTION_PER_C = 0.06`).

| Source | Value | Context | Confidence |
|---|---|---|---|
| Ministry of Power (India), FAQ on BEE recommendations for AC temperature setting [26] | "by increase in temperature of room by 1 degree Celsius, we can save about 6 per cent of electricity" | Government guidance for room ACs | High (official) |
| Gokarakonda, van Treeck, Rawal, Thomas, Energies 16(19) 6807 [27] | Measured mean savings vs a 24 °C setpoint: 21% at 26 °C, 44% at 28 °C, 67% at 30 °C, which is about 10-11% per °C (our calculation). The paper cites a US National Bureau of Standards estimate of 6% per °C and a review reporting 6-10% per °C | Room ACs in 15 homes, Visakhapatnam (warm-humid) and Hyderabad, India, April-May 2022 | High (peer-reviewed, measured) |
| Hoyt, Arens, Zhang, Building and Environment [28] | Raising the cooling setpoint from 22.2 °C to 25 °C saves on average 29% of cooling energy and 27% of total HVAC energy, about 10% per °C (our calculation) | Simulation, US office buildings | High (peer-reviewed) |
| SREDA, benchmark for government offices [25] | Recommends a cooling setpoint of 24-26 °C; gives no per-degree figure | Bangladesh government offices | High (official) |

**Verdict:** 6% per °C is supported. It is the figure in Indian government guidance and the low end of the 6-10% per °C range in the literature. Field measurements in a warm-humid climate show more (about 10-11% per °C). So 6% is a **conservative** value; keep it and cite [26] and [27].

---

## 5. Similar systems

| System | Type | One-line comparison with EcoSync | Source | Confidence |
|---|---|---|---|---|
| Siemens Desigo CC | Commercial building management | Central platform for HVAC, lighting, fire and security in mid-to-large buildings, with energy monitoring, scheduling and occupancy data. Much wider than EcoSync; the product page mentions no carbon or CO2 features. | Siemens product page [29] | Medium (vendor page) |
| Eclipse VOLTTRON (PNNL, DOE-supported) | Open-source platform | "Distributed sensing and control software platform" that can manage HVAC systems and electric vehicles. A framework to build on, not a ready dashboard like EcoSync. | PNNL [30] | High |
| Home Assistant | Open-source home automation | Energy monitoring and control with a large open ecosystem and many integrations (PV, heat pumps, batteries, EV charging). Home-focused; no campus roles, room schedules or carbon savings report. | Merema, VOLTA open-source EMS comparison [31] | Medium |
| OpenEMS | Open-source energy management | Modular EMS for optimisation, multi-building projects and EV charging, aimed at professionals and developers. Optimises supply, while EcoSync targets room-level demand. | [31] | Medium |

Schneider Electric EcoStruxure Building Operation was dropped from this table: its product page describes building monitoring and control for large buildings but says nothing about dashboards, occupancy or carbon, so the comparison could not be checked.

---

## 6. Scenario days (SCRUM-82)

Two more simulated days sit beside `uiu-weekday.csv`: `scenarios/uiu-exam-week.csv` and `scenarios/uiu-holiday.csv`. Same format and conventions as the weekday file: header line, all five zones empty at 00:00, Server Rack and Network Switch readings through the day, a `carbon` and a `solar` row at 00:00, and a device's readings sent when its zone fills. All sources below checked 2026-12-19. The UIU calendars are PDFs read through a text extractor that garbled some labels; each date below was checked against its printed weekday.

### What each day contains

| File | Rows | Occupancy | Grid carbon (`carbon,grid`) | Solar (`solar,sky`) |
|---|---|---|---|---|
| `uiu-exam-week.csv` | 53 | Room 301 and Room 302 08:00 to 21:00; Lab 4 08:00 to 22:00; Faculty Office 08:30 to 18:00; Parking EV Bay 17:00 to 21:00 (EV-Charger-1 at 6800 W) | 550, 680 from 18:00 to 21:00 (HIGH), 560 after | Same as the weekday: 0, 150 from 07:00, 420 from 10:00, 620 from 11:00 to 14:00 (HIGH), 380, 60 from 17:00, 0 from 18:00 |
| `uiu-holiday.csv` | 27 | Faculty Office 10:00 to 13:00 only; every other zone empty all day | 550 all day (MEDIUM) | 0, 150 from 07:00, 350 from 09:00, 750 from 11:00 to 15:00 (HIGH), 400, 60 from 17:00, 0 from 18:00 |

On the holiday, AC-Faculty and Lights-Faculty read 0 W from 13:00, so after the office empties only Server Rack and Network Switch draw power. Every reading in both files is at or below the device's `rated_watt` in `database/seed.sql` (checked by `tests/Integration/ScenarioDaysTest.php`).

### Published facts behind the days

| Fact | Value | Source | Confidence |
|---|---|---|---|
| UIU mid-term weeks (undergraduate) | Spring 2026: Apr 18 to 24. Summer 2026: Aug 22 to 29. Fall 2026: Dec 5 to 12 | UIU academic calendars, Spring, Summer and Fall 2026 (undergraduate) [32], [33], [34] | High (UIU's own documents) |
| UIU final-exam weeks | Spring 2026: Jun 21 to 28. Summer 2026: Oct 10 to 17. Fall 2026: Jan 25 to Feb 1, 2027 | [32], [33], [34] | High |
| Classes stop before finals | 3 to 4 days ("Classes will remain suspended", e.g. Jan 21 to 24, 2027 before the Fall 2026 finals) | [34] | High |
| Exam weeks fall in each trimester | One mid-term week near the middle, one final week at the end, so about 2 of every 13 to 15 weeks | [32], [33], [34] | High (count is ours, from the dates above) |
| UIU holidays in a trimester | Government holidays such as Victory Day (Dec 16), Christmas (Dec 25; the Fall 2026 calendar prints "2027", a typo), Eid-ul-Fitr (within Mar 17 to 27, 2026), Eid-ul-Adha (May 25 to Jun 5, 2026), Durga Puja (Oct 20 to 22, 2026). Religious dates depend on the moon | [32], [33], [34] | High |
| UIU closes during the trimester break | "Trimester break (University will remain closed)", Fall 2025 calendar | UIU, Revised Academic Calendar UG Fall 2025 [35] | Medium (label clear, the printed date range is incomplete) |
| UIU exam slots | 09:00 to 11:00, 11:30 to 13:30, 14:00 to 16:00 | UIU Data Science department, Exam Routine Template, Spring 2026 [36] | Medium (one department's template) |
| Bangladesh grid evening peak | "Daily demand in the Bangladesh grid peaks in the evening, between 6pm and 11pm." Peak demand day in the model: Sept 20 at 8:00 pm, 10,833 MW | NREL (Jan 2025), NREL/PR-7A40-92309 [37] | High (government research lab) |
| Same, official utility wording | "The highest demand is observed during 5 pm to 11 pm, known as the 'peak hour'" (p. 12). Record generation peak 15,648 MW on 19 April 2023 | BPDB Annual Report 2022-23 [38] | High (BPDB's own report) |
| Tariff peak hours | Peak: 5:00 pm to 11:00 pm. Off-peak: 11:00 pm to 5:00 pm next day (EV charging stations have a separate super off-peak, 5:00 am to 9:00 am) | Retail tariff gazette S.R.O. No. 43-Act/2024 [9] | Medium (official; Bengali text extracts with encoding errors, times read clearly) |
| Hourly grid carbon intensity for Bangladesh | not found | — | not found |
| Hourly solar radiation for Dhaka (W/m²) | not found (the BUET study gives only daily totals, about 5 kWh/m²·day in April) | Huq (1993), JMERD 16 [39] | not found |

### How the days use these facts

- **Exam week.** The high-carbon window, 18:00 to 21:00, lies inside the official 17:00 to 23:00 peak [9], [38] and NREL's 18:00 to 23:00 window [37], and includes NREL's 8:00 pm peak hour. It is one hour later than the weekday's 17:00 to 20:00 window, so the two days test the carbon rules at different times. The EV charger runs from 17:00, so "Pause EV chargers at high carbon" acts at 18:00.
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

## What to cite in the report

1. **Grid intensity:** Ember 2025, 696 gCO2e/kWh (lifecycle) [1]. Cross-check: Climate Analytics, 588 gCO2/kWh (2022, direct) [2]. Say the app's 0.55 kg/kWh is a conservative fixed factor, close to the 2019 IFI combined margin (0.565) [3]. **Team to decide:** the app's 550 g is 6-21% below every recent average; keep it as a stated conservative factor or move it to about 0.59-0.70.
2. **Tariff:** Tk 9.05/kWh for LT-D1 educational institutions, from the June 2026 billing month [7], [8]. That is for loads up to 80 kW. **Decided on 25 December 2026:** the app uses MT-5 for a campus (11.32, and 15.72 from 17:00 to 23:00).
3. **Device ratings:** Haier/Panasonic AC pages (1.5 ton about 1.45 kW, 2-ton-class inverter about 1.7 kW) [10], [11]; Philips 18 W LED tube [12]; Epson projector 277 W [13]; Dell server 251 W idle [16]; Cisco switch 44-50 W non-PoE [17]; 7 kW AC charger class [18]. **Team to decide:** PC load (150 W each) is above measured values [14], [15], and the switch (150 W) is about 3x a non-PoE switch [17].
4. **Savings evidence:** LBNL meta-analysis (24% lighting, occupancy sensors) [19]; PNNL (8-13% whole building with presence sensors, Miami to Chicago) [21]; LBNL field test (Lin et al. 2023) [22].
5. **AC setpoint rule:** 6% per °C [26], within the published 6-10% range and below field measurements of about 10-11% per °C [27]. The app's value is supported and conservative.
6. **Related work:** Desigo CC [29], VOLTTRON [30], Home Assistant and OpenEMS [31].
7. **Scenario days and "high carbon" hours:** UIU academic calendars 2026 for exam weeks and holidays [32]-[34]; evening peak 17:00 to 23:00 from BPDB [38] and the tariff gazette [9], with NREL [37] (18:00 to 23:00) as support.

## Could not verify

- An official Bangladesh grid emission factor (SREDA or Department of Environment) and the IEA value (paid dataset).
- The 2026 retail tariff order itself: the DESCO and DPDC copies are scanned PDFs with no text. Rates come from the DESCO and DPDC tariff pages. The BERC site (berc.portal.gov.bd) could not be opened from here.
- UIU's actual tariff category and supply voltage.
- 1-ton AC rating, server rack contents, typical lab PC draw with monitor on UIU hardware.
- Schneider EcoStruxure features (dropped from section 5).
- Hourly grid carbon intensity for Bangladesh and hourly solar irradiance for Dhaka.

## Change note (19 Dec 2026)

- Grid intensity: headline changed from "about 694" (seen through MapTheory) to **696.13 gCO2e/kWh (2025)**, read from Ember's data on Our World in Data. MapTheory, EMIZ and LowCarbonPower removed as sources.
- Climate Analytics: the page gives only 2022 (588 g). The "580 g (2019)" value was not on the page and was removed.
- The Daily Star (Reuters) article was removed. Its carbon-intensity sentence has a unit error ("741,500 tons ... each kilowatt hour"), so it cannot be cited. The claim "coal generation more than doubled in 2023" was removed with it.
- Tariff: news sources replaced by the DPDC and DESCO tariff pages (9.05) and the 2024 gazette (7.55). Added commercial LV and 11 kV rates.
- Evening peak: added BPDB Annual Report 2022-23 and the tariff gazette (both 17:00 to 23:00). The Financial Express (2022) and the 2007 BPDB tariff page were replaced by these.
- Devices: PC row now uses Dell's lab figures (12 W idle, 48.4 W stressed) instead of an ENERGY STAR page that could not be read (the old 21.4-21.6 W came from it); switch row now uses the current Cisco 2960-X data sheet (44-50 W) instead of a 2010 Miercom test, so the switch verdict changed from "OK" to "high for non-PoE"; server row dropped the Enterasource blog estimate; EV charger now has a source. Removed values with no checkable page: Panasonic CS-US18ZKD 1,600 W and CS-US24ZKD 2,150 W (pages show no specs without JavaScript), "Panasonic India 1.5 ton 1,278-1,835 W", "2,010 W 2-ton inverter", Epson PL-HC2040 291 W.
- Savings: RIT thesis removed (not peer-reviewed; Low confidence). Report numbers, dates and authors added for LBNL-5095E, LBNL-3693E and Pang et al.; Lin et al. now also gives the 2.8% ramp-down figure.
- New: AC saving per °C of setpoint raise (section 4).

## Verification log (19 Dec 2026)

Old ref = number in the previous version of this file. New ref = number in the References below.

| Old ref | New ref | URL works? | Says what we quote? | Action |
|---|---|---|---|---|
| 1 Ember country page | [4] | Redirects to ember-energy.org; works | Yes: 2% low-carbon in 2025, 98% fossil. Gives no gCO2/kWh | Kept, new URL |
| 2 MapTheory | — | Yes | Yes (693.8 g, 2024, from OWID) | Replaced by [1] (Ember data, newer vintage) |
| 3 EMIZ | — | Yes | Partly: 690 g, labelled 2025 | Replaced by [1] |
| 4 LowCarbonPower | — | Yes | Partly: 591 g (Sep 2025-Aug 2026); the 584 g snapshot is no longer shown | Removed (aggregator) |
| 5 Climate Analytics | [2] | Yes | 588 g (2022) yes; 580 g (2019) not on page | Kept; 2019 value removed |
| 6 UNFCCC / IFI | [3] | Yes | Yes: 502 and 565 g, v2.0, Jul 2019 | Kept |
| 7 Daily Star (Reuters) | — | Yes | Emissions figures yes; intensity sentence has a unit error | Removed |
| 8 IEA methodology | [5] | Yes | Yes: Bangladesh listed, no value in the document | Kept |
| 9 IGES | [6] | Yes | Page works; Bangladesh not shown on the page | Kept as "not found" |
| — Electricity Maps app | — | Loads only the page header (needs JavaScript) | No values readable | Not cited; the app's data source only |
| 10 Financial Express (tariff) | — | Yes | Yes: 9.05, 15.36, average 10.63 | Replaced by [7], [8] |
| 11 Dhaka Tribune | — | Yes | Yes: 9.05 from 7.55 | Replaced by [7]-[9] |
| 12 Bonik Barta | — | Yes | Yes | Removed (duplicate news) |
| 13 TBS | — | Yes | Yes: average 9.11 to 10.63 | Removed (average tariff not needed) |
| — berc.portal.gov.bd | — | No (site's robots.txt unreachable) | — | Could not open from here, needs a person to check |
| — desco.gov.bd | [8] | Yes; tariff page found | Yes: LT-D1 9.05 | Added |
| — dpdc.gov.bd | [7] | Yes; tariff page found | Yes: LT-D1 9.05 | Added |
| — DPDC copy of 2024 gazette | [9] | Yes (text garbled) | Yes: LT-D1 7.55; peak 17:00-23:00 | Added |
| — DESCO/DPDC 2026 order PDFs | — | Open, but scanned (no text) | Could not read | Needs a person to check |
| 14 Haier 1.5 ton | [10] | Yes | Yes: 1,452 W | Kept |
| 15 Panasonic MEA CS-US18ZKD | — | Yes | No: specs not in page text | Removed |
| 16 Hitachi spec sheet | — | Yes | Yes: 1,570 W | Removed (one vendor page per device) |
| 17 Panasonic India 2 ton | [11] | Yes | Yes: 1,710 W | Kept |
| 18 Panasonic MEA CS-US24ZKD | — | Yes | No: specs not in page text | Removed |
| 19 Haier 2 ton | — | Yes | Yes: 2.73 kW | Removed (one vendor page per device) |
| 20 Signify LED tube | [12] | Yes | Yes: 18 W, replaces 36 W | Kept |
| 21 Epson BL536Wi | — | Yes | Yes: 298 W | Removed (one vendor page per device) |
| 22 Epson PL1224/1284 | [13] | Yes | Yes: 277 W normal, 207 W eco | Kept |
| 23 Dell OptiPlex XE3 sheet | [14] | Yes | Partly: 12 W short idle (the file's 21.4-21.6 W was not on this page) | Kept; values corrected |
| 24 ENERGY STAR finder | — | Loads only the page header (needs JavaScript) | Could not read | Removed; needs a person to check if wanted |
| 25 UPenn ISC | [15] | Yes | Yes | Kept; values added |
| 26 Enterasource blog | — | Yes | Yes, but estimates, not measurements | Removed (blog) |
| 27 Dell InfoHub | [16] | Yes | Yes: 251 W idle | Kept |
| 28 Miercom report | — | Yes | Yes: 46.3, 119.4, 124.8 W (2010) | Replaced by [17] (current data sheet) |
| 29 Cisco 2960-X data sheet | [17] | Yes | Yes: 740 W PoE budget; 44-50 W non-PoE | Kept |
| — OZEV chargepoint spec | [18] | Yes | Yes: standard AC 3.5-7 kW | Added |
| 30 LBNL lighting meta-analysis | [19] | Yes | Yes: 24/28/31/36/38% | Kept; LEUKOS citation confirmed in LBNL's own record |
| 30 OSTI copy | — | Yes | Yes | Not listed separately |
| 31 PNNL-22072 | [20] | Redirects to pnnldoc.pnnl.gov; works | Yes: 17.8% and 5.9% | Kept, new URL |
| 32 Wang et al. 2020 | [21] | Yes | Yes | Kept; journal details added |
| 33 Lin et al. 2023 | [22] | Yes | Yes (plus 2.8% case) | Kept |
| 34 LBNL-3693E | [23] | Yes | Yes: 10-14% | Kept; date and authors added |
| 35 RIT thesis | — | Yes | Yes: 39% / 31% | Removed (thesis) |
| 36 Pang et al. 2023 | [24] | Yes | Yes | Kept |
| — sreda.portal.gov.bd | [25] | Yes (benchmark PDF) | Yes: 8.5 / 20 / 45 kWh/m²/yr | Home page replaced with the document |
| — PIB, Ministry of Power (India) | [26] | Yes | Yes: about 6% per °C | Added |
| — Gokarakonda et al. 2023 | [27] | Yes | Yes | Added |
| — Hoyt et al. 2014 | [28] | Yes (eScholarship) | Yes: 29% cooling, 27% HVAC | Added |
| 37 Siemens Desigo CC | [29] | Yes | Yes; no carbon features | Kept |
| 38 Buildings.com (VOLTTRON) | — | Yes | Yes | Replaced by [30] (PNNL) |
| 39 VOLTA EMS comparison | [31] | Yes | Yes (July 2025 version) | Kept |
| — Schneider se.com page | — | Yes | Does not mention dashboards, occupancy or carbon | Row dropped |
| 40 UIU Spring 2026 | [32] | Yes | Yes | Kept |
| 41 UIU Summer 2026 | [33] | Yes | Yes | Kept |
| 42 UIU Fall 2026 | [34] | Yes | Yes | Kept |
| 43 UIU Fall 2025 | [35] | Yes | Yes (date range incomplete) | Kept |
| 44 UIU exam routine template | [36] | Yes | Yes | Kept |
| 45 NREL 2025 | [37] | Yes | Yes | Kept; report number and authors added |
| — BPDB Annual Report 2022-23 | [38] | Yes | Yes: 5 pm to 11 pm peak | Added |
| 46 Financial Express 2022 | — | Yes | Yes | Replaced by [38] |
| 47 BPDB 2007 tariff page | — | Yes | Yes (1700-2300 band, unlabelled) | Replaced by [9] |
| 48 Huq 1993 | [39] | Yes | Yes | Kept |

### Source mix

39 references. 29 are official or peer-reviewed: government or intergovernmental bodies, national laboratories, Ember, Climate Analytics, UIU's own documents and peer-reviewed papers ([1]-[9], [18]-[28], [30], [32]-[39]). 10 are other: 8 vendor pages ([10]-[14], [16], [17] for device ratings and [29] for a related commercial product), one university IT page with measured PC power [15], and one open-source EMS comparison [31].

- Overall: 29 of 39 = **74%** official or peer-reviewed.
- Leaving out the 7 vendor pages used only for device ratings (which the ticket allows): 29 of 32 = **91%**.
- The overall figure is below the 80% target. Reaching it would mean dropping [15], [29] and [31] (29 of 36 = 81%), which removes the PC-with-monitor figures and two related-work entries. Team to decide.

## References

[1] Ember and Our World in Data, "Carbon intensity of electricity generation," Our World in Data, 2026. [Online]. Available: https://ourworldindata.org/grapher/carbon-intensity-electricity (accessed Dec. 19, 2026).

[2] Climate Analytics, "What is Bangladesh's pathway to limit global warming to 1.5°C? Power sector," 1.5°C National Pathway Explorer. [Online]. Available: https://1p5ndc-pathways.climateanalytics.org/countries/bangladesh/sectors/power (accessed Dec. 19, 2026).

[3] IFI Technical Working Group on GHG Accounting, "IFI Dataset of Default Grid Factors v.2.0," UNFCCC, Jul. 2019. [Online]. Available: https://unfccc.int/sites/default/files/resource/Harmonized_Grid_Emission_factor_data_set.pdf (accessed Dec. 19, 2026).

[4] Ember, "Bangladesh," Ember, Apr. 21, 2026. [Online]. Available: https://ember-energy.org/countries-and-regions/bangladesh/ (accessed Dec. 19, 2026).

[5] International Energy Agency, "Emission Factors: Database Documentation (2023 edition)," IEA, 2023. [Online]. Available: https://www.iea.org/files/bf862218-7fd8-4637-aca6-5a347b6ca4f1/IEA_Methodology_Emission_Factors_2023.pdf (accessed Dec. 19, 2026).

[6] Institute for Global Environmental Strategies, "List of Grid Emission Factors," version 11.5, IGES, Oct. 2024. [Online]. Available: https://www.iges.or.jp/en/pub/list-grid-emission-factor/en (accessed Dec. 19, 2026).

[7] Dhaka Power Distribution Company, "Tariff rates" (in Bengali), DPDC, 2026. [Online]. Available: https://dpdc.gov.bd/pages/static-pages/6922de6f933eb65569e1a9c4 (accessed Dec. 19, 2026).

[8] Dhaka Electric Supply Company, "Electricity tariff" (in Bengali), DESCO, 2026. [Online]. Available: https://desco.gov.bd/pages/static-pages/6ad05ce93c97e6c4ab6519c9 (accessed Dec. 19, 2026).

[9] Power Division, Ministry of Power, Energy and Mineral Resources, "Retail electricity tariff, S.R.O. No. 43-Act/2024" (in Bengali), Bangladesh Gazette, Feb. 29, 2024 (copy hosted by DPDC). [Online]. Available: https://objectstorage.ap-dcc-gazipur-1.oraclecloud15.com/n/axvjbnqprylg/b/V2Ministry/o/office-dpdc/2024/12/2d1ad3cbf47f4f9697d2ea29b43950be.pdf (accessed Dec. 19, 2026).

[10] Haier Pakistan, "HSU-18HPM012SDC air conditioner specifications," Haier. [Online]. Available: https://www.haier.com/pk/air-conditioners/hsu-18hpm012sdc-w--t3.shtml (accessed Dec. 19, 2026).

[11] Panasonic India, "CS/CU-XU24YKYF specifications," Panasonic. [Online]. Available: https://www.panasonic.com/in/consumer/air-conditioners/split-ac/cs-cu-xu24ykyf.specs.html (accessed Dec. 19, 2026).

[12] Signify, "Ecofit LEDtube 1200mm 18W 765 T8 G13," product leaflet, Feb. 24, 2026. [Online]. Available: https://www.signify.com/api/assets/v1/file/Signify/content/929003662608_EU.en_AA.PROF.FP/Ledtube_DE__1200mm_18W_765_T8_G13.pdf (accessed Dec. 19, 2026).

[13] Epson, "PowerLite 1224/1284 electrical specifications," Epson support. [Online]. Available: https://files.support.epson.com/docid/cpd4/cpd42653/source/specifications/reference/pl1224_1284/spex_electrical_pl1224_1284.html (accessed Dec. 19, 2026).

[14] Dell, "OptiPlex XE3 product compliance sheet," Dell (copy hosted by the Colorado Secretary of State). [Online]. Available: https://coloradosos.gov/pubs/elections/VotingSystems/DVS-DemocracySuite517/documentation/DellOptiplexXE3Compliance.pdf (accessed Dec. 19, 2026).

[15] University of Pennsylvania Information Systems & Computing, "Computer power usage," ISC. [Online]. Available: https://www.isc.upenn.edu/node/1441 (accessed Dec. 19, 2026).

[16] Dell Technologies, "More compute, fewer watts: the PowerEdge R770 vs. the R760," Dell InfoHub, 2026. [Online]. Available: https://www.dell.com/en-us/infohub/articles/more-compute-fewer-watts-the-poweredge-r770-vs-the-r760 (accessed Dec. 19, 2026).

[17] Cisco, "Cisco Catalyst 2960-X and 2960-XR Series Switches data sheet," Cisco. [Online]. Available: https://www.cisco.com/en/US/prod/collateral/switches/ps5718/ps12995/data_sheet_c78-728232.html (accessed Dec. 19, 2026).

[18] Office for Zero Emission Vehicles, "Residential chargepoints: minimum technical specification," GOV.UK, Aug. 2, 2023. [Online]. Available: https://www.gov.uk/guidance/residential-chargepoints-minimum-technical-specification (accessed Dec. 19, 2026).

[19] A. A. Williams, B. A. Atkinson, K. Garbesi, E. Page, and F. M. Rubinstein, "Lighting controls in commercial buildings," LEUKOS, vol. 8, no. 3, 2012, doi: 10.1582/LEUKOS.2012.08.03.001. [Online]. Available: https://eta-publications.lbl.gov/publications/meta-analysis-energy-savings-lighting-controls-commercial-buildings (accessed Dec. 19, 2026).

[20] J. Zhang, R. G. Lutes, G. Liu, and M. R. Brambley, "Energy savings for occupancy-based control (OBC) of variable-air-volume (VAV) systems," Pacific Northwest National Laboratory, Richland, WA, USA, Rep. PNNL-22072, Jan. 2013. [Online]. Available: https://pnnldoc.pnnl.gov/main/publications/external/technical_reports/pnnl-22072.pdf (accessed Dec. 19, 2026).

[21] W. Wang, J. Zhang, M. R. Brambley, and B. Futrell, "Performance simulation and analysis of occupancy-based control for office buildings with variable-air-volume systems," Energies, vol. 13, no. 15, Art. no. 3756, 2020, doi: 10.3390/en13153756. [Online]. Available: https://www.pnnl.gov/publications/performance-simulation-and-analysis-occupancy-based-control-office-buildings-variable (accessed Dec. 19, 2026).

[22] G. Lin, A. Casillas, M. Sheng, and J. Granderson, "Performance evaluation of an occupancy-based HVAC control system in an office building," Energies, vol. 16, no. 20, Art. no. 7088, Oct. 2023, doi: 10.3390/en16207088. [Online]. Available: https://www.mdpi.com/1996-1073/16/20/7088 (accessed Dec. 19, 2026).

[23] M. D. Sohn et al., "Occupancy-based energy management in buildings: final report to sponsors," Lawrence Berkeley National Laboratory, Berkeley, CA, USA, Rep. LBNL-3693E, Jun. 2010. [Online]. Available: https://eta-publications.lbl.gov/publications/occupancy-based-energy-management (accessed Dec. 19, 2026).

[24] Z. Pang, Z. O'Neill, Y. Chen, J. Zhang, H. Cheng, and B. Dong, "Adopting occupancy-based HVAC controls in commercial building energy codes: analysis of cost-effectiveness and decarbonization potential," Applied Energy, vol. 349, 2023. [Online]. Available: https://www.pnnl.gov/publications/adopting-occupancy-based-hvac-controls-commercial-building-energy-codes-analysis-cost (accessed Dec. 19, 2026).

[25] Sustainable and Renewable Energy Development Authority, "Benchmark energy consumption for government offices in Bangladesh," SREDA, Dhaka. [Online]. Available: https://sreda.portal.gov.bd/sites/default/files/files/sreda.portal.gov.bd/notices/406c33a6_d18f_4e16_82f8_1c0ff09532be/2025-03-27-08-34-b0be481dde5455ef9e0bcc6c799197af.pdf (accessed Dec. 19, 2026).

[26] Ministry of Power, Government of India, "Frequently asked questions on BEE recommendations on temperature setting of air conditioners," Press Information Bureau, Jun. 29, 2018. [Online]. Available: https://pib.gov.in/PressReleasePage.aspx?PRID=1537124 (accessed Dec. 19, 2026).

[27] S. Gokarakonda, C. van Treeck, R. Rawal, and S. Thomas, "Energy performance of room air-conditioners and ceiling fans in mixed-mode buildings," Energies, vol. 16, no. 19, Art. no. 6807, Sep. 2023, doi: 10.3390/en16196807. [Online]. Available: https://mdpi.com/1996-1073/16/19/6807 (accessed Dec. 19, 2026).

[28] T. Hoyt, E. Arens, and H. Zhang, "Extending air temperature setpoints: simulated energy savings and design considerations for new and retrofit buildings," Building and Environment, 2014, doi: 10.1016/j.buildenv.2014.09.010. [Online]. Available: https://escholarship.org/uc/item/13s1q2xc (accessed Dec. 19, 2026).

[29] Siemens, "Desigo CC building management platform," Siemens. [Online]. Available: https://www.siemens.com/global/en/products/buildings/automation/desigo/building-management/desigo-cc.html (accessed Dec. 19, 2026).

[30] Pacific Northwest National Laboratory, "Eclipse VOLTTRON," PNNL. [Online]. Available: https://www.pnnl.gov/volttron (accessed Dec. 19, 2026).

[31] B. Merema, "Open-source energy management systemen" (in Dutch), VOLTA, Jul. 2025. [Online]. Available: https://volta-org.be/media/0einnd13/open-source-ems.pdf (accessed Dec. 19, 2026).

[32] United International University, "Academic calendar, Spring 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/02/Revised-Academic-Calendar-UG-261-12.5.26.pdf (accessed Dec. 19, 2026).

[33] United International University, "Academic calendar, Summer 2026 trimester, undergraduate programs," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/06/Academic-Calendar_262_Undergraduate-Programs.pdf (accessed Dec. 19, 2026).

[34] United International University, "Academic calendar, Fall 2026 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2026/10/Revised-Academic-Calendar_263_26.10.26.pdf (accessed Dec. 19, 2026).

[35] United International University, "Academic calendar, Fall 2025 trimester, undergraduate programs (revised)," UIU, 2026. [Online]. Available: https://www.uiu.ac.bd/wp-content/uploads/2025/10/Revised-Academic-Calendar-UG-253-3.1.26.pdf (accessed Dec. 19, 2026).

[36] UIU Department of Data Science, "Exam routine template, Spring 2026," UIU, 2026. [Online]. Available: https://datascience.uiu.ac.bd/wp-content/uploads/sites/11/2026/01/Exam-Routine-Template_-Spring-2026.pdf (accessed Dec. 19, 2026).

[37] P. Joshi et al., "Modeling the least-cost operation of Bangladesh's electricity grid with higher levels of renewable energy," National Renewable Energy Laboratory, Golden, CO, USA, NREL/PR-7A40-92309, Jan. 2025. [Online]. Available: https://nrel.gov/docs/fy25osti/92309.pdf (accessed Dec. 19, 2026).

[38] Bangladesh Power Development Board, "Annual report 2022-23," BPDB, Dhaka, 2023. [Online]. Available: https://bpdb.portal.gov.bd/sites/default/files/files/bpdb.portal.gov.bd/page/771c9a89_a06c_4c2f_9b8c_699d17ed769a/2024-01-09-11-54-9f8a57197b00016ccc7cbf5301b83957.pdf (accessed Dec. 19, 2026).

[39] A. M. A. Huq, "Global solar radiation on horizontal surface in Dhaka for April 90 to March 91," Journal of Mechanical Engineering Research and Developments, vol. 16, pp. 41-46, 1993. [Online]. Available: https://jmerd.me.buet.ac.bd/archive/volume_16/JMERD_paper_vol_16_page_41-46.pdf (accessed Dec. 19, 2026).
