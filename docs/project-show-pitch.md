# EcoSync project show pitch, 3 minutes (SCRUM-130)

For the section's project show on 26 December 2026. The pitch tells EcoSync as a platform for any building, office,
home or society, with the UIU campus floor as the first pilot, and walks through the live site in the middle. The
slides that go with it are in [presentation/project-show.html](presentation/project-show.html).

Based on the platform idea in the final report (§1.2, §1.3) and on [demo-video-script.md](demo-video-script.md).
Every number is checked against `docs/final-report.md` §6 and the live site (`site/src/index.html`,
`site/demo-data/extras.json`); the table at the end says where each one comes from.

**Spoken words: 443** (the lines in quotes below, counted with `wc -w`). At a steady 150 words a minute that is
about 2:57, so the browser clicks have to happen while the speaker talks, not in silence.

## Who says what (a suggestion; the team decides in rehearsal)

| Part | Slide | Speaker | Time | Words |
|---|---|---|---|---|
| 1. The problem | 2 | Nushrat | 0:00 to 0:29 | 72 |
| 2. The platform | 3 | Mahadi | 0:29 to 0:58 | 72 |
| 3. On the live site: sign up and the wizard | browser | Mahadi | 0:58 to 1:28 | 76 |
| 4. On the live site: dashboard, a rule, savings | browser | Masud | 1:28 to 2:04 | 89 |
| 5. The numbers from the pilot | 4 | Masud | 2:04 to 2:31 | 67 |
| 6. What's next | 5 | Rohana | 2:31 to 2:58 | 67 |

The same owners as the demo video, except Rohana takes the close here so that everyone speaks.

## Before you start

- **Laptop:** the live site open at https://ecosync.mahadihasantanmay.com in one tab, the slides
  (`docs/presentation/project-show.pdf`) in another, browser zoom 125% on the projector.
- Use a made-up account: `Demo Visitor`, `visitor@ecosync.local`, any password that is not a real one.
- Clear the site's saved data (a private window is easiest), so the wizard opens on the first log in.

## The script

### 1. The problem (Nushrat, slide 2)

"Walk past a UIU classroom after class. The AC is still running, the lights are on, and nobody is inside. The same
thing happens in offices, flats and whole buildings. Nobody sees how much power is in use, or how dirty the grid is
at that hour. Bangladesh's grid runs mostly on gas, oil and coal, so every wasted unit costs money and CO2, and some
hours are much dirtier than others."

### 2. The platform (Mahadi, slide 3)

"EcoSync is an energy platform for any place that uses power: a building with many tenants, an office, a home, or a
housing society. The owner maps the place into floors, units and rooms, adds appliances with the watts from the
label, and lets rules save energy on their own, without ever touching safety equipment. Our first pilot is one UIU
campus floor: five zones and thirteen devices. Let me show you."

### 3. On the live site: sign up and the wizard (Mahadi, browser)

**Do:** **Try the demo**, then **Sign up**. After "Account created", click **Log in** and log in with the same
email and password; the wizard opens. Then **Home**, **One room**, `My bedroom`. Add **Ceiling fan** (type `ফ্যান`)
and **LED bulb**. **Next** to the Summary, **Save my place**.

"I sign up, and the set-up wizard opens. I pick a home, just one room, and add a ceiling fan and an LED bulb from a
list of 93 appliances. The search works in English or Bangla, so I type fan in Bangla. Before I save, I see the
estimate for a day, a month and the bill. On this site the account works straight away; in the real app a Super
Admin approves it first."

### 4. On the live site: dashboard, a rule, savings (Masud, browser)

**Do:** the Dashboard with **My bedroom** next to the UIU pilot. **Play** the recorded weekday at speed until Live
activity shows "Lights off in empty zones". Point at the Server Rack. Then **Reports**: the savings comparison is
already there, split by rule. The live site has no **Run savings comparison** button (a run needs the server); on
the team laptop's app, click it.

"Here is the dashboard: my room sits next to the UIU pilot, with the live load and grid carbon. I play the recorded
weekday. When a room has been empty for thirty minutes, a rule switches its lights off, and when people come back,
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
broker. Next come real sensors and smart plugs in a real room, then a view for each tenant, where a tenant sees only
their own unit and the manager sees the whole building, and then our own hardware. Scan the code and try it
yourself. Thank you."

## Where the numbers come from

| In the pitch | Exact value | Source |
|---|---|---|
| Five zones and thirteen devices in the pilot | 5 zones, 13 devices | Report §1.3 |
| 93 appliances, search in English or Bangla | 93 items | Report §1.3 (SCRUM-120); demo video segment 3 |
| Empty for thirty minutes, lights off | Rule 3, 30 min | Report §2.4; the rule sentence on the Rules page |
| Lights back on when people return | Rule 5 | Report §2.4 |
| No rule touches a safety-critical device | NFR-03, conflict order 1 | Report §2.3, §2.4 |
| 204 kWh without the rules, 173 with them | 204.332 and 173.341 kWh | Report §6 |
| 31 kWh, fifteen percent | 30.991 kWh (15.2%) | Report §6; site: "30.99 kWh", "15%" (`site/src/index.html`), `saved_kwh: 30.991` (`site/demo-data/extras.json`) |
| 20 kg of CO2 | 20.344 kg | Report §6; site: "20.34 kg" |
| About 248 taka | BDT 247.92 at 8 BDT/kWh | Report §6; site: "BDT 247.92" |
| Two-thirds is pausing the EV charger | 20.4 of 30.99 kWh | Report §6, saving per rule |
| Stand-in plug on a local broker | SCRUM-114 rehearsal | Report §10 |
| Real sensors, tenant view, own hardware next | | Report §1.3, §10 |

## Things not to claim

- That the saving was measured on a meter. It comes from a modelled day (report §6, §10).
- That a real smart plug has been switched. Only a stand-in plug on a local broker was (report §10).
- That tenants see only their own unit today. Every approved user sees every place (report §10).
- That the site is a live server. The site runs the app's pages in the browser with the recorded day (report §7).
- If the app on the team laptop is used and a QR check-in happened, its savings run shows 30.95 kWh, not 30.99
  (`docs/demo-script.md`). Say "about 31" and it is right either way.

## If something fails

- Sign-up or the wizard fails on the site: say part 3 over the backup video's segment 3, then carry on with part 4.
- The site does not load: switch to the team laptop's app, or play `ecosync-demo.mp4` from the USB stick and talk
  over it.
- Over time in rehearsal: cut the last sentence of part 4 and the sentence about the Super Admin in part 3 first
  (about 30 words, 12 seconds).
