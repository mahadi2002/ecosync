# Demo laptop checklist (SCRUM-24)

For the 50% update on Saturday 19 Dec 2026. One laptop runs everything: XAMPP on Windows,
repo at `C:\xampp\htdocs\ecosync`, database `ecosync`. The spoken part is in `docs/demo-script.md`.

Commands below are for **Command Prompt (cmd)**, not PowerShell: PowerShell does not accept `<` for
the `mysql` imports.

## The night before

1. **PHP version.** `C:\xampp\php\php.exe -v` must say 8.1 or newer. XAMPP 8.0.x or 7.x will not run the app.
2. **XAMPP.** Open the XAMPP Control Panel, start **Apache** and **MySQL**, both green.
   If Windows Firewall asks about Apache (httpd.exe), allow it on **private** networks; the phone needs it.
3. **Latest code.**
   ```
   cd C:\xampp\htdocs\ecosync
   git checkout main
   git pull
   ```
4. **Database.** Pick one:
   - **Clean start (recommended for the demo laptop).** Wipes all data and makes new QR tokens, so do it
     *before* step 9 (QR code), never after.
     ```
     C:\xampp\mysql\bin\mysql -u root ecosync < database\schema.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\seed.sql
     ```
   - **Keep the data.** Import the migrations in order. All of them are safe to run again.
     ```
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\001_login_attempts.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\002_external_cache_attempts.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\003_sprint3_tables.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\004_savings_by_rule.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\005_device_driver.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\006_setpoint_and_ev.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\007_sensors.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\008_rule5_lights_on.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\009_scenario_days.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\010_comfort_rules.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\011_anomaly_alert.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\012_sites_floors_units.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\013_appliance_categories.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\014_device_schedules.sql
     C:\xampp\mysql\bin\mysql -u root ecosync < database\migrations\017_site_type_other.sql
     ```
     In phpMyAdmin: select `ecosync`, **Import**, one file at a time in that order. Since this
     list was written 015, 016 and 018 to 044 and 049 were added (there is no 036, and no 045 to 048): import every file of `database/migrations/`,
     all in number order ([upgrading.md](upgrading.md)).
5. **`.env`.** `C:\xampp\htdocs\ecosync\.env` exists (copy of `.env.example`) with
   `DB_NAME=ecosync`, `DB_USER=root`, `DB_PASS=` (empty on a default XAMPP) and `APP_DEBUG=0`.
   In Notepad, check it was not saved as `.env.txt` (turn on "File name extensions" in Explorer's View menu).
6. **Smoke test.**
   - http://localhost/ecosync/public/ opens the start page; choose **Sign in** and use `uiu@ecosync.local` / `EcoSync@2026` (the Super Admin
     has no dashboard).
   - http://localhost/ecosync/.env shows **403 Forbidden**.
   - The dashboard shows the key-figure cards, the rooms and the Simulation panel.
7. **Rehearse twice** with `docs/demo-script.md` and a timer (target 5:00). After each run, do the
   cleanup in the next section. Optional first check: the automated dry run at the end of the script
   (`tests/rehearsal/dry-run.mjs`) clicks through the whole demo in about 36 seconds.
8. **LAN address.** Connect the laptop to the network you will use in class (or its own Mobile Hotspot,
   see "If something fails"). In cmd: `ipconfig`, note the **IPv4 Address** of the Wi-Fi adapter,
   for example `192.168.0.105`.
9. **QR code for Room 302.** Open EcoSync at the LAN address, not `localhost`
   (`http://192.168.0.105/ecosync/public/`), because the code holds the address the page was opened at.
   Rooms page, Room 302 row, **QR code**, then **Print**, or scan it from the screen with the demo phone.
   Open it on the phone: it must show "Room 302, Floor 3". Do not tap the buttons.
   A new `schema.sql` import changes the token: make the QR again after any clean start.
10. **Backup screenshots** of the dashboard, the Zones page, the Users page, the phone check-in page and the
    Account panel, in one folder on the desktop. Not in the repo.
11. Charger, power plan "never sleep" while plugged in, browser zoom 125% for the projector.

## Cleanup after a rehearsal (and once on the morning of the demo)

