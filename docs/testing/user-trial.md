# User trial results (SCRUM-43)

**To fill after the trial (5 Jan 2027).** Every table below is empty on purpose. The tasks, the setup and the
questionnaire are in [trial-script.md](trial-script.md). The report's §5.7 takes its numbers from this file.

## Who took part

**To fill after the trial (5 Jan 2027).**

| Participant | Year and programme (e.g. CSE, 3rd year) | Used an energy or smart-home app before (Y/N) | Device |
|---|---|---|---|
| P1 | | | |
| P2 | | | |
| P3 | | | |
| P4 | | | |
| P5 | | | |

No names or emails are recorded. Add rows for P6 and more if needed.

## Tasks: done without help and time

**To fill after the trial (5 Jan 2027).** Each cell: Y or N (done without help), then the time in m:ss, for
example `Y 1:20`.

| Task | P1 | P2 | P3 | P4 | P5 | Done without help (of 5) |
|---|---|---|---|---|---|---|
| 1 Sign up | | | | | | |
| 2 Log in | | | | | | |
| 3 Set up the bedroom (wizard) | | | | | | |
| 4 Read the power in use | | | | | | |
| 5 Turn on the fan | | | | | | |
| 6 Schedule the bulb | | | | | | |
| 7 Read a rule | | | | | | |
| 8 QR check-in | | | | | | |
| 9 Keep the fan on until 21:00 | | | | | | |
| 10 Monthly cost | | | | | | |
| **Tasks done without help** | | | | | | |

## SUS scores

**To fill after the trial (5 Jan 2027).** Write the circled number (1 to 5) for each statement, then the score.

| Participant | Q1 | Q2 | Q3 | Q4 | Q5 | Q6 | Q7 | Q8 | Q9 | Q10 | SUS score |
|---|---|---|---|---|---|---|---|---|---|---|---|
| P1 | | | | | | | | | | | |
| P2 | | | | | | | | | | | |
| P3 | | | | | | | | | | | |
| P4 | | | | | | | | | | | |
| P5 | | | | | | | | | | | |
| **Average** | | | | | | | | | | | |

Target: an average above 75 (the ticket). 68 is the commonly quoted average SUS score (Sauro, 2011).
Result: **To fill after the trial (5 Jan 2027).**

### How to work out a SUS score

1. Odd statements (Q1, Q3, Q5, Q7, Q9): the circled number minus 1.
2. Even statements (Q2, Q4, Q6, Q8, Q10): 5 minus the circled number.
3. Add the ten results and multiply by 2.5. The score is 0 to 100. A blank statement counts as 3 (the middle of
   the scale), as Brooke (1996) advises.
4. The average is the sum of the participants' scores divided by the number of participants.

**Example only, with made-up answers (not trial data):** a participant circles 4, 2, 4, 1, 4, 2, 5, 2, 4, 2.

- Odd: (4 - 1) + (4 - 1) + (4 - 1) + (5 - 1) + (4 - 1) = 3 + 3 + 3 + 4 + 3 = 16
- Even: (5 - 2) + (5 - 1) + (5 - 2) + (5 - 2) + (5 - 2) = 3 + 4 + 3 + 3 + 3 = 16
- SUS = (16 + 16) x 2.5 = 80

**Spreadsheet formula.** Put one participant per row, with Q1 to Q10 in columns B to K. The SUS score in L2 is:

```
=((B2-1)+(D2-1)+(F2-1)+(H2-1)+(J2-1)+(5-C2)+(5-E2)+(5-G2)+(5-I2)+(5-K2))*2.5
```

Copy it down for the other rows. The average is `=AVERAGE(L2:L6)` for five participants.

## Top 5 problems

**To fill after the trial (5 Jan 2027).** Ranked by how many participants hit the problem, most first. A problem
counts once per participant.

| Rank | Problem (what happened, on which page) | Task | Participants who hit it (of 5) | Severity (Blocker, Major, Minor) | Ticket |
|---|---|---|---|---|---|
| 1 | | | | | |
| 2 | | | | | |
| 3 | | | | | |
| 4 | | | | | |
| 5 | | | | | |

## What participants said

**To fill after the trial (5 Jan 2027).** Their own words, from the results sheets and the two open questions.
No names: P and the number only.

### Most confusing

| Participant | Quote |
|---|---|
| | |

### What they would add

| Participant | Quote |
|---|---|
| | |

### Other quotes during the tasks

| Participant | Task | Quote |
|---|---|---|
| | | |

## Tickets logged

**To fill after the trial (5 Jan 2027).** Every problem worth fixing gets a Jira Task with the label `trial`
(plus `bug` when it is a bug, CONTRIBUTING.md §8). Bugs also get a row in the [bug log](bug-log.md).

| Key | Title | Labels | Severity | Status | Fixed in |
|---|---|---|---|---|---|
| | | | | | |

## Summary for the report (§5.7)

**To fill after the trial (5 Jan 2027).** Three to five sentences: how many took part, how many tasks were done
without help, the average SUS score against the target of 75, the main problems, and what was fixed.

## References

- Brooke, J. (1996). SUS: a "quick and dirty" usability scale. In P. W. Jordan, B. Thomas, B. A. Weerdmeester and
  I. L. McClelland (Eds.), *Usability Evaluation in Industry* (pp. 189 to 194). London: Taylor and Francis.
- Sauro, J. (2011). *A Practical Guide to the System Usability Scale*. Denver: Measuring Usability LLC.
