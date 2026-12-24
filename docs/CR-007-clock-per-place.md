# CR-007: A clock for each place

Status: design only, 24 December 2026. Not built.

## Why

`sim_state` has one row, so every place shares one simulated day: the UIU operator's Play, speed and Reset also move
the clock of every home. In live mode there is no problem, because the real clock is the same for everybody.

## Decision: not before the show

The clock is read or written in 24 places in 8 repositories, and 37 test files set it. One tick moves the devices,
occupancy, alerts, schedules, rules and energy of all places in one transaction. A mistake there changes the figures
of the demo of 26 December, which cannot be tested again in time. Until then only the UIU operator controls the clock,
and what a real meter measures is counted on the real clock (`meter_readings`), so a home owner's own measurements
do not depend on it.

## Tables (one migration, safe to run twice)

- `sim_state`: the key becomes `site_id` (foreign key to `sites`, deleted with it) in place of `id = 1`. The present
  row becomes UIU's; every other place gets a copy of it. A new place gets a row when it is made.
- Nothing else needs a column: readings, occupancy and logs already belong to a device or a room, so to one place.
- `savings_runs` and the replay stay on UIU's scenario.

## Engine

- `SimulationRepository`, and the seven others that read the clock, take a site id. The simplest form is a join on
  `zones.site_id` where a query covers many places (alerts, schedules, rules, dashboard).
- `SimulationEngine::tick` runs for one place under that place's row lock. `bin/sim-tick.php` and `bin/live-tick.php`
  loop over the places that run, oldest first, with a time limit; in live mode one shared tick may stay as it is.
- Reset clears the readings, occupancy and logs of that place only.
- The dashboard, the reports' "today" and the QR check-in use the clock of the place they show. A viewer with several
  places sees one place's clock at a time, so totals over places need a rule: add up only places on the same date, else say so.
- `requireOperator` on `api/simulation.php` becomes "the owner of the place"; the demo account keeps UIU's.

## Order of steps

1. Give every reader of the clock a site id while there is still one row (no change in behaviour; all tests stay green).
2. The migration, with UIU's row first and the others copied from it.
3. The tick per place, then Reset per place.
4. The control for owners on their own dashboard, and the wording on the Rooms page and in the manual.

## Tests

- The savings run stays exactly 204.332 / 140.724 / 43.208 kWh (`SavingsCalculatorTest`).
- Two places: play, speed and reset in one leave the other's clock, readings, switches and alerts unchanged.
- Two ticks at once on two places do not wait for each other or deadlock.
- Per role: owner, another owner, demo, Admin, guest. The migration keeps UIU's clock and runs twice.
- Time of one tick with 1,311 devices in 20 places, not above today's.

## Effort

About 4 to 6 working days for one person: 2 for step 1, 1 to 2 for the engine, 1 for pages and texts, 1 for the
load test and a full rehearsal. Earliest sensible start: after the final submission of 9 January.
