# EcoSync redesign and improvement handoff

Prepared 18 December 2026 for the EcoSync coding session (frontend: Masud). Updated the same day with the chosen design, now **Mono Yellow** with a modern style, plus light and dark themes, motion and live widgets (section 3).
Everything here comes from reading the live site and demo at https://ecosync.mahadihasantanmay.com/ on 18 December 2026, the open SCRUM issues on the Jira board (read only, nothing changed), and 13 similar products.

## Files in this folder

| File | What it is |
|---|---|
| `ecosync-redesign-handoff.md` | This brief. Section 3 is the design to build. |
| `ecosync-mono-yellow.css` | **Use this.** The Mono Yellow stylesheet: light and dark tokens, components, the modern-style classes (`.glass`, `.aurora`, `.mark`, `.logo-tile`) and animations. |
| `ecosync-mono-yellow-kit.html` | **Use this.** Working reference page for the CSS: colours, components, every live widget, the theme toggle and the "Try it" scenario widget in vanilla JS. Open it with the CSS file beside it. |
| `ecosync-landing-mono-yellow.dc-source.html` | The full landing page in Mono Yellow as design-canvas source (has `{{ }}` holes and `sc-for` loops). Layout and copy reference. |
| `ecosync-redesign-mockup.html` | Earlier landing page in the old green look. Structure and copy still hold; colours and shapes don't. |
| `ecosync-signin-mockup.html` | Sign-in screen (old look). |
| `ecosync-app-dashboard-mockup.html` | App dashboard in guest view with sidebar badges (old look). |
| `ecosync-roadmap-mockup.html` | Roadmap and project status page (old look). |
| `ecosync-redesign-mockup.dc-source.html` | Design-canvas source of the old landing page, showing where screenshots go. |

