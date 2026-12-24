# Change request CR-003: solar first, the grid only when it is needed

Date: 2026-12-22 · Status: **proposed by Mahadi; built and deployed live on 22 December 2026** (branch `feat/solar-grid-bems`, commits up to c55d2f9, PR #121, not yet merged into `main`). Migration 019 was applied to the live database after a backup.
Affects: the simulation clock (`SimulationEngine`), the rule engine (two new rules), the database
(migration 019), the dashboard (Energy flow card), the landing page, the user manual and the final report.

## The idea

EcoSync is a BEMS (building energy management system) for electricity. Most places that use power now
also make some: rooftop solar, often with a battery. Such a place has two supplies, and EcoSync manages
the load between them every minute:

1. **Solar first.** The sun runs the place before anything is bought.
2. **Store the extra.** Solar the place cannot use charges the battery.
3. **Sell the rest.** When the battery is full, the surplus goes to the grid and earns money (net metering).
4. **Save the battery for the peak.** In the evening peak, when grid power costs most and the grid is most
   strained, the stored sun runs the place.
5. **Keep the peak under a limit.** If the place would still take more from the grid than its limit, the
   flexible loads (EV chargers today) wait until the peak is over or the draw fits.
6. **Use the surplus.** When the place's own sun is enough to run a flexible load, it runs then, on
   solar, even if grid carbon is high.
7. **The grid fills in** only what is left, mostly at the cheaper night price.

This lowers the bill (less bought, more sold, less bought at the peak price), lowers the grid's evening
peak (less strain, less need for peaking plants) and lowers CO2 (solar replaces grid power).

## What existed before

SCRUM-124 already gave each place a solar size (kW) and a battery (kWh), an estimate of solar power from
size × sunlight × 0.75, inverter readings, and solar figures in the reports. The Rules had "Start delayed
heavy loads at high solar" (rule 4), keyed to sunlight level, not to the place's own surplus. Solar did
not decide anything minute by minute, and export, the battery's timing and the peak were not modelled.

## Design

### Dispatch, every simulated minute, per place (`src/Energy/EnergyFlow.php`)

| Step | Rule |
|---|---|
| Load | the watts of the minute's energy readings of the place's devices (the same numbers as every report) |
| Solar | size × sunlight at that minute (the scenario's, else the weather API's) × 0.75 |
| 1 | solar covers the load directly |
| 2 | surplus charges the battery, up to its free room and 0.5C (a 15 kWh battery takes or gives 7.5 kW) |
| 3 | surplus still left is exported if the place exports (default), else curtailed |
| 4 | in the peak hours only, the battery covers what solar does not, down to its 10% reserve |
| 5 | in the 4 hours before the peak, the grid tops up what the sun has not filled, spread evenly so the battery is full when the peak starts; only where the peak price is higher |
| 6 | the grid supplies the rest |

Charging keeps 95% of what goes in (round-trip losses). The battery starts each day at its reserve.
Every row satisfies solar = used + stored + exported + curtailed and load + top-up = solar used + battery + grid;
the unit and integration tests check both on every minute of a simulated day.

### Records (`site_energy_minutes`, migration 019)

One row per place per simulated minute: solar, load, solar used, battery in and out, export, curtailed,
import, battery charge and whether it was a peak minute. A reset clears the day. Only the real clock
writes them; the savings replays do not.

### Rules

| Rule | Condition | Action | Priority |
|---|---|---|---|
| Keep peak grid use under the limit | peak hours, and the place's grid import with its paused chargers counted back in is above its limit | pause the place's EV chargers | 2 |
| Run EV chargers on surplus solar | the place's solar minus its load without the chargers covers 80% of a charger | restart chargers a rule paused (a person's pause stands) | 9 |

Both conditions are computed so that switching the charger does not change them (the chargers are
counted back into the projected import; they are left out of the surplus), so neither rule flips a
charger back and forth. The high-carbon pause (rule 1) skips chargers that run on the place's own
surplus solar. The peak rule has priority 2, so while it holds, the carbon comfort rule (6) cannot
restart a charger into the peak. Safety-critical devices and manual overrides keep their protection.

### Settings

| Setting | Default | Where |
|---|---|---|
| Peak hours | 17:00 to 23:00 | `settings.peak_start`, `peak_end` |
| Off-peak and peak price | by place type: campus BDT 11.32 and 15.72, office 13.82 and 18.43, home 8.00 all day | table `tariffs` (migration 038) |
| Export rate | BDT 6/kWh | `settings.export_rate_bdt_per_kwh` |
| Exports to grid | yes | `sites.exports_to_grid` |
| Peak grid limit | none (pilot: 6 kW) | `sites.peak_grid_limit_kw` |
| Pilot floor | 30 kW solar, 15 kWh battery | `sites` row 1 (seed and migration 019) |

The prices and the peak window are those of the BERC retail tariff order 2026/22 (June 2026) for the usual class of each
place type; until migration 038 they were assumptions, BDT 8 and 12 for every place. **Check them against the place's own
bill**: the class depends on its meter and connected load.
Bangladesh's Net Metering Guideline (SREDA, July 2018, amended 2019) lets a consumer export rooftop
solar and be credited, but the sources found disagree on how exports are valued (retail credit or a
lower rate) and on later amendments, so no rate is claimed as official; the export rate is a setting.

### What visitors and users see

- **Landing page:** a "Solar and the grid" section: a day in four phases (sun runs the place; extra
  sun is stored, then sold; the battery covers the peak; the grid fills in), animated in step.
- **Dashboard:** an Energy flow card: solar, battery, grid and the place, with the lines that carry
  power moving and their kW; the battery's charge; the day's solar, share kept on site, share covered
  without the grid, kWh and BDT sold and bought, the peak grid draw against the limit, the net bill.
- **API:** `GET api/energy.php` (any logged-in user) returns the same for every place.

## Limits, stated plainly

- **The top-up saves money, not energy.** The battery loses 5% of what it takes in, so a bought kWh is worth it only
  because the peak price is higher. A home pays one price all day, so its battery never tops up from the grid. It counts as grid power, never as
  solar: "covered without the grid" leaves it out. The monthly report's battery stores solar only.
- **The savings comparison (43.21 kWh on the weekday) does not include CR-003.** Its replays run
  without the energy view, so the two new rules never act there and the device-energy comparison is
  unchanged; the solar and grid results are reported by the Energy flow instead.
- Solar is estimated from size and sunlight; inverter readings are not yet used in the minute flow.
- One battery strategy ("full for the peak"); the top-up looks at the clock, not at a sun forecast.
- Flexible loads are EV chargers only; water pumps and heaters could be added the same way.
- A place's peak limit is a number set by its owner, not a demand charge from a tariff.

## Rollback

Disable the two rules on the Rules page (the energy flow keeps being recorded but changes nothing), or
deploy the previous upload zip. Migration 019 only adds columns, a table, settings and rules; the old
code ignores them.

## Updates in the same change

- [x] Migration 019, schema.sql, seed.sql
- [x] Unit tests (`EnergyFlowTest`), integration tests (`SolarGridTest`, `Migration019Test`)
- [x] Dashboard card, landing section, rule words
- [x] User manual: Energy flow card and the two rules
- [x] Final report: scope (§1.3), the rules table (§2.4), §10
- [ ] Final report: a numbered FR for solar dispatch (§2.2)
- [x] README: `api/energy.php`, migration 019
