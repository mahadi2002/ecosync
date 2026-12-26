# New-user walkthrough of the live site, 25 and 26 December 2026

One new account was created on the live site and used like a first-time user would. It started with one room and grew to a building, then set up the other kinds of place. The UIU building, the Admin and the Super Admin were tested only on a local copy, so nothing prepared for the show was touched.

- **Versions:** fc9c4e1 from 23:05 on 25 December, and f174406 from 00:32 on 26 December. The two changes in f174406 were tested on the live site too.
- **Not tested:** Safari and Firefox, a printed page, a real smart plug or sensor. Sensor readings were sent by hand with the account's own key.
- **Pictures** named here are in `docs/user-manual/pictures-v2/`.

## 1. Summary

**What works.** Everything a new user needs: sign-up and approval, the wizard for all six kinds of place, switching by hand, schedules, QR check-in, the empty-room rule, comfort, after-hours questions, reports, plan changes and the caretaker code. All figures that were recomputed agree with the pages.

**What does not.** No feature is broken and no data was lost. Five findings are of medium severity, all about something the page does not say or shows wrongly.

**The findings are fixed** (B-5 was withdrawn) in commit 8c92fc6 of 26 December (section 2 says how). The list below describes the version before it.

**What could go wrong at the show**

1. **The UIU clock stands at the end of its day (23:59:59, paused).** The Eco Board then shows an almost empty building. Sign in as UIU, press **Reset**, choose **60x**, set **Start at** to 11:30, press **Go**, then **Play**.
2. **The home page says the car charger resumes at 20:00.** On the local copy it resumed at 23:00 (B-5, withdrawn): the live UIU dashboard agrees with the home page.
3. **Grid carbon has no live value.** The dashboard says "Last updated 17 Dec 2026". Say that the service needs a key and that the simulated day brings its own values.
4. **A visitor who opens Rooms from the wizard's sensor button does not see Rooftop solar** (B-1). Click another tab, then **Sensors and solar** again.

## 2. Bugs

The audit ([second round](../audit/2026-12-second-round.md)) was checked first: none of these is listed there as kept or intended.

| ID | Place | Page | Steps | Expected | Actual | Severity | Picture | Likely cause | Suggested fix |
|---|---|---|---|---|---|---|---|---|---|
| B-1 | All | Rooms, Sensors and solar | Open `zones.html#sensors` directly, or press the wizard's button for sensors | The part Rooftop solar shows | It stays hidden until another tab was opened | Medium | `b2-solar` | `public/assets/js/solar-settings.js:44-65`: the tab listener is registered after the tab has opened | Register it outside `DOMContentLoaded`, as `sensor-keys.js` does |
| B-2 | Room | Plan, floors and energy rules | One room, choose Home, confirm | The plan is Home, or the page says what is missing | "is now one room", and the plan stays Room | Medium | none | `src/Services/PlacePlanService.php:276`: every home with one room is called a Room | Keep the chosen plan, or say "Add a second room first" |
| B-3 | Home to Floor | Plan, floors and energy rules | Choose Floor, confirm | A warning that the price changes | "Your rooms and devices stay as they are." The price goes from BDT 8.00 to 13.82 (18.43 at the peak), and the month so far is priced again: 6.10 became 11.73 for almost the same energy | Medium | `b3-change` | `public/assets/js/place.js:88`, `changeLine()` | Name the new price before the user confirms |
| B-4 | Building to Floor or Room | Plan, floors and energy rules | Have a safety-critical server in a room that is set aside, go down, go up again | A clear warning, or the server on again | It is switched off with the rest and stays off after going up | Medium | `b5-down` | Going down switches off every set-aside device | Name these devices before confirming, and list them after going up |
| B-5 | Home page | Landing page | Compare the timeline with the UIU dashboard | The same hour | The page says 20:00, the dashboard resumes at 23:00 because of the peak limit rule | Medium | `a-landing` | `public/home.html:146` | Change the line, or say that it is the savings replay |
| B-6 | Home | Add room | Type the floor name "Main floor", which the list shows | It is accepted | It is refused; only a number works | Low | `b2-add-room` | Floor field of the room form | Accept the names of the place's floors |
| B-7 | Home | Add room | Open the form in a home | The type starts at Home room | It starts at Classroom | Low | `b2-add-room` | Type list of the room form | Start with the type that fits the place |
| B-8 | Home | Every page | Leave a light on after 18:00 | No question about "working hours" at home | A question every evening | Low | `b1-after` | The default hours 09:00 to 18:00 apply to homes too | Longer default hours for Home and Flat |
| B-9 | Home | Add device | Add a fridge without ticking the box | Safety-critical, as in the wizard | It is not | Low | `b2-add-device` | The form does not look at the category | Tick the box for fridges and pumps |
| B-10 | All | Wizard, appliances | Type "light" | LED bulb is among the results | It is missing; "LED" or "bulb" finds it | Low | `b1-search` | Search words of the appliance list | Add "light" to the bulbs |
| B-11 | Home | Monthly and yearly report | Enter solar panels at 23:46 | Solar from that moment on | The reports show 5.90 kWh for the whole day, the Energy flow card 0.00 | Low | none | The solar estimate counts the whole day | Start at the time when the size was saved |
| B-12 | Society | Wizard, rooms | Add a unit of the type Common area | Rooms such as pump room, stairs, gate | Bedroom, Bathroom and so on | Low | `c-society` | Room buttons do not depend on the unit's type | Own buttons for common areas |

