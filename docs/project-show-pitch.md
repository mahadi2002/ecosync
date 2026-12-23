# EcoSync project show pitch, 3 minutes (SCRUM-130)

For the section's project show on 26 December 2026. The pitch tells EcoSync as a platform for any building, office,
home or society, with the UIU campus floor as the first pilot, and walks through the live site in the middle. The
slides that go with it are in [presentation/project-show.html](presentation/project-show.html).

Based on the platform idea in the final report (§1.2, §1.3) and on [demo-video-script.md](demo-video-script.md).
Every number is checked against `docs/final-report.md` §6 and a savings run on the live app on 22 December 2026;
the table at the end says where each one comes from. The steps are for the real app on cPanel at
https://ecosync.mahadihasantanmay.com (SCRUM-138), updated on 23 December for the new roles, the whole UIU building
and the one-card sign-in page.

**Spoken words: 442** (the lines in quotes below, counted with `wc -w`). At a steady 150 words a minute that is
about 2:57, so the browser clicks have to happen while the speaker talks, not in silence.

## Who says what (a suggestion; the team decides in rehearsal)

| Part | Slide | Speaker | Time | Words |
|---|---|---|---|---|
| 1. The problem | 2 | Nushrat | 0:00 to 0:29 | 72 |
| 2. The platform | 3 | Mahadi | 0:29 to 0:58 | 74 |
| 3. On the live site: sign up and the wizard | browser | Mahadi | 0:58 to 1:26 | 69 |
| 4. On the live site: dashboard, a rule, savings | browser | Masud | 1:26 to 2:05 | 97 |
| 5. The numbers from the pilot | 4 | Masud | 2:05 to 2:32 | 67 |
| 6. What's next | 5 | Rohana | 2:32 to 2:57 | 63 |

The same owners as the demo video, except Rohana takes the close here so that everyone speaks.

## Before you start

- **Three browser windows on the laptop**, zoom 125% on the projector, plus the slides
  (`docs/presentation/project-show.pdf`) in a fourth tab:
  - **UIU window:** signed in as the **UIU account** on the Dashboard. It owns the UIU campus Space, so it runs the
    clock, the rules and the savings run (CR-002).
  - **Admin window:** signed in as the **Super Admin** on the Account panel. It only approves accounts and answers
    reported problems; it never sees a Space.
  - **Visitor window:** a private window on https://ecosync.mahadihasantanmay.com/signup.html.
- **The visitor account:** made up, `Demo Visitor`, `visitor@ecosync.local`, any password that is not a real one.
  Type the name and email by hand: browser autofill puts a real person's name and email in the form. If that
  email was used in a rehearsal, use a new one (`visitor2@ecosync.local`), since each place a visitor saves stays
  in the app.
- **The clock, about 15 minutes before:** in the UIU window **Reset** (UIU weekday), **60x**, **Play**, and
  **Pause** when the clock reads about **11:30** (about 12 minutes). Lab 4 empties at 11:30, so at 60x its lights go
  off by rule about 30 seconds after Play. **Step 15 min** gets closer if you pause too early. The scenario must say
  **UIU weekday**, not UIU building: the numbers below are the weekday's.
- **The floor:** the UIU Space is the whole building, 173 rooms, shown one floor at a time. Pick **Floor 4** before the
  pitch: Lab 4 and its Server Rack are there. The choice stays until the tab closes.
- **Reports:** click **Run savings comparison** once in the UIU window right after the Reset, so the numbers are there (it can take up to a minute once the day has played).

## The script

### 1. The problem (Nushrat, slide 2)

"Walk past a UIU classroom after class. The lights are still on, the projector is too, and nobody is inside. The same
thing happens in offices, flats and whole buildings. Nobody sees how much power is in use, or how dirty the grid is
at that hour. Bangladesh's grid runs mostly on gas, oil and coal, so every wasted unit costs money and CO2, and some
hours are much dirtier than others."

### 2. The platform (Mahadi, slide 3)

"EcoSync is an energy platform for any place that uses power: a building with many tenants, an office, a home, or a
housing society. The owner maps the place into floors, units and rooms, adds appliances with the watts from the
label, and lets rules save energy on their own, without ever touching safety equipment. Our first pilot is UIU: we
calculate the savings on five zones with thirteen devices. Let me show you."

### 3. On the live site: sign up and the wizard (Mahadi, browser)

**Do:** in the Visitor window, fill in **Create account** as Demo Visitor. The page says "Account created. You can sign
in after the EcoSync team approves it." In the Admin window (the Account panel), **Approve** on Demo Visitor under Pending approvals. Back in the Visitor window,
choose **Sign in** on the same card, with the same email and password; the wizard opens. Then **Home**, **One room**, **Next**, `My bedroom`,
**Next**. **Add an appliance to My bedroom**, type `fan` in Find an appliance, pick **Ceiling fan**; add another
and pick **LED bulb**. **Next** to the Summary (0.66 kWh a day, about 158 BDT a month), **Save my place**, **Finish**.

