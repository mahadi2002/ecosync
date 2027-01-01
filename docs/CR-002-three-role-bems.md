# Change request CR-002: EcoSync as a BEMS, with accounts and Spaces kept apart

Date: 2026-12-22 · Status: **accounts and private Spaces built** (branch `feat/account-roles`); sharing a Space by
link, code or QR stays **proposed**

## Status (23 December 2026)

**Built now:**

- Account roles `SUPER_ADMIN`, `ADMIN`, `USER` (migration 021). Sign-up makes a User. The Super Admin adds an Admin
  by the email of an active User and removes one; an Admin manages User accounts only.
- The **Account panel** (`users.html`): Admins (Super Admin only), pending approvals (approve, reject), reported
  problems (reply, resolve, reopen), all accounts with search, recent account actions. A count on the Users link.
- **Report a problem** for Users (migration 022), and an audit trail of every account action (migration 023).
- **Private Spaces without sharing:** each place is seen and changed only by the account that created it. Every data
  endpoint filters by owner inside its query (`SpaceScope`): dashboard, rooms, devices, activity, alerts, energy flow,
  solar, reports, comfort, schedules, after-hours. The Super Admin and Admins get 403 on all of them.
- **The UIU Space:** the UIU campus site belongs to a UIU account (a User), made its owner once with
  `bin/assign-space-owner.php`. Its owner is the **building operator**: the building's clock and scenario day, the rules
  (which now act on the UIU Space only, the owner's decision), the Planner what-if, the savings run and sensor keys.
- Safety-critical devices: the owner of the device's Space switches them off and marks them.
- The demo account watches and switches the UIU Space without owning it.

**Built on 1 January 2027, simpler than proposed below:** sharing by code, link or QR code with two rights, "look" and
"look and switch devices" (`PlaceShareService`, `api/sharing.php`, `share.html`). The code has 12 letters (60 random bits),
works for 7 days and for 1, 5 or 50 people. The pages show one's own places or one shared place, never both added up.

**Still proposed:** membership with Owner, Manager, Operator and Viewer permissions; invitations by link, short code
or QR; room-limited members; per-Space rules; sensor keys for every owner; a public Eco Board per Space.
Revised the same day after Mahadi's answers: account roles manage accounts only, and each user's setup is a Space.
Affects: the roles in the final report (§2.2, FR-01 to FR-03), `database/schema.sql`, the access checks in
`src/Services` and `public/api`, sign-up, the Users page, the tests that check roles, the user manual

## The idea

EcoSync is a **BEMS** (building energy management system) for electricity: it shows where power goes and automates its
use, so a place uses less of it, at cleaner hours. Two things are kept apart:

1. **Accounts.** Who may use EcoSync at all. Managed by the Super Admin and Admins.
2. **Spaces.** A user's own setup: a home, a flat, an office, a shop, a floor, a whole building. Its data (rooms,
   appliances, readings, rules, reports) is **personal** and belongs to the people in that Space only.

### Account roles: they manage accounts, never a Space's data

| Account role | Manages | Sees |
|---|---|---|
| **Super Admin** | Admin and User accounts: approve, deactivate, reactivate, make or unmake an Admin | the account list (name, email, role, status, dates) |
| **Admin** | User accounts: approve, deactivate, reactivate | the account list for Users |
| **User** | their own appliances, in the Spaces they belong to | their own Spaces |

Neither the Super Admin nor an Admin can open a Space they are not a member of. Managing an account never shows its
data. (If the Super Admin also wants a Space of their own, they hold it as an ordinary member, like anyone else.)

### Spaces: set up at sign-up, shared by invitation

- **Every user sets up a Space** with the wizard (it already does this at first login, SCRUM-112), naming it whatever
  it is: "My flat", "Rahim's shop", "UIU Floor 3".
- **The owner shares it** with a **link, a short code or a QR code**. Each invitation carries the permission the new
  member gets, and can be limited to some rooms, set to expire, or limited to a number of uses.
- **What a member sees and does depends on their permission in that Space**, nothing else.

Proposed permission levels (the team may rename or merge them):

