# CR-007: Two clocks, UIU's simulated day and the real time

Status: built on 25 December 2026 (branch `feat/two-clocks`, migration 040). Audit item J3-3, second half.

## Why

`sim_state` had one row, so every place shared one simulated day: the UIU operator's Play, speed and Reset also moved
the clock of every home and cleared its readings. In live mode there was no problem: the real time is the same for all.

## Two clocks, not one per place

The first design gave every place its own simulated clock. That is not built, for three reasons:

- A simulated day needs a scenario, and only UIU has one. A home on its own simulated clock would replay nothing.
- What people want from their own place is today: today's use, tonight's schedule, a meter that counts now.
- Two rows need one filter in each query, not a tick, a lock and a control for each place.

| | Clock 1 (`sim_state.id = 1`) | Clock 2 (`sim_state.id = 2`) |
|---|---|---|
| Whose | UIU, the default site | Every other place |
| Time | The simulated day | The real time (Asia/Dhaka), by the minute |
| Who moves it | The UIU account: play, pause, speed, step, reset | Nobody. It ticks once a minute, from cron or an open dashboard |
| Scenario | Rooms, carbon and sun from the CSV | None. Carbon and sunlight come from the internet services |
| Mode in the API | `simulation` | `real` |

With `APP_MODE=live` nothing changes: clock 1 is the real time for all places and clock 2 is not used.

## How it works

- `PlaceClock` says which places follow a clock, `ClockRepository` what time it is in a place, a room or a device.
  The repositories that write on a tick take a `PlaceClock` and keep to its places.
- `bin/sim-tick.php` ticks clock 1 and then clock 2. If one fails, that is logged and the other still ticks.
- Every tick locks both clock rows in the same order, so ticks wait for each other and cannot deadlock.
- An open dashboard ticks the clock of its places (`Clocks::tick`).
- A viewer sees UIU's clock if UIU is among their places, else the real one. Somebody with both sees UIU's day, and the
  energy of the other places on the real day is given next to it, never added to it.
- Devices without a sensor count their rated power while they are on, as an **estimate**. The dashboard says so.
- There is one sunlight value for each hour of a date (`solar_radiation`). On the very date of UIU's simulated day the
  scenario's values stay, so on that date other places' solar figures use them too.

## After a stop

If nothing ticked for up to 15 minutes, clock 2 works through the missed minutes. After a longer stop it goes on from
the present minute. **The gap has no readings: that energy is missing from the reports, not guessed.**

## The first tick

Until now the other places lived on UIU's simulated date. The first tick of clock 2 (`started_at` is empty) hands them
over once, so that nothing old acts on the real time: manual overrides end, waiting after-hours questions are closed,
Keep on ends, schedules start from now, old check-ins end, and readings dated later than now are removed. No device is
switched. Their older readings and reports stay.

## What owners notice

- Their dashboard shows today's date and the real time, and figures grow all day.
- After-hours questions come in the real evening, by the place's own hours.
- Comfort settings, schedules and (if the owner lets them run) the rules act on the real time.
- A room that nobody ever reported on is not called empty in an alert.
- A meter's readings count in the totals, the rules and the reports. For UIU they stay apart, as before.

## Storage

Clock 2 writes one row a minute for each device that is on. `ReadingsCleanup` removes the minutes older than
`READINGS_KEEP_DAYS` (8) once their hours are added up. UIU's simulated day is never removed by it.
A device without a real meter only gets its estimated watts, which no comparison needs, so its minutes stay for today and
yesterday. The live site had 112 such devices on when this was written: about 160,000 rows a day, so 25 to 50 MB at the
153 bytes a row measured locally, instead of about 200 MB. A meter's minutes stay for the full 8 days.

## Release and rollback

1. Back up the database. Import `040_two_clocks.sql` **before** the new code: the code before it goes on working with it.
2. To go back, put the old code back. The second row does no harm to it. All places then follow UIU's clock again.
3. To go forward again after that: `UPDATE sim_state SET started_at = NULL WHERE id = 2;`, so the places are handed over anew.

## Tests

`TwoClocksTest` (play, step and reset leave another place's rows unchanged, on another and on the same date; the real
clock leaves UIU's unchanged; hand-over; stops; clean-up), `TwoClocksApiTest` (per role), `Migration040Test`.
`SavingsCalculatorTest` still gives exactly 204.332 / 140.724 / 43.208 kWh.
