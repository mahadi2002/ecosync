# CR-005: Easy building set-up, and changing a place's plan

Status: built, 22 December 2026.

## Why

The UIU campus was set up from a generated file: 15 floors and areas, 173 rooms and about 1,300 devices. Another
user had to add every room and device by hand, and could not turn a room into a building later, or go back.

## What was built

- **My place** (`public/place.html`, `api/plan.php`): a building is filled floor by floor from a short list
  (floor, number of rooms, first room number, kind of room). Each room gets the usual equipment of its kind
  (`src/Services/RoomKits.php`).
- **Four plans:** room, home, floor, building. The owner moves between them at any time.
- **Going down sets rooms aside** instead of deleting them. They move, with their units and floors, to a second
  site whose `parked_for` names the place they belong to (migration 025). Pages, reports, schedules, comfort rules
  and the energy flow leave that site out. Going up moves the rooms back.

## Decisions

| Question | Decision | Why |
|---|---|---|
| Delete or keep on the way down? | Keep, set aside | Deleting would also lose the readings and savings history |
| Flag each room, or move it? | Move it to a second site | Almost every query is already limited by site, so one filter covers them |
| Several lamps in one room? | One device with the group's total watts | They hang on one switch, and a 36-PC lab stays readable |
| Room limit | 36 on a floor, 400 for an account, set-aside rooms included | Keeps the every-minute job fast on shared hosting |
| A real connected device in a room to set aside? | Refused | EcoSync would stop watching a device that may still be on |
| The UIU campus | Always a building | The scenarios match its rooms by name |

## Limits

- The kits hold typical watts, not measurements; the owner edits them.
- Reports leave out the history of set-aside rooms until they come back.

## Tests

`tests/Integration/PlacePlanTest.php` (build, grow, shrink and restore, same names, real devices, ownership,
limits, bad input) and `Migration025Test.php`.
