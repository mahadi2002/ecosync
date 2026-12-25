# EcoSync user manual

> **Archived: this is the older text manual**, kept as course evidence (SCRUM-61). The current manual is
> [`docs/user-manual/EcoSync-User-Manual.pdf`](../../user-manual/EcoSync-User-Manual.pdf). This one still says more about:
> the install on Windows with XAMPP (section 2, also in the [README](../../../README.md)); the Account panel, its emails and the
> bell (3.0); blocked sign-ins, confirming an email address and a lost sign-in code (3.2 to 3.2b); writing a rule (3.9);
> after-hours answers and browser notifications (4.7); how solar, the battery and the grid share the load (4.8); the yearly
> summary (4.10); the Planner (4.11); the theme and data badges (4.13); troubleshooting (6) and the glossary (7).

For facility managers, operators and anyone using EcoSync in a campus, office or home (SCRUM-61). The screenshots were taken on
19 December 2026 from a fresh install with the seed data (the UIU weekday). Red boxes show what to click. The pictures
are in [`user-manual/`](user-manual/).

## Contents

1. [Introduction](#1-introduction)
2. [Install on Windows with XAMPP](#2-install-on-windows-with-xampp)
3. [Accounts, and running a place](#3-accounts-and-running-a-place)
   (3.0 [The Account panel](#30-the-account-panel-super-admin-and-admin),
   3.2a [Forgot your password](#32a-forgot-your-password-or-user-name), 3.4 [Set up a place](#34-a-new-users-first-login-set-up-a-place))
4. [For everyone signed in](#4-for-everyone-signed-in)
   (4.4 [Device schedules](#44-device-schedules), 4.7 [After-hours alerts](#47-after-hours-alerts-keep-on-or-turn-off),
   4.8 [Rooftop solar](#48-rooftop-solar), 4.10 [The yearly summary](#410-the-yearly-summary))
5. [For visitors](#5-for-visitors)
6. [Troubleshooting](#6-troubleshooting)
7. [Glossary](#7-glossary)

## 1. Introduction

EcoSync watches a building (a campus floor, an office, a flat or a home) and switches its devices to save energy. It
acts when grid electricity is dirtiest, when rooms are empty, and when the sun is out. It never switches off
safety-critical equipment, and it shows the saving in kWh, kg of CO2 and taka.

Every room sits in a **place** (a site), on a **floor**, in a **unit** such as an office or a flat. The seed data is
one place, "UIU campus", with floors 0, 3 and 4.

**Accounts and Spaces (CR-002).** Each place is a **Space** and belongs to the account that set it up. Only that
account sees and changes it. The people who manage accounts never see inside a Space.

| Role | Who | Can do |
|---|---|---|
| **Super Admin** | One for the whole system | Manages every account on the **Account panel**: adds and removes Admins, approves or rejects sign-ups, deactivates and reactivates accounts, answers reported problems, reads the recent account actions. Never sees a Space's rooms, devices, readings, rules or reports |
| **Admin** | Made by the Super Admin from an existing User | Manages User accounts on the Account panel: approves or rejects sign-ups, deactivates and reactivates Users, answers the problems Users report. Never sees a Space, never changes an Admin or the Super Admin |
| **User** | Anyone managing their own home, flat, office or building | Sets up their own Spaces with rooms and appliances, watches their dashboard, switches their devices (safety-critical ones too, as the owner), sets schedules, comfort and after-hours hours, reads their alerts and reports, and reports a problem to the account managers |
| **UIU account** (a User) | The UIU building team | Owns the **UIU campus** Space, so it is the **building operator**: it runs the building's simulation clock and the scenario day, the rules (which also act in another Space when its owner switches them on), the Planner's what-if and the savings run |
| **Visitor** | Students and guests, with no account | Read the Eco Board in the lobby, and check in to a room with its QR code |

In the sections below, "the Super Admin" in steps about rooms, devices, rules, the clock, sensor keys or savings now
means **the owner of the place**: the UIU account for the UIU campus, or the User who set up any other place.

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

## 3. Accounts, and running a place

### 3.0 The Account panel (Super Admin and Admin)

After signing in, the Super Admin and Admins land on the **Account panel** (`users.html`). The menu has
one link, **Home**; everything else is in the panel's tabs, each showing only its own work. The panel has five tabs:

- **Overview.** How many accounts there are, how many wait for approval, open reports, and who signed in during the last
  7 days; click a number to open its list. **Needs you now** lists what waits, the longest wait first. **Recent account
  actions** shows who did what to whom, and when. An Admin sees the actions they took.
- **Approvals.** **Approve** lets the person sign in; **Reject** turns the sign-up down (the account becomes inactive).
  The person gets one short email about it.
  **Approve all** appears when two or more wait.
- **Reports.** Choose Open, Resolved or All. Write a reply (optional) and click **Mark resolved** or **Send reply**;
  **Reopen** brings a report back. If another manager answered while you were writing, your answer is not saved: press
  **Refresh** to read theirs first; your text stays in the box. The User reads the reply on their **Report a problem** page. Admins see reports from
  Users only.
- **Accounts.** Search by name, email or user name, and filter by role, status or last sign-in. **Download list** saves
  the shown accounts for a spreadsheet. Every option for an account is in its row, side by side:
  - **Deactivate** signs the account out at once and keeps everything; **Reactivate** brings it back. The UIU account has
    no **Deactivate**: it runs the building and its clock.
  - **Make admin** and **Remove admin** (Super Admin only). The person signs up and is approved first. An account that
    owns a place cannot become an Admin: use a separate account.
  - **Reset link** emails the person a link to choose a new password; you never see the link or the password. It is not
    offered for an account without a real email address.
  - **Delete** (Super Admin only) removes the account for good, with its places, rooms, devices and history. Type the
    account's email to confirm. The Super Admin and the UIU account cannot be deleted.
  - **Details** shows the email, user name, dates, how many places and rooms the account has, and what was done to it. The
    Super Admin also turns off an Admin's sign-in code there.
    Nothing from inside a place is shown.
- **Messages.** Choose who it is for (**Everyone**, **Only users** or **Only admins**), write up to 300 characters and
  choose how many days to show it. Those people see it in the bell. An Admin removes their own; the Super Admin removes
  any.

**Emails to managers.** The Super Admin and Admins get an email when somebody signs up or reports a problem, with a link
to the right tab. It needs a real, confirmed email address, and **My account** switches it off. After 10 of one kind in an
hour the emails pause and only the bell counts on.

**Report a problem (Users).** Every app page has **Report a problem** in the menu. Write a subject (up to 120
characters) and what happened (up to 2,000), then **Send report**. At most 5 reports an hour. Nothing from your Space
is attached. Replies show under **Your reports**. When the team answers, **Report a problem** in the menu shows a number and the other pages show a one-line notice with **Read the answer**.

**The bell (Users).** The bell at the top of every page counts what is new and lists it: announcements from the EcoSync
team, answered reports, devices still on after hours, and the newest groups of unread alerts. Click an item to open its page.

**The bell (Super Admin and Admins).** It lists messages for admins, the open problem reports and the accounts waiting for
approval, and counts them. A new one appears within about 20 seconds, in the bell and on the account panel, without pressing Refresh.

**Where am I?** The bar under the menu names the page you are on in yellow, on every page and every screen size, with
links back to the pages above it, for example Home > Reports > Monthly. It stays at the top while you scroll.

### 3.1 A new user signs up

New users choose **Create account** on the sign-in page. They type their name, email and a password of 8
to 72 characters, then click **Create account**.

![The sign-up form, with Create account boxed](user-manual/01-sign-up.png)

They see "Account created. You can sign in after the EcoSync team approves it." Until then, signing in answers "Your account is
waiting for approval".

![The message after signing up](user-manual/02-sign-up-done.png)

The page says the same when the email already has an account. The owner of that address gets an email instead, and nothing
changes. Signing in with the password just chosen gives the same answer too, for a week.

### 3.2 Log in

Go to the app's address, type your email and password, and click **Sign in**. After 5 wrong passwords for one email,
login is blocked for 15 minutes. If somebody guesses your password from many places, sign-in for your account also stops
for a while in places you never signed in from. Your usual places keep working, and a password reset link opens a new one.
An account whose email cannot receive mail is left out of this, because the link could not reach it.
An Admin or the Super Admin with the sign-in code on then types the code from their authenticator app (section 3.2b).

![The login page, with Log in boxed](user-manual/03-log-in.png)

### 3.2a Forgot your password or user name

You can sign in with your **email or your user name**. The user name is made from the part of your email before the
@; change it on **My account**.

1. On the sign-in page click **Forgot your password or user name?**
2. Type your email or user name and press **Send the link**. The page gives the same answer whether or not there is
   such an account, so nobody can use it to find out who has one.
3. Open the link in the email within 60 minutes. The email also tells you your user name. The link works once.
4. Choose a new password. Every device signed in with the old one is signed out.

### 3.2b My account

Click your name at the top right, then **My account**. The card shows your name, your email and your role, so you can see
which account you are in. It works for every role.

- **Email.** Shows whether your address is confirmed. To change it, type the new address and your current password,
  then open the link we send there. The old address stays until you do, and gets a notice afterwards.
- **Full name.** Change it at any time. The account actions keep the old and the new name, and two managers cannot have
  the same name.
- **User name.** 3 to 30 letters, numbers, dots, hyphens or underscores.
- **Password.** Needs the current one, and signs out your other devices.
- **Sign-in code** (Super Admin and Admins). Off until you turn it on. Type your password, scan the QR code with an
  authenticator app (or type the key), and type the six digits the app shows. From then on, signing in asks for a code
  after the password, and every other device is signed out.
  - Save the ten **recovery codes** it shows. Each one signs you in once when you do not have your phone.
  - Turning it off needs your password and a code.
  - An Admin who lost both asks the Super Admin: **Details**, then **Turn off sign-in code**. For the Super Admin's own
    account, run this in the database: `UPDATE users SET totp_secret = NULL WHERE role = 'SUPER_ADMIN';`
  - The keys are stored encrypted. The app makes its own key for that in `var/app.key`; keep that file when you move the
    app to another server. Without it only the recovery codes and the two ways above work.
- **Emails about your work** (Super Admin and Admins). Switches the emails about sign-ups and reports on or off.
- **Close or delete my account.** Both ask for your current password.
  - **Close it for now** signs you out and stops the sign-in. Your places and history stay, and the EcoSync team can
    open the account again.
  - **Delete it for good** also asks you to type your email. It removes your account, places, rooms, devices, reports
    and energy history. Nobody can bring them back.
  - The Super Admin and the UIU account cannot be closed or deleted here, because the app needs both.

An address such as `superadmin@ecosync.local` cannot receive email. **Add a real address first**, or a forgotten
password can only be reset on the server (`database/set_password.php`).

### 3.3 Approve a user

1. Open the **Account panel** (the Super Admin and Admins land on it after signing in).
2. Find the person with the **Pending** badge.
3. Click **Approve**.

![Users, with Approve boxed for Rafi Ahmed](user-manual/04-approve-user.png)

The badge turns **Active**, and the person can log in. The same button reads **Deactivate** for an active user. A
deactivated user is signed out at their next click. **Reactivate** brings them back.

![Rafi Ahmed approved](user-manual/05-user-approved.png)

### 3.4 A new user's first login: set up a place

When a new user (not the Super Admin) logs in for the first time, EcoSync opens **Set up a place** instead of the
dashboard. It is a guided wizard with five steps, and nothing is saved until the last one. **Skip for now** goes
to the dashboard, and the dashboard's **Set up a place** button (at the top of the page) opens it again later,
for example to add a second place.

1. **Type:** choose Home, Flat, Office floor, Office building, Society or **Something else**, then click **Next**.
   - For a home or a flat, also choose **Whole home** or **One room**. One room asks only for the room's name, skips
     the rooms step, and saves just that room.
   - For something else, type what kind of place it is, for example "Mosque". The dashboard shows it next to the
     place's name. It is then set up like an office building, with floors and units.
   - To look around first, click **Try with a sample flat**: it fills every step with a two-room flat that you can
     change.

![Step 1, the type of place, with Try with a sample flat boxed](user-manual/06-wizard-type.png)

2. **Name and floors:** type the place's name. An office building or society can **Add a floor**. A home or flat is
   kept as one floor.

![Step 2, name and floors](user-manual/07-wizard-name.png)

3. **Rooms:** add the rooms you want to manage. Click a name such as **+ Bedroom** to add it, or **+ Another
   room** and type its name. EcoSync sets the room's type from its name; the **Rooms** page can change it. For an office floor, office building or society, add the units
   (offices, flats, shops) first, then the rooms in each.

![Step 3, units and rooms](user-manual/08-wizard-rooms.png)

4. **Appliances:** for each room, pick an appliance from the list. Then set **How many**, the **Watts (W)** and the
   **Hours a day** it runs.
   - Type in **Find an appliance**, for example "fan", and pick one of the suggestions under the box. Or click the
     box to see them all. The list has more than 90 common household and office items.
   - Not in the list? Pick **Other appliance**. A **Name** box then appears, so you can say what it is.
   - The watts start at a typical value. Change them to the number on the appliance's label if you can. **Where do I
     find this?** shows where the label is.
   - If the label shows only amps, tick **My label shows amps (A), not watts**. EcoSync then uses 220 × A, marked as
     an estimate.
   - Each appliance shows its kWh a day, and the room its total. **Done**, or adding the next appliance, folds the form
     into one line; **Edit** opens it again.
   - A fridge, freezer or water pump is made safety-critical automatically, so no rule ever switches it off.

![Step 4, appliances with watts, hours and kWh a day](user-manual/09-wizard-appliances.png)

5. **Summary:** check the estimate (kWh a day, kWh a month, and the monthly bill at the usual price for
   that kind of place; for a home that is an average, 8 BDT per kWh), then click
   **Save my place**. **Back** goes to any earlier step.
   - If the place has solar panels, type their size in **Rooftop solar (kW, optional)**, for example 3 for 3 kW.
     Leave it empty if there are none. You can change it later on the Rooms page (section 4.8).

![Step 5, the summary, with Save my place boxed](user-manual/10-wizard-summary.png)

The place is saved with its rooms and appliances. **Connect sensors** opens the page where you make
a key for a real sensor (section 3.8), and **Finish** goes to the dashboard.

![Your place is saved](user-manual/11-wizard-saved.png)

The estimate comes from the label watts and your hours. Sensors replace it with measured values later.

### 3.4a My place: set up a whole building, or change your plan

Open **Rooms**, then **Plan, floors and energy rules** (a new user can also press **Set up a building** on the
set-up page).

- **Set up a building.** Give it a name, the number of floors, the rooms on each floor and the kind of rooms
  (classrooms, computer labs, offices, living rooms, shops or empty), and press **Fill the list**. Change any
  floor in the list, then press **Create my building**. Every room gets its usual equipment, switched off, with
  typical watts you can edit on the Rooms page. Up to 30 floors at a time, 36 rooms on a floor and 400 rooms for
  one account.
- **Change your plan.** Choose **Room**, **Home**, **Floor** or **Building**. Going up keeps every room and
  device you have. Going down asks which room or floor to keep, and says how many rooms will be set aside.
- **Set aside is not deleted.** Those rooms are switched off and leave the dashboard, the reports and the
  schedules. Their devices, schedules and history are kept. Choose a bigger plan again and they come back.

A room with a real, connected device cannot be set aside: remove the device first. The UIU campus runs the
scenarios, so it always stays a building.

### 3.5 Add a room

A room is any room or area with its own devices: a classroom, a lab, an office or the parking EV bay. The code and some older screenshots call it a zone.

1. Click **Rooms**.
2. Click **Add room**.

![Rooms, with Add room boxed](user-manual/12-zones.png)

3. Type the **Name** (for example "Room 303") and the **Floor** (its name, such as "Main floor", or a number: 0 is the ground floor; a new number makes a new floor), choose the **Type**, and add a short
   **Description** if you like.
4. Click **Save room**. **Cancel** closes the form without saving.

![The Add room form, with Save room boxed](user-manual/13-add-zone.png)

**Edit** changes a room, and **Delete** removes it. If the same room or device was changed on another page meanwhile, your
save is refused and the form says what changed; **Load the new values** keeps what you typed. Only a room with no devices can be
deleted (move or delete its devices first). Only the owner of a place adds, edits and deletes its rooms and devices. A room name can be used once per place. **Devices** shows only that room's devices.

### 3.6 Add a device

1. On **Rooms**, scroll to **Devices** and click **Add device**.
2. Choose the **Room** and type the **Name** (for example "AC-303").
3. Choose the **Category**: Air conditioning, Lighting, EV charger, IT load, Fan, Fridge or freezer, TV and entertainment,
   Kitchen, Water pump or Other. Then type the **Rated watts** from the device's label (1 to 20000). The rules act
   by category: "lights off" switches only Lighting, and the AC rules act only on Air conditioning. Choose the **Priority**:
   **Low** (the default) or **High**. It is kept with the device for your own records; no rule acts on it yet.
4. Tick **Safety-critical** for anything that must never be switched off by a rule, such as a server rack or a
   network switch.
5. Click **Save device**.

A new device starts **OFF**, except a safety-critical one, which starts **ON**: it is meant to be running, and no rule
switches it off. A fridge, freezer or water pump is ticked as safety-critical for you, in the set-up wizard and in
**Add device**, so it starts ON too. Untick it if you want.

![The Add device form, with Save device boxed](user-manual/14-add-device.png)

### 3.7 Print a room's QR code

Each room has its own check-in page. On **Rooms**, click **QR code** in the room's row, then **Print**, and stick the
card by the door. **Print all codes** above the table prints the rooms of the chosen floor, six to an A4 page. Open
EcoSync at its web address first, not at `localhost`: the code holds the address the page was opened at.

If a photo of a code goes round, click **New QR code**: the old one stops working at once, so print the new one.

<!-- 15-qr-check-in-link.png shows the older Check-in page link: take it again. -->

**Caretakers only.** In a mosque, a hall or a shop, not every visitor should scan. On **Rooms**, open **Plan, floors and
energy rules**, find **Who updates the rooms by QR code**, type a 6-digit **Caretaker code** and click **Caretakers only**.
Give the code to the people in charge, such as the imam, the muezzin and the khadem. Any of them can then update the
rooms (section 5.2); other people who scan only see whether the room is in use. The code is not shown again. If it gets
known, set a new one: every phone is then asked again. **Let everyone check in** goes back to the usual way.

### 3.8 Connect a sensor (real devices)

A real meter, smart plug or room sensor sends its readings with its own key. On **Rooms**, open the tab **Sensors and solar**:

1. Under **Connect a sensor**, choose the **Room**.
2. Choose **What the sensor measures**: one of the room's devices (watts), or the room itself (in use, temperature, CO2).
3. Click **Create key**. **How the sensor sends a reading** shows an example with your key in it.

<!-- 16-sensor-keys.png shows the older form with a name field: take it again. -->

The key is shown **once**. Copy it into the sensor's settings straight away. **Revoke** stops a key at once. How to
connect a sensor is in [real-devices.md](../../real-devices.md). The Dashboard and the key list then show what the meter
measured **today, in real time**. In your own places this counts in your totals and reports. In the UIU building, which
plays a simulated day, it is kept apart from the simulated totals.

### 3.9 Read and write rules

Click **Rules**. Each rule is one sentence: **When** something is true (for at least some minutes), **then** do
something. Rules run in priority order, 1 first.

![Rules, with Add rule boxed](user-manual/17-rules.png)

The 12 rules that come with EcoSync:

| Priority | Rule | What it does |
|---|---|---|
| 1 | Pause EV chargers at high carbon | Stops charging while the grid is dirtiest |
| 2 | Raise AC setpoint at high carbon | Sets the ACs 2 °C warmer while the grid is dirtiest |
| 2 | Keep peak grid use under the limit | Pauses EV chargers in the peak hours when the grid draw is over the place's limit |
| 3 | Lights off in empty zones | Lights off after a room has been empty for 30 minutes |
| 4 | Start delayed heavy loads at high solar | Runs waiting heavy loads when the sun is strong |
| 5 | Lights on when a zone fills | Switches back on the lights rule 3 switched off |
| 6 | Resume EV chargers when carbon is normal | Restarts the chargers rule 1 paused |
| 7 | Restore AC setpoint when carbon is normal | Puts the ACs back to 24 °C |
| 8 | AC on when an occupied room is hot | Turns the AC on in a room in use when it is 28 °C or more outside, even one that a person switched off more than 60 minutes ago |
| 9 | Run EV chargers on surplus solar | Restarts paused chargers when the place's own solar can run them |
| 10 | AC off in empty zones | ACs off after a room has been empty for 30 minutes; the AC of a room with a running server rack stays on |
| 11 | AC back on when a zone fills | Switches back on the ACs rule 10 switched off |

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
- the **Solar** panel, only when a place has rooftop solar (section 4.8);
- the live activity feed;
- every room with its devices, grouped under its floor (and its place, when there is more than one).

![The dashboard](user-manual/19-dashboard.png)

Outside working hours, a one-line banner about devices still on can appear above all of these, on every page
(section 4.7).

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
| **Carbon saved today** | CO2 avoided by the rules, from the latest savings comparison. "Not yet" until one has been run. **Saving per rule** opens the table on Reports. Only the UIU building has a savings run, so other accounts see "Not measured" |

Under the cards, **Live activity** lists what changed and why, newest first: a rule acting, someone switching a
device, or a room filling up.

![Live activity](user-manual/24-activity-feed.png)

### 4.2 Run the simulation (the UIU account)

The UIU building replays a recorded day. Its clock is at the top of the UIU account's dashboard, with these buttons.

**Every other place runs on the real time of day.** Its dashboard says **Real time** and has no buttons: Play and
Reset of the UIU building do not touch it. A device or room without a sensor shows an estimate: the device's rated power
while it is on. If the server stops for more than 15 minutes, the energy of that time is missing from the reports.

![The simulation controls, boxed](user-manual/21-simulation.png)

- **The day** (the drop-down): UIU weekday, exam week or holiday.
- **Play** runs the clock, and **Pause** stops it.
- **1x, 10x, 60x** set the speed. At 60x a whole day takes about 24 minutes.
- **Step 15 min** moves the clock on 15 minutes at once.
- **Start at** begins the day at any time: choose it and press **Go**. The day is played up to that time in under a
  minute, with every rule and reading, so the figures are the same as if you had waited. It arrives paused: press
  **Play** to go on. **Stop** ends it early. A time earlier than the clock starts again from 00:00, after a question.
- **Reset** goes back to 00:00 and puts every device back, and marks the day's old alerts as read.

On a live server the clock is the real time, and these buttons are not shown.

### 4.3 Switch a device

Each device's picture, with the wire that leads into it, is its switch. Click it (or Tab to it and press Space). Off, the
wire is open and the picture is grey. On, the contact closes, current runs along the wire and the device comes alive: a
fan turns, a bulb lights. The green ring is the device's share of the power in the room; it turns amber while a rule
slows or pauses the device. With reduced motion set on your computer, nothing moves.

 A switch you change wins over the
rules for 60 minutes. The message at the top says until when. To end that hour early, press **Give back to the rules**
under the device's **Manual until** label.

![A room card, with the Projector-301 switch boxed](user-manual/22-switch-device.png)

**Turn all off** on a room's card switches off everything in that room, after a question. Safety-critical devices stay
on. The button appears when two or more other devices are on.

Two cases to know:
- **Safety-critical** devices (the red badge), such as the server rack and network switch, are meant to stay on. No
  rule or schedule ever switches them off. The owner of the Space can, after a question that explains this; press
  **Cancel** and the device stays on.
- If someone else changed the device a moment before you, the switch flips back and asks you to try again.

### 4.4 Device schedules

A schedule switches a device on and off at set times on chosen days, or from dusk to dawn. It suits an outdoor light,
a corridor light or anything else that should run at the same times every day.

1. On the **Dashboard**, find the device in its room and click **Schedule** under its name. Once the device has a
   schedule, the link reads **Edit schedule**.
2. Under **Days**, tick the days it runs. All seven are ticked to start with.
3. For **Switch on**, choose **At a set time** and type the time, or choose **At dusk** or **At dawn**. Do the same
   for **Switch off**. The form shows today's dawn and dusk times. An off time before the on time ends the next
   morning, so **At dusk** to **At dawn** runs through the night.
4. For more than one time, click **Add another time**. Each time has its own days, so a light can be on 15:00 to 17:00
   and 18:00 to 21:00 every day, and 10:00 to 12:00 only on Friday. A schedule holds up to 5 times. **Remove** takes one out.
5. Leave **Schedule is on** ticked. Untick it to pause the schedule without deleting it.
6. Click **Save schedule**. A message says what happens next, such as "It switches on today at 18:00." **Cancel**
   closes the form, and **Delete schedule** removes it.

<!-- ![The schedule form for a device, with Save schedule boxed](user-manual/37-schedule-form.png) -->

The device card then shows a badge such as "Scheduled: Mon to Fri, 18:00 to 23:00", with "(paused)" when the
schedule is off.

What a schedule does:
- **Inside its times** the device is kept on. No rule switches it off, even in an empty room. Other rules still act:
  at high carbon a scheduled EV charger is still paused, and an AC's setpoint is still raised.
- **At the off time** it switches the device off once. With several times, this happens at the end of each one.
- **Outside its times** the schedule has no say: the rules and people decide, as before. A classroom light on dusk to
  dawn still comes on in the day when a class fills the room.
- **A switch you change by hand wins for 60 minutes** (section 4.3). Then the schedule puts the device back to what
  it should be. Saving the schedule again ends that wait: the newer wish wins.
- **Safety-critical devices can't have a schedule.** They have no Schedule link.

Every change a schedule makes shows in **Live activity**, for example "Schedule changed Lamp: OFF to ON".

**Who can change schedules.** The Super Admin, and the person who set up the device's place (section 3.4). On the UIU
campus, only the Super Admin. Everyone else sees the badge but no **Schedule** link.

**Device schedules**, on the tab **Schedules and after hours** of the **Rooms** page, lists every schedule, with its device, room, place and times. **Edit**
opens the same form.

<!-- ![Device schedules on the Rooms page](user-manual/38-device-schedules.png) -->

### 4.5 Rooms and QR codes

**Rooms** shows the rooms and devices of your own places. You add, edit and delete them as in sections 3.5 and
3.6. **QR code** shows a room's code to print (section 3.7);
scanning it opens the check-in page (section 5.2).

The Rooms page has four tabs. **Rooms and devices** opens first; **Schedules and after hours** holds sections 4.4 and
4.7, **Comfort** the temperature limits of each room, and **Sensors and solar** sections 3.8 and 4.8. What you have
typed in a form stays there while you look at another tab.

### 4.6 Alerts

**Alerts** lists what needs a look, each with its severity (INFO, WARNING, CRITICAL). Alerts of the same kind in the same
room are one group, for example "Unusual use: 14 devices in Lab 4"; **Show all** opens it. The number in the menu counts
the unread groups, and one more while after-hours questions wait. For example:
- a rule tried to switch off a safety-critical device and was stopped;
- a device drew more than its rated watts, or ran far longer than usual;
- devices were left on in an empty room or after hours (**Unusual use**, such as lights on overnight);
- the weather or carbon data could not be fetched;
- a real sensor stopped reporting, or a smart plug did not answer.

![Alerts, with the All/Unread filter and Mark all read boxed](user-manual/25-alerts.png)

**All** and **Unread** filter the list, and so does **Kind**, once there are alerts of two kinds or more. **Mark this group as read** clears one group, and **Mark all as read**
clears them all. Unread groups have a bold message. **Show more** adds older groups. A device its schedule keeps on, or
one switched on less than an hour ago, is not reported as waste. A device left on in an empty room is reported once,
and again when the room has been used and is empty again.

A device left on after working hours gets its own alert, which you answer with one click (section 4.7).

### 4.7 After-hours alerts: Keep on or Turn off

Outside working hours, EcoSync asks about every device that is still on. A one-line notice at the bottom of every page
(at the top of the Alerts page) says how many, for example "3 devices are still on after working hours". It checks again every minute.

1. Click **Review**. The list opens. **Hide** closes it again. More than five devices are listed by floor and room: open
   a floor, then **Turn off all on this floor**, or **Turn off all in this room**, or **Keep all on** (until working
   hours start again) answers them together. Safety-critical devices stay on, and are named.
2. For each device, choose one:
   - **Turn off** switches it off now. As with any switch you change, the rules leave it alone for 60 minutes.
   - **Keep on**: type a time in **Keep on until**, then click **Keep on**. A time already past today means tomorrow.
   - **Until tomorrow** keeps it on until working hours start again.

<!-- ![The after-hours banner, open, with Turn off, Keep on and Until tomorrow boxed](user-manual/39-after-hours-banner.png) -->

When a kept-on time ends and the device is still on, EcoSync asks again. The list starts open on the Alerts page and
closed on the other pages, where **Escape** also closes it. Hidden on the Alerts page, it stays hidden there for the
browser tab. After the last answer the notice says what was done; **Close** removes it.

**Browser notifications.** Click **Get a browser notification for the next one** on the banner, then allow it in the
browser. A new after-hours alert then also pops up as a notification while an EcoSync page is open. Nothing is sent
when every EcoSync page is closed.

**If nobody answers.** By default nothing is switched off on its own: you just get the alert. A device is switched off
only if it is ticked under **Switch off if nobody answers** on the Rooms page (below). Its alert then says "It switches
off at 21:30 unless someone keeps it on". At that time it goes off, and **Live activity** says "After hours: nobody
answered, so Lights-301 was switched off". A safety-critical device is never switched off, and can't be ticked.

A device that its schedule keeps on (section 4.4), such as a light from dusk to dawn, is on after hours on purpose. It
gets no after-hours alert.

**Who can answer.** On the UIU campus, the Super Admin and admins/operators. In a place a user set up, that user and
the Super Admin. The banner shows each person only the alerts they may answer. If someone else answered a moment
before you, you get the message "This alert was already answered or is no longer needed." and nothing more is
switched.

**Working hours for each place.** On **Rooms**, tab **Schedules and after hours**, under **After hours**:

1. Choose the **Place**.
2. Set **Work starts**, **Work ends**, the **Working days**, and **Wait for an answer (minutes)**: how long an alert
   waits before a ticked device is switched off. 0 means never switch off on its own.
3. If the place closes in between, or has other hours on some days, click **Add other hours** and set their start, end
   and days. A place can have up to 5 working hours.
4. Click **Save working hours**.
5. Under **Switch off if nobody answers**, tick the devices that may be switched off. Each tick is saved at once.

<!-- ![After hours on the Rooms page, with Save working hours and the device ticks boxed](user-manual/40-after-hours-settings.png) -->

Until a place saves its own hours it uses the defaults: 06:00 to 23:00 every day in a home or flat, 09:00 to 18:00
every day elsewhere, with a 30-minute wait. A day that is
not a working day is after hours all day. An end time before the start time is a night shift that runs past
midnight. Only the owner of the place can change its hours and ticks; everyone else sees
them greyed out.

**What happened.** The **Alerts** page shows the outcome under each after-hours alert:
- "Waiting for an answer";
- "Kept on until 2026-12-19 21:00 by Rafi Ahmed";
- "Turned off by Rafi Ahmed";
- "Switched off: nobody answered in time.";
- "No longer needed: switched off or back in working hours."

The name of who answered is shown only to people who may answer that alert.

<!-- ![Alerts showing what happened to each after-hours alert](user-manual/41-after-hours-alerts.png) -->

In the simulation, **Reset** (section 4.2) closes the unanswered after-hours alerts and ends every Keep on, so the
replayed day asks again.

### 4.8 Rooftop solar

If a place has solar panels, EcoSync shows what they give and how much grid electricity they save.

**Set the size.** Type it in the set-up wizard's summary (section 3.4), or later on **Rooms**, tab **Sensors and solar**, under **Rooftop solar**:

1. Choose the **Place**.
2. Type the **Solar size (kW)** printed on the system. Empty or 0 means no solar.
3. If there is a battery, type its size in **Battery (kWh, optional)**. Empty means no battery.
4. Click **Save solar**.

Only the owner of the place can change it. The panel also says when the place's inverter
last sent a reading, or "No inverter readings yet."

<!-- ![Rooftop solar on the Rooms page, with Save solar boxed](user-manual/42-rooftop-solar-settings.png) -->

**On the dashboard.** The **Solar** panel, under the six cards, shows the sunlight now in W/m² and, for each place
with solar:

| Figure | What it means |
|---|---|
| **Solar now** | Power the panels give right now |
| **Used from solar** | The part of the place's load that the solar covers |
| **Taken from the grid** | The load minus the solar, never below 0 |

<!-- ![The dashboard's Solar panel, with the measured and estimated badges boxed](user-manual/43-dashboard-solar.png) -->

Each figure has a badge:
- **estimated:** worked out as size × sunlight × 0.75 (0.75 allows for losses from heat, dust and wiring). A 2 kW
  system in 600 W/m² sunlight gives about 0.9 kW.
- **measured:** the place's inverter sent a reading in the last 10 minutes. **Used from solar** and **Taken from the
  grid** are measured only when the solar is measured and every device that is on has a sensor reporting.

Connecting an inverter is in [real-devices.md](../../real-devices.md).

**In the reports.** The **Monthly summary** (section 4.9) and the **Yearly summary** (section 4.10) have a **Rooftop
solar** part: the **Solar kWh** the panels gave, the **Grid kWh avoided**, the **BDT saved** and the **CO2 avoided
kg**. **Basis** says **Measured by the inverter**, **Estimated from sunlight** or **Partly measured**. Grid energy
avoided counts only the solar used in the place, directly or from its battery. Solar sent back to the grid is not
counted.

<!-- ![The Rooftop solar part of the monthly summary](user-manual/44-monthly-solar.png) -->

**Solar first, then the battery, then the grid (CR-003).** Every simulated minute EcoSync decides where a place's
power comes from and goes to:

1. The sun runs the place first.
2. Extra sun charges the battery.
3. When the battery is full, the rest is sold to the grid (net metering), unless the place does not export.
4. In the **peak hours** (17:00 to 23:00 unless the settings say otherwise) the battery runs the place, so the
   stored power replaces the dearest grid power, down to a 10% reserve. Outside the peak the battery waits.
5. If the sun has not filled the battery 4 hours before the peak (13:00), it tops up from the grid at the lower
   price, evenly, so it is full when the peak starts. This happens only where peak power costs more.
6. The grid supplies only what is left.

A place whose use is far above its sun, such as the UIU building, fills its battery mostly in step 5. A home with
spare sun fills it in step 2. A sentence on the card says what the battery is doing now and what comes next.

The dashboard's **Energy flow** card shows it live: lines carrying power move from the source to where it is used
(yellow for solar and the battery, green for solar sold, grey for power bought), with the kW on each. More power makes a
line thicker and its beads quicker. The card updates about every 2 seconds while the clock plays. While the clock is
paused the beads stand still, and a device you switch changes the kW at once. Beside it:
**Solar today**, **Covered without the grid** (power the battery bought does not count), **Battery took in**,
**Battery gave**, **Sold to the grid** and **Bought from the grid** in kWh and BDT, the
**Highest draw in peak hours** against the place's limit, and the **Net grid bill today**.

Two rules use it (section 3.9):

- **Keep peak grid use under the limit**: in the peak hours, if the place would take more from the grid than its
  limit (with its paused EV chargers counted back in), its EV chargers are paused until the draw fits or the peak
  ends. While it holds, the carbon rule cannot restart them.
- **Run EV chargers on surplus solar**: when the place's own sun is enough to run its chargers, a charger a rule
  paused starts again, and the high-carbon rule leaves it running, because it uses the place's solar, not the grid.

Each kind of place has its own prices, off-peak and peak, from the June 2026 tariff order; a home has one average price
all day, so its battery does not buy power before the peak. The export rate and the peak hours are settings. The person
who runs the server sets them all from your bill and agreement. The UIU campus has 30 kW of panels, a 15 kWh battery and a 6 kW peak limit. The savings
comparison (section 4.9) does not include these two rules; the Energy flow card reports their effect.

### 4.9 Reports and the per-rule savings

**Reports** compares the same day twice: once with no automation, and once with the rules. The difference is what the
rules saved.

1. Pause the simulation first (the report refuses while the clock runs).
2. Click **Run savings comparison** (the UIU account only; other accounts see just the weekly, monthly and yearly summaries). It takes 5 to 20 seconds, longest with the whole building loaded.

![Reports, with Run savings comparison boxed](user-manual/26-reports.png)

The result shows the energy, CO2 and money saved, with a chart of every run so far.

![The savings result](user-manual/27-savings-result.png)

**Saved by rule** splits the saving between the rules. On the UIU weekday, switching off the ACs of empty
rooms saves the most: 33.8 kWh and 20.1 kg CO2. A rule that gives comfort back (rules 5 to 8 and 11) shows 0, because what it gives back is already subtracted
from the rule it undoes.

![Saved by rule](user-manual/28-savings-per-rule.png)

For a one-page summary, open **Weekly summary**. The same four buttons (savings, weekly, monthly, yearly) stand at the top of
every report, and the one you are on is yellow. In your own account the first one says **All reports**, because the savings
comparison is made for the UIU building only. That page also shows your month so far: energy, cost, CO2 and the five
devices that used the most. Choose the **Week** and click
**Print or save as PDF**.

![Weekly summary, with Week and Print or save as PDF boxed](user-manual/29-weekly.png)

The **Monthly summary** does the same for a whole month: the energy, CO2 and
cost, a row for each week and each day, the busiest day, and the energy per device. A device's energy is marked
**measured** when its sensor reported in that period in live mode, and **estimated** (from its label watts) otherwise. On a phone,
days with no energy are left out of the day list, with a note saying how many; the chart above it still shows every
day, and a computer or a printout lists them all.

Beside **Electricity cost** (all energy used, before solar) every summary shows the **Net electricity bill**: what the grid
costs at the normal and the peak price, minus the solar you sold, the same as the Energy flow card. A day with no energy
flow data says so and counts at the normal price. Without solar or a battery both are the same.

A large building prints its floors and its 20 largest rooms instead of every device; the page on screen, and the CSV
file, have them all.

**Monthly budget.** Write what you want to spend in BDT and click **Save budget**. A bar shows how much of it the month on
the page has used, from the net bill when there is one, and turns red when you are over. Only you see your budget.

**Download for Excel (CSV)**, on every report, saves its figures as a spreadsheet file and says the file's name; look in your
Downloads folder. When no energy is recorded for that time yet, it says so instead.

![Monthly summary, with Month and Print or save as PDF boxed](user-manual/30-monthly.png)

When a place has rooftop solar, the monthly summary also has a **Rooftop solar** part (section 4.8).

### 4.10 The yearly summary

The **Yearly summary** shows a whole year, month by month. Open it with the **Yearly summary** button on
any report.

1. Pick the **Year** from the list. It starts at this year (for the UIU account: the year of its simulated day).
2. Read the report, or click **Print or save as PDF**.

<!-- ![Yearly summary, with Year and Print or save as PDF boxed](user-manual/45-yearly.png) -->

It shows:
- four totals for the year: **Energy used**, **CO2 emitted**, **Electricity cost** (all energy used, before solar) and
  **Net electricity bill** (after solar and battery);
- **Energy per month**: a chart and a table with the kWh, CO2 kg and BDT of each month, and a **Year** row;
- how much of the energy was measured by sensors and how much estimated from rated watts;
- **Rooftop solar**, when a place has it: a row for each month and a table **By place**.

Each month is that month's monthly summary, and the year is their sum, so the two pages always agree. Under the CO2
and cost totals, the page gives the carbon factor and the price used. If the factor changed during the year, it says
"Carbon factor varies by month" instead. A year with no data says "No energy data for
this year."

### 4.11 The Planner: try rules before switching them on

The **Planner** answers "what if we used these rules on this kind of day?" without changing anything.

1. Click **Planner**.
2. Tick the rules to try. **Tick all** ticks every rule, and **Tick the rules that are on now** copies the current
   set.
3. Choose the **Kind of day**.
   The page says how many of the building's devices that day has readings for; only those are counted.
4. Click **Compare**. It takes 5 to 20 seconds.

![The Planner, with Compare boxed](user-manual/31-planner.png)

The answer shows the saving in kWh, CO2 and taka, and which rule saved what. If you ticked a different set from the
one that is on, it also says how much better or worse that set is. For the Super Admin it then shows **Turn these
rules on**. In this picture the ticked rules are already the ones that are on, so the button is hidden.

![The Planner's answer](user-manual/32-planner-result.png)

### 4.12 The best time to run

The **Best time to run heavy loads** card on the dashboard (section 4.1) shows today's sunniest 2 hours that are still
ahead. Run heavy jobs that can wait, such as charging or big batch jobs, in that window.

### 4.13 Light and dark theme, and the data status

The moon (or sun) button at the top right switches between light and dark. The choice is remembered on this device.

Next to "Updated at", a badge says where the outside data comes from:
- **APIs live:** fresh weather and carbon.
- **Weather and carbon: last known values:** the internet data could not be fetched just now, so the latest saved values are used.
  Everything still works.
- **Weather: read 24 Dec 2026, 11:41. Carbon: simulated:** on the simulated day only the weather comes from the internet, read
  at that time. The carbon value belongs to the simulated day and changes as its clock moves.
- **APIs: no data:** nothing has been fetched yet.

![The theme button and the APIs badge, boxed](user-manual/33-theme-and-api-status.png)

## 5. For visitors

### 5.1 The Eco Board

The **Eco Board** (`ecoboard.html`) is for a screen in the lobby: no login, large numbers, dark by default, and it
fits a 1920 x 1080 screen without scrolling. It updates by itself every 15 seconds. Each figure names its source and
the time it was fetched; a source with no fresh value says so instead of showing a number.

It shows:
- power in use now, where it goes (always-on, EV charging, cooling, lighting, IT) and today's load curve; with no
  room in use it says what keeps running;
- outdoor air in Dhaka: the US AQI with its category, PM2.5 and PM10, advice, and today's AQI hour by hour
  (Open-Meteo Air Quality), with the rooms' indoor PM2.5 beside it when sensors report it;
- the sun and temperature now and today's hourly sun (Open-Meteo);
- grid carbon, only from a live Electricity Maps feed (without a key it says so; no sample value is shown);
- rooms in use and the greenest rooms today;
- the energy, CO2 and money saved by the latest savings report, with its date.

The buttons at the top right pause the animations (the choice is kept on every page) and switch the theme.

![The Eco Board](user-manual/34-eco-board.png)

### 5.2 Check in to a room from a phone

1. Scan the QR code by the door with the phone's camera.
2. Tap **I am using this room**.

![The check-in page on a phone, with I am using this room boxed](user-manual/35-check-in-phone.png)

The page says "Thank you. The room is marked as in use." The lights and AC stay on while the room is in use. When you
leave, open the page again on the same phone and tap **I am leaving this room**. This ends your own check-in only: the
room stays in use while somebody else is checked in, or while its sensor or timetable says so. The owner of the place,
signed in, sees **The room is empty now** instead and can always mark the room empty.

![Checked in](user-manual/36-checked-in-phone.png)

**For caretakers** (section 3.7), one person scans for everybody:

1. Scan the code. The first time, enter the caretaker code and tap **Continue**; the phone is remembered for half a year.
2. When the room opens, tap **The room is in use**.
3. When everyone has gone, tap **Everyone has left**. The room is marked as empty and its lights, fans and ACs go off.
   A fridge, a computer and safety-critical devices stay on. A schedule may switch a device on again after 60 minutes.

## 6. Troubleshooting

| What you see | What to do |
|---|---|
| **Weather and carbon: last known values** | Nothing to fix. The internet weather or carbon data could not be fetched, so EcoSync uses the latest saved values. It retries by itself. |
| "Your form expired. Reload the page and try again" (403) | Reload the page (F5) and do it again. This happens after a long time on one page or after logging in on another tab. |
| The wrong person's name at the top | The browser is still signed in as that person. One browser holds one sign-in for all its tabs, and may fill in a saved email. **Sign out**, then type your own email or user name. Use a second browser or a private window for a second account. If another account signs in in a second window, the first window opens again for that account and says so. |
| "Please sign in" or "Your sign-in ended" | You signed out, did not use EcoSync for 7 days (24 hours for the Super Admin and Admins), the password was changed, or an admin deactivated your account. In a form, sign in again in a new tab, come back and press the button again: what you typed is still there. |
| Forgot your password | On the sign-in page, open the password reset link and enter your user name or email. It needs a real email on your account (**My account**). |
| "Too many login attempts for this account from other places" | Somebody is guessing your password. Click **Forgot your password or user name?**: the link in the email lets you in at once. |
| "Too many login attempts. Try again in 15 minutes" | Wait 15 minutes, or ask the Super Admin to unblock it. |
| "Pause the simulation before running the savings report" | Click **Pause** on the dashboard, then run the report again. |
| A switch flips back | You cancelled the question for a safety-critical device, or someone changed it a moment before you. Read the message at the top. |
| The page looks broken or old | Hard refresh: Ctrl+F5 (Windows) or Cmd+Shift+R (Mac). |
| http://localhost/ecosync/public/ does not open | In the XAMPP Control Panel, check that Apache and MySQL are both started (green). |

## 7. Glossary

| Word | Meaning |
|---|---|
| **kWh** (kilowatt-hour) | A unit of energy: a 1,000 W device running for one hour. Electricity is billed by it, about BDT 8 each in an average home |
| **kW** | A unit of power: how fast energy is being used right now |
| **CO2 intensity** (g CO2/kWh) | How much CO2 the grid releases for each kWh it supplies. It changes through the day: highest in the evening peak in Bangladesh |
| **Setpoint** | The temperature an AC aims for. 2 °C warmer uses noticeably less energy |
| **Safety-critical** | A device that must stay on, such as a server rack or network switch. Rules and schedules never switch it off; only the owner of the Space can, by hand |
| **Override** | A switch a person changed by hand. It wins over the rules for 60 minutes |
| **Room** | A room or area with its own devices and QR code (called a zone in the code and the API) |
| **Rule** | One "when ..., then ..." sentence that EcoSync acts on by itself |
| **Baseline** | The same day replayed with no automation, used to measure what the rules saved |
| **Scenario** | A recorded kind of day (weekday, exam week, holiday) that the simulation replays |
| **Schedule** | Set days and times, or dusk to dawn, when a device is kept on. Outside them, the rules and people decide |
| **After hours** | Outside a place's working hours, or a day that is not a working day. EcoSync asks about devices still on |
| **Keep on** | An answer to an after-hours alert: leave the device on until a chosen time, or until working hours start |
| **Rooftop solar** | Solar panels on a place, set by their size in kW, with an optional battery |
| **Measured / estimated** | Measured comes from a sensor or inverter reading. Estimated is worked out from label watts or the panel size and the sunlight |
| **Yearly report** | The Yearly summary: the twelve monthly summaries of a year and their totals |

## Review status

- **Accuracy check by Masud** (UI owner): to do. Button names were copied from the app on 19 December 2026.
- **First-time user test:** to do. A classmate who has never used EcoSync does sections 3.2 to 3.5 using only this
  manual. Write their initials here as P-initials, with anything they got stuck on.
- **Screenshots** were taken again after Mahadi's sites, appliances and set-up wizard work (SCRUM-110 to 112) was
  merged, so they show those pages.
- **Windows install screenshots:** not taken. The pictures above are of the app itself, and section 2 follows the
  README step by step. Add screenshots of the XAMPP steps on the lab laptop if the report needs them.
- **New sections added on 20 December 2026:** device schedules (4.4, SCRUM-121), after-hours alerts (4.7, SCRUM-122),
  rooftop solar (4.8) and the yearly summary (4.10, SCRUM-124), and the wizard's "Something else" floors and solar
  field in 3.4 (SCRUM-120, SCRUM-124). Sections 4.5, 4.6, 4.9 and 4.11 to 4.13 were renumbered. Labels were copied
  from the app's pages, not from a running copy, so these sections need an accuracy check and a screenshot pass.
- **"Rooms" wording, 21 December 2026 (SCRUM-129):** the app now says Rooms where it said Zones (the menu, the
  Rooms and devices page, Add room, Save room, the Room field). The text above follows it. Screenshots 12, 13, 15, 16
  and 22 still show the old labels and need a retake on the next screenshot pass. Rule names such as "Lights off in
  empty zones" are the rules' saved names and stay as they are.

### Screenshots still to take

The new sections have their image lines commented out until these files exist. Take them as the others were (fresh
install, seed data, red boxes on what to click), save them in `user-manual/`, and remove the `<!--` and `-->` around
each line.

| File | What it should show |
|---|---|
| `37-schedule-form.png` | The schedule form for a device opened from the dashboard, with **Save schedule** boxed |
| `38-device-schedules.png` | **Device schedules** on the Rooms page with at least one schedule |
| `39-after-hours-banner.png` | The after-hours banner with the list open, **Turn off**, **Keep on** and **Until tomorrow** boxed |
| `40-after-hours-settings.png` | **After hours** on the Rooms page, with **Save working hours** and the **Switch off if nobody answers** ticks boxed |
| `41-after-hours-alerts.png` | The Alerts page with after-hours alerts showing what happened (kept on, turned off, nobody answered) |
| `42-rooftop-solar-settings.png` | **Rooftop solar** on the Rooms page with a size and battery filled in, **Save solar** boxed |
| `43-dashboard-solar.png` | The dashboard's **Solar** panel with its three figures and their measured or estimated badges boxed |
| `44-monthly-solar.png` | The **Rooftop solar** part of the monthly summary |
| `45-yearly.png` | The Yearly summary, with **Year** and **Print or save as PDF** boxed |

These existing pictures were taken before SCRUM-120 and SCRUM-124 and should be taken again:
`06-wizard-type.png` (no **Something else** choice), `09-wizard-appliances.png` (no **Find an appliance** box) and
`10-wizard-summary.png` (no **Rooftop solar** field).
