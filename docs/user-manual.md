# EcoSync user manual

For facility managers, operators and anyone using EcoSync in a campus, office or home (SCRUM-61). The screenshots were taken on
19 December 2026 from a fresh install with the seed data (the UIU weekday). Red boxes show what to click. The pictures
are in [`user-manual/`](user-manual/).

## Contents

1. [Introduction](#1-introduction)
2. [Install on Windows with XAMPP](#2-install-on-windows-with-xampp)
3. [For the Super Admin](#3-for-the-super-admin)
   (3.4 [Set up a place](#34-a-new-users-first-login-set-up-a-place))
4. [For everyone signed in](#4-for-everyone-signed-in)
5. [For visitors](#5-for-visitors)
6. [Troubleshooting](#6-troubleshooting)
7. [Glossary](#7-glossary)

## 1. Introduction

EcoSync watches a building (a campus floor, an office, a flat or a home) and switches its devices to save energy. It
acts when grid electricity is dirtiest, when rooms are empty, and when the sun is out. It never switches off
safety-critical equipment, and it shows the saving in kWh, kg of CO2 and taka.

Every room sits in a **place** (a site), on a **floor**, in a **unit** such as an office or a flat. The seed data is
one place, "UIU campus", with floors 0, 3 and 4.

There are three kinds of user:

| Role | Who | Can do |
|---|---|---|
| **Super Admin** | One per building: the facility manager | Everything: approve users, add and delete zones and devices, write rules, control the simulation, run savings reports, create sensor keys, and switch off safety-critical devices |
| **Admin/Operator** | Staff who run the floor day to day, or anyone managing their own home, flat or office | Set up their own place with its rooms and appliances, watch the dashboard, switch devices (but not switch off safety-critical ones), add and edit zones and devices, read alerts and reports, and try rules in the Planner |
| **Visitor** | Students and guests, with no account | Read the Eco Board in the lobby, and check in to a room with its QR code |

## 2. Install on Windows with XAMPP

This follows the README section "Setup on XAMPP (Windows)". It takes about 15 minutes.

1. Install XAMPP (PHP 8.1 or newer) from apachefriends.org.
2. Open the **XAMPP Control Panel**, then click **Start** next to **Apache** and next to **MySQL**.
3. Open a terminal (Command Prompt). Run the commands one at a time:

   ```
   cd C:\xampp\htdocs
   ```

   ```
   git clone https://github.com/mahadi2002/ecosync.git
   ```

   ```
   cd ecosync
   ```

   ```
   copy .env.example .env
   ```

   If your MySQL user or password is not the XAMPP default (`root`, with an empty password), open `.env` in Notepad
   and change `DB_USER` and `DB_PASS`.
4. Go to http://localhost/phpmyadmin and click **New**. Name the database `ecosync`, choose the collation
   `utf8mb4_unicode_ci`, then click **Create**.
5. With `ecosync` selected, click **Import**. Choose `database/schema.sql` and click **Import**. Then do the same
   with `database/seed.sql`, in that order.
6. Go to http://localhost/ecosync/public/ and log in with `superadmin@ecosync.local` and the password `EcoSync@2026`.
7. **Change that password now** if anyone else can use this computer. In the terminal, in the `ecosync` folder, run:

   ```
   php database/set_password.php superadmin@ecosync.local
   ```

   Type the new password when asked. Every session that used the old password is signed out.
8. Check that the private files are protected: http://localhost/ecosync/.env must show **403 Forbidden**.

Importing `schema.sql` again wipes all data, so only do it for a fresh start. After updating the code, import the new
files in `database/migrations/` instead.

## 3. For the Super Admin

### 3.1 A new user signs up

New staff create their own account at **Sign up** (`signup.html`). They type their name, email and a password of 8
to 72 characters, then click **Create account**.

![The sign-up form, with Create account boxed](user-manual/01-sign-up.png)

They see "Account created. You can log in after a Super Admin approves it." Until then, login answers "Account not
active".

![The message after signing up](user-manual/02-sign-up-done.png)

### 3.2 Log in

Go to the app's address, type your email and password, and click **Log in**. After 5 wrong passwords for one email,
login is blocked for 15 minutes.

![The login page, with Log in boxed](user-manual/03-log-in.png)

### 3.3 Approve a user

1. Click **Users** in the top menu (only the Super Admin sees it).
2. Find the person with the **Pending** badge.
3. Click **Approve**.

![Users, with Approve boxed for Rafi Ahmed](user-manual/04-approve-user.png)

The badge turns **Active**, and the person can log in. The same button reads **Deactivate** for an active user. A
deactivated user is signed out at their next click. **Reactivate** brings them back.

![Rafi Ahmed approved](user-manual/05-user-approved.png)

### 3.4 A new user's first login: set up a place

When a new user (not the Super Admin) logs in for the first time, EcoSync opens **Set up a place** instead of the
dashboard. It is a guided wizard with five steps, and nothing is saved until the last one. **Skip for now** goes
to the dashboard, and the dashboard's **Set up a place** button (next to "Zones and devices") opens it again later,
for example to add a second place.

1. **Type:** choose Home, Flat, Office floor, Office building, Society or **Something else**, then click **Next**.
   - For a home or a flat, also choose **Whole home** or **One room**. One room asks only for the room's name, skips
     the rooms step, and saves just that room.
   - For something else, type what kind of place it is, for example "Mosque". The dashboard shows it next to the
     place's name.
   - To look around first, click **Try with a sample flat**: it fills every step with a two-room flat that you can
     change.

![Step 1, the type of place, with Try with a sample flat boxed](user-manual/06-wizard-type.png)

2. **Name and floors:** type the place's name. An office building or society can **Add a floor**. A home or flat is
   kept as one floor.

![Step 2, name and floors](user-manual/07-wizard-name.png)

3. **Rooms:** add the rooms you want to manage, each with a **Room type**. Click a name such as **+ Bedroom** to add
   it, or **+ Another room** and type its name. For an office floor, office building or society, add the units
   (offices, flats, shops) first, then the rooms in each.

![Step 3, units and rooms](user-manual/08-wizard-rooms.png)

4. **Appliances:** for each room, pick an appliance from the list. Then set **How many**, the **Watts (W)** and the
   **Hours a day** it runs.
   - To find an appliance quickly, type in **Find an appliance**, for example "fan" or "ফ্যান". The list below then
     shows only the matches. The list has more than 90 common household and office items.
   - The watts start at a typical value. Change them to the number on the appliance's label if you can. **Where do I
     find this?** shows where the label is.
   - If the label shows only amps, tick **My label shows amps (A), not watts**. EcoSync then uses 220 × A, marked as
     an estimate.
   - Each row shows its kWh a day.
   - A fridge, freezer or water pump is made safety-critical automatically, so no rule ever switches it off.

![Step 4, appliances with watts, hours and kWh a day](user-manual/09-wizard-appliances.png)

5. **Summary:** check the estimate (kWh a day, kWh a month, and the monthly bill at 8 BDT per kWh), then click
   **Save my place**. **Back** goes to any earlier step.

![Step 5, the summary, with Save my place boxed](user-manual/10-wizard-summary.png)

The place is saved with its rooms and appliances. **Connect sensors** explains how to get a sensor key (only the
Super Admin makes them), and **Finish** goes to the dashboard.

![Your place is saved](user-manual/11-wizard-saved.png)

The estimate comes from the label watts and your hours. Sensors replace it with measured values later.

### 3.5 Add a zone

A zone is a room or area: a classroom, a lab, an office or the parking EV bay.

1. Click **Zones**.
2. Click **Add zone**.

![Zones, with Add zone boxed](user-manual/12-zones.png)

3. Type the **Name** (for example "Room 303") and the **Floor**, choose the **Type**, and add a short
   **Description** if you like.
4. Click **Save zone**. **Cancel** closes the form without saving.

![The Add zone form, with Save zone boxed](user-manual/13-add-zone.png)

**Edit** changes a zone, and **Delete** removes it. In the UIU campus, only the Super Admin can delete, and only a
zone with no devices (move or delete its devices first). In a place a user set up themselves, that user and the
Super Admin add, edit and delete its rooms and devices. A room name can be used once per place. **Devices** shows only that zone's devices.

### 3.6 Add a device

1. On **Zones**, scroll to **Devices** and click **Add device**.
2. Choose the **Zone** and type the **Name** (for example "AC-303").
3. Choose the **Category**: HVAC, Lighting, EV charger, IT load, Fan, Fridge or freezer, TV and entertainment,
   Kitchen, Water pump or Other. Then type the **Rated watts** from the device's label (1 to 20000). The rules act
   by category: "lights off" switches only Lighting, and the AC rules act only on HVAC. Choose the **Priority**:
   **Low** (the default) or **High**. It is kept with the device for your own records; no rule acts on it yet.
4. Tick **Safety-critical** for anything that must never be switched off by a rule, such as a server rack or a
   network switch. Only the Super Admin sees this box.
5. Click **Save device**.

A new device starts **OFF**, except a safety-critical one, which starts **ON**: it is meant to be running, and no rule
switches it off. A fridge or freezer added from the set-up wizard is safety-critical, so it starts ON too.

![The Add device form, with Save device boxed](user-manual/14-add-device.png)

### 3.7 Print a room's QR code

Each zone has its own check-in page. On **Zones**, click **Check-in page** in the zone's row. Print that page's
address as a QR code (any free QR generator works) and stick it by the door.

![The zones table, with Room 302's Check-in page boxed](user-manual/15-qr-check-in-link.png)

### 3.8 Sensor keys (real devices)

A real meter, smart plug or room sensor sends its readings with its own key. At the bottom of **Zones**:

1. Under **Sensor for**, choose a device (watts) or a zone (occupied or not).
2. Type the **Device or zone name** exactly as it is in EcoSync.
3. Click **Create key**.

![Sensor keys, with the name field and Create key boxed](user-manual/16-sensor-keys.png)

The key is shown **once**. Copy it into the sensor's settings straight away. **Revoke** stops a key at once. How to
connect a sensor is in [real-devices.md](real-devices.md).

### 3.9 Read and write rules

Click **Rules**. Each rule is one sentence: **When** something is true (for at least some minutes), **then** do
something. Rules run in priority order, 1 first.

![Rules, with Add rule boxed](user-manual/17-rules.png)

The 8 rules that come with EcoSync:

| Priority | Rule | What it does |
|---|---|---|
| 1 | Pause EV chargers at high carbon | Stops charging while the grid is dirtiest |
| 2 | Raise AC setpoint at high carbon | Sets the ACs 2 °C warmer while the grid is dirtiest |
| 3 | Lights off in empty zones | Lights off after a room has been empty for 30 minutes |
| 4 | Start delayed heavy loads at high solar | Runs waiting heavy loads when the sun is strong |
| 5 | Lights on when a zone fills | Switches back on the lights rule 3 switched off |
| 6 | Resume EV chargers when carbon is normal | Restarts the chargers rule 1 paused |
| 7 | Restore AC setpoint when carbon is normal | Puts the ACs back to 24 °C |
| 8 | AC on when an occupied room is hot | Turns the AC on in a room in use when it is 28 °C or more outside |

To add a rule:

1. Click **Add rule**.
2. Choose the condition after **When**, type the minutes after **for at least**, and choose the action after **then**.
   The grey box reads the rule back as a sentence: check it.
3. Type a **Name** and a **Priority** (1 to 100), and leave **Enabled** ticked.
4. Click **Save rule**.

![The Add rule form, with Save rule boxed](user-manual/18-add-rule.png)

**Edit** changes a rule, and **Disable** stops it without deleting it. However a rule is written, it can never
switch off a safety-critical device. EcoSync refuses, and raises a "Safety blocked" alert instead.

## 4. For everyone signed in

### 4.1 The dashboard

The **Dashboard** is the first page after login. From top to bottom it shows:
- the grid-carbon banner;
- the simulation clock;
- the six cards;
- the live activity feed;
- every zone with its devices, grouped under its floor (and its place, when there is more than one).

![The dashboard](user-manual/19-dashboard.png)

The banner says what to do now. "Grid carbon is moderate (550 g CO2/kWh). Run only what is needed" means power is
neither clean nor dirty. **High** means put off anything that can wait.

The six cards, left to right:

![The six dashboard cards, boxed](user-manual/20-dashboard-cards.png)

| Card | What it means |
|---|---|
| **Grid carbon** | How much CO2 each kWh from the grid causes right now, and its level (Low, Moderate, High) |
| **Weather and solar** | Outside temperature, sunshine and cloud |
| **Best time to run heavy loads** | The 2-hour window with the most sun left today: the time to run washing, charging or other heavy jobs |
| **Active load** | Power being used right now, and how many devices are on |
| **Today's carbon** | CO2 from the energy used so far today |
| **Carbon saved today** | CO2 avoided by the rules, from the latest savings comparison. "Not yet" until one has been run |

Under the cards, **Live activity** lists what changed and why, newest first: a rule acting, someone switching a
device, or a room filling up.

![Live activity](user-manual/24-activity-feed.png)

### 4.2 Run the simulation (Super Admin)

On the lab laptop, EcoSync replays a recorded day. Its clock is at the top of the dashboard. Admins and operators see
the clock but not the buttons.

![The simulation controls, boxed](user-manual/21-simulation.png)

- **The day** (the drop-down): UIU weekday, exam week or holiday.
- **Play** runs the clock, and **Pause** stops it.
- **1x, 10x, 60x** set the speed. At 60x a whole day takes about 24 minutes.
- **Step 15 min** moves the clock on 15 minutes at once.
- **Reset** goes back to 00:00 and puts every device back.

On a live server the clock is the real time, and these buttons are not shown.

### 4.3 Switch a device

Each device has a switch on the right. Click it (or Tab to it and press Space). A switch you change wins over the
rules for 60 minutes. The message at the top says until when.

![A zone card, with the Projector-301 switch boxed](user-manual/22-switch-device.png)

Some switches can't be turned off:
- **Safety-critical** devices (the red badge), such as the server rack and network switch, can be switched off only
  by the Super Admin. Anyone else gets the message below, and the switch flips back.
- If someone else changed the device a moment before you, the switch flips back and asks you to try again.

![An operator refused: "Safety-critical devices can only be switched off by the Super Admin"](user-manual/23-safety-refused.png)

### 4.4 Zones and QR codes

Everyone signed in can see **Zones**. Admins and operators can add and edit zones and devices as in sections 3.5 and
3.6. Only the Super Admin can delete them or create sensor keys. Each zone's **Check-in page** is the page its QR code
opens (section 5.2).

### 4.5 Alerts

**Alerts** (the number in the menu is the unread count) lists what needs a look, each with its severity (INFO,
WARNING, CRITICAL). For example:
- a rule tried to switch off a safety-critical device and was stopped;
- a device drew more than its rated watts, or ran far longer than usual;
- devices were left on in an empty room or after hours (**Unusual use**, such as lights on overnight);
- the weather or carbon data could not be fetched;
- a real sensor stopped reporting, or a smart plug did not answer.

![Alerts, with the All/Unread filter and Mark all read boxed](user-manual/25-alerts.png)

**All** and **Unread** filter the list. **Mark read** clears one alert, and **Mark all read** clears them all. Unread
alerts have a bold message and say "Unread".

### 4.6 Reports and the per-rule savings

**Reports** compares the same day twice: once with no automation, and once with the rules. The difference is what the
rules saved.

1. Pause the simulation first (the report refuses while the clock runs).
2. Click **Run savings comparison** (Super Admin). It takes a few seconds.

![Reports, with Run savings comparison boxed](user-manual/26-reports.png)

The result shows the energy, CO2 and money saved, with a chart of every run so far.

![The savings result](user-manual/27-savings-result.png)

**Saved by rule** splits the saving between the rules. On the UIU weekday, the EV pause saves the most: 20.4 kWh and
13.9 kg CO2. A rule that gives comfort back (rules 5 to 8) shows 0, because what it gives back is already subtracted
from the rule it undoes.

![Saved by rule](user-manual/28-savings-per-rule.png)

For a one-page summary, open **Weekly summary** from the link under the button. Choose the **Week** and click
**Print or save as PDF**.

![Weekly summary, with Week and Print or save as PDF boxed](user-manual/29-weekly.png)

The **Monthly summary** (the button next to Weekly summary) does the same for a whole month: the energy, CO2 and
cost, a row for each week and each day, the busiest day, and the energy per device. A device's energy is marked
**measured** when its sensor reported in that period, and **estimated** (from its label watts) otherwise. On a phone,
days with no energy are left out of the day list, with a note saying how many; the chart above it still shows every
day, and a computer or a printout lists them all.

![Monthly summary, with Month and Print or save as PDF boxed](user-manual/30-monthly.png)

### 4.7 The Planner: try rules before switching them on

The **Planner** answers "what if we used these rules on this kind of day?" without changing anything.

1. Click **Planner**.
2. Tick the rules to try. **Tick all** ticks every rule, and **Tick the rules that are on now** copies the current
   set.
3. Choose the **Kind of day**.
4. Click **Compare**. It takes a few seconds.

![The Planner, with Compare boxed](user-manual/31-planner.png)

The answer shows the saving in kWh, CO2 and taka, and which rule saved what. If you ticked a different set from the
one that is on, it also says how much better or worse that set is. For the Super Admin it then shows **Turn these
rules on**. In this picture the ticked rules are already the ones that are on, so the button is hidden.

![The Planner's answer](user-manual/32-planner-result.png)

### 4.8 The best time to run

The **Best time to run heavy loads** card on the dashboard (section 4.1) shows today's sunniest 2 hours that are still
ahead. Run heavy jobs that can wait, such as charging or big batch jobs, in that window.

### 4.9 Light and dark theme, and the data status

The moon (or sun) button at the top right switches between light and dark. The choice is remembered on this device.

Next to "Updated at", a badge says where the outside data comes from:
- **APIs live:** fresh weather and carbon.
- **APIs: last known values:** the internet data could not be fetched just now, so the latest saved values are used.
  Everything still works.
- **APIs: no data:** nothing has been fetched yet.

![The theme button and the APIs badge, boxed](user-manual/33-theme-and-api-status.png)

## 5. For visitors

### 5.1 The Eco Board

The **Eco Board** (`ecoboard.html`) is for a screen in the lobby: no login, large numbers, dark by default. It
updates by itself.

It shows:
- power in use;
- rooms in use;
- grid carbon;
- the greenest rooms today;
- the energy, CO2 and money saved by the latest report.

![The Eco Board](user-manual/34-eco-board.png)

### 5.2 Check in to a room from a phone

1. Scan the QR code by the door with the phone's camera.
2. Tap **I am using this room**.

![The check-in page on a phone, with I am using this room boxed](user-manual/35-check-in-phone.png)

The page says "Thank you. The room is marked as in use." The lights and AC stay on while the room is in use. When you
leave, scan again and tap **The room is empty now**.

![Checked in](user-manual/36-checked-in-phone.png)

## 6. Troubleshooting

| What you see | What to do |
|---|---|
| **APIs: last known values** | Nothing to fix. The internet weather or carbon data could not be fetched, so EcoSync uses the latest saved values. It retries by itself. |
| "Your form expired. Reload the page and try again" (403) | Reload the page (F5) and do it again. This happens after a long time on one page or after logging in on another tab. |
| "Please log in" | Your session ended: you logged out, the password was changed, or an admin deactivated your account. Log in again. |
| Forgot your password | Ask the Super Admin. On the server they run `php database/set_password.php <your email>`. |
| "Too many login attempts. Try again in 15 minutes" | Wait 15 minutes, or ask the Super Admin to unblock it. |
| "Pause the simulation before running the savings report" | Click **Pause** on the dashboard, then run the report again. |
| A switch flips back | It is safety-critical (only the Super Admin can switch it off), or someone changed it a moment before you. Read the message at the top. |
| The page looks broken or old | Hard refresh: Ctrl+F5 (Windows) or Cmd+Shift+R (Mac). |
| http://localhost/ecosync/public/ does not open | In the XAMPP Control Panel, check that Apache and MySQL are both started (green). |

## 7. Glossary

| Word | Meaning |
|---|---|
| **kWh** (kilowatt-hour) | A unit of energy: a 1,000 W device running for one hour. Electricity is billed by it, about BDT 8 each here |
| **kW** | A unit of power: how fast energy is being used right now |
| **CO2 intensity** (g CO2/kWh) | How much CO2 the grid releases for each kWh it supplies. It changes through the day: highest in the evening peak in Bangladesh |
| **Setpoint** | The temperature an AC aims for. 2 °C warmer uses noticeably less energy |
| **Safety-critical** | A device that must stay on, such as a server rack or network switch. Rules can never switch it off, and people other than the Super Admin can't either |
| **Override** | A switch a person changed by hand. It wins over the rules for 60 minutes |
| **Zone** | A room or area with its own devices and QR code |
| **Rule** | One "when ..., then ..." sentence that EcoSync acts on by itself |
| **Baseline** | The same day replayed with no automation, used to measure what the rules saved |
| **Scenario** | A recorded kind of day (weekday, exam week, holiday) that the simulation replays |

## Review status

- **Accuracy check by Masud** (UI owner): to do. Button names were copied from the app on 19 December 2026.
- **First-time user test:** to do. A classmate who has never used EcoSync does sections 3.2 to 3.5 using only this
  manual. Write their initials here as P-initials, with anything they got stuck on.
- **Screenshots** were taken again after Mahadi's sites, appliances and set-up wizard work (SCRUM-110 to 112) was
  merged, so they show those pages.
- **Windows install screenshots:** not taken. The pictures above are of the app itself, and section 2 follows the
  README step by step. Add screenshots of the XAMPP steps on the lab laptop if the report needs them.
