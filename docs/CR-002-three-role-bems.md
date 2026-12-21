# Change request CR-002: three roles, and EcoSync as a BEMS

Date: 2026-12-22 · Status: **proposed by Mahadi, for team review** (not approved, nothing built)
Affects: the roles in the final report (§2.2, FR-01 to FR-03), `database/schema.sql` (`users`), the access checks in
`src/Services` and `public/api`, the Users page, the tests that check roles, the user manual

## The idea

EcoSync is a **BEMS** (building energy management system) for electricity: it shows where power goes and automates
its use, so a building uses less of it, at cleaner hours. Each level of a building gets the part it is responsible for:

| Role | Manages | In a real building |
|---|---|---|
| **Super Admin** | everything; all Admins and all Users | the platform owner (the team) |
| **Admin** | the buildings (places) given to them, and the Users in those buildings | a building or floor manager |
| **User** | their own devices and rooms only | a tenant, a flat owner, a teacher in a room |

## What the app does today

Checked on `main` and on the live app (https://ecosync.mahadihasantanmay.com), 22 December 2026.

- **Two roles**, set by `users.role ENUM('SUPER_ADMIN', 'ADMIN')` (`database/schema.sql:51`); the report calls the
  second one **Admin/Operator**. Every approved sign-up becomes an Admin/Operator. Only one Super Admin can exist.
- **Only the Super Admin manages accounts:** approve, deactivate and reactivate (`public/api/users.php:18`).
- **Seeing is not limited:** every approved user sees every place (report §10). **Changing** a place, its rooms,
  devices and schedules is limited to the user who created it and the Super Admin (`SiteService::canManage`,
  `src/Services/SiteService.php:37`).
- **The UIU pilot floor is shared:** any Admin/Operator can add rooms and devices there and switch its normal devices
  (`src/Services/DeviceToggleService.php:80`); only safety-critical devices and moving things in or out of it are kept
  for the Super Admin.
- **Super Admin only:** the simulation clock, the savings run, sensor keys and the Users page.

So the "user manages their own devices" half already exists for **changing** things. What is missing is a middle
role that manages other accounts, and limiting what each account can **see**.

## What would change

1. **A third role.** `users.role` becomes `ENUM('SUPER_ADMIN', 'ADMIN', 'USER')`; new sign-ups become `USER`.
2. **Who manages whom.** The Super Admin approves, deactivates and changes the role of anyone. An Admin approves and
   deactivates the Users of the buildings they manage, and nobody else. A User manages no accounts.
3. **Who manages which building.** A new table links a place to its Admins and Users:
   `site_members (site_id, user_id, member_role ENUM('ADMIN','USER'))`, unique on (site, user). The creator of a place
   becomes its first member.
4. **Seeing follows membership.** The dashboard, rooms, reports, alerts, Eco Board totals and the planner show a User
   only the places they belong to, and an Admin only the buildings they manage. The Super Admin sees everything, as
   today. This closes the gap in report §10.
5. **Changing follows membership.** `SiteService::canManage` checks membership instead of `created_by` alone. A User
   switches and edits only devices in their own rooms; an Admin, everything in their buildings except safety-critical
   devices.
6. **Rules and the clock** stay as they are: rules are building-wide automation (Super Admin, and the building's
   Admin for their buildings); the simulation clock stays Super Admin only.

### Access after the change

| Action | Super Admin | Admin | User |
|---|---|---|---|
| Approve / deactivate accounts | everyone | Users in their buildings | no |
| Make someone an Admin | yes | no | no |
| See places | all | their buildings | their own rooms/units |
| Add or change rooms and devices | all | their buildings | their own rooms |
| Switch a device | all, incl. safety-critical | their buildings, not safety-critical | their own devices, not safety-critical |
| Rules | all | their buildings | see only |
| Reports and savings | all | their buildings | their own rooms |
| Simulation clock, savings run, sensor keys | yes | no | no |

## Options

| Option | What it means | Effort | Risk | Monthly cost change |
|---|---|---|---|---|
| A. Keep two roles, rename the label | Show "Admin/Operator" as **User** on screen; no logic change | S (about 1 hour) | Low | none |
| B. Three roles, managing only | Add `USER` and let an Admin approve/deactivate Users; seeing stays as today | M (2-3 days) | Medium: every role check changes | none |
| C. Three roles with buildings (the full idea) | B plus `site_members` and limiting what each account sees | L (1-2 weeks) | High: touches about 30 app files and 20 test files, and the report's requirements | none |

**Recommended: A now, C after the course.** The viva is on 5 January 2027 and the report, manual and 82 test cases
describe two roles; changing the access model now would put graded, already-tested behaviour at risk. A is a label
change that answers the confusion ("why is a normal user called Admin?"). C is the right design for a real BEMS and is
already named as future work in report §10 ("a separate view for each tenant"); this CR is its plan.

## Data migration plan (option C)

1. **Backup:** export the database from cPanel phpMyAdmin (or `mysqldump`) before the migration; restore it once into
   a local copy to prove the file works.
2. **Move:** migration `019_three_roles.sql`:
   - add `USER` to the `role` enum; turn every existing `ADMIN` account except chosen managers into `USER`;
   - create `site_members`; add one row per place for its `created_by` user;
   - make the Super Admin's choices for building Admins (a short list the team agrees).
3. **Check:** user counts per role before and after; every place has at least one member; log in as one account of
   each role and run the main flow (dashboard, switch a device, a report).

## Rollback

Restore the backup from step 1 and deploy the previous upload zip. The old code ignores `site_members`, and `USER`
can be mapped back to `ADMIN` with one `UPDATE`, so data stays compatible until the first User-only feature is used.

## Updates in the same change (option C)

- [ ] Final report §2 roles table, FR-01 to FR-03, §10 future work
- [ ] User manual: one section per role
- [ ] `docs/testing/manual-test-cases.md`: role cases for all three roles, including refusals
- [ ] Tests: `tests/` cases that assume two roles; new ones for Admin-manages-Users and seeing by membership
- [ ] Users page: role column, "Make Admin", and Admins seeing only their buildings' Users
- [ ] README API notes for `users.php` and the place endpoints
- [ ] Jira: one story per numbered step above