**Status, 26 December.** Eleven are fixed in commit 8c92fc6; B-5 was a mistake of this test and is withdrawn. `tests/Integration/WalkthroughFindingsTest.php` and `tests/browser/walkthrough-findings.mjs` check them.

| ID | What the app does now |
|---|---|
| B-1 | Rooftop solar shows on every way into the tab |
| B-2 | The page says that a home needs a second room, before and after the change. The plan becomes Home when the room is added |
| B-3 | The old and the new price are named before the change, and that past months use the new one too |
| B-4 | The safety-critical devices that will be switched off are named before, and listed again when they come back |
| B-5 | Withdrawn: the page was right. The live UIU charger resumes at 20:00 (checked in Live activity on 26 December, 01:46). Only the small seed building of the local copy waits until 23:00, because its peak limit is 6 kW; the live one has 60 kW |
| B-6 | The floor's name is accepted, and offered as a list |
| B-7 | A new room starts with the type that most rooms of the place have: Home room in a home |
| B-8 | A home or flat without hours of its own uses 06:00 to 23:00 |
| B-9 | The box is ticked for a new fridge, freezer or water pump, and can be unticked |
| B-10 | "light" and "lamp" find every bulb |
| B-11 | The reports estimate solar from the moment the size was entered (migration 043). Places that had solar before keep their reports |
| B-12 | A common area offers a corridor, stairs, a lobby, a gate, a pump room and more |

**Open question.** The test account was signed out by itself at about 23:27 on 25 December, two minutes after its approval. It did not happen again in more than an hour. The cause was not found. An action by a manager on the account, such as Deactivate and Reactivate, would explain it; nobody has confirmed one.

## 3. Plan changes

| Step | Kept | Changed | Lost |
|---|---|---|---|
| Room to Home (by adding rooms) | Devices, states, schedules, hours, QR code, history | The plan becomes Home with the second room | Nothing |
| Home to Floor | Everything | Price 8.00 to 13.82, at the peak 18.43; the month is priced again (B-3) | Nothing |
| Floor to Building | Everything | 8 rooms and 40 devices were added in one step; the new devices start switched off | Nothing |
| Building to Floor, then Room | Devices, schedules, solar, history, all hidden | 14 of 15 rooms set aside and switched off, a safety-critical server too (B-4). The month went from 0.93 to 0.90 kWh, because reports leave out set-aside rooms (intended, CR-005) | Nothing |
| Room to Building | 15 rooms, 60 devices, 3 schedules and the solar panels came back | Set-aside devices stay off | Nothing |

