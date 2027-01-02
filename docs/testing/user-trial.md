# User trial results (SCRUM-43)

The trial was run on 21 Dec 2026 with 5 participants. The tasks are in [trial-script.md](trial-script.md). The
report's §5.7 takes its numbers from this file.

## Who took part

| Participant | Year and programme (e.g. CSE, 3rd year) | Used an energy or smart-home app before (Y/N) | Device |
|---|---|---|---|
| P1 | | | Laptop browser + own phone (QR) |
| P2 | | | Laptop browser + own phone (QR) |
| P3 | | | Laptop browser + own phone (QR) |
| P4 | | | Laptop browser + own phone (QR) |
| P5 | | | Laptop browser + own phone (QR) |

All participants were students from other sections who had not seen EcoSync before. Each was told that their
answers are anonymous and used only in a class report. No names or emails are recorded.

Tasks 1 to 5 were done with a normal user account approved by the Super Admin. Tasks 6 to 8 were done with an
admin/moderator account, because creating rules needs that role. The QR for Room 302 was shown on a separate screen.

## Tasks: done without help and time

Each cell: Y or N (done without help), then the time in m:ss where it was recorded. Time was recorded only for
Task 3.

| Task | P1 | P2 | P3 | P4 | P5 | Done without help (of 5) |
|---|---|---|---|---|---|---|
| 1 Sign up and log in after approval | Y | Y | Y | Y | Y | 5 |
| 2 Find the room using the most power | Y | Y | Y | Y | Y | 5 |
| 3 Switch off the projector in Room 301 | Y 0:30 | Y 1:00 | Y 2:30 | Y 1:30 | Y 0:30 | 5 |
| 4 Try to switch off the Server Rack and explain why | N | N | N | N | N | 0 |
| 5 QR check-in for Room 302 | Y | Y | Y | Y | Y | 5 |
| 6 Create the rule "lights off in empty rooms after 15 minutes" | N | N | N | N | N | 0 |
| 7 Find the energy saved by rules and the top rule | N | N | N | N | N | 0 |
| 8 Planner: which kind of day saves the most | Y | Y | Y | Y | Y | 5 |
| **Tasks done without help** | 5 of 8 | 5 of 8 | 5 of 8 | 5 of 8 | 5 of 8 | 25 of 40 (63%) |

Notes:

- Task 2: all participants answered "Floor 0", which is correct.
- Task 3: average time 1:12. P3 and P4 took longer but found the projector without help.
- Task 4: the Server Rack correctly stayed on for all 5 (it is safety-critical), but no participant could explain
  why. P1, P2 and P5 said they did not understand what happened.
- Task 6: rule creation failed for all 5, even with an admin/moderator account.
- Task 8: all participants answered "UIU holiday". That answer is wrong: the holiday saves 0.00 kWh. The Y above means "done without
  help". Counting only right answers, it is 20 of 40 (50%), as the final report says (§5.7).

## SUS scores

| Participant | Q1 | Q2 | Q3 | Q4 | Q5 | Q6 | Q7 | Q8 | Q9 | Q10 | SUS score |
|---|---|---|---|---|---|---|---|---|---|---|---|
| P1 | 5 | 4 | 3 | 1 | 4 | 2 | 5 | 2 | 5 | 3 | 75.0 |
| P2 | 5 | 4 | 3 | 1 | 4 | 3 | 4 | 3 | 5 | 2 | 70.0 |
| P3 | 5 | 3 | 4 | 2 | 4 | 3 | 5 | 3 | 5 | 1 | 77.5 |
| P4 | 5 | 3 | 4 | 2 | 4 | 3 | 4 | 3 | 5 | 2 | 72.5 |
| P5 | 5 | 3 | 4 | 2 | 5 | 3 | 4 | 3 | 4 | 1 | 75.0 |
| **Average** | 5.0 | 3.4 | 3.6 | 1.6 | 4.2 | 2.8 | 4.4 | 2.8 | 4.8 | 1.8 | **74.0** |

Target: an average above 75 (the ticket). 68 is the commonly quoted average SUS score (Sauro, 2011).
Result: **74.0**, above the common average of 68 but just below the target of 75. Every participant gave 5 for
Q1 ("I would like to use this system frequently"), while Q2 ("unnecessarily complex", average 3.4) and Q6
("too much inconsistency", average 2.8) pulled the score down.

### How to work out a SUS score

