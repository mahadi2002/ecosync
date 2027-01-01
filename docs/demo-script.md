# EcoSync demo script (SCRUM-24, updated for the final demo in SCRUM-46)

Final demo, January 2027 (rehearsals on 7 and 8 January). The audience sees the running app on one laptop; the
slides (SCRUM-87) cue the demo on slide 6. Total time: 5 minutes unless the instructor says otherwise.
Run it twice before the day, start to end, with a timer (SCRUM-46).

Before you start, everything in the "15 minutes before" part of `docs/install-checklist.md` must be done.
The UIU account runs the building; the Super Admin only manages accounts and cannot open a dashboard (CR-002), so they
need two separate browsers.
In short: database cleaned, UIU account signed in on the dashboard, Super Admin signed in on the Account panel, simulation clock parked at **08:15** and paused,
a private window open on the sign-up page, and the phone showing the Room 302 check-in page.

Owners: Nushrat opens and closes and holds the phone, Mahadi does accounts and the rules, Rohana does zones,
devices and alerts, Masud does the dashboard, the simulation panel, the QR check-in and the savings report.
Swap names here if the team decides otherwise.

Every number below was checked on a fresh `schema.sql` + `seed.sql` database with the automated dry run
(`tests/rehearsal/dry-run.mjs`, see the end of this file), with no internet and no Electricity Maps key.

## Screens to have open

| Where | What | Logged in as |
|---|---|---|
| Window 1, tab 1 | `dashboard.html` | UIU account |
| Window 1, tab 2 | `zones.html` | UIU account |
| Window 3 (a second browser, e.g. Edge) | `users.html` (Account panel) | Super Admin |
| Window 1, tab 4 | `rules.html` | UIU account |
| Window 1, tab 5 | `alerts.html` | UIU account |
| Window 1, tab 6 | `reports.html` | UIU account |
| Window 1, tab 7 | `weekly.html` | UIU account |
| Window 1, tab 8 | `ecoboard.html` (the lobby screen, no login) | nobody |
| Window 2 (private / incognito) | `signup.html` | nobody yet |
| Phone | `checkin.html?token=...` for Room 302 | nobody (no login needed) |

Local demo logins: `uiu@ecosync.local` and `superadmin@ecosync.local`, both `EcoSync@2026` (never on a live site).
New visitor for the demo: `visitor@ecosync.local` / `Visitor@2026`.

What the dashboard shows at the start (08:15, paused): badge "Weather and carbon: last known values" without internet,
banner "Grid carbon is moderate (550 g CO2/kWh)" (the sample value), Active load **4 of 13 devices on** (the EV charger counts).
The rules already switched the lights of Room 301, Lab 4 and the Faculty Office and the AC of Room 301 off at 00:30,
after 30 empty minutes, while the clock was parked; the Live activity list shows those four rule decisions.

---

## 0:00 to 0:15 Nushrat: what EcoSync is

Say: "EcoSync manages the energy of any building. This is our UIU pilot: 5 zones, 13 devices. It reads grid carbon and weather,
runs rules that switch off what empty rooms do not need, and measures what that saves."

Show: Window 1, tab 1 (dashboard). Point at the banner, the zone cards and the Live activity list. No clicks.

## 0:15 to 0:55 Mahadi: accounts and approval

1. Window 2 (private), sign-up page. Full name `Demo Visitor`, email `visitor@ecosync.local`,
   password `Visitor@2026`, click **Create account**.
   Audience sees: "Account created. No email can reach this address, so the EcoSync team has to approve it first."
2. Choose **Sign in** on the same card, enter the same email and password, click **Sign in**.
   Audience sees: "This account is not confirmed yet." Say: "With a real address a link in the email opens the
   account. This test address has no mailbox, so the team decides."
3. Window 3 (Account panel). Press F5 so the new row shows. Click **Approve** on Demo Visitor.
   Audience sees "Demo Visitor was approved." Say: "The Super Admin manages accounts and sees nobody's rooms."
