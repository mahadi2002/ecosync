# User trial script (SCRUM-43)

The trial is on 5 January 2027, with 5 or more students who have not used EcoSync before. Nushrat runs it.
Part A is for the facilitator. Part B is the task sheet handed to each participant. Part C is the sheet the
facilitator fills in, and Part D is the questionnaire the participant fills in at the end. The results go in
[user-trial.md](user-trial.md), and from there into the report's §5.7.

Every button, page and message named here was checked against `main` on 20 December 2026. If a later merge
changes a label, change it here too before the trial.

## Part A: for the facilitator

### Setup (the morning of the trial)

1. **Lab laptop, fresh install of `main`.** Follow `docs/install-checklist.md`, "The night before", steps 1 to 6,
   with the **clean start** (`schema.sql` then `seed.sql`). The seed already holds every migration up to 018.
2. **Phones on the same Wi-Fi.** Run `ipconfig` and note the laptop's address (step 8 of the checklist). If the
   classroom Wi-Fi blocks phones, use the laptop's Mobile hotspot, as in "If something fails" in the checklist.
3. **QR code for Room 302.** Make it after the clean start, as in step 9 of the checklist, and print it or show it
   on a second screen. Check that a phone opens it and shows "Room 302". Do not tap the buttons.
4. **Your own Super Admin window.** On your own laptop or phone, on the same network, open
   `http://<laptop address>/ecosync/public/` and log in as the Super Admin from `docs/demo-script.md`
   (`superadmin@ecosync.local` / `EcoSync@2026`). You approve accounts and move the clock from here, so the
   participant's screen stays theirs.
5. **Park the clock at 17:45**, in your Super Admin window, on the Dashboard:
   - Click **Reset**, then OK.
   - Press F12, open the **Console** tab, paste this line and press Enter:
     ```js
     for (const m of [240, 240, 240, 240, 105]) await Api.post('api/simulation/control.php', { action: 'step', minutes: m });
     ```
   - Press F5. The Simulation panel shows **17:45:00 Paused**. Leave it paused.

   17:45 is inside working hours (09:00 to 18:00 by default), so no after-hours banner shows while the
   participant starts. Task 9 needs the clock after 18:00, and you move it there just before that task.
6. **Participant cards.** Print one card per participant with a made-up account, so no real name or email goes
   into the database: full name `Trial P1`, email `p1@trial.local`, password `Trial@2026` (P2, P3 and so on for
   the next ones).
7. **Participant window.** On the lab laptop, open a new private (incognito) window on
   `http://localhost/ecosync/public/signup.html`.
8. Notifications off, a stopwatch (a phone is fine), this sheet and a pen.

### Between two participants

1. Close the participant's private window, so their login is gone.
2. In phpMyAdmin, `ecosync` database, **SQL** tab, run:
   ```sql
   DELETE FROM occupancy_log WHERE source = 'QR';
   DELETE FROM login_attempts;
   ```
   The first line removes the check-in from task 8, which would otherwise come back after a Reset.
3. Park the clock at 17:45 again (setup step 5). Reset also closes the open after-hours alerts.
4. Open a new private window on the sign-up page (setup step 7).

Earlier participants' places stay in the database, and today every approved user sees every place on the
Dashboard. Do not delete them by hand. Tell the next participant only that "your place" is the one they make.

### Timing

About 15 minutes per participant: 1 minute for consent, about 10 minutes for the tasks, about 4 minutes for the
questionnaire and the two questions. Give each task at most 2 minutes (task 3: at most 4 minutes). When the time
is up, mark the task "not done", show the way if a later task needs it, and go on.

### The rule: watch, don't help

- Read each task aloud as it is written, then hand over the sheet. Do not point at the screen.
- Ask the participant to think aloud: "Say what you are looking for and what you expect to happen."
- If they ask "where is it?", answer: "What would you try?" Help only when the time is up.
- Do not say whether an answer is right while the task runs.
- Any help counts: if you said anything that led them to the answer, mark "done without help" as No.

### What to note for each task

In Part C, for each task:
- **Done without help:** Yes or No.
- **Time:** from the end of reading the task to the moment it is done, in minutes and seconds.
- **Where they hesitated:** the page or button where they stopped, went back or clicked the wrong thing.
- **Their words:** anything they said that shows confusion or surprise, written as they said it.

A problem that looks like a bug (an error message, a wrong number, a page that breaks) also gets a Jira Task
with the label `trial` (plus `bug` when it is a bug, as in CONTRIBUTING.md §8) and a row in the
[bug log](bug-log.md).

