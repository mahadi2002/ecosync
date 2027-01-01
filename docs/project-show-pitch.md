# EcoSync project show pitch, 3 minutes (SCRUM-130)

For the section's project show on 26 December 2026. The pitch tells EcoSync as a platform for any building, office,
home or society, with the UIU campus floor as the first pilot, and walks through the live site in the middle. The
slides that go with it are in [presentation/project-show.html](presentation/project-show.html).

Based on the platform idea in the final report (§1.2, §1.3) and on [demo-video-script.md](demo-video-script.md).
Every number is checked against `docs/final-report.md` §6 and a savings run on the live app on 22 December 2026;
the table at the end says where each one comes from. The steps are for the real app on cPanel at
https://ecosync.mahadihasantanmay.com (SCRUM-138), updated on 23 December for the new roles, the whole UIU building
and the one-card sign-in page.

**Spoken words: 448** (the lines in quotes below, counted with `wc -w`). At a steady 150 words a minute that is
about 2:59, so the browser clicks have to happen while the speaker talks, not in silence.

## Who says what (a suggestion; the team decides in rehearsal)

| Part | Slide | Speaker | Time | Words |
|---|---|---|---|---|
| 1. The problem | 2 | Nushrat | 0:00 to 0:29 | 72 |
| 2. The platform | 3 | Mahadi | 0:29 to 0:58 | 74 |
| 3. On the live site: sign up and the wizard | browser | Mahadi | 0:58 to 1:26 | 69 |
| 4. On the live site: dashboard, a rule, savings | browser | Masud | 1:26 to 2:03 | 92 |
| 5. The numbers from the pilot | 4 | Masud | 2:03 to 2:34 | 78 |
| 6. What's next | 5 | Rohana | 2:34 to 2:59 | 63 |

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
- **The clock, about 15 minutes before:** in the UIU window **Reset** (UIU weekday), set the speed to
  **60x**, type **11:30** in **Start at** and press **Go**. It takes about half a minute and arrives paused at 11:30.
  Lab 4 empties at 11:30, so at 60x its lights go off by rule about 30 seconds after Play. **Check that the Lab 4 lights
  are on first.** If somebody switched them off by hand, the rules leave them off, also after a Reset: switch them on and
  press **Give back to the rules**. After Reset, wait until the clock shows 00:00:00 before **Go**. The scenario must say
  **UIU weekday**, not UIU building: the numbers below are the weekday's.
- **The floor:** the UIU Space is the whole building, 173 rooms, shown one floor at a time. Pick **Floor 4** before the
  pitch: Lab 4 and its Server Rack are there. The choice stays until the tab closes.
- **Reports:** click **Run savings comparison** once in the UIU window right after the Reset, so the numbers are there (allow 20 seconds with the whole building loaded).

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

**Do:** in the Visitor window, fill in **Create account** as Demo Visitor. (`visitor@ecosync.local` has no mailbox, so nothing waits for an email on stage.) The page says "Account created. No email can reach this address, so the
EcoSync team has to approve it first." In the Admin window (the Account panel, tab **Approvals**), **Approve** on Demo Visitor. Back in the Visitor window,
choose **Sign in** on the same card, with the same email and password; the wizard opens. Then **Home**, **One room**, **Next**, `My bedroom`,
**Next**. **Add an appliance to My bedroom**, type `fan` in Find an appliance, pick **Ceiling fan**; add another
and pick **LED bulb**. **Next** to the Summary (0.66 kWh a day, about 158 BDT a month), **Save my place**, **Finish**.

"With your own address, a link in the email opens the account at once. This test address has no mailbox, so the Super Admin approves it. Now the set-up wizard
opens. I pick a home, just one room, and add a ceiling fan and an LED bulb from a list of 93 appliances. I type fan,
and the list narrows to fans. Before I save, I see the estimate for a day, a month and the
bill."

### 4. On the live site: dashboard, a rule, savings (Masud, browser)

**Do:** in the UIU window (only the UIU account can play the clock), the Dashboard on **Floor 4**.
(The visitor's **My bedroom** is on the visitor's own dashboard only: each Space is private.) **Play** at 60x from 11:30; about 30 seconds later Live activity shows "Lights off
in empty zones" switching Lights-Lab4 off. **Pause**. Point at the Server Rack. Then **Reports**, **Run savings
comparison** only if there is time (allow 20 seconds); otherwise point at the result already on the page, split by rule.