4. Window 2: click **Sign in** again. A new account opens the set-up wizard first: click
   **Skip for now**. It opens an empty dashboard with the role badge **User**: a visitor sees only their own places.

Fallbacks:
- Step 2 signs in at once, or no new row shows in window 3: the cleanup was skipped (the sign-up page never says that an
  email is taken). Sign up again with `visitor2@ecosync.local` and carry on.
- "Too many login attempts. Try again in N minutes": in phpMyAdmin run `DELETE FROM login_attempts;`.
  Keep windows 1 and 3 signed in from the start so this never blocks the demo.

## 0:55 to 1:30 Rohana: zones and devices

Window 1, tab 2 (Rooms and devices).

1. Click **Add room**. Name `Room 303`, floor `3`, type Classroom, description `New classroom`.
   Click **Save room**. Audience sees "Room 303 was saved." and the new row.
2. Click **Add device**. Room `Room 303`, name `AC-303`, category HVAC, rated watts `1500`.
   Click **Save device**. Audience sees "AC-303 was saved."
3. Click **Delete** on Lab 4 and OK on the confirm box. Nothing is deleted: the page says
   "Cannot delete room because it still has 4 device(s)." Say: "A room with devices cannot be deleted."
4. Press **QR code** on a room row, then **Close**: "This code is printed for the room's door. New QR code makes the old one useless."

Fallback: "A room named Room 303 already exists": the cleanup was skipped. Use `Room 304` / `AC-304`.

## 1:30 to 3:05 Masud: dashboard, safety, simulation, QR check-in

Window 1, tab 1 (Dashboard). Press F5 once so Room 303 shows.

1. **Manual switch** (15 s). In Room 302, turn **AC-302** on.
   Audience sees "AC-302 switched ON. Rules leave it alone until 09:15." Active load becomes
   **4.76 kW, 5 of 14 devices on** (14 because AC-303 was just added; the EV charger is on but draws nothing without a car).
2. **Safety** (15 s). Point at **Server Rack** (Lab 4) and its **Safety-critical** label. Do not click its switch: the
   owner may switch it off by hand, so it would really go off.
   Say: "No rule, schedule or after-hours timer can switch this off; if a rule tries, the Alerts page gets a critical
   alert. Only the owner can, by hand."
3. **Simulation** (40 s). The panel shows `08:15:00 Paused`.
   - Click **Step 15 min**. Clock shows 08:30. Room 301 and Lab 4 change to **Occupied**,
     and the panel says "Last scenario event: 08:30 Lab 4 drew 550 W". Say: "This is the UIU weekday scenario file."
     Live activity shows rule 5, "Lights on when a zone fills", switching Lights-301 and Lights-Lab4 back on at 08:30, and "AC back on when a zone fills" doing the same for AC-301.
     Say: "The rules switched them off at half past midnight; people are back, so they come back on. A light someone switched off by hand stays off."
   - Click **60x**, then **Play**. One real second is one simulated minute.
     About 30 seconds later, at 09:00, the Faculty Office turns Occupied.
4. **QR check-in** (20 s), while the clock is still running. Nushrat holds up the phone showing
   "Room 302, Now: Empty". Tap **I am using this room**.
   Phone shows "Thank you. The room is marked as in use." The dashboard's Room 302 card
   turns **Occupied** within about a second.
5. Click **Pause**. Status shows Paused (about 09:01). Active load: **6.92 kW, 9 of 14 devices on**
   (the Faculty Office lights came back on at 09:00).

Fallbacks:
- Phone cannot reach the laptop ("Cannot reach the server"): open the check-in page from the Rooms tab
  on the laptop instead (Room 302 row, **QR code**, **Open the check-in page** opens a new tab) and tap the same button.
- The room badge did not change after a check-in while **paused**: press F5.
- The panel shows a red message or the clock is wrong: click **Reset** (OK on the confirm),
  then park at 08:15 again with the console line in the checklist.
