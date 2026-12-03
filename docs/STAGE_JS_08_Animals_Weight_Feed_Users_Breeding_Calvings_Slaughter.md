# Stage JS-08 — Animals, Weight, Feed Items, Users, Breeding, Calvings, Slaughter (batch 3b-2)

File: `tests/js/operationsPages2.test.js` — 158 tests. Fixed "today" = 15 June 2026.
Checked in four time zones (Cairo, UTC, New York, Auckland).

## What is protected
| Screen | Business rules checked |
|---|---|
| Animals register | Batches by purchase date (newest first, undated last), batch summary (heads, sexes, active, farms, lots, entry weight), only newest batch open, filters (350 ms wait, farm clears lot), delete, age label, words in English/Arabic |
| Animal page / Born-on-farm form | Latest weight, number format, edit permission; always saved as born-on-farm and active; lots follow farm; save route |
| Weight | Search by lot / session / recorder; daily-gain colours (0.7 and 1.2 limits); loading a lot's animals (newest answer wins); whole-lot entry (only typed weights sent, double-click guard, errors shown once); edit and delete |
| Feed items | Search in both languages, unit choices per type and automatic unit fix, save routes, number formats |
| Users | 350 ms search wait, seats bar (% and "at limit"), delete / activate; permission grid (rows, groups, templates, tick/clear all), seat limit blocks a new user, password strength levels, edit sent as PUT |
| Breeding | Expected calving = +283 days (leap-year safe), days-to-go words and colours, "due soon" counts only confirmed pregnancies 0–30 days, dam/sire lists by sex, form routes |
| Calvings | Counters by calf condition, difficulty words, dam = females / calf = any active animal, form routes |
| Slaughter | Dressing % while typing (#19: carcass > live shows nothing), grade and dressing colours at 55 / 48 / 42, totals, cascade farm → lot → animals, edit keeps saved animal, routes |

## Real bug found and fixed
**Breeding countdown** ("5d overdue", "in 5d", and its colour) was one day off when the browser
was in a US time zone (a date-only text was read as UTC, then as local). Fixed by using the page's
own whole-day helper (`dayNumber`). Cairo users were not affected.

## Quality check
Deliberate code breakages were all caught; one gap (older answer overwriting newer when picking lots
for whole-lot weighing) got its own test.

## Run
`npm test`