"This is the UIU account, which runs the whole UIU building. My visitor's bedroom is private: even our Super Admin
cannot open it. When a room has been empty for thirty minutes, rules switch its lights
and its AC off, and when people come back, rules switch them on again. The server rack never goes off, because no rule
can touch a safety-critical device, and the AC that cools it stays on too. Then EcoSync replays
the same day twice, rules off and rules on, and gives each saving to its rule."

### 5. The numbers from the pilot (Masud, slide 4)

"On the UIU weekday, the floor uses 204 kilowatt-hours with everything on all day, and 141 with the rules. We count 43 of that
as saved, 21 percent, 26 kilograms of CO2 and about 616 taka, mostly from the ACs of empty rooms. The other
20 is car charging held back in the dirty evening: the car leaves with less, so we don't call it a saving. And to be
honest: nobody switches anything off by hand in that comparison, and this is a simulated floor, not a meter."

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
| Empty for thirty minutes, lights and AC off | Rules 3 and 11, 30 min each | Report §2.4; the rule sentences on the Rules page |
| Lights and AC back on when people return | Rules 5 and 12 | Report §2.4 |
| The AC that cools the server rack stays on | Rule 11 leaves the ACs of a room with a running safety-critical IT device of 500 W or more on | Report §2.4 |
| No rule touches a safety-critical device | NFR-03, conflict order 1 | Report §2.3, §2.4 |
| 204 kWh without the rules, 141 with them | 204.332 and 140.724 kWh | Report §6 |
| 43 kWh, 21 percent | 43.208 kWh (21.1%) | Report §6 |
| The other 20 is car charging held back | 20.400 kWh (13.872 kg, BDT 320.69) | Report §6 |
| 26 kg of CO2 | 25.725 kg | Report §6 |
| About 616 taka | BDT 615.65 at 11.32 BDT/kWh, 15.72 from 17:00 to 23:00 | Report §6 |
| Mostly the ACs of empty rooms | 33.82 of 43.21 kWh (78%); lights 8.40 (19%), setpoint 0.98 (2%) | Report §6, saving per rule |
| Stand-in plug on a local broker | SCRUM-114 rehearsal | Report §10 |
| Real sensors, shared Spaces, own hardware next | | Report §1.3, §10 |

## Two questions to expect

- **"Which rule switches off the AC in an empty room?"** The rule "AC off in empty zones", after 30 minutes. It never
  acts in a room whose AC cools a running server. "AC back on when a zone fills" brings the AC back when people return.
- **"Why did the figure change from 31% to 21%?"** Until 24 December the car charging that rule 1 holds back was
  counted as saved: 20.4 kWh. The car then leaves with 13.6 kWh instead of 34, so it was never a saving. We took it out
  ourselves and show it apart. The replay itself did not change: 204.33 and 140.72 kWh.
- **"What if people already switch things off?"** Then the rules add much less. If everyone switched the lights, AC and
  projector off when a room's last use of the day ends, that day would use 150.7 kWh, and the rules would still
  save about 8 kWh (5%), in the gaps between classes. The 43 kWh is the most this floor can save, against nobody switching anything off.

## Things not to claim

- That the saving was measured on a meter. It comes from a modelled day (report §6, §10).
- That a real smart plug has been switched. Only a stand-in plug on a local broker was (report §10).
- That a Space can be shared today. Each Space has one owner and is private; inviting others is planned (report §10).
- That a real building would save 21%. The comparison is with a day on which everything stays on; where people already
  switch things off, the saving is smaller.
- That every AC of an empty room goes off. The Lab 4 AC stays on, because it cools the server rack.
- That the automatic rules run in the visitor's own place from the start. They always run on the UIU building; another
  place gets them when its owner switches them on under My place.
- That the whole building's saving is known. The building on the dashboard uses typical wattages; the published saving is
  the pilot's five zones and thirteen devices (`docs/uiu-building.md`).
- That anyone who scans the code gets straight in. A Super Admin or an Admin approves each new account first (Account panel); one
  of the team can approve visitors during the show.
- If the app on the team laptop is used and a QR check-in happened, its savings run shows 42.92 kWh, not 43.21
  (`docs/demo-script.md`). Say "about 43" and it is right either way.

## If something fails

- Sign-up or the wizard fails: say part 3 over the backup video's segment 3, then carry on with part 4.
- The lights rule has not shown after 40 seconds: **Pause** and carry on; the Rules page shows the same rule.
- The app does not load: switch to the team laptop's app, or play `ecosync-demo.mp4` from the USB stick and talk
  over it.
- Over time in rehearsal: cut the last sentence of part 4 and "nobody gets in without that" in part 3 first
  (about 30 words, 12 seconds).