phpMyAdmin, select `ecosync`, **SQL** tab, paste, **Go**. It removes what the demo adds and puts devices
back to their seed state. It keeps the QR tokens.

```sql
DELETE FROM occupancy_log WHERE source = 'QR';
DELETE FROM devices WHERE zone_id IN (SELECT id FROM zones WHERE name = 'Room 303');
DELETE FROM zones WHERE name = 'Room 303';
DELETE FROM users WHERE email = 'visitor@ecosync.local';
DELETE FROM login_attempts;
UPDATE devices SET override_until = NULL,
  state = IF(name IN ('AC-301','Lights-301','AC-Lab4','Lights-Lab4','Server Rack','Lights-Faculty','Network Switch'), 'ON', 'OFF');
```

QR check-ins survive a simulation Reset on purpose, so without the first line a check-in from the last
rehearsal shows up again when the clock passes that time.

## 15 minutes before

1. XAMPP Control Panel: Apache and MySQL green.
2. Run the cleanup SQL above if anything was clicked since the last cleanup.
3. **Window 1** (normal browser window), sign in as the UIU account (`uiu@ecosync.local`). Open five tabs:
   `dashboard.html`, `zones.html`, `rules.html`, `alerts.html`, `reports.html`
   (all under http://localhost/ecosync/public/). In a **second browser** (Edge, for example), sign in as the Super
   Admin; it opens the Account panel.
4. **Park the simulation at 08:15**, on the dashboard tab:
   - Click **Reset**, OK.
   - Press F12, **Console** tab, paste and press Enter:
     ```js
     for (const m of [240, 240, 15]) await Api.post('api/simulation/control.php', { action: 'step', minutes: m });
     ```
   - Press F5. The panel shows **08:15:00 Paused**. Close the console.
   - No console? Type **08:15** in **Start at** and press **Go** instead.
   - Set the speed to **1x** so the 60x click is visible in the demo.
5. **Window 2**: a private / incognito window on http://localhost/ecosync/public/signup.html.
6. **Phone** on the same network as the laptop, the Room 302 check-in page open and showing "Empty".
   Screen timeout off. Nushrat holds it.
7. Check the network state: with internet the top badge says "APIs live"; without it,
   "APIs: last known values". Both are fine; the presenter says which one it is.
8. Notifications off (Windows Focus assist), other apps closed, laptop on the charger.

## If something fails

| Problem | What to do |
|---|---|
| A page says "Cannot reach the server" | Apache or MySQL stopped. Restart it in the XAMPP Control Panel, press F5. Show the screenshots meanwhile. |
| MySQL will not start (port 3306 in use) | Another MySQL is running. Stop it in Windows Services, or set the XAMPP port and `DB_PORT` in `.env` to the same new port. |
| Login says "Too many login attempts" | phpMyAdmin SQL: `DELETE FROM login_attempts;` |
| Login works but every API call fails | `.env` is missing or wrong (`DB_NAME`, `DB_PASS`). Fix it and press F5. |
| No internet | Nothing to fix. The dashboard shows the last stored values with their time, or the sample from `scenarios/fallback-external.json` on a fresh database. |
| Dashboard takes about 5 seconds to load on a slow Wi-Fi | That is the weather API timing out once a minute. Use the laptop's Mobile Hotspot with no internet, or wait for the next load. |
| Phone cannot open the check-in page | Classroom Wi-Fi often blocks phone-to-laptop traffic. Turn on Windows **Mobile hotspot**, connect the phone to it, run `ipconfig` again (hotspot address is usually `192.168.137.1`) and use that address. If it still fails, open the Check-in page in a laptop tab instead. |
| Room badge did not change after a check-in | If the simulation is paused, press F5 on the dashboard (the Refresh button does not reload simulated occupancy). |
| Simulation panel shows an error or the day is over | Reset, then park at 08:15 again (step 4 above). |
| The new sign-up does not show under Users, or "zone already exists" | Cleanup was skipped. Use `visitor2@ecosync.local` or `Room 304`. |
| Using `php -S` instead of Apache | Start it as `C:\xampp\php\php.exe -S 0.0.0.0:8090 -t public` so the phone can reach it, and use port 8090 in the phone link without `/ecosync/public`. |
