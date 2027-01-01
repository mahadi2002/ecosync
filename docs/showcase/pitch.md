# One-minute pitch for the showcase stand (SCRUM-94)

Read aloud at a calm pace: about 132 words is just under a minute. Structure: problem, solution, the one number, how to try it.

---

Walk past a UIU classroom after class and the AC and lights are often still on. Nobody notices, and every wasted unit comes from a grid that burns gas, oil and coal.

EcoSync watches each room and the grid. When a room is empty, the lights and AC go off. When the grid is dirtiest, in the evening, it pauses the EV charger and turns the ACs up two degrees. It never touches safety equipment like the server rack. And before you switch a rule on, it shows what that rule would save.

The one number: on a modelled UIU weekday, EcoSync saves 43 kilowatt-hours, 21 percent, and 26 kilograms of CO2, against leaving everything on.

Try it now: open ecosync.mahadihasantanmay.com on your phone. The lobby Eco Board is open to everyone.

---

**Word count: 132** (the four paragraphs between the lines, counted with `wc -w`; limit 140).

## Where the facts come from

| Line | Source |
|---|---|
| Lights and AC off in empty rooms (after 30 minutes; the AC beside the server rack stays on) | Rules 3 and 11, `docs/final-report.md` §2.4 |
| EV charger paused, ACs raised from 24 to 26 °C at high carbon (evening peak 17:00 to 20:00 in the weekday scenario) | Rules 1 and 2, `docs/final-report.md` §2.4; `docs/api.md` "Scenario files" |
| Never touches safety equipment like the server rack | NFR-03, ADR-4 in `docs/final-report.md`; the Server Rack is `safety_critical = 1` in `database/seed.sql` |
| Shows what a rule would save before it is on | What-if planner, `docs/api.md` "What-if API (SCRUM-83)" and "Planner page (SCRUM-84)" |
| 43 kWh, 21 percent, 26 kg CO2 | 43.21 kWh (21.1%), 25.73 kg on the UIU weekday: `docs/final-report.md` §6; `site/demo-data/extras.json`; `site/src/index.html` ("43.21 kWh ... energy saved (21%)") |
| Grid burns gas, oil and coal | `docs/final-report.md` §1.1 |
| Try it at ecosync.mahadihasantanmay.com | The live app on cPanel hosting (`docs/final-report.md` §7, ADR-6). The Eco Board needs no account; a new account opens with the link in its confirmation email. Its clock is simulated and plays a recorded scenario day |

## Notes for whoever gives the pitch

- Say "modelled weekday". The number comes from a simulated day, not a meter.
- If asked where most of the saving comes from: most is ACs switched off in empty rooms. Pausing the EV charger holds back another 20 kWh, which we do not count, because the car leaves with less charge. Say it plainly.
- If asked what it is compared with: the same day with everything on all day, nobody switching anything off by hand.
- If asked about users: 5 students tried it on 21 December 2026 and the average SUS score was 74.0, below our target of above 75. 25 of 40 tasks are recorded as done without help, but one task's recorded answer was wrong, so say 20 of 40 (`docs/final-report.md` §5.7). The task list in the results does not match the trial script.
- If the network fails at the stand, the app on the team laptop is the fallback.