"I sign up, and a Super Admin approves me in the account panel; nobody gets in without that. Now the set-up wizard
opens. I pick a home, just one room, and add a ceiling fan and an LED bulb from a list of 93 appliances. I type fan,
and the list narrows to fans. Before I save, I see the estimate for a day, a month and the
bill."

### 4. On the live site: dashboard, a rule, savings (Masud, browser)

**Do:** in the UIU window (only the UIU account can play the clock), the Dashboard on **Floor 4**.
(The visitor's **My bedroom** is on the visitor's own dashboard only: each Space is private.) **Play** at 60x from 11:30; about 30 seconds later Live activity shows "Lights off
in empty zones" switching Lights-Lab4 off. **Pause**. Point at the Server Rack. Then **Reports**, **Run savings
comparison** only if there is time (up to a minute); otherwise point at the result already on the page, split by rule.

"This is the UIU account, which runs the whole UIU building. My visitor's bedroom is private to that visitor, and
even our Super Admin cannot open it. I play the simulated weekday. When a room has been empty for thirty minutes, a rule switches its lights off, and when people come back,
another rule switches them on again. The server rack never goes off, because no rule can touch a safety-critical
device. Then the savings comparison: EcoSync replays the same day twice, rules off and rules on, and gives each
saving to the rule that made it."

### 5. The numbers from the pilot (Masud, slide 4)

"On the UIU weekday, the floor uses 204 kilowatt-hours without the rules and 173 with them. That is 31 kilowatt-hours
saved, fifteen percent, 20 kilograms of CO2 and about 248 taka, in one day. To be honest about it: two-thirds of
that is pausing the EV charger in the dirty evening, so the car leaves with less charge. And this is a modelled day,
not a meter."

### 6. What's next (Rohana, slide 5)

"What's next? Today the devices are simulated, and real switching has been tested with a stand-in plug on a local
broker. Next come real sensors and smart plugs in a real room, then shared spaces, where an owner invites others with
a code and decides what each may do, and then our own hardware. Scan the code and try it
yourself. Thank you."

## Where the numbers come from

| In the pitch | Exact value | Source |
|---|---|---|
| Five zones and thirteen devices in the pilot | 5 zones, 13 devices | Report §1.3 |
| 93 appliances, search by name | 93 items, names in English | Report §1.3 (SCRUM-120); live wizard, 22 Dec 2026 |
| Empty for thirty minutes, lights off | Rule 3, 30 min | Report §2.4; the rule sentence on the Rules page |
| Lights back on when people return | Rule 5 | Report §2.4 |
| No rule touches a safety-critical device | NFR-03, conflict order 1 | Report §2.3, §2.4 |
| 204 kWh without the rules, 173 with them | 204.332 and 173.341 kWh | Report §6; live app run, same values |
| 31 kWh, fifteen percent | 30.991 kWh (15.2%) | Report §6; live app savings run, 22 Dec 2026: `saved_kwh` 30.991 |
| 20 kg of CO2 | 20.344 kg | Report §6; live app run: 20.344 kg |
| About 248 taka | BDT 247.92 at 8 BDT/kWh | Report §6; live app run: BDT 247.92 |
| Two-thirds is pausing the EV charger | 20.4 of 30.99 kWh | Report §6, saving per rule; live app run: 20.4 kWh |
| Stand-in plug on a local broker | SCRUM-114 rehearsal | Report §10 |
| Real sensors, shared Spaces, own hardware next | | Report §1.3, §10 |

## Things not to claim

- That the saving was measured on a meter. It comes from a modelled day (report §6, §10).
- That a real smart plug has been switched. Only a stand-in plug on a local broker was (report §10).
- That a Space can be shared today. Each Space has one owner and is private; inviting others is planned (report §10).
- That a rule switches an empty room's AC off. None does: lights go off after 30 minutes, and ACs are only set 2 °C
  warmer at high carbon. If asked: "An AC rule is the next one to add. In our modelled day the ACs use about 57 kWh in
  empty rooms." A schedule or the after-hours switch-off can turn an AC off if its owner sets it.
- That the automatic rules run in the visitor's own place. They run on the UIU building today.
- That the whole building's saving is known. The building on the dashboard uses typical wattages; the published saving is
  the pilot's five zones and thirteen devices (`docs/uiu-building.md`).
- That anyone who scans the code gets straight in. A Super Admin or an Admin approves each new account first (Account panel); one
  of the team can approve visitors during the show.
- If the app on the team laptop is used and a QR check-in happened, its savings run shows 30.95 kWh, not 30.99
  (`docs/demo-script.md`). Say "about 31" and it is right either way.

## If something fails

- Sign-up or the wizard fails: say part 3 over the backup video's segment 3, then carry on with part 4.
- The lights rule has not shown after 40 seconds: **Pause** and carry on; the Rules page shows the same rule.
- The app does not load: switch to the team laptop's app, or play `ecosync-demo.mp4` from the USB stick and talk
  over it.
- Over time in rehearsal: cut the last sentence of part 4 and "nobody gets in without that" in part 3 first
  (about 30 words, 12 seconds).