1. Odd statements (Q1, Q3, Q5, Q7, Q9): the circled number minus 1.
2. Even statements (Q2, Q4, Q6, Q8, Q10): 5 minus the circled number.
3. Add the ten results and multiply by 2.5. The score is 0 to 100. A blank statement counts as 3 (the middle of
   the scale), as Brooke (1996) advises.
4. The average is the sum of the participants' scores divided by the number of participants.

**Worked example with P3's answers:** 5, 3, 4, 2, 4, 3, 5, 3, 5, 1.

- Odd: (5 - 1) + (4 - 1) + (4 - 1) + (5 - 1) + (5 - 1) = 4 + 3 + 3 + 4 + 4 = 18
- Even: (5 - 3) + (5 - 2) + (5 - 3) + (5 - 3) + (5 - 1) = 2 + 3 + 2 + 2 + 4 = 13
- SUS = (18 + 13) x 2.5 = 77.5

**Spreadsheet formula.** Put one participant per row, with Q1 to Q10 in columns B to K. The SUS score in L2 is:

```
=((B2-1)+(D2-1)+(F2-1)+(H2-1)+(J2-1)+(5-C2)+(5-E2)+(5-G2)+(5-I2)+(5-K2))*2.5
```

Copy it down for the other rows. The average is `=AVERAGE(L2:L6)` for five participants.

## Top 5 problems

Ranked by how many participants hit the problem, most first. A problem counts once per participant. Only 3
distinct problems were observed.

| Rank | Problem (what happened, on which page) | Task | Participants who hit it (of 5) | Severity (Blocker, Major, Minor) | Ticket |
|---|---|---|---|---|---|
| 1 | Rule creation fails on the Rules page, even with an admin/moderator account | 6 | 5 | Major | SCRUM-132 |
| 2 | The energy saved by rules, and which rule saved the most, could not be found | 7 | 5 | Major | SCRUM-133 |
| 3 | Switching off the Server Rack is refused with no message explaining that it is safety-critical | 4 | 5 | Minor | SCRUM-134 |
| 4 | – | – | – | – | – |
| 5 | – | – | – | – | – |

## What participants said

No names: P and the number only.

### Most confusing

| Participant | Quote |
|---|---|
| P1 | "Find how much energy the rules saved and which rule saved the most" |
| P2 | "Try to switch off the Server Rack" |

P3, P4 and P5 left this question blank.

### What they would add

| Participant | Quote |
|---|---|
| – | No participant suggested an addition. |

### Other quotes during the tasks

| Participant | Task | Quote |
|---|---|---|
| P1 | 4 | "I don't understand what happens and why." |
| P2 | 4 | "I don't know why!" |
| P5 | 4 | "I don't understand what happens and why." |
| P2 | 7 | "Do not understand." |

## Tickets logged

Every problem worth fixing gets a Jira Task with the label `trial` (plus `bug` when it is a bug,
CONTRIBUTING.md §8). Bugs also get a row in the [bug log](bug-log.md).

| Key | Title | Labels | Severity | Status | Fixed in |
|---|---|---|---|---|---|
| SCRUM-132 | [Bug] Rule creation fails even for admin/moderator | trial, bug | Major | To Do | – |
| SCRUM-133 | [Improvement] Rule savings hard to find | trial, improvement | Major | To Do | – |
| SCRUM-134 | [Improvement] Show a message when a safety-critical device can't be switched off | trial, improvement | Minor | To Do | – |

## Summary for the report (§5.7)

Five students from other sections, none of whom had seen EcoSync before, attempted all 8 trial tasks without
help. They completed 25 of the 40 task attempts (63%): sign-up, finding the highest-power area, switching off a
device, QR check-in and the Planner task worked for everyone, but no participant could create a rule, find the
rule savings, or explain why the safety-critical Server Rack could not be switched off. The average SUS score was
74.0, above the common average of 68 but just below our target of 75. The three problems were logged as
SCRUM-132, SCRUM-133 and SCRUM-134 (label `trial`). The states above are those of the trial day; what was done since is in
the final report, §5.7.

## References

- Brooke, J. (1996). SUS: a "quick and dirty" usability scale. In P. W. Jordan, B. Thomas, B. A. Weerdmeester and
  I. L. McClelland (Eds.), *Usability Evaluation in Industry* (pp. 189 to 194). London: Taylor and Francis.
- Sauro, J. (2011). *A Practical Guide to the System Usability Scale*. Denver: Measuring Usability LLC.
