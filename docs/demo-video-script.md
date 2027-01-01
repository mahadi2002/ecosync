# EcoSync backup demo video (SCRUM-63)

A screen recording of the demo, at most 5 minutes, to play if the live demo fails on the day and to link from the
showcase site. It follows the live path in [demo-script.md](demo-script.md), told as a platform: any building,
office, home or society can use EcoSync, and the UIU campus floor is the first pilot.

Updated on 23 December 2026 for the account roles (CR-002): the **UIU account** runs the building, the **Super Admin**
only approves accounts, and a visitor sees only their own place. Numbers are the ones the
demo script checked on a fresh database with no internet; record the same way so they match.

## What is in, and what is left out

- **In:** sign-up and approval, the set-up wizard, switching a device, a device schedule, the UIU pilot day
  (simulation, safety, QR check-in), the rules, an after-hours alert, the savings comparison, the monthly and yearly
  summaries and the Eco Board. All of these work on `main` today.
- **Left out:** the solar and battery flow, comfort limits, place plans, problem reports and password reset. They work,
  but there is no time for them in 5 minutes.
- **Not claimed:** a real smart plug, and sharing a Space with other people. They come after the
  course (report §1.3). Also see "Things not to claim" in the demo script.

## Recording setup

- **Screen:** 1920 x 1080, browser zoom 110% (not the 125% used on the projector), bookmarks bar hidden, no other
  tabs with personal accounts.
- **Quiet screen:** Windows notifications off (Focus assist or Do not disturb), other apps closed, laptop on the
  charger.
- **Fresh database:** re-import `database/schema.sql` and `database/seed.sql`, then do the "15 minutes before" part
  of `docs/install-checklist.md` (clock parked at **08:15**, paused). With no internet the numbers match the demo
  script; with internet only the API badge and the weather card differ.
- **Accounts:** the UIU account and the Super Admin from the demo script, each in its own browser (Chrome and Edge),
  and a made-up visitor in a private window, `Demo Visitor` / `visitor@ecosync.local` / `Visitor@2026`. No real names or emails on screen.
- **Recorder:** OBS Studio (display capture, 1920 x 1080, 30 fps) or the Windows Game Bar (Win+G, then
  Win+Alt+R to start and stop). Record each segment as its own clip; it is easier to redo one.
- **Voice:** each speaker records their own lines with a headset or phone in a quiet room, read from this script.
- **Editing:** Clipchamp, CapCut or DaVinci Resolve. Cut the waits (a save, the 60x run), add the title and end
  cards, and add **captions** for every spoken line (auto captions are fine, but check every word by hand,
  especially EcoSync, kWh, CO2 and the names).
- **Export:** MP4, 1080p, file name `ecosync-demo.mp4`.
- **Where it goes:** YouTube as **Unlisted**, or Google Drive, and the link on slide 6 and on the showcase site.
  Keep copies on the demo laptop's desktop and on a USB stick, so it plays with no internet.

## Who speaks

The same owners as the demo script and the report's §1.4: Nushrat opens and closes, Mahadi does accounts, the
set-up wizard and the rules, Rohana does devices and alerts, Masud does the dashboard, the simulation, the QR
check-in and the reports. Swap names here if the team decides otherwise.

## Shot list and voice-over

Total: **4:45**, which leaves 15 seconds for cuts.

| # | Time | Length | Segment | Voice |
|---|---|---|---|---|
| 1 | 0:00 to 0:10 | 10 s | Title card | Nushrat |
| 2 | 0:10 to 0:25 | 15 s | The problem and the platform | Nushrat |
| 3 | 0:25 to 1:15 | 50 s | Sign up, approval and the set-up wizard | Mahadi |
| 4 | 1:15 to 1:40 | 25 s | Your own devices: switch and schedule | Rohana |
| 5 | 1:40 to 2:30 | 50 s | The UIU pilot: simulation, safety, QR check-in | Masud |
| 6 | 2:30 to 2:50 | 20 s | Rules as sentences | Mahadi |
| 7 | 2:50 to 3:20 | 30 s | After-hours alert: Keep on or Turn off | Rohana |
| 8 | 3:20 to 3:55 | 35 s | Savings comparison, per rule | Masud |
| 9 | 3:55 to 4:20 | 25 s | Monthly and yearly summary | Masud |
| 10 | 4:20 to 4:35 | 15 s | The Eco Board | Nushrat |
| 11 | 4:35 to 4:45 | 10 s | End card | Nushrat |

