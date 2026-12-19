# One-minute pitch for the showcase stand (SCRUM-94)

Read aloud at a calm pace: about 125 words is just under a minute. Structure: problem, solution, the one number, how to try it.

---

Walk past a UIU classroom after class and the AC and lights are often still on. Nobody notices, and every wasted unit comes from a grid that burns gas, oil and coal.

EcoSync watches each room and the grid. When a room is empty, the lights go off. When the grid is dirtiest, in the evening, it pauses the EV charger and turns the ACs up two degrees. It never touches safety equipment like the server rack. And before you switch a rule on, it shows what that rule would save.

The one number: on a modelled UIU weekday, EcoSync saves 31 kilowatt-hours, fifteen percent, and 17 kilograms of CO2.

Try it now: open ecosync.mahadihasantanmay.com on your phone and press play on the recorded demo.

---

**Word count: 125** (the four paragraphs between the lines, counted with `wc -w`; limit 140).

## Where the facts come from

| Line | Source |
|---|---|
| Lights off in empty rooms (after 30 minutes) | Rule 3, `docs/final-report.md` §2.4 |
| EV charger paused, ACs raised from 24 to 26 °C at high carbon (evening peak 17:00 to 20:00 in the weekday scenario) | Rules 1 and 2, `docs/final-report.md` §2.4; `README.md` "Scenario files" |
| Never touches safety equipment like the server rack | NFR-03, ADR-4 in `docs/final-report.md`; the Server Rack is `safety_critical = 1` in `database/seed.sql` |
| Shows what a rule would save before it is on | What-if planner, `README.md` "What-if API (SCRUM-83)" and "Planner page (SCRUM-84)" |
| 31 kWh, fifteen percent, 17 kg CO2 | 30.99 kWh (15.2%), 17.05 kg on the UIU weekday: `docs/final-report.md` §6; `site/demo-data/extras.json`; `site/src/index.html` ("30.99 kWh ... energy saved (15%)") |
| Grid burns gas, oil and coal | `docs/final-report.md` §1.1 |
| Try it at ecosync.mahadihasantanmay.com | The static showcase site with the recorded demo (`docs/final-report.md` §7, ADR-5). There is no live server: the real app runs on the team laptop |

## Notes for whoever gives the pitch

- Say "modelled weekday". The number comes from a simulated day, not a meter.
- If asked where most of the saving comes from: two thirds is pausing the EV charger in the evening, so the car leaves with less charge. Say it plainly.
- If asked about users: the student trial (SCRUM-43) has not run yet. No usability score exists.
- If the team laptop is on the stand, the real app can be shown there instead of the website.
