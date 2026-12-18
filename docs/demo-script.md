# EcoSync 50% demo script (SCRUM-24)

Saturday 19 Dec 2026, in class. No slides: the teacher sees the running app on one laptop.
Total time: 5 minutes. Run it twice the night before, start to end, with a timer.

Before you start, everything in the "15 minutes before" part of `docs/install-checklist.md` must be done.
In short: database cleaned, Super Admin logged in on the dashboard, simulation clock parked at **08:15** and paused,
a private window open on the sign-up page, and the phone showing the Room 302 check-in page.

Owners: Nushrat opens and closes and holds the phone, Mahadi does accounts, Rohana does zones and devices,
Masud does the dashboard, the simulation panel and the QR check-in. Swap names here if the team decides otherwise.

## Screens to have open

| Where | What | Logged in as |
|---|---|---|
| Window 1, tab 1 | `dashboard.html` | Super Admin |
| Window 1, tab 2 | `zones.html` | Super Admin |
| Window 1, tab 3 | `users.html` | Super Admin |
| Window 2 (private / incognito) | `signup.html` | nobody yet |
| Phone | `checkin.html?token=...` for Room 302 | nobody (no login needed) |

Demo login: `superadmin@ecosync.local` / `EcoSync@2026`.
New Operator for the demo: `operator@ecosync.local` / `Operator@2026`.

---

## 0:00 to 0:30 Nushrat: what EcoSync is

Say: "EcoSync manages the energy of one UIU floor: 4 rooms, 12 devices. It reads grid carbon and weather,
shows what is on, and lets staff switch devices safely. Today runs on this laptop only."

Show: Window 1, tab 1 (dashboard). Point at the banner and the zone cards. No clicks.

## 0:30 to 1:30 Mahadi: accounts and approval

1. Window 2 (private), sign-up page. Full name `Demo Operator`, email `operator@ecosync.local`,
   password `Operator@2026`, click **Create account**.
   Audience sees: "Account created. You can log in after a Super Admin approves it."
2. Click **Log in**, enter the same email and password, click **Log in**.
   Audience sees: "Account not active". Say: "New accounts wait for the Super Admin."
3. Window 1, tab 3 (Users). Press F5 so the new row shows ("Waiting for approval: 1").
   Click **Approve** on Demo Operator. Audience sees "Demo Operator was approved." and the status Active.
4. Window 2: click **Log in** again. It opens the dashboard with the role badge **Admin/Operator**
   and no Users link.

Fallbacks:
- "This email is already registered": the cleanup was skipped. Use `operator2@ecosync.local` and carry on.
- "Too many login attempts. Try again in N minutes": in phpMyAdmin run `DELETE FROM login_attempts;`.
  Keep window 1 logged in from the start so this never blocks the demo.

## 1:30 to 2:30 Rohana: zones and devices

Window 1, tab 2 (Zones and devices).

1. Click **Add zone**. Name `Room 303`, floor `3`, type Classroom, description `New classroom`.
   Click **Save zone**. Audience sees "Room 303 was saved." and the new row.
2. Click **Edit** on Room 303, change the description to `Edited during the demo`, **Save zone**.
3. Click **Add device**. Zone `Room 303`, name `AC-303`, category HVAC, rated watts `1500`.
   Click **Save device**. Then **Edit** on AC-303, change watts to `1800`, **Save device**.
4. Point at the **Check-in page** button on each room row: "This link is printed as the room's QR code.
   Masud will use it in a minute."
5. Optional, if time: click **Delete** on Lab 4 and OK on the confirm box. Nothing is deleted: the page says
   "Cannot delete zone because it still has 4 device(s)." Say: "A zone with devices cannot be deleted."

Fallback: "A zone named Room 303 already exists": the cleanup was skipped. Use `Room 304` / `AC-304`.

## 2:30 to 4:30 Masud: dashboard, safety, simulation, QR check-in

Window 1, tab 1 (Dashboard). Press F5 once so Room 303 shows.

1. **Banner and KPIs** (20 s). Read the banner: grid carbon level and g CO2/kWh.
   The top badge says "APIs live" with internet, or "APIs: last known values" without it.
   Point at Active load ("4 of 13 devices on", 4.85 kW) and the zone cards with their load in kW.
   Point at **Live activity**: "Overnight the rule engine switched the lights off in the empty rooms."
   (Those three Rule lines are at 04:00 simulated time; the Alerts badge in the top bar shows the night's alerts.)
   - No internet: say "The APIs are not reachable here, so the dashboard shows the last stored values,
     marked with their time. On a first run it uses our sample file, `scenarios/fallback-external.json`."
     This is the designed offline behaviour, not an error.
2. **Manual switch** (20 s). In Room 302, turn **AC-302** on.
   Audience sees "AC-302 switched ON. Rules leave it alone until hh:mm." and Active load goes up by 1.50 kW.
3. **Safety rule** (20 s). Go to window 2 (the Operator). Turn **Server Rack** (Lab 4) off.
   Audience sees "Safety-critical devices can only be switched off by the Super Admin" and the switch flips back on.
4. **Simulation** (40 s). Back to window 1. The panel shows `08:15:00 Paused`.
   - Click **Step 15 min**. Clock shows 08:30. Room 301 and Lab 4 change to **Occupied**,
     and the panel says "Last scenario event: 08:30 ...". Say: "This is the UIU weekday scenario file."
   - Click **60x**, then **Play**. One real second is one simulated minute; the clock runs.
     At 09:00 the Faculty Office turns Occupied.
5. **QR check-in** (30 s), while the clock is still running. Nushrat holds up the phone showing
   "Room 302, Now: Empty". Tap **I am using this room**.
   Phone shows "Thank you. The room is marked as in use." The dashboard's Room 302 card
   turns **Occupied** within about a second.
6. Click **Pause**. Status shows Paused.

Fallbacks:
- Phone cannot reach the laptop ("Cannot reach the server"): open the Check-in page from the Zones tab
  on the laptop instead (Room 302 row, **Check-in page** opens a new tab) and tap the same button.
  The result on the dashboard is the same.
- The room badge did not change after a check-in while **paused**: click **Refresh** (or press F5).
  The dashboard reads occupancy at the simulated time on every load.
- The panel shows a red message or the clock is wrong: click **Reset** (OK on the confirm),
  then click **Step 15 min** until 08:30 (34 clicks from 00:00), or use the console line in the checklist.
- The whole page shows "Cannot reach the server": Apache or MySQL stopped. Restart them in the XAMPP
  Control Panel and press F5. While it restarts, show the backup screenshots.

## 4:30 to 5:00 Nushrat: what is next

Say: "The rule engine is already running: it switched the lights off overnight, and it leaves a device alone
for a while after someone switches it by hand. The Alerts, Rules and Reports pages are in the top bar." Point at the
**Carbon saved** card ("Shown after the first simulation run"): it fills in once the Super Admin runs a savings
comparison on the Reports page, which takes a few seconds, so not during the 5 minutes. Take questions.

---

## Things not to claim

- **Today's carbon** is the seed total from `devices.energy_kwh`, not live metering.
- Rules do run: on each simulation step the rule engine can switch devices, and every change shows in Live activity.
  Do not promise a specific rule action during the 5 minutes; the scripted steps were checked, other times were not.
- A manual switch in Live activity shows the real clock time, not the simulated time. Rule lines show the simulated time.
- Carbon without an Electricity Maps key is always the sample value, marked as not live.

## After each rehearsal

Run the cleanup SQL from `docs/install-checklist.md` (removes the demo Operator, Room 303 and QR check-ins,
puts the devices back to their seed state), then park the clock at 08:15 again.
