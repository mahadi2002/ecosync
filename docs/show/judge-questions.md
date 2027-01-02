# 30 hard questions from the judges, with honest answers

For the project show on 18 January 2027. It goes with [the pitch](project-show-pitch.md). Every number here has a
source; the last table says where.

## How to answer

- **Short first.** Say the answer in one or two sentences, then stop. The judge asks if they want more.
- **Say the weak point yourself.** "It is a simulated day" sounds strong when you say it, and weak when a judge finds it.
- **One person answers.** The name after each question answers first. The others add nothing unless asked.
- **If you don't know:** "I don't know. I'll look it up and tell you before you leave." Never guess a number.
- **Show it** when you can. The screen is open anyway.

**Learn these five numbers:** 43 kWh (21%) in the best case · 5% if people are already careful · 249 kW needed, 2 h 27 min
with only what matters · BDT 11.32 per kWh, 15.72 in the evening · 13 devices in five zones behind the saving.

## Is it real?

**1. Is this only a simulation?** (Mahadi)
"The UIU building is, and the dashboard, the reports and the Eco Board say so. Its room numbers and class times come from UIU's public routines and from
us, who study there. The day and the watts are a model. Your own home is not simulated: it runs on the real clock, with the watts from the label or from a sensor."
- *If they push:* "We chose a simulated day because we can replay it exactly, with and without the rules. A real day never comes back."

**2. Have you ever switched a real device?** (Mahadi)
"Not a product on a wall yet. We tested the whole loop with a stand-in plug: the rule switches it off, and its power comes
back as a reading. A real plug is the next step."
- *If they push:* "This is a software project, and our faculty asked for the software only. The connection for a plug is in the code and
  tested with the stand-in, so a plug can be added without changing the rules."

**3. Can the live website switch a plug in my house?** (Rohana)
"Not today. It can receive readings from a sensor over the internet. To switch plugs, a small program has to run all the time,
and our shared hosting does not allow that. It needs a small server, and the set-up for it is already written."

**4. Does EcoSync know when the power goes?** (Mahadi)
"No. Somebody presses the button. It then knows what may go off, and for how long the battery lasts. Noticing the cut by
itself needs a meter or an inverter that reports it."

## The numbers

**5. Why should we believe 21%?** (Masud)
"Don't take it alone. It is the best case, against a floor where nobody switches anything off. Against careful people it is 5%.
Our report page shows both, because a real floor lies between them."
- *If they push:* "An American simulation study found 6 to 18% when the air conditioning follows the people. That is another building and another
  model, so it is only a rough comparison."

**6. Your pilot is thirteen devices. What about the whole building?** (Masud)
"We don't know, and we don't claim it. Only the pilot floor has readings for every device, so only that floor is counted.
The rest of the building shows that the software handles about 1,300 devices."

**7. Did you choose a day that suits you?** (Masud)
"We ran three kinds of day. A weekday saves 21%, an exam week 8%, because most rooms are busy until nine, and a holiday
nothing, because there is nothing left to switch off. All three are in the report."

**8. Where does most of the saving come from?** (Rohana)
"Air conditioners in empty rooms: 78% of it. Lights are 19%. It is the least exciting rule we have, and the most useful one."

**9. What does your certificate prove?** (Masud)
"That nobody changed the figures after EcoSync calculated them, not even us in our own database. It does not prove that they
were measured. The certificate says both."
- *Show it:* scan the QR code, change one number, press **Check again**.

**10. Is the grid carbon live?** (Rohana)
"The outdoor weather is live. The carbon value is not: a live value for Bangladesh costs money, and we found no public hourly
one. Our simulated day uses 550 grams per kWh, and 680 in the early evening. For the energy we save that is 595 on average,
inside the published yearly averages of 588 to 696."

## Why EcoSync?

**11. How is this different from a smart-plug app?** (Rohana)
"A plug app switches a plug. EcoSync decides with the whole place in view: is the room empty, is the sun up, what does this hour
cost, is this device safe to switch off. And it writes down why."

**12. Companies like Siemens already do this. Why you?** (Mahadi)
"They do much more, for large buildings. We start at one room, in a browser, without an installer. A student with a shared meter
is not their customer. For us that student is the first one."
- *If they know Home Assistant:* "It is excellent for one home and for people who like to set things up. It has no separate
  rooms for many owners, and no honest before-and-after report."

