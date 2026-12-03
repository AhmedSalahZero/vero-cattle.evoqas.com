# Stage JS-07 — Procurement & Inventory screens (batch 3b-1)

File: `tests/js/operationsPages1.test.js` — 112 tests. Fixed "today" = 15 June 2026.

## What is protected
| Screen | Business rules checked |
|---|---|
| Purchase orders — list | Receipt bar % (cattle by head, inventory by quantity, capped at 100), bar colour, counters, filters/reset, confirm route per type, delete |
| Purchase order — form | Estimated value (head × weight × price), item total, due date = date + terms (year-end and leap-year safe), max head follows min head, lots follow farm, item cost/place auto-fill, save route per type and mode, locked after draft |
| Purchase order — page | Force close needs 10+ real characters (spaces ignored), route per type, progress, items subtotal, "receive" link opens the right item with the order attached |
| Item ledger | Receive from an order (payload, fixed cost kept, fiscal-year date error shown by the date), transfers (destination never equals source), reversal signs (receipt −, consumption +, no stock row → nothing), supplier fix, labels, Arabic |
| Inventory list / form / locations | Farm → locations, filters/reset, delete/toggle, unit presets by category, template fill, location grouping, edit uses PATCH |

## Quality check
8 deliberate code breakages (mutations) were all caught by the tests.

## Run
`npm test` — whole suite: 12 files, 753 tests.
