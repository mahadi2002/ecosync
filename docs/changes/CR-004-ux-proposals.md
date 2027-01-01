# Change request CR-004: sign-in page, joining a Space, and visual design

Date: 2026-12-22 · Status: **proposals for later work, for team review** (nothing here is approved; see §3 for the
first design pass)
Affects: `login.html`, `signup.html`, the sign-in scripts and tests, CR-002, the illustrations, animations and Eco Board

## 1. Sign in and sign up on one page

**Owner's idea:** sign in and sign up on one page.

**Today.** `login.html` has a split layout with a dark panel on one side and a light form on the other, and says "Log in".
`signup.html` is a separate, plain page.

**Proposal.** One page, `signin.html`.

- "Sign in" everywhere instead of "Log in", and "Sign out" instead of "Log out": headings, buttons, links, page
  titles, messages and the user manual.
- A single centred card with the brand mark above it, on one surface in the app's theme (light and dark). The split
  layout goes.
- A segmented toggle "Sign in | Create account" swaps the form in place. The address stays the same page, with
  `?mode=signup` for links and QR codes. Without it the page opens on "Sign in".
- The toggle is a tablist: two tabs with `aria-selected` and `aria-controls`, one tab panel each. Arrow keys move
  between the tabs; Enter, Space or a click selects one and moves focus to the first field of its form.
- Enter in a field submits the form. Errors appear inline, next to the field or above the button, and are announced.
- Each password field has a show/hide button with a name that says what it does.
- After sign-up the same card shows the "waiting for approval" message.
- What the two pages have today stays: the demo account button when the demo is on, the Role field while no Super
  Admin exists, and the signed-in view with **Sign out**.
- CSP-safe: no inline script or style.

**Migration.** `login.html` redirects to `signin.html`, and `signup.html` to `signin.html?mode=signup`, on the server,
so old links and printed QR codes keep working. Update the links in the landing page, check-in page and scripts, the
page metadata, the Selenium tests, the demo recorder and the user manual. The API endpoints keep their names.

**Acceptance criteria.**
1. Given `signin.html`, when it opens, then the Sign in form shows; with `?mode=signup` the Create account form shows.
2. Given either form, when the user selects the other tab, then the form changes without a page load and focus is on
   its first field.
3. Given a keyboard only, the user can choose a tab, fill in the form and submit it.
4. Given a wrong password or an invalid field, then the error is shown in the card and read by a screen reader.
5. Given a successful sign-up, then the card says the account waits for approval.
6. Given the old addresses, then both reach the new page in the right mode.
7. No content security policy violations, and no sideways scrolling at 390 px.

**Test plan.** A browser test for criteria 1 to 6 (both modes, sign in, sign up, wrong password, the redirects);
axe-core on both modes in light and dark, with and without an error shown; a keyboard pass and one screen reader pass
(NVDA or TalkBack); 390 px and 1280 px.

## 2. Joining a shared Space

**Owner's rule:** a new person first creates their own account, then enters the Space's security code or scans its QR
code to be added. A valid code or QR counts as approval.

The details (code format, expiry, permission, rate limit, revoking, what the joiner sees and how it differs from the
room check-in QR) are in [CR-002](CR-002-three-role-bems.md#joining-a-shared-space).

## 3. Illustrations, animation and the Eco Board

**Owner's feedback:** the current figures look amateur. The app should feel more welcoming, with more animation and
effects from the domain: breaker trips, power shortage and outage states, animated progress bars.

A first pass is being built on the branch `design/ecoboard-and-figures`. It is not merged.

**Principles.**
- Meaning over decoration: an animation explains something (flow direction, load, a change of state).
- Every animation is tied to a real state in the data. A breaker trip, shortage or outage effect is shown only when
  that state exists; the app records none of the three today, so each first needs a data source or a labelled scenario.
- Animate `transform` and `opacity` only. Progress bars grow with `scaleX`.
- A pause control for anything that moves on its own for more than 5 seconds (WCAG 2.2.2).
- With reduced motion requested, everything is still and nothing is lost.
- Animations pause when off screen or when the tab is hidden.
- No layout shift: space is reserved before anything arrives.
- Lively but calm: a few things move at once, the rest stay still.
- One consistent drawing style for all figures, in both themes, with text alternatives.

**The Eco Board.** Its purpose is a public lobby screen: a passer-by should understand it from a few metres away,
without signing in, and it shows no personal or device data. Candidate live public data for Dhaka:

| Data | Candidate source | Note |
|---|---|---|
| Air quality (PM2.5, US AQI) | Open-Meteo Air Quality API | Model data, not a sensor in the building |
| Weather and solar radiation | Open-Meteo | Already used by the app |
| Grid carbon intensity | Electricity Maps | Needs a paid key; without one the app shows an estimated sample value, which must stay labelled |

National supply and demand figures are not shown unless a verifiable public source is found.

**Acceptance criteria for a redesign.** Each moving element is listed with the state that drives it; the pause and
reduced-motion behaviour is tested; axe-core passes in both themes; layout shift is measured on a phone; every
external figure shows its source and time, or says it is not available.