### 1. Title card (0:00 to 0:10), Nushrat

**On screen:** a plain card:

> **EcoSync**
> Energy management for any building, office, home or society
> CSE 3422 Software Engineering Lab, United International University, Fall 2026, Section H
> Mahadi Hasan Tanmay, Rohana Akter Nisha, Masud Sarrowar, Nushrat Shormi

**Say:** "This is EcoSync, our Software Engineering Lab project."

### 2. The problem and the platform (0:10 to 0:25), Nushrat

**On screen:** the UIU account's Dashboard at 08:15, still. No clicks.

**Say:** "ACs, lights and fans stay on in empty rooms, and every wasted unit costs money and CO2. EcoSync works for
any building, office, home or society. Our first pilot is one UIU campus floor."

### 3. Sign up, approval and the set-up wizard (0:25 to 1:15), Mahadi

**Setup:** a private window on `signup.html`; the Super Admin on the **Account panel** in the second browser.

**Shots:**
1. Private window: Full name `Demo Visitor`, email `visitor@ecosync.local`, password `Visitor@2026`,
   **Create account**. The page says "Account created. No email can reach this address, so the EcoSync team has to approve it first."
2. Super Admin's browser: F5, **Approve** on Demo Visitor. "Demo Visitor was approved."
3. Private window: **Sign in** on the same card, with the same email and password. The **Set up a place** page opens.
4. **Home**, then **One room**, **Next**. Name `My bedroom`, **Next**.
5. Appliances: type `fan` in **Find an appliance** and pick **Ceiling fan**. **Add an appliance to My bedroom**,
   type `LED` and pick **LED bulb**. Set **Hours a day** (8 for the fan). Each row shows its kWh a day.
6. **Next** to the Summary: kWh a day, kWh a month and the monthly bill. **Save my place**. "Your place is saved".
   **Finish**.

**Say:** "Anyone can sign up, and a link in the email opens the account. This test address has no mailbox, so the Super Admin approves it. On the first sign-in, EcoSync opens the set-up
wizard. I pick a home, just one room, and add a ceiling fan and an LED bulb from a list of 93 appliances. I type fan
and the list narrows to fans. The watts start at the typical value, or I type them from the label. Before saving, I
see the estimate for a day, a month and the bill."

### 4. Your own devices: switch and schedule (1:15 to 1:40), Rohana

**Setup:** the Demo Visitor's Dashboard. It shows only **My bedroom**.

**Shots:**
1. Turn the **Ceiling fan** switch on. "Ceiling fan switched ON. Rules leave it alone until 09:15."
2. **Schedule** under the LED bulb. **Switch on**: **At dusk**. **Switch off**: **At a set time**, 23:00. All days
   ticked. **Save schedule**. The badge reads "Scheduled: Every day, dusk to 23:00".

**Say:** "The new place is on the dashboard. A switch I change by hand wins over the rules for an hour. A schedule
turns the bulb on at dusk and off at eleven, every day. Dusk is worked out for Dhaka, with no internet."

### 5. The UIU pilot: simulation, safety, QR check-in (1:40 to 2:30), Masud

**Setup:** the UIU account's Dashboard, clock **08:15:00 Paused**; the phone on Room 302's check-in page.

**Shots:**
1. Click **Step 15 min**. Clock 08:30. Room 301 and Lab 4 turn **Occupied**. Live activity: "Lights on when a zone
   fills" switches Lights-301 and Lights-Lab4 back on.
2. Point the cursor at **Server Rack** (Lab 4) and its **Safety-critical** label. Do not click its switch: the owner
   may switch it off by hand, so it would really go off.
3. **60x**, **Play**. Cut the wait. At 09:00 the Faculty Office turns Occupied.
4. Phone: "Room 302, Now: Empty". Tap **I am using this room**. "Thank you. The room is marked as in use." The
   Room 302 card turns **Occupied**.
5. **Pause**.