**13. Can't a simple timer do the same?** (Masud)
"Nearly, and we calculated it. A timer with a perfect closing time for every room reaches 86% of our saving. But somebody must
know that time for each room, every day. EcoSync reacts to the room, and it brings the lights back when people return."

**14. What is new here?** (Nushrat)
"Three things we did not find together in the products we compared: a power-cut plan that says what stays on and for how long, two honest savings with a
certificate anybody can check, and a fair split for rooms that share one meter, at the official Bangladesh prices."

## Safety and privacy

**15. What if a rule switches off something important?** (Rohana)
"It can't. A device marked safety-critical is never switched off by a rule or a schedule. Every change goes through one gate in
the code, and our tests run every line of it. Only the owner can do it by hand, after a question."

**16. Who can see when I'm at home?** (Nushrat)
"You, and the people you invite. Our own Admins manage accounts; the app refuses them your rooms. You can remove a guest at any
time, and delete your account and places; only a short log entry stays."
- *If you printed a door code:* "Whoever scans a room's door code also sees whether that room is in use."
- *If they push:* "Whoever runs the server could technically read the database, as with any website. We say what is stored on the
  privacy page."

**17. How did you test the security?** (Mahadi)
"Every request for a private place checks who you are and what you may see. In our own audit we tried 22 ways to reach another person's place, and
none worked. Nobody outside the team has tested it yet, and we would want that before a large launch."

## Can it grow?

**18. What does it cost, and how would you earn money?** (Mahadi)
"Today it is free and runs on ordinary web hosting. We have no paying customers and no price yet. Our idea: free for a room or
a home, paid for buildings that want sensors, set-up and support."
- *If they push:* "One room needs nothing but a phone and the watts on the labels. What the sensors for a building cost, we have
  not priced. We would measure one real floor first."

**19. Will it still work with ten thousand users?** (Mahadi)
"We have not tested that. What we did test is size: one place with about 1,300 devices. For many users at once we would move to a
bigger server and measure before we promise anything."

**20. Who did what, and what went wrong?** (Nushrat)
"Mahadi led the team and the architecture, Rohana built devices, rules and alerts, Masud the dashboard and reports, and I
tested and documented. In our first trial, five students scored it 74 out of 100, and none of them could create a rule, probably
because only one account was allowed to. Now every owner adds a rule with one press."
- *If they push:* "We also took a number down. We first counted car charging as saved, 31%. The car only left with less charge, so
  we removed it. That is how 31 became 21."

## What our test judges asked first

**21. Three rooms in use, but 200 kilowatts of computers are on. Why?** (Masud)
"People are counted in only five rooms of this simulated day. The other 168 rooms follow the class timetable: a lab with a
class has its computers on. The Eco Board says so under the number. We don't know how many people sit there, so we don't guess."

**22. Load-shedding starts, and every building here starts a generator. Where are the lift, the water pump and the
emergency lights?** (Mahadi)
"Not in our model. We have no lift, pump or generator in it, because we had no data for them. So two hours and twenty-seven
minutes is for the devices you see in the list, without sun and without a generator. With a lift it would be less. In a real
building the electrician fills that list first, and marks what must never go off."
- *If they push:* "Solar works in a cut only with an inverter made for it. And a battery is not used down to zero in practice,
  so our time is the upper end."

**23. I have one meter and no smart plugs. What does it do for me tonight?** (Rohana)
"It can't switch anything without a plug. Tonight it splits one meter's bill fairly, without an account. With an account you
type in your appliances, and it shows what each costs a month and warns you before you pass your budget."

**24. Which rule switches a computer off? And how do you know that a room is empty?** (Rohana)
"No rule switches computers off. The rules switch lights and ACs. Computers go off by hand, or in a power cut. We know that a
room is empty when somebody checks in and out with the QR code on the door, or when a sensor reports it. In this demo it
is the simulated day. We have not put a sensor in a real room yet."

**25. 21% is one good weekday. What is it for a whole month?** (Masud)
"We have no number for a month. One simulated weekday gives 5 to 21%, an exam day at most 8%, a holiday nothing. A month
needs a real floor with meters."