## 4. Numbers

| What | Shown | Recomputed | Difference |
|---|---|---|---|
| Wizard, ceiling fan, 75 W for 8 h | 0.6 kWh a day | 0.075 × 8 = 0.600 | 0 |
| Wizard, laptop, 0.3 A for 5 h | 66 W, 0.33 kWh | 220 × 0.3 = 66; × 5 h = 0.330 | 0 |
| Wizard, whole room | 9.87 kWh a day | fan 75 W × 12 h, 2 lamps 20 W × 6 h, laptop 0.33, AC 1,400 W × 6 h: 0.90 + 0.24 + 0.33 + 8.40 = 9.87 | 0 |
| Wizard, monthly bill | BDT 2,369 | 9.87 × 30 × 8.00 = 2,368.8 | 0 after rounding |
| AC, 1,400 W for 27 minutes | 0.63 kWh | 1.4 × 27 / 60 = 0.630 | 0 |
| Home, month so far | BDT 6.10 | 0.763 × 8.00 = 6.104 | 0 after rounding |
| Reports page and CSV file | 0.763 kWh in both | the rows of the CSV added up | 0 |
| UIU weekday, saving (local) | 43.21 kWh, 25.73 kg, BDT 615.65 | the figures the project publishes | 0 |

CO2 on the reports uses 0.55 kg per kWh: 1.30 kWh gives 0.715, shown as 0.71.

## 5. Confusing or inconsistent

- For one room the wizard's steps are numbered 1, 2, 4 and 5; step 3 is skipped.
- A room where nobody ever checked in has the badge **Empty**, but the rules do not treat it as empty.
- The message after saving a schedule can read "It switches on on Sunday".
- The wizard prices a mosque at BDT 15.36, the app at 13.82 and 18.43. Both are real prices of the same customer class (one flat, one by the hour), but nothing says so.
- After going from a home to an office building the place can still be called "Rafi's room". Nothing suggests a new name.
- "Zone" and "room" mean the same; the rules say zone, the pages say room.

## 6. Wrong or outdated sentences

In `docs/user-manual.md` (now `docs/archive/user-manual-2026-12-19/user-manual.md`):

| Section | Now | Correct |
|---|---|---|
| 4.4 | "Who can change schedules. The Super Admin, and the person who set up the device's place (section 3.4). On the UIU campus, only the Super Admin." | "Who can change schedules. Only the owner of the place: the person who set it up, or the UIU account for the UIU campus." |
| 4.7 | "Who can answer. On the UIU campus, the Super Admin and admins/operators. In a place a user set up, that user and the Super Admin." | "Who can answer. Only the owner of the place. On the UIU campus that is the UIU account." |
| Planner | "For the Super Admin it then shows **Turn these rules on**." | "For the UIU account it then shows **Turn these rules on**." |
| 3.2 | "### 3.2 Log in", and "with Log in boxed" under the picture | "Sign in", the word on the page |
| 3.6, step 3 | The list of categories has no Heater | Add **Heater** |
| Pictures | Taken on 19 December; about ten are commented out as missing | Use the pictures in `pictures-v2/` |

In `README.md`:

| Part | Now | Correct |
|---|---|---|
| Devices in your own site | "any admin in the default site, only the creator and the Super Admin in another site" | "only the owner of the place; the Super Admin and Admins are refused" (the README says so itself under Roles) |
| After hours, Answers | "For a device on the UIU campus, anyone who sees alerts (Super Admin ...)" | "Only the owner of the place answers" |

## 7. Improvements, best first

Numbers 1 to 7 were done on 26 December (section 2). Numbers 8 and 9 are open.

