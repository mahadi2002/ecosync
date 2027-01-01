# EcoSync project show pitch, 3 minutes (SCRUM-130)

For the project show on 18 January 2027, where EcoSync is one of the three teams of Section H. It opens with a
power cut, because everybody in the room knows load-shedding. The slides that go with it are in
[presentation/project-show.html](presentation/project-show.html).

Every number is checked against `docs/final-report.md` §6 and a run of the whole UIU building on a local copy of the
live version (`5214cd2`) on 1 January 2027; the table at the end says where each one comes from. The steps are for the
real app at https://ecosync.mahadihasantanmay.com.

**Spoken words: 372** (the lines in quotes below). At a steady 150 words a minute that is about 2:29, so
click while the speaker talks, not in silence. If the organisers give another time, see "Shorter or longer".

## Who says what (a suggestion; the team decides in rehearsal)

| Part | On the screen | Speaker | Time | Words |
|---|---|---|---|---|
| 1. The problem | slide 2 | Nushrat | 0:00 to 0:22 | 54 |
| 2. The power cut | browser, Energy flow | Mahadi | 0:22 to 0:54 | 82 |
| 3. Every normal day | slide 3 | Mahadi | 0:54 to 1:15 | 52 |
| 4. The proof | browser, Savings report | Masud | 1:15 to 1:50 | 87 |
| 5. For everyone | slide 4 | Rohana | 1:50 to 2:13 | 58 |
| 6. What's next | slide 5 | Rohana | 2:13 to 2:29 | 39 |

## Before you start

- **Two browser windows on the laptop**, zoom 125% on the projector, plus the slides
  (`docs/presentation/project-show.pdf`) in a third tab:
  - **UIU window:** signed in as the **UIU account**, on the Dashboard.
  - **Reports window:** the same account, on Reports, Savings report.
- **The clock, about 15 minutes before:** in the UIU window press **Reset** (kind of day: **UIU weekday**), type
  **14:30** in **Start at** and press **Go**. It takes about half a minute and stays paused at 14:30. Scroll to
  **Energy flow** and open the list under the two times. It must say **Goes dark at once** and **2 h 27 min**. If a
  device was switched by hand since the Reset, the times are a little different: press Reset once more.
- **Reports:** press **Run savings comparison** (allow 20 seconds), then **Show the certificate**. The QR code must be
  on the screen before the pitch. An older run has no strict figure, so run it again on the day.
- **Three QR codes printed on paper** for the table: the home page, the certificate of today's run, and
  `https://ecosync.mahadihasantanmay.com/bill-split.html`.
- **Optional, for judges who want to look inside:** as UIU open **Share a place**, choose **Look only** for **50
  people** and show that QR code. They need an account first. Never hand out "Look and switch devices" at the show.
- **The lamp:** only if it worked in the last rehearsal ([show-lamp.md](show-lamp.md)). It runs from the laptop's own
  copy of EcoSync, not from the live website. Say so.

## The script

### 1. The problem (Nushrat, slide 2)

"Load-shedding. The power goes, and everything you have runs from one battery. At the same time, one floor up, the
lights and the AC of an empty classroom are still on. Nobody sees it, and nobody switches them off. In normal hours
the same waste costs money, and it burns gas, oil and coal."

### 2. The power cut (Mahadi, browser: UIU window)

**Do:** Energy flow is on the screen. Point at the two times. Press **Start a power cut**. The card turns red. Point at
the Server Rack in the list of what stays on. Then press **The grid is back**.

"This is the UIU building in EcoSync at half past two, on a simulated weekday. If the grid fails now, the building
needs two hundred and forty-nine kilowatts, more than its battery can give. It goes dark at once. So I press one
button. Three hundred and thirty devices go off. The server, the fridges and the corridor lights stay on, and the
battery now lasts two hours and twenty-seven minutes. When the grid is back, exactly those devices come on again."

### 3. Every normal day (Mahadi, slide 3)

"On normal days, rules do the work. A room is empty for thirty minutes: its lights and AC go off. Somebody comes back:
they come on. Solar is used first. The car waits for cleaner hours, and is still ready when you asked. And no rule
can switch off a safety-critical device."

### 4. The proof (Masud, browser: Reports window)

**Do:** point at the two bars under "Compared with what?", then at the QR code of the certificate.

