# Stage JS-09 — Remaining operations screens (batch 3b-3)

**Test file:** `tests/js/operationsPages3.test.js` — 209 tests, checked in four time zones
(Cairo, UTC, New York, Auckland).

## Screens covered
Tasks · Health list · Sales list · Sale page · Suppliers (list, form) · Customers (list, form) ·
Settings (breeds, item templates) · Companies (list, form) · Lots (list, form, page) ·
Farms (list, form, page) · Fixed assets list · Feed mixing (list, form, batch page) ·
Farm cost allocation (list, form, overhead types) · Dashboard.

## What the tests protect
- **Money and counters the user reads:** sales KPIs, gross margin %, dashboard bars and alert total, feed-mix cost and totals, labour variance, fixed-asset depreciation bars.
- **What each screen sends:** every save/delete/confirm goes to the right route with the right data, and does nothing when a required choice is missing.
- **Dates:** subscription countdowns, lot sale countdowns, task end dates and delays — all by whole days, so they do not shift between time zones.
- **Language:** English and Arabic wording for status labels, names with fallback.

## Real bugs found and fixed while writing these tests
1. **Sale page — Confirm** did not send the required revenue account, so confirming from that page failed. Now it asks for the account and sends it (server passes the list of accounts).
2. **Farm form** crashed for users who are not super admins (used the form before it existed).
3. **Tasks** — old error messages stayed when the window was reopened.
4. **Company form** — subscription "ends today" showed "1 days remaining" in Cairo.
5. **Sale page progress bar** — a part-paid sale showed no active step; it now shows "Confirmed".

## Observations (not changed)
- Farms list and Dashboard read the language from the user account rather than the language switch.
- Dashboard currency is fixed to EGP.

## Mutation check
Ten deliberate breakages of app code were tried; eight were caught, two are harmless
(a backup line already covered by the form default, and a one-spot template rename).