Online versions (open in a browser signed in to Masud's Claude account):
- Mockup: https://claude.ai/artifact/BguiQixCF4Qnjou8QpTP35
- Full research and ranked plan (Claude Doc): https://claude.ai/artifact/WUSUwipqftFs4oZuC4UxfG

## Ground rules for the update

- Do not invent numbers. Every figure in the mockup comes from the demo's Reports page. Anything in `[square brackets]` is a placeholder the team must fill with a real value.
- Keep the stack: PHP 8 layered backend, vanilla JS, MySQL, XAMPP. The site redesign is HTML, the Mono Yellow CSS and a little vanilla JS for the theme toggle and widgets; no framework needed.
- Every widget with made-up values carries a "Sample data" or "Illustrative" chip.
- Do not change Jira issues from this brief; it only maps work to existing keys.
- The user trial is 5 January 2027, so anything students should see must be in by 4 January. Final report is due 9 January 2027.

## 1. What is wrong today (page by page)

| Page | What a visitor sees | Problem |
|---|---|---|
| Home | One column of text: definition, problem, two bullet lists, team | No picture, no number. Says the 4 rules, alerts and Eco Board are "planned, not built yet" |
| How it works | Five steps, PHP/MySQL architecture in words, two diagram images, roles | Says rules are planned, names no data provider, no numeric carbon or solar thresholds |
| Live demo | Five links and four room links | No preview of screens; Eco Board not linked |
| Progress | 33 ticket headings, about 44 merges | Raw PR titles; the dashboard-and-zones merge appears three times under SCRUM-15, 16 and 18 |
| FAQ | Eight questions | "What is left to build?" still lists rules, alerts and Eco Board |
| Docs | Only the five-minute demo script | No report, slides, SRS or GitHub; internal "Things not to claim" notes are public |
| Footer | One line: course project, demo data only | No course code, GitHub, contact or data credits |

In the demo itself:
- Savings report: 14.62 kWh saved on the recorded day (170.33 kWh baseline vs 155.71 kWh automated) = about 8.6% less, 8.04 kg CO2, BDT 116.96. This is the headline result.
- Rules page: all four rules enabled, in priority order, 30-minute grace for lights. The table is empty for about 1 second while it loads (add a loading state).
- Alerts: 22 shown.
- Dashboard first impression: "Carbon saved today: -" and "Updated at 00:00" next to a banner that says "Last updated at 12:00". Open it on a finished run so nothing shows "-", and make the two timestamps agree.

## 2. Site structure (Masud's plan, refined 18 December)

The site becomes a product: a public landing page with the app behind it, not a progress log.

- **Landing page (public):** explains the project and leads with the result. Two buttons everywhere: **Try the demo** (primary) and **Sign in** (secondary).
- **Try the demo:** one click, no account. Opens the app in a read-only guest view with demo data and a banner: "Guest view. You're looking at demo data. Switches and rule edits are turned off." with a link to sign in.
- **Sign in:** for building staff only. No public sign-up; the Super Admin creates Admin Operator accounts. Footer of the form: "Just looking? Try the demo with no account. Students check in by scanning the QR code on the door."
- **QR check-in:** stays login-free, as it is now.
- **App:** sidebar with Dashboard, Devices and zones, Rules, Alerts, Reports, Eco Board, then an "On the way" group. Unfinished items show an In progress or Coming soon badge; Coming soon items can't be clicked (render as `aria-disabled` text, not links), so trial users never land on a broken page.
- **Status badges:** Live, In progress, Coming soon. Drive them from **one feature list** in the code that both the landing page and the app menu read, for example `features.json`:

```json
[
  {"id": "dashboard", "name": "Live dashboard", "status": "live"},
  {"id": "rules", "name": "Four automation rules", "status": "live"},
  {"id": "per_rule_savings", "name": "Savings per rule", "status": "in_progress"},
  {"id": "best_time", "name": "Best time to run", "status": "soon"}
]
```

  When a feature ships, change one value and both places update.
- **Roadmap and project status page:** done / in progress / upcoming columns. Linked from the footer only, never the main nav. Remove the link when the project is finished; the page can stay for the report.
- The statuses in the mockups follow the Sprint 4 to 6 roadmap; check each one against the code before publishing.

## 3. Visual direction: Mono Yellow, light and dark (chosen 18 December)

Masud compared nine palettes and picked **Mono Yellow**: near-black and zinc greys with one bright yellow accent, in a modern style (frosted header, soft glow behind the hero, pill buttons, rounded cards). This replaces the earlier Solar Warm pick. **Use no colours from the old mockup files** (the old green `#17804A`, `#0F5E35`, `#5FD38F`, or the Solar Warm amber `#B45309`, `#F59E0B`). Green and red stay only as meaning colours: carbon level and savings. The goal: a professional product site that explains the idea, not a progress page. The old mockup files keep the right **structure and copy**, not the right **look**.

### 3.1 Files to start from

- `ecosync-mono-yellow.css`: drop-in stylesheet. Light and dark tokens, buttons, cards, chips, status badges, segmented buttons, table, toggle, picture-slot style, the modern-style classes, every animation, and the reduced-motion rule. Put `class="eco"` and `data-theme="light"` on `<html>`.
- `ecosync-mono-yellow-kit.html`: working reference page (open next to the CSS file). Shows the swatches, components, every live widget as inline SVG, the theme toggle and the "Try it" scenario widget, all in vanilla JS. Copy markup from here.
- `ecosync-landing-mono-yellow.dc-source.html`: full landing page layout in Mono Yellow, top to bottom, written for the design canvas. Copy its sections, but replace `{{ ... }}` holes and `<sc-for>` / `<sc-if>` with plain HTML or the kit's JS. It was not checked in a browser.

### 3.2 Colour tokens and type

Fonts (Google Fonts): headings **Plus Jakarta Sans** 600/700/800 with tight tracking (`-0.025em`), body **Inter** 400–700, numbers and times **JetBrains Mono** 500. Big figures use the `.num` class.

| Token | Light | Dark | Use |
|---|---|---|---|
| `--bg` | `#FAFAFA` | `#0A0A0B` | Page |
| `--surface` / `--surface-2` / `--surface-3` | `#FFFFFF` / `#F4F4F5` / `#E4E4E7` | `#141416` / `#1C1C1F` / `#27272A` | Cards, insets, tracks |
| `--border` / `--border-strong` | `#E4E4E7` / `#D4D4D8` | `#27272A` / `#3F3F46` | Lines |
| `--text` / `--text-2` / `--text-3` | `#18181B` / `#52525B` / `#6B6B74` | `#FAFAFA` / `#D4D4D8` / `#A1A1AA` | Text |
| `--primary` / `--primary-hover` | `#FACC15` / `#EAB308` | `#FACC15` / `#FDE047` | Button fills, active nav pill, toggles on, logo tile |
| `--on-primary` | `#18181B` | `#18181B` | Text and icons on yellow |
| `--primary-soft` / `--primary-text` | `#FEF9C3` / `#713F12` | `#3A3108` / `#FDE047` | Tinted panels and the text on them |
| `--line` | `#A16207` | `#FACC15` | Chart lines, flow arrows, live dots |
| `--mark` | `#FACC15` | `#5C4A06` | Highlighter behind a key phrase (`.mark`) |
| `--grid` / `--grid-fill` / `--grid-soft` | `#3F3F46` / `#A1A1AA` / `#F4F4F5` | `#D4D4D8` / `#A1A1AA` / `#27272A` | Grid power (grey) |
| `--solar` / `--solar-fill` / `--solar-soft` | `#854D0E` / `#FACC15` / `#FEF9C3` | `#FDE047` / `#FACC15` / `#3A3108` | Solar |
| `--save` / `--save-soft` | `#27704A` / `#E2F2E8` | `#7BD3A0` / `#17322A` | Savings, CO2 avoided |
| `--low` / `--mid` / `--high` | `#27704A` / `#9A5B0A` / `#B3383B` | `#7BD3A0` / `#F2C06B` / `#F49A9A` | Carbon level (with `-soft` tints) |
| `--band` / `--band-text` / `--band-text-2` | `#18181B` / `#FAFAFA` / `#D4D4D8` | `#141416` / `#FAFAFA` / `#D4D4D8` | Dark call-to-action band, footer, app sidebar |
| `--a1` / `--a2` | `#FEF3C7` / `#E4E4E7` | `#3A3108` / `#1C1C1F` | The two blurred glow shapes behind the hero |

**The one rule for yellow:** bright yellow fails contrast as text, thin lines or small dots on a light background (about 1.5:1 on white). So in light mode yellow is only ever a **fill** (button, pill, tile, highlighter) with dark `--on-primary` text on it, and anything thin uses `--line` instead. In dark mode yellow works as text and lines too. Links are text colour with a 2px yellow underline; focus outlines use `--text`, not yellow. Every text pair in the table was checked at 4.5:1 or more (for example `#18181B` on `#FACC15` is about 12:1, `#6B6B74` on `#FAFAFA` is about 5:1, `#A16207` on `#FAFAFA` is about 4.7:1). Carbon level is never shown by colour alone: always write Low, Moderate or High next to it.

### 3.3 Modern style

- **Shapes**: buttons, chips, badges, segmented buttons, the theme toggle and the app's side-nav links are pills (`border-radius: 999px`). Cards are 22px, tables and inputs 12 to 14px. The logo sits on a 34px yellow tile (`.logo-tile`) with the leaf drawn in `--on-primary`.
- **Frosted header** (`.glass`): sticky header and the stat strip are semi-transparent with a 14px backdrop blur, so the page shows through softly as it scrolls.
- **Soft glow** (`.aurora`): the hero (and the sign-in page) has two large blurred shapes in `--a1` and `--a2` that drift slowly. It replaces the old dot grid.
- **Highlighter** (`.mark`): wrap one key phrase in the hero H1 ("cleaner grid") so it reads like a marker stroke.
- **Eyebrow labels** are grey text with a short yellow bar before them.
- **App**: the active side-nav item is a yellow pill with dark text; toggles that are on are yellow with a dark knob.

### 3.4 Light and dark theme

- Toggle button in the header of every page (landing, sign in, app, roadmap), 44px round, sun icon in dark mode and moon icon in light mode, with `aria-label` "Switch to light theme" or "Switch to dark theme".
- First visit follows the device setting (`prefers-color-scheme`); after a click, save the choice in `localStorage` under `ecosync-theme`. Run the small script in the kit's `<head>` before paint so the page doesn't flash.
- Colours change through the tokens only. Don't hard-code hex values in page CSS. SVGs must set colours with `style="stroke: var(--line)"` (or `fill:`), because `var()` doesn't work in plain SVG attributes like `stroke="var(--line)"`.
- The Eco Board lobby screen should open in dark mode by default.

### 3.5 Motion (all in the CSS file)

| Class | Where | What it does |
|---|---|---|
| `.rise`, `.rise-2` … `.rise-4` | Hero text, stat strip, cards | Fade up on load, staggered |
| `.float` | Hero console card | Slow up-and-down drift |
| `.aurora` | Hero, sign-in background | Two blurred glow shapes drift over 16s |
| `.live-dot` | "Live" labels, occupied rooms | Pulse in `--line` |
| `.flow`, `.flow-slow` | Power flow lines, arrows between steps | Moving dashes |
| `.needle` | Carbon gauge | Needle swings in to the reading |
| `.grow-x` | Savings bars, simulation progress | Bars grow from zero |
| `.draw` | Forecast and carbon-today lines | Line draws in |
| `.feed-in` | Automation feed rows | Slide in one after another |
| `.lift` | Cards | Lift 3px on hover |
| `.spin-slow` | Sun outline in the CTA band | Very slow turn (hidden on phones) |

Keep motion calm: nothing loops faster than about 1.4s, and the `prefers-reduced-motion` rule turns all of it off, the glow included. When the page uses real scroll reveal, use `IntersectionObserver` to add `.rise` when a section enters view.

### 3.6 Live widgets

Every widget that shows made-up values carries a chip: **Sample data** (for example the rooms and feed) or **Illustrative** (for example a curve with no real numbers). In the real app, feed them from the API instead. Lines and arrows use `--line`; filled areas and bars may use `--primary`.

| Widget | Shows | Data source in the app |
|---|---|---|
| Carbon gauge | Semicircle low / moderate / high with a needle; label "550 g/kWh Moderate" | Electricity Maps reading already on the dashboard |
| Power flow | Grid and Solar → Floor (yellow box) → Rooms, moving dashes | Grid and solar share from the simulation step |
| Automation feed | Time, coloured dot, one line per action ("Lights off in Class 3, empty for 30 minutes") | Alerts and rule log |
| Rooms grid | 8 tiles, In use (amber outline, pulsing dot) or Empty | QR check-in table |
| Carbon today | Area line for the day with a dashed "now" line at the sim clock | Readings table |
| Best time to run | Forecast line with the cleanest window shaded | Coming soon (SCRUM-85, 89) |
| Savings bars | 170.33 vs 155.71 kWh (91.4% bar) | Reports page |
| Simulation clock | `12:00`, progress bar, 1x / 10x / 60x | Simulation controls |

### 3.7 Landing page, top to bottom

1. **Sticky frosted header**: logo tile, anchors (How it decides, Features, How it works, Results, Team and docs), theme toggle, **Sign in** (outline pill), **Try the demo** (yellow pill).
2. **Hero** on the soft glow: chip "Carbon-aware building management for a UIU campus floor" with a live dot; H1 "Lights off in empty rooms. Heavy loads wait for a cleaner grid." with "cleaner grid" highlighted; sub-line; buttons "Try the demo, no account needed" and "See how it decides"; small note that staff sign in with an account from their Super Admin and students check in by QR. Right side: the floating **live console** card (gauge, power flow, three feed rows, "Sample data" chip).
   Frosted stat strip under it: **8.6%** less energy, **14.62 kWh** saved, **8.04 kg** CO2 avoided, **BDT 116.96** off the bill, all "on one recorded weekday".
3. **The waste nobody sees**: three cards with tinted icon boxes (empty rooms lit and cooled, heavy loads at the dirtiest hour, nobody can see it).
4. **How EcoSync decides** (this is the part that explains the idea): "Sense, decide, act, show. Every 15 minutes." Four step cards joined by animated arrows in `--line`:
   - **Sense**: grid carbon from Electricity Maps, sun and weather from Open-Meteo, room check-ins from QR codes.
   - **Decide**: four rules in priority order; safety-critical devices never switched off; a manual change wins for an hour.
   - **Act**: lights off in empty rooms, EV chargers pause, AC eases up, delayed loads wait for the sun.
   - **Show**: dashboard, lobby Eco Board and savings report show what changed and what it saved.
   Under it, the **"Try it" scenario widget** from the kit: visitors set grid carbon (Low / Moderate / High), Class 3 (In use / Empty) and sunlight (Weak / Strong) and see what each device does and why, with a "3 rules acting" count. The logic follows the four rules as written; check the edge cases (for example high carbon and strong sun at the same time) against the real rule engine.
5. **Features** (tinted band): legend of the three badges, then a 3-column bento with a Live badge on each card: Live dashboard (wide, screenshot slot), Grid carbon banner (low / moderate / high mini banners), Four automation rules (numbered list), QR room check-in (phone frame slot plus QR icon), Savings report and alerts (mini bars), Eco Board (wide, screenshot slot), 24-hour simulation (clock and speed pills). Then the **On the way** row: Savings per rule and Lights back on when a room fills (In progress), Best time to run and What-if planner with zone leaderboard (Coming soon), as dashed cards.
6. **How it works**: Inputs → EcoSync server (PHP 8 API with rule engine, 15-minute clock, savings calculator, alerts, last-good-value cache; MySQL) → Screens, joined by animated arrows. Rules table with `[above ___ g/kWh]` and `[above ___ W/m²]`. Role cards: Super Admin, Admin Operator, anyone in the room.
7. **Results** (tinted band): animated bars 170.33 vs 155.71 kWh, three stat cards (14.62 kWh on the dark band in yellow, 8.04 kg CO2 in green, BDT 116.96), tests strip with `[___]` placeholders.
8. **How EcoSync compares**: same table as before, EcoSync column tinted `--primary-soft`.
9. **Team and docs**: four people with initials on yellow circles; six doc links as small cards with icons.
10. **CTA band** (`--band`) "Watch a day run in a minute" with Try the demo and Sign in, a slowly turning sun outline, and the footer inside the band (data credits, Roadmap and project status link, GitHub, `[Contact email]`).

### 3.8 App, sign-in and roadmap screens

- **App dashboard (guest view)**: dark sidebar on `--band` with the logo tile, the same nav and badges as before, and the active item as a yellow pill; theme toggle in the top bar; guest banner on `--primary-soft`. Layout: simulation clock with 1x / 10x / 60x and Play / Pause (guests can run the simulation), carbon banner, four KPI cards with the real figures, then a row with the carbon gauge, the carbon-today chart and the power flow, then the rooms grid next to the automation feed, then a devices table whose switches show as disabled `.tog` toggles with a lock icon in guest view, and the dashed Coming soon "Best time to run" card.
- **Sign in**: centred card on the soft glow, logo tile, theme toggle in the corner, "For building staff. Your Super Admin creates your account.", email and password fields (`.field`, focus border in text colour), yellow Sign in pill, then "Just looking? Try the demo with no account. Students check in by scanning the QR code on the door."
- **Roadmap and project status**: three columns (Done, In progress Sprint 4, Upcoming Sprints 5 and 6) as cards with the same badges, the dates (user trial 5 January 2027, final report 9 January 2027), and the note that it comes down when the project is finished. Footer link only.

### 3.9 Layout and responsiveness

- Content max width 1200px, 24px side padding, section padding 96px (64px on phones), card radius 22px, pill buttons, touch targets at least 44px.
- Breakpoints: at 760px hide the nav links (add a menu button), shrink the H1 to 40px, stack the hero and every multi-column row, and turn the features bento into one column.
- Tables scroll sideways inside an `overflow-x: auto` wrapper.
- `backdrop-filter` and `color-mix` work in current browsers; if a target browser lacks them, the header simply shows a solid `--bg`.

### Placeholders to fill with real values

- `[above ___ g/kWh]`: carbon threshold for delaying heavy loads
- `[above ___ W/m²]`: solar threshold for the solar rule
- `[Swap in the real cutoffs.]`: carbon banner bands
- Per-rule savings and test counts (`[___]`, `[Yes?]` cells)
- `[course code and term]`, `[supervisor]`, `[Contact email]`, GitHub URL, doc links

## 4. Ranked feature improvements (app)

Effort: S = a day or two for one person, M = up to a week, L = more than a week.

| # | Improvement | Borrowed from | Jira | Effort | Fits by 9 Jan |
|---|---|---|---|---|---|
| 1 | Make every rule act in the simulation and split savings per rule on Reports | Home Assistant per-device ranking | SCRUM-76, 77, 78 | M | Yes |
| 2 | Carbon forecast strip for the next 24 h with a "best time to run" marker | WhenToPlugIn, Electricity Maps forecasts | SCRUM-85, 89 | M | Yes |
| 3 | "Ready by" deadline for delayed heavy loads (a paused EV still finishes in time) | WattTime departure-time charging | new | S | Yes |
| 4 | Greenest-zone leaderboard on the Eco Board, ranked by % below each zone's baseline, with everyday equivalents | Campus Conservation Nationals, Earthright | SCRUM-86 | S | Yes |
| 5 | Comfort rules: lights and AC come back when a room fills; setpoint returns when carbon drops | Schneider resting state | SCRUM-77, 90 | S | Yes |
| 6 | What-if planner: pick rules and a scenario day, see savings without changing anything | WattTime worked examples | SCRUM-83, 84 | M | Yes, if started this week |
| 7 | Anomaly alerts: device on overnight, or drawing far above its usual | BuildingOS fault alerts | SCRUM-91 | M | Yes |
| 8 | Printable one-page weekly report | BuildingOS annual reports | SCRUM-92 | S | Yes |
| 9 | Energy flow view: grid and solar → zones → devices | Home Assistant Sankey card | new | M | Stretch |
| 10 | Sentence-style rule editor ("When ___, then ___, in ___") | (fills a gap) | SCRUM-79 | M | Stretch |
| 11 | Role views: operator, public lobby, one-screen management summary | Vitality audience dashboards | new | M | After deadline |
| 12 | Real-device proof of concept over MQTT | BEMOSS protocol adapters | SCRUM-93 | L | After deadline |
| 13 | Indoor comfort guardrail (temperature or CO2 limits rules may not cross) | Schneider study | new | L | After deadline |

## 5. Ranked site design and content improvements

| # | Improvement | Borrowed from | Effort |
|---|---|---|---|
| 1 | Correct the status on Home, How it works and FAQ: rules, alerts and Eco Board are built | (accuracy fix) | S, today |
| 2 | New home in Mono Yellow (section 3): one-line promise, the 8.6% / 14.62 kWh / 8.04 kg / BDT 117 result, dashboard screenshot, "Try the live demo" | Electricity Maps, Vitality heroes | M |
| 3 | A screenshot or short GIF for every feature, plus a phone frame for QR check-in | Earthright, Home Assistant | S |
| 4 | Results section: automation off vs on, savings per rule, how measured, test results | Campus Conservation Nationals | M |
| 5 | One architecture diagram (browser, PHP API, services, MySQL, Electricity Maps, Open-Meteo) and rule thresholds as numbers | (fills a gap) | S |
| 6 | Replace the Progress dump with a five-sprint timeline grouped by feature; drop repeated merges | (fills a gap) | S |
| 7 | Docs hub: final report, slides, poster, demo video, SRS, GitHub; move "Things not to claim" off the public page | Earthright downloads | S |
| 8 | Stats strip: devices, zones, rules, tests passing | Vitality stats bar | S |
| 9 | "How EcoSync compares" table for the competition entry | Electricity Maps case studies | M |
| 10 | Real footer: course, university, team, GitHub, contact, data credits | (fills a gap) | S |
| 11 | Demo first impression: open the Dashboard with a finished run so no figure shows "-" | (fills a gap) | S |
| 12 | Accessibility pass on the new pages (contrast, keyboard, headings) | ties to SCRUM-81 | S |

All twelve fit before 9 January.

## 6. Suggested order of work

1. **18–20 Dec**: fix stale status lines (site 1), take the screenshots (site 3), finish rules 1, 2 and 5 acting (feature 1, SCRUM-76 and 77).
2. **21–27 Dec**: new home and Features page from the mockup (site 2), per-rule savings on Reports (SCRUM-78), forecast strip and best time to run (feature 2), Eco Board leaderboard (feature 4).
3. **28 Dec–3 Jan**: what-if planner (feature 6), anomaly alerts (feature 7), Results section, architecture diagram, Progress timeline and Docs hub (site 4–7), comparison table (site 9).
4. **4 Jan**: freeze features; rehearse the demo on the new site.
5. **5–8 Jan**: user trial, bug fixes, printable weekly report if time allows (feature 8).
6. **9 Jan**: final report, reusing the Results section and comparison table.

## 7. Similar products studied (sources)

- Electricity Maps for smart homes: https://ww2.electricitymaps.com/solutions/smart-homes
- Samsung SmartThings with Electricity Maps: https://blog.smartthings.com/partner-spotlight/qa-smartthings-and-electricity-maps-on-optimizing-your-homes-carbon-footprint/
- WattTime load shifting: https://watttime.org/?p=1346
- National Grid WhenToPlugIn: https://nationalgrid.com/cop26/when-to-plug-in-app
- Home Assistant Energy dashboard: https://www.home-assistant.io/dashboards/energy/
- Delta Controls Earthright Dashboard: https://deltacontrols.com/products/earthright-dashboard
- Vitality energy kiosks: https://vitality.io/features/energy-kiosk
- Lucid BuildingOS: https://campustechnology.com/articles/2013/08/26/lucids-buildingos-unites-energy-data.aspx
- Campus Conservation Nationals: https://en.wikipedia.org/wiki/Campus_Conservation_Nationals
- Oberlin Environmental Dashboard: https://www2.oberlin.edu/home/2013/03/21/citywide-environmental-dashboard.html
- Schneider Electric occupancy study (150 Holborn): https://se.com/ww/en/about-us/newsroom/news/press-releases/new-study-finds-occupancy-based-control-and-automation-solutions-cut-office-energy-use-and-carbon-emissions-by-22-67cef1fa46ef95cdcb0cea53
- Cisco Spaces HVAC automation: https://spaces.cisco.com/?p=14094
- US DOE BEMOSS: https://www.energy.gov/node/852711

Pattern across the strongest showcase sites: open on one outcome with a number, show the product in a screenshot before explaining it, close with a single call to action.