| # | Improvement | Impact | Effort |
|---|---|---|---|
| 1 | Say the new price before a plan change (B-3) | High | Small |
| 2 | Show Rooftop solar on every way into the tab (B-1) | High | Small |
| 3 | Correct the 20:00 line on the home page (B-5) | Medium | Small |
| 4 | Warn before a safety-critical device is set aside (B-4) | High | Medium |
| 5 | Say "Add a second room first" when Home is chosen with one room (B-2) | Medium | Small |
| 6 | Longer default hours for homes (B-8) | Medium | Small |
| 7 | Start Add room with Home room and accept floor names (B-6, B-7) | Medium | Small |
| 8 | Suggest a new name when a place grows | Low | Small |
| 9 | Badge "Not checked in yet" in place of "Empty" for a new room | Low | Small |

## 8. Coverage

"Live" is the live site, "Local" the local copy.

| Part | Room | Home | Floor | Building | Flat | Office building | Society | Something else |
|---|---|---|---|---|---|---|---|---|
| Set-up | Live | Live, by adding rooms | Live, plan change | Live, fill the list | Live, sample | Live | Live | Live |
| Dashboard | Live | Live | Live | Live | Live | Live | Live | Live |
| Devices | Live | Live | Live | Live | Seen only | Seen only | Seen only | Live |
| Schedules | Live | Kept | Kept | Kept | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED |
| Empty rooms, QR | Live | Live | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | Live, caretakers |
| After hours | Live | Live | Live, question only | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED |
| Comfort, sensors | Seen only | Live | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED |
| Solar, energy flow | NOT TESTED | Live at night; daytime at UIU, Local | Kept | Kept | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED |
| Alerts, reports | Live | Live | Live | Live | In the totals | In the totals | In the totals | In the totals |

NOT TESTED here means: the feature uses the same page and code in every place, so it was tested once in full and not repeated.

**The 12 rules.** Seen working live in the new account: lights off, AC off, lights on and AC back on. Seen locally in the UIU day: pause chargers, raise setpoint, resume chargers and restore setpoint. NOT SEEN: keep the peak under the limit (only its effect, the charger waiting until 23:00), start delayed loads, AC on in a hot room, and chargers on surplus solar. The UIU weekday does not reach their conditions.

**Accounts.** Live: sign-up, too short password, waiting for approval, sign-in, reports of a problem. Local: approve, reject, deactivate, make admin, reset link, answer a report, message, sign-in code with a wrong code and a recovery code, the delete dialog (cancelled). NOT TESTED: really deleting an account, the exam week and holiday days.

**Other.** 390 px and the dark theme on 7 pages without sideways scrolling; the same room changed in two windows (the second one is refused with a clear message); a new QR code stops the old one; the limit of 36 rooms on a floor and 30 floors.

**The two changes of 26 December, live:** one box for an appliance, and a Name box only for Other appliance; a schedule with two times (see below); a second working time in the form, not saved.

**A schedule with two times, live on 26 December.** A laptop had 00:38 to 00:41 and 00:43 to 00:45. Live activity shows on 00:38, off 00:41, on 00:43 and off 00:45. Then the schedule was paused ("It is paused, so it does nothing yet.") and deleted.

**After hours, live.** The same laptop was ticked under "Switch off if nobody answers" with a wait of 1 minute. It had been switched by hand, so it kept its 60 minutes and went off at 00:25, as the page had said.

**The manual.** The Quick start was followed word for word on the live wizard, without saving. A reader who did not know EcoSync answered six questions from the PDF alone; the steps they found hard or wrong were corrected.

## 9. What is on the live site now

One account, "Rafi Ahmed", with five places: Rafi's room (15 rooms, 60 devices), Sample flat, Baitul Aman Mosque, Green View Society and Rahman Tower, and a monthly budget of BDT 1,500. Both sensor keys are revoked.

**To remove it all:** sign in as the Super Admin, **Accounts**, **Delete** in the row of Rafi Ahmed, and type its email. That removes the places, rooms, devices and history with it. Keep it until after the show if you want to show a user's own place.