"Does it save? We replay the same day twice, with and without the rules. If nobody ever switches anything off, EcoSync
saves forty-three kilowatt-hours on our pilot floor: twenty-one percent, or about six hundred and sixteen taka a day.
If people are already careful, it is five percent. We show both, because the truth lies between them. And you don't
have to trust us. Scan this code, change a number, and the signature breaks. It is a simulated day, not a meter, and
the certificate says so."

### 5. For everyone (Rohana, slide 4)

"EcoSync is not only for a university. Anyone can add one room, a home, an office or a mosque, set a monthly budget,
and share the place with family by a code. And if four rooms share one meter, our free page splits the bill fairly.
No account needed: scan it and try it with your own units."

### 6. What's next (Rohana, slide 5)

"What's next is hardware: real sensors and smart plugs in a real room. The software is live today, and you can install
it on your phone. EcoSync: see every room's power, use less, and use it cleaner. Thank you."

## Shorter or longer

- **Two minutes:** leave out part 3, and the last two sentences of part 2.
- **Five minutes:** after part 3, type **11:30** in **Start at**, press **Go** and then **Play** at 60x with **Floor 4**
  chosen: about 30 seconds later Live activity shows "Lights off in empty zones" switching off Lights-Lab4. Afterwards
  go back to 14:30.

## Where the numbers come from

| In the pitch | Exact value | Source |
|---|---|---|
| 249 kW, goes dark at once | 249.07 kW needed, the battery gives at most 100 kW | Energy flow card, UIU weekday 14:30; report §7 |
| 330 devices go off, 2 h 27 min | 330 off, 340 stay on; 88.25 kWh in the battery, counted without sun | The same card; report §7 |
| Empty for thirty minutes, lights and AC off | Rules 3 and 11, 30 min each | Report §2.4 |
| They come on when people return | Rules 5 and 12 | Report §2.4 |
| No rule touches a safety-critical device | NFR-03, conflict order 1 | Report §2.3, §2.4 |
| 43 kWh, 21 percent | 43.208 kWh of 204.332 kWh (21.1%) | Report §6 |
| About 616 taka | BDT 615.65 at 11.32 BDT/kWh, 15.72 from 17:00 to 23:00 | Report §6 |
| Five percent if people are careful | 7.728 kWh (5.1%) | Report §6; "Compared with what?" on the Savings report |
| The signature breaks | HMAC-SHA256 with a key that is not in the database | `certificate.html`, migration 048 |
| One meter split fairly | Home prices LT-A since June 2026, demand charge and 5% VAT | `bill-split.html`, migration 046 |

## Questions to expect

- **"Is this only a simulation?"** The UIU building is: its day is a model, and we say so on every page. Ordinary places
  run on the real clock, with the watts from the label or from a connected sensor. Switching has been tested with a
  stand-in plug on a local broker, not with a product on a wall. If the lamp works, show it now.
- **"Does EcoSync notice the power cut?"** No. Somebody presses the button. The battery size and the watts are typed in,
  so the time is an estimate.
- **"Why not 31% any more?"** Until 24 December we counted the car charging that rule 1 holds back, 20.4 kWh. The car
  then leaves with less, so it was never a saving. We took it out ourselves and show it apart.
- **"What does the certificate prove?"** That nobody changed the figures after EcoSync calculated them, not even in our
  own database. Not that they were measured.
- **"Who can see my home?"** Only you, and the people you invite. Our own Admins cannot open a place.
- **"What does it cost?"** Nothing now. It runs on ordinary shared hosting with PHP and MariaDB, without a paid service.
- **"How is this different from a smart-plug app?"** Those switch one plug for one person. EcoSync looks at every room,
  the price, the sun and the grid together, explains each switch in words, and shows an honest saving.

## Things not to claim

- That the saving was measured on a meter, or that a real building would save 21%.
- That a real smart plug has been switched, unless you show the lamp; then only that lamp.
- That EcoSync detects a power cut by itself.
- That the whole building's saving is known. The published saving is the pilot floor: five zones, thirteen devices.
- That a new place saves by itself from the start. Its owner first adds rules on the Rules page.
- That the live website switches the lamp. The laptop's own copy does.

## If something fails

- **The page is slow after Start a power cut:** it switches 330 devices; keep talking, it takes a few seconds.
- **The app does not load:** switch to the team laptop's own copy, or play `ecosync-demo.mp4` from the USB stick. It
  shows the older design.
- **The certificate does not open on a phone:** show it in the browser and go on.
- **Over time in rehearsal:** cut part 3 first.