### Consent (read aloud before the first task)

> "Thank you for helping us. We are testing EcoSync, not you. If something is hard, that is our fault, and it is
> exactly what we want to find. I will give you some tasks and watch, but I will not help, so we can see where the
> app is unclear. Please think aloud as you go.
>
> Your answers are anonymous. We do not write down your name or email: you are 'P' and a number, and you use the
> made-up account on this card. What we note is used only in a report for our Software Engineering Lab course.
> You can stop at any time, and you don't have to give a reason. Is that all right?"

Go on only after a clear yes. If they say no, thank them and stop. Record no names or emails anywhere, not even
on the paper sheets: use P1, P2, P3 and so on.

### Preparing the tasks that need you

| Task | What you do first |
|---|---|
| 1 | Nothing. The participant window is on the sign-up page. |
| 2 | After task 1, in your Super Admin window: **Users**, then **Approve** on the participant's row (press F5 first if the row is not there). Tasks 2 to 10 all need this approval. |
| 5 | Nothing. If task 3 failed, the participant has no place: see the fallback below. |
| 8 | Hand over the phone (or let them use their own) and the printed Room 302 QR code. |
| 9 | Check that the participant's fan is ON (task 5). If it is not, switch it on from your Super Admin window: you can switch any device. Then, on your Dashboard, click **Step 15 min** twice, so the clock shows 18:15. Wait until the participant's page shows the banner "... still on after working hours" (it checks every minute), then read the task. |

**If task 3 failed.** When the 4 minutes are up, say: "Click Try with a sample flat, then go to the end and save
it." That gives them a place with fans and lights, so tasks 5, 6 and 9 still work. Task 3 is marked "not done".

### Changes from the ticket's task list

- **Ticket task 6, "create a rule: lights off after 15 minutes", is replaced.** Only the Super Admin can add or
  change rules: the Rules page hides **Add rule** for an Admin/Operator, and the rules API refuses their changes
  with 403 (manual case TC-22). A participant's new account is an Admin/Operator, so they could not do it. Task 7
  asks them to read a rule instead, which every user can do.
- **New tasks for the platform features added since the ticket was written:** task 3 (set up a place with the
  set-up wizard, finding two appliances in the catalogue), task 6 (a device schedule), task 9 (an after-hours
  alert answered with Keep on) and task 10 (the monthly summary).

## Part B: participant task sheet

*Hand this page to the participant. You may use any page in the app. Please think aloud.*

You are trying EcoSync, a website that helps people use less electricity at home, in an office or in a building.
Use the account on your card.

1. Create an account for yourself with the name, email and password on your card.
   *(Wait: the facilitator now approves your account.)*
2. Log in with the same email and password.
3. You want EcoSync to look after just your bedroom at home. Set it up, with a ceiling fan and an LED bulb in it.
   Find both appliances by typing their names, and save it.
4. How much power is being used right now, and how many devices are on? Tell the facilitator.
5. Turn on the ceiling fan in your bedroom.
6. You want the LED bulb in your bedroom to come on by itself every evening at dusk and go off at 23:00, every day
   of the week. Set that up.
7. EcoSync has rules that switch things off by themselves. How long must a room be empty before its lights are
   switched off? Tell the facilitator.
8. You have just walked into Room 302. Use the QR code and the phone to tell EcoSync that you are using the room.
   *(Wait: the facilitator moves the clock to the evening.)*
9. EcoSync tells you that something is still on after working hours. You want your ceiling fan to stay on until
   21:00. Tell EcoSync that.
10. Find how much the electricity cost for this whole month. Tell the facilitator the amount.

### Answer key (facilitator only, not on the participant's copy)