- The whole page shows "Cannot reach the server": Apache or MySQL stopped. Restart them in the XAMPP
  Control Panel and press F5. While it restarts, show the backup screenshots.

## 3:05 to 4:10 Mahadi, Rohana, Masud: rules, alerts, savings

1. **Rules** (Mahadi, 15 s). Window 1, tab 4. Each rule reads as one sentence, for example
   "When a room is empty for at least 30 minutes, then switch the lights off." Twelve rules, for example: pause EV chargers and raise
   the AC setpoint at high carbon, lights and ACs off in empty zones, start delayed loads at high solar, keep peak grid use under the limit.
   Optional (10 s): click **Add rule** and change "When" to show the preview sentence update, then **Cancel**.
   Point back at the dashboard's Live activity: "Lights off in empty zones" switched three lights off at 00:30, and "AC off in empty zones" the AC of Room 301.
2. **Alerts** (Rohana, 20 s). Window 1, tab 5, press F5. About **4 groups (6 alerts)**: for example "AC-302 is ON outside
   working hours (08:30)" and "AC-Lab4 has been on overnight in an empty room" (it cools the server rack). Click **Mark all read**.
3. **Savings** (Masud, 30 s). Window 1, tab 6. Click **Run savings comparison**.
   Audience sees "Saved 42.92 kWh in this run." and **42.92 kWh, about 25.57 kg CO2, BDT 612.41**
   (the simulated day without the demo's check-in gives 43.21 kWh), and under it "Not counted as saved: 20.40 kWh of car charging".
   Say: "We replay the same day twice: once with everything on all day, nobody switching anything off, and once with the rules. CO2 is counted at the grid carbon of each hour, and money is 11.32 taka per kWh, 15.72 from 5 to 11 pm. Pausing the car charger is not counted as a saving, because the car then leaves with less charge."
   Scroll to **Saving per rule**: "AC off in empty zones" **33.58 kWh**, "Pause EV chargers at high carbon"
   **20.40 kWh**, "Lights off in empty zones" **8.36 kWh** and "Raise AC setpoint at high carbon" **0.98 kWh**. The comfort rules show 0: what they give
   back is already netted into the saving rule they undo. Say: "The charger restarts at 20:00 when the grid is cleaner."
   Say: "Each device's saving goes to the rule that changed it, so we know which rule pays off."
   Back on the dashboard (F5), the Carbon saved card shows **25.57 kg CO2**.
4. **What-if planner** (Masud, 30 s, SCRUM-84). Window 1, **Planner** in the menu. Untick "AC off in empty
   zones" and click **Compare** (about 2 seconds). Audience sees about **10.6 kWh** saved and
   "Compared with the rules that are on now: about **−32 kWh**". Say: "Before turning a rule on or off, the facility
   manager sees what it is worth on that kind of day. Nothing changes until the building operator clicks Turn these rules on."
   Do not click it in the demo.

Fallback: "409" or "while the simulation plays": the clock is running. Click **Pause** on the dashboard first.

## 4:10 to 4:40 Masud: weekly report and the lobby screen

1. **Weekly report** (10 s). Window 1, tab 7, press F5. A one-page report for the simulated week with the energy,
   CO2 and cost, and the line "Latest savings comparison ... saved 42.92 kWh, 25.57 kg CO2 and BDT 612.41".
   Point at **Print or save as PDF**: "The facility manager prints this every Monday."
2. **Eco Board** (20 s). Back on tab 1 (dashboard), click **Step 15 min** twice: the clock shows **09:31**.
   Window 1, tab 8 (Eco Board), press F5. **Greenest rooms today**: **1. Room 301**, **2. Lab 4**.
   Say: "The lobby screen ranks rooms by energy per hour in use, so rooms compete to be green.
   A room needs an hour of use today to be ranked." The cards at the bottom show the 42.92 kWh saved.

Fallback: "Not enough data yet today" on the Eco Board: the clock is before 09:30. Step once more and press F5.

## 4:40 to 5:00 Nushrat: the visitor's view and questions

Window 2 (the visitor): open the Dashboard and the menu. No UIU rooms, and no way to play the clock. Say: "Each account sees only its own places. The UIU account runs the UIU building, and the Super
Admin manages accounts."
Take questions.

---

## Things not to claim

- **Today's carbon** is the seed total from `devices.energy_kwh`, not live metering.
- During the simulation, grid carbon and sunshine come from the scenario file, and the cards say "(scenario)":
  550 g (moderate) all day, 680 g (high) from 17:00 to 20:00, and strong sun from 11:00 to 14:00 (SCRUM-89).
  They are illustrative values, not live readings. Outside a scenario value, the live API or the sample is used.
- Rule 1's 20.4 kWh is a pause, not an efficiency: rule 6 restarts the charger at 20:00, but the car leaves at 21:00
  with less charge. Say "it moves charging out of the dirty hours", not that the car needs less energy.
- Rule 2's saving is an estimate: 6 % less AC power per °C above 24 °C, not a measurement.
- **Active load** is the rated watts of the devices that are ON, not a reading; occupancy does not change it.
- The Eco Board's score is **today's** kWh divided by the hours the room was in use, so early in the day it is
  high: devices that ran overnight count too. Say "lower is greener", not that a room uses 15 kWh an hour.

## Steps to add when their tickets are merged

Keep the 5 minutes: each new step replaces seconds from the longest steps above (the simulation and the zones).

| Ticket | Step | Who |
|---|---|---|
| SCRUM-84 | Planner page: tick rules, pick a day, **Compare** (30 s) | Masud |
| SCRUM-85 | "Best time to run" card on the dashboard | Rohana |

Update `tests/rehearsal/dry-run.mjs` in the same pull request as each step, and change the numbers above if the
savings change.

## The fallback JSON (no internet)

`scenarios/fallback-external.json` holds a sample weather and carbon reading (24 °C, 20% cloud, 450 W/m² solar,
550 g CO2/kWh). The app needs no internet for anything in this script:

- On a fresh database with no internet, the first dashboard load stores the sample values and marks them not live
  (badge "Weather and carbon: last known values"). Every number above was checked that way.
- With internet, the dashboard keeps the last good value when an API stops answering and shows its time.
  Nothing has to be switched: losing the internet mid-demo only changes the badge and adds the
  "API is not responding" warnings to Alerts.
- To show exactly the numbers above on a laptop that has internet, turn Wi-Fi off before the first dashboard
  load after the clean start (or run the demo on the laptop's own hotspot with no internet).

The showcase site's recorded demo (`site/demo-data/*.json`) is a separate recording for the public website,
not a fallback for this laptop.

## After each rehearsal

Run the cleanup SQL from `docs/install-checklist.md` (removes the demo visitor, Room 303 and QR check-ins,
puts the devices back to their seed state), then park the clock at 08:15 again.
The savings run and the alerts stay; that is fine, a new savings run gives the same numbers.

## Automated dry run

`tests/rehearsal/dry-run.mjs` clicks through this script in Chromium and checks every message above.
It needs Node.js and Playwright (`npm i -g playwright && npx playwright install chromium`), a fresh database
(re-import `schema.sql` and `seed.sql`) and the app running:

```
php -S 127.0.0.1:8090 -t public
node tests/rehearsal/dry-run.mjs http://127.0.0.1:8090/ --offline
```

`--offline` blocks every request to other hosts, like a room with no internet. It prints the time of each step
and PASS, or the list of problems. A run takes about 37 seconds on Linux, 30 of them the simulation at 60x; PHP's built-in
server on Windows is slower (a few minutes).
It does not replace one rehearsal by people: it cannot check the phone, the projector or the talking.