| In a Space | See dashboard, reports | Switch devices | Rooms, appliances, schedules | Rules, sensor keys | Invite, remove members |
|---|---|---|---|---|---|
| **Owner** | ✅ | ✅ (not safety-critical off) | ✅ | ✅ | ✅ |
| **Manager** | ✅ | ✅ (not safety-critical off) | ✅ | ✅ | invite Operators and Viewers |
| **Operator** | ✅ | ✅ (not safety-critical off) | — | — | — |
| **Viewer** | ✅ | — | — | — | — |

An invitation limited to rooms (for example one tenant's office in a building Space) gives that permission in those
rooms only; the member sees the Space's total use and carbon but not other rooms' details.

## What the app does today

Checked on `main` and on the live app, 22 December 2026.

- **Two roles**, `users.role ENUM('SUPER_ADMIN', 'ADMIN')` (`database/schema.sql:51`); every approved sign-up is an
  Admin/Operator (shown as "User" since PR #119). Only the Super Admin manages accounts (`public/api/users.php:18`).
- **The Super Admin sees and changes everything**, including every place's data: the opposite of the privacy rule above.
- **Every approved user sees every place** (report §10); **changing** a place is limited to its creator and the Super
  Admin (`SiteService::canManage`, `src/Services/SiteService.php:37`). There is no sharing and no permission level.
- **QR codes already exist, per room, for check-in** (`zones.qr_token`, `checkin.html`): the same idea can carry an
  invitation.
- **Shared, global parts:** one simulation clock, the savings run and sensor keys are Super Admin only; the Eco Board
  is public and shows the UIU pilot floor; the pilot floor is a shared place every user can switch.

## What would change

1. **Account roles** become `ENUM('SUPER_ADMIN', 'ADMIN', 'USER')`. New sign-ups are `USER`. Admins approve and
   deactivate Users; the Super Admin does that for everyone and makes Admins. The Users page shows accounts only.
2. **Spaces** are today's places (`sites`). A new table holds membership:
   `space_members (site_id, user_id, permission ENUM('OWNER','MANAGER','OPERATOR','VIEWER'), PRIMARY KEY (site_id, user_id))`,
   with an optional `space_member_rooms (site_id, user_id, zone_id)` for room-limited members.
3. **Invitations:** `space_invites (id, code_hash CHAR(64), site_id, permission, rooms JSON NULL, expires_at,
   uses_left, revoked_at, created_by)`. See "Joining a shared Space" below.
4. **Every data endpoint checks membership and permission** (dashboard, rooms, devices, toggle, schedules, rules,
   alerts, reports, savings, planner, sensor keys, comfort, solar). No role bypasses it, the Super Admin included.
5. **The shared parts move into Spaces:** the UIU pilot floor becomes a Space owned by the team; its simulation clock,
   savings run and sensor keys belong to its Owner and Managers; the Eco Board becomes a public page a Space's Owner
   can turn on for that Space.

## Joining a shared Space

A person first creates their own account, then adds the Space's security code, typed or scanned from its QR code.

**Steps.**
1. The new person creates an account (Sign in page, CR-004). It is not yet approved.
2. They enter the code, or scan the QR code and sign in when asked. An account waiting for approval can sign in only
   far enough to enter a code; it sees no other page or data. This changes FR-01, which refuses such a sign-in today.
3. A screen names the Space, who invited them, the permission and any room limit, with **Join** and **Cancel**.
4. On **Join** the account becomes active if it was waiting, the membership is added, and the Space's dashboard opens.
   A deactivated account cannot join.

**The code.**
- 128 random bits from `random_bytes(16)`, written as 26 characters (Crockford Base32, so no I, L, O or U), shown in
  groups for typing: `XXXXX-XXXXX-XXXXX-XXXXX-XXXXXX`. Case, spaces and hyphens are ignored.
- Only a hash is stored. The code and its QR are shown when the invitation is made; a lost one is replaced.
- The QR holds `join.html#code=…`. The part after `#` is not sent to the server, so it stays out of access logs.

**Limits.**
- Expiry: 7 days by default, 30 at most. Uses: 1 by default, 50 at most (a class or a team).
- Permission: Viewer by default, or Operator or Manager; never Owner. Optionally only some rooms. An Owner can invite
  with any of the three; a Manager with Operator or Viewer.
- Attempts are limited per account and per IP address, like sign-in. An unknown, expired, used-up and revoked code all
  get the same message.
- Revoking a code stops new joins at once. It does not remove people who already joined; the Owner removes those on
  the members page. The Owner sees each invitation's expiry, remaining uses and who joined with it.

**Not the room check-in QR.** The check-in QR (`zones.qr_token`, `checkin.html`) marks a room as in use. It needs no
account, is printed in the room and gives no access. An invitation QR needs an account, makes the person a member of
a Space, expires and can be revoked. The two pages must say which one they are.

## Options

| Option | What it means | Effort | Risk | Monthly cost change |
|---|---|---|---|---|
| A. Label only (done) | "Admin/Operator" shown as "User" (PR #119) | done | Low | none |
| B. Account roles only | Add `USER`; Admins approve and deactivate Users; the Super Admin makes Admins. Spaces unchanged | M (2-3 days) | Medium | none |
| C. Accounts + Spaces (the full idea) | B, plus Spaces, membership, invitations by link/code/QR, permission checks on every endpoint, privacy from the account roles | L (2-3 weeks) | High: about 30 app files and 20 test files, the report's requirements and 82 test cases | none |

**Recommended: C, built after the viva (5 January 2027), with B possible before it if the team wants Admins sooner.**
The show, the viva and the graded test cases rest on the two-role model; C changes who may see what everywhere.
C is the right design for a real BEMS: it is the "separate view for each tenant" named as future work in report §10,
taken further, with privacy from the platform's own admins.

## Decided

- **Joining by invitation counts as approval** (Mahadi, 22 Dec 2026). A new person first creates their own account,
  then enters a valid code or scans its QR; the account is then active and lands in that Space with the invitation's
  permission. Someone without an invitation (setting up their own Space) still waits for an Admin or the Super Admin.
  An Admin can still deactivate any User account later.

## Questions for the team

1. **Permission levels:** are Owner, Manager, Operator and Viewer the right four, or should the owner tick separate
   permissions per member?
2. **Safety-critical devices:** today only the Super Admin may switch one off. In a private Space, should the Owner
   decide that instead (the Super Admin no longer sees the Space)?
3. **The UIU pilot floor:** which account owns it, and who are its Managers for the demo?

## Data migration plan (option C)

1. **Backup:** export the database from cPanel phpMyAdmin before the migration; restore it once into a local copy to
   prove the file works.
2. **Move:** a new migration, `NNN_spaces.sql`, with the next free number (019 is taken by CR-003):
   - add `USER` to `users.role`; every existing `ADMIN` account becomes `USER` unless the team names it an Admin;
   - create `space_members`, `space_member_rooms` and `space_invites`;
   - for every place, its `created_by` becomes its Owner; the UIU pilot floor gets the Owner and Managers from
     question 3.
3. **Check:** accounts per role before and after; every Space has exactly one Owner; log in as one account of each
   role and one member of each permission, and run the main flow (dashboard, switch a device, a report); confirm the
   Super Admin gets 403 on a Space they are not in.

## Rollback

Restore the backup from step 1 and deploy the previous upload zip. Until a new-only feature is used, the old code
ignores the new tables, and `USER` maps back to `ADMIN` with one `UPDATE`.

## Updates in the same change (option C)

- [ ] Final report §2 roles, FR-01 to FR-03, a new FR for Spaces and invitations, §10 future work
- [ ] User manual: accounts (Super Admin, Admin) and Spaces (Owner, Manager, Operator, Viewer), inviting by QR
- [ ] `docs/testing/manual-test-cases.md`: account cases and a permission matrix for Spaces, including refusals
- [ ] Tests: cases that assume two roles; new ones for membership, invitations and "no bypass for the Super Admin"
- [ ] Users page (accounts only), a Space members page, a join page
- [ ] README API notes
- [ ] Jira: one story per numbered step in "What would change"