| Task | Done when |
|---|---|
| 1 | The sign-up page says "Account created. You can log in after a Super Admin approves it." |
| 2 | The **Set up a place** page opens ("What kind of place is it?"). If they clicked **Skip for now**, the Dashboard opens; that still counts for task 2, and for task 3 they can use **Set up a place** on the Dashboard. |
| 3 | They chose **Home** (or **Flat**) and **One room**, named the room, added the two appliances (typing in **Find an appliance**), and clicked **Save my place**. The page says "Your place is saved" and "... is saved with 1 room and 2 appliances". Whole home with one bedroom also counts. |
| 4 | They read the **Active load** card on the Dashboard: the watts or kW, and "N of M devices on". Any figure read from that card is right. |
| 5 | The fan's switch on the Dashboard is on, and the page says "Ceiling fan switched ON. Rules leave it alone until ..." (with the fan's own name if they changed it). |
| 6 | On the Dashboard, **Schedule** under the LED bulb; all seven days ticked; **Switch on** set to **At dusk**; **Switch off** **At a set time** 23:00; **Save schedule**. The bulb shows the badge "Scheduled: Every day, dusk to 23:00". |
| 7 | They found **Rules** and the rule "When a zone is empty for at least 30 minutes, then switch the lights off." Answer: 30 minutes. |
| 8 | The phone shows "Thank you. The room is marked as in use." after **I am using this room**. |
| 9 | They opened the banner (**Show them** or **Show it**), found their ceiling fan, typed 21:00 in **Keep on until** and clicked **Keep on**. The fan's line leaves the list. **Until tomorrow** or **Turn off** does not count. |
| 10 | **Reports**, then the **Monthly summary** link (or the **Monthly summary** button on the Weekly summary); they read **Electricity cost** for the current month. |

## Part C: results sheet (one per participant)

Participant: P__   Date: __________   Device: lab laptop / other: __________   Start time: ______

| Task | Done without help (Y/N) | Time (m:ss) | Where they hesitated | Their words |
|---|---|---|---|---|
| 1 Sign up | | | | |
| 2 Log in | | | | |
| 3 Set up the bedroom (wizard) | | | | |
| 4 Read the power in use | | | | |
| 5 Turn on the fan | | | | |
| 6 Schedule the bulb | | | | |
| 7 Read a rule | | | | |
| 8 QR check-in | | | | |
| 9 Keep the fan on until 21:00 | | | | |
| 10 Monthly cost | | | | |

Other notes (errors on screen, anything that broke): ______________________________________________

SUS answers (copy from Part D): Q1 __ Q2 __ Q3 __ Q4 __ Q5 __ Q6 __ Q7 __ Q8 __ Q9 __ Q10 __   SUS score: ____

## Part D: questionnaire (after the tasks)

*Hand this page to the participant.* For each statement, circle one number: 1 means you strongly disagree,
5 means you strongly agree. Give your first reaction; don't think about each one for long. If you can't answer a
statement, circle 3.

| # | Statement | Strongly disagree | | | | Strongly agree |
|---|---|---|---|---|---|---|
| 1 | I think that I would like to use this system frequently. | 1 | 2 | 3 | 4 | 5 |
| 2 | I found the system unnecessarily complex. | 1 | 2 | 3 | 4 | 5 |
| 3 | I thought the system was easy to use. | 1 | 2 | 3 | 4 | 5 |
| 4 | I think that I would need the support of a technical person to be able to use this system. | 1 | 2 | 3 | 4 | 5 |
| 5 | I found the various functions in this system were well integrated. | 1 | 2 | 3 | 4 | 5 |
| 6 | I thought there was too much inconsistency in this system. | 1 | 2 | 3 | 4 | 5 |
| 7 | I would imagine that most people would learn to use this system very quickly. | 1 | 2 | 3 | 4 | 5 |
| 8 | I found the system very cumbersome to use. | 1 | 2 | 3 | 4 | 5 |
| 9 | I felt very confident using the system. | 1 | 2 | 3 | 4 | 5 |
| 10 | I needed to learn a lot of things before I could get going with this system. | 1 | 2 | 3 | 4 | 5 |

**What was most confusing?**

______________________________________________________________________________

**What would you add?**

______________________________________________________________________________

### Scoring (facilitator only)

This is the System Usability Scale (SUS), with the ten statements word for word from Brooke (1996).

1. Odd statements (1, 3, 5, 7, 9): score = the circled number minus 1.
2. Even statements (2, 4, 6, 8, 10): score = 5 minus the circled number.
3. Add the ten scores (0 to 40) and multiply by 2.5. The SUS score is 0 to 100.

A SUS score is not a percentage. 68 is the commonly quoted average SUS score (Sauro, 2011). The team's target,
from the ticket, is an average above 75. A worked example and a spreadsheet formula are in
[user-trial.md](user-trial.md).

**References**

- Brooke, J. (1996). SUS: a "quick and dirty" usability scale. In P. W. Jordan, B. Thomas, B. A. Weerdmeester and
  I. L. McClelland (Eds.), *Usability Evaluation in Industry* (pp. 189 to 194). London: Taylor and Francis.
- Sauro, J. (2011). *A Practical Guide to the System Usability Scale*. Denver: Measuring Usability LLC.