**26. In a power cut, do you switch off the computers of a class that is sitting there?** (Mahadi)
"Yes, unless the owner marked them. It goes by the kind of device, not by who is in the room: lights, fans, fridges and
safety devices stay, the rest goes. The owner changes that for each device, before the cut, with Keep it on or Let it go off."
- *If they push:* "The 100 kilowatts is our assumption for a battery of 200 kilowatt-hours. A real inverter has its own limit."

**27. Your server dies tonight. Who notices, and what is lost?** (Mahadi)
"Today a person has to notice. EcoSync emails us when its own clock or its backup stops, but a dead server sends no email. Every
night the database is copied on the same server, and before every release we download a full copy and restore it on a laptop as a
test. If the whole server is lost, we lose what came after the last download. A daily copy to another place is the next step."

**28. The planner says 228 kWh for "UIU building". Why don't you claim that?** (Masud)
"Because we guessed who is in most of those rooms. That day fills every other room hour by hour, to test the software with a
full building. Our claim stays with the five rooms of the pilot floor: 43 kilowatt-hours at best, about 8 against careful people."

## Two questions only the team can answer

**29. Which AI tools did you use, and for what?** (everybody)
[OWNER: fill in. Say it openly and the same way: which tools, for which work, and how you checked the result.]

**30. Explain this function.** (each member, one file)
Pick a file you can explain line by line, and write its name and your three sentences here.

| Member | File and function | What it does, why, and what happens when it fails |
|---|---|---|
| Mahadi | [OWNER: fill in] | [OWNER: fill in] |
| Masud | [OWNER: fill in] | [OWNER: fill in] |
| Rohana | [OWNER: fill in] | [OWNER: fill in] |
| Nushrat | [OWNER: fill in] | [OWNER: fill in] |

## If a question is unfair or strange

- **"So it doesn't really work."** "It works for the day we can prove, and we tell you where that ends. Which part would you like to see?"
- **"Why should you win?"** "Because the app you saw is online, you can open it on your own phone now, and we told you what it can't do yet."
- **A question about politics or the power company:** "We only know the official prices and the published figures. Those we can show you."

## Where the facts come from

| Question | Fact | Source |
|---|---|---|
| 1, 6 | Published rooms, modelled watts; about 1,300 devices; five zones and 13 devices counted | `docs/uiu-building.md`; report §6, §10 |
| 2, 3 | Stand-in plug on a local broker; switching needs a server of its own | `docs/real-devices.md`; report §10 |
| 5 | 43.21 kWh (21.1%) and 7.73 kWh (5.1%); studies 5.9% to 17.8% (PNNL-22072) | Report §6; `docs/research-figures.md` §4 |
| 7 | Exam week 18.31 kWh (8.0%), holiday 0.00 kWh | Report §6, table 15 |
| 8 | Rule 11: 33.8 of 43.2 kWh (78%); lights 8.4 kWh (19%) | Report §6, table 14 |
| 10 | 550 g/kWh, 680 from 17:00 to 20:00; 595 over the saved energy (25.73 kg / 43.21 kWh); 588 (2022, direct) and 696 (2025, lifecycle) published | `docs/research-figures.md` §1 |
| 12 | Siemens Desigo CC, Home Assistant | `docs/research-figures.md` §5 |
| 13 | Perfect timer 37.30 kWh, 86% | Report §6 |
| 15 | One gate for every change, 100% line coverage | NFR-03; report §5.2 |
| 17 | 22 tries against another person's place, 24 December | `docs/audit/2026-12-second-round.md` |
| 21 | 5 of 173 rooms have people data; 200.80 kW of computers at 14:45 | Eco Board, UIU weekday; `scenarios/uiu-weekday.csv` |
| 22 | No lift, pump, alarm or generator in the building's data | `database/uiu-building.sql` |
| 24, 26 | The twelve rules and their devices; what stays in a cut | Report §2.4; `src/Energy/PowerCut.php` |
| 25 | 21.1% and 5.1% on a weekday, 8.0% in exam week, 0 on a holiday | Report §6, table 15 |
| 28 | 228.38 kWh (44.6%) on the scenario "UIU building" | Planner on a local copy, 2 January 2027; `docs/uiu-building.md` |
| 27 | Nightly copies for 14 days on the server, full backups before a release | `docs/deploy-cpanel.md` |
| 20 | SUS 74.0, five students, no rule created by any of them; 31.1% until 24 December | Report §5.7, §6 |