**Say:** "The pilot replays a UIU weekday from a scenario file. When people arrive, rules turn the lights and the AC back on.
No rule, schedule or timer can switch off a safety-critical device like the server rack. Only its owner can, by hand. Students check in by scanning the room's QR code, with no login, and the room shows as in use."

### 6. Rules as sentences (2:30 to 2:50), Mahadi

**Setup:** the UIU account on **Rules**.

**Shots:** scroll the twelve rules. Point the cursor at "When a zone is empty for at least 30 minutes, then switch
the lights off." Optional: **Add rule**, change the condition after **When** to show the sentence change, then
**Cancel**.

**Say:** "Each rule reads as one sentence. Twelve rules come with EcoSync: five that save energy when the grid is
dirty, rooms are empty or the sun is strong, five that give comfort back, and two that manage solar and the grid. Only the building's operator can change them."

### 7. After-hours alert: Keep on or Turn off (2:50 to 3:20), Rohana

**Setup:** in the UIU account's window, click **Reset** (OK), then park the clock at 18:00 with the checklist's
console line, changed to `[240, 240, 240, 240, 120]`. QR check-ins survive a Reset, so the savings in segment 8 stay
the same. In the Demo Visitor's window, turn the Ceiling fan on (a Reset can put it back off). In the UIU account's
window, click **Step 15 min** once: 18:15. In the Demo Visitor's window, wait for the banner (it checks every
minute). The LED bulb gets no alert: its schedule keeps it on.

**Shots:**
1. The slim line at the top: "1 device still on after working hours". Click **Review**.
2. On the Ceiling fan's line, type 21:00 in **Keep on until**, click **Keep on**. The line leaves the list.
3. **Alerts** page: the fan's alert says "Kept on until ... by Demo Visitor".

**Say:** "After working hours, EcoSync asks about every device that is still on. One click answers: turn it off, or
keep it on until a time. Nothing is switched off on its own unless the owner ticks that device. Each place has its
own working hours."

### 8. Savings comparison, per rule (3:20 to 3:55), Masud

**Setup:** the clock paused (the report refuses while it runs). The UIU account on **Reports**.

**Shots:**
1. **Run savings comparison**. "Saved 43.21 kWh in this run." The three cards: energy, CO2 and cost saved.
2. Scroll to **Saved by rule (latest run)**: "AC off in empty zones" saves the most.

**Say:** "To measure the saving, EcoSync replays the same day twice: once with everything on
all day, once with the rules. On the UIU weekday the rules save about 64 kilowatt-hours. CO2 is counted at each hour's grid carbon, and money at 11.32 taka a unit, 15.72 from 5 to 11 pm. Each
saving goes to the rule that made it, so we know which rule pays off."

### 9. Monthly and yearly summary (3:55 to 4:20), Masud

**Setup:** the UIU account on Reports.

**Shots:**
1. The **Monthly summary** link: **Energy used**, **CO2 emitted** and **Electricity cost**, a row for each week and
   each day, and the energy per device marked measured or estimated.
2. **Yearly summary**: **Energy per month**, a chart and a table with a **Year** row. Point at
   **Print or save as PDF**.

**Say:** "The monthly summary adds up energy, CO2 and cost by week and by day, and says what was measured and what
was estimated from the label. The yearly summary adds up the months. Both print on one page."

### 10. The Eco Board (4:20 to 4:35), Nushrat

**Setup:** `ecoboard.html` at 1920 px, no login. The clock is after 09:30, so rooms are ranked.

**Shots:** the board: power in use, rooms in use, grid carbon, **Greenest rooms today**, and the savings cards.

**Say:** "The Eco Board is for a screen in the lobby. It ranks rooms by energy per hour in use, so rooms compete to
be green."

### 11. End card (4:35 to 4:45), Nushrat

**On screen:**

> **EcoSync**
> https://ecosync.mahadihasantanmay.com
> CSE 3422 Software Engineering Lab, UIU, Fall 2026, Section H

**Say:** "Try it yourself at the address on screen. Thank you."

## Before you publish

- Watch the whole video once with the sound off: every spoken line has a caption, and every caption is right.
- The total is 5:00 or less.
- No shot shows a real name, email, password other than the made-up demo ones, or another browser tab.
- Every number on screen matches the demo script. If the savings changed on `main`, change the voice-over too.
- The video plays from the USB stick on the demo laptop with Wi-Fi off.
