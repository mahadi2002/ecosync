# The UIU building: what is published and what is modelled

The UIU Space can be loaded with the whole campus for a demonstration: 14 areas (basement, ground floor, floors 1 to 11
and the campus grounds), 172 rooms and areas and about 1,300 devices, next to the pilot floor's own rooms.

- Data: `database/uiu-building.sql` (run after the schema, the seed and migration 024; safe to run twice, deletes nothing).
- Day: `scenarios/uiu-building.csv`, scenario "UIU building": the pilot weekday plus who is in every other room, hour by hour.
- The published savings (204.332 to 140.724 kWh: 43.208 kWh saved and 20.400 kWh of car charging held back) use the pilot floor and the "UIU weekday" scenario.
  They do not change when the building is loaded: only devices with readings in that scenario are counted.

## Published by UIU

| What | Source |
|---|---|
| Classroom and lab numbers, lab types and class times (floors 2 to 9) | Public class routines: [CSE, Fall 2024](https://cse.uiu.ac.bd/wp-content/uploads/sites/3/2024/10/Class-Routine-Fall-2024-BSCSE-BSDS-October-1-24.pdf), [CSE, Summer 2025](https://cse.uiu.ac.bd/wp-content/uploads/sites/3/2025/07/Updated-Course-Assignment-Summer-2025.pdf), [EEE, Fall 2025](https://eee.uiu.ac.bd/wp-content/uploads/sites/6/2025/10/ClassRoutine-Fall-2025.pdf), [Business, Fall 2025](https://sobe.uiu.ac.bd/wp-content/uploads/sites/5/2025/10/BBA_AIS-BSECO_Class-Routine_Fall-2025_14-10-2025.pdf) |
| Offices: 103-105 Controller of Examinations, 106-110 and 112-115 Registrar, 116-117 and 123 Strategic Communication, 121 Career Counselling and Student Affairs, 122 Counselling, 337 and 430 IQAC, 518, 525, 527 and 537 IT Services | [UIU staff directory](https://www.uiu.ac.bd/offices/) |
| Room 612, the international office; the coffee shop on the first floor; three canteen vendors; the 700 x 300 ft playground; a 12-storey building | [About the UIU campus](https://ciac.uiu.ac.bd/about-uiu-campus) |
| Study rooms G001, 232 and 332 | [Library notices](https://library.uiu.ac.bd/) |
| Gymnasium, indoor games room, canteen, coffee shop | [Why choose UIU](https://www.uiu.ac.bd/about-uiu/why-uiu/) |

A routine lists only the rooms its department uses, so the building has rooms that are not here. Floors 9 to 11 have few or none.

## From the project team, who study there

The canteen, library, bookshop, accounts department, bike parking, gymnasium and games room on the ground floor; offices on
the first floor; classrooms and labs from the second floor up; the underground parking; the lampposts around the field, the
guard posts, the bus and shuttle parking and the shuttle waiting area. Equipment of a room: 2 ACs, 6 fans, 6 lights, a
computer, a CC camera, a projector and a smart board, plus 36 PCs in a lab. Per floor: more lights and cameras, and two 44-inch TVs.

## Modelled

- Every wattage (typical values, not nameplates), and the number of lampposts, guard posts, cameras and shared lights.
- A group of the same thing in one room, such as six lights, is one device with the group's total watts, as on one switch.
- The day follows the published Sunday timetable. Equipment runs on schedules from a room's first class to its last;
  outdoor lamps run from dusk. Fans and ACs stay off: it is a December day of 24 degrees.
- 200 kW of solar, a 200 kWh battery and a 60 kW evening limit. UIU's real system, if any, was not found.
