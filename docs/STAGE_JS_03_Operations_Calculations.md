# Stage JS-03 — Farm operations: calculation previews (JavaScript tests)

**What this stage adds:** `tests/js/operationsCalculations.test.js` (102 tests).
One shared test helper was extended (`tests/js/_pageHelpers.js`: the page's global `$page`
and `form.data()` are now available to tests). No application file was changed.

**Run it:** `npm test`, or `npx vitest run tests/js/operationsCalculations.test.js`.

## What is protected

| Screen | Methodology | What is checked |
|---|---|---|
| Feed / Rations | #16 RationNutritionalTotals | Cost = Σ qty × unit cost; dry matter = Σ qty × DM %; protein % = Σ(qty × CP %) ÷ Σ qty. Lines without feed, with zero / negative quantity or an unknown feed are ignored. Empty ration shows zeros. Add / remove lines, POST vs PUT, farm change clears lot. |
| Feed / Consumption | #17, #43 | Batch total rounded **row by row, half up** (like the server). Only stocked locations of this farm or the central store are offered. Cost is filled from the stock's average cost (WAC). Farm → lot → animals cascade, select all / clear, edit copies the record, save routes. |
| Health / CreateEdit | #14 | Cost = unit cost × dose to the piaster; follows the dose. Stock light (ok / low / insufficient / empty) with its boundaries. Withdrawal date = treatment date + 14 days (month, year and leap-year crossings), stops following once the user types their own, never overwrites an edited record. |
| Vaccinations | #18 | Cost per animal = stock cost × dose, to the piaster; single stocked location auto-selected; follows the dose. |
| Animals / CreateEdit | #12 | Mode A: price and freight per animal = total ÷ count. Mode B: price shared by weight = total × w ÷ Σw. Tag and RFID ranges, automatic tag prefix (`TAG/CO3/NOR/2026/06/`, or from the PO reference). Table keeps typed weights when the count changes. What is sent for Mode A, Mode B, purchase-order receipt and single animal (POST / PUT). |
| Sales / CreateEdit | #20 | Batch: price per kg = total ÷ Σ weight; head price = price per kg × weight; animals without weight are left out. When a total is typed, the leftover piaster goes on the last animal so the lines add up exactly. Per-kg entry rounds each head. Discount never makes a negative total. Individual lines, due date = sale date + terms (month / year / leap-year crossings). What is sent. |

## Hand-worked numbers used

| Case | Working | Result |
|---|---|---|
| Ration | 6 kg corn + 2 kg soy; cost 6×10 + 2×20 | 100 |
| | dry matter 5.28 + 1.80 | 7.08 kg |
| | protein 1.42 ÷ 8 × 100 | 17.75 % |
| Consumption | 1,234.5 kg × 3.333 = 4,114.5885 | 4,114.59 |
| | 1.005 per row, two rows | 1.01 + 1.01 = 2.02 |
| Health | 2.5 ml × 12.50 | 31.25 |
| | 3 ml × 7.333 = 21.999 | 22.00 |
| Vaccine | 2.5 ml × 12.34 | 30.85 |
| Animals | 90,000 ÷ 30 head | 3,000.00 |
| | 10,000 by weight 300 / 400 / 300 | 3,000 / 4,000 / 3,000 |
| Sales batch | 120,000 ÷ (400 + 350 + 250) = 120 per kg | 48,000 / 42,000 / 30,000 |
| | 118.75 per kg × 350 kg | 41,562.50 |
| | 1,000 over 3 × 100 kg | 333.33 + 333.33 + 333.34 |
| Sales line | 95.5 × 410.5 kg | 39,202.75 |
| Due date | 2026-01-31 + 30 days | 2026-03-02 |

## Safety check performed

Twelve deliberate mistakes were put into the application code one at a time and every one was caught (then the code was restored):
protein % not multiplied by 100, rows not rounded one by one, empty locations offered, medicine cost adding instead of multiplying, stock-light threshold changed, withdrawal period 10 days, vaccine cost adding, animal average multiplying, weight share ignoring weight, the sales piaster correction removed, negative sale total allowed, due date one day late.

## Findings to decide on (nothing was changed)

1. **(Resolved in Stage JS-04)** **Animals bulk price split could be one piaster short.** Splitting 1,000 over three equal animals sends 333.33 + 333.33 + 333.33 = 999.99. The Sales screen already fixes this by putting the leftover piaster on the last animal; the animal-receiving screen does not (Mode A and Mode B). Fixed in Stage JS-04 by copying the Sales approach; the test that recorded the old behaviour was updated with the fix.
2. **Automatic tag prefix uses the browser's time zone.** A date such as `2026-06-01` is read as midnight UTC, then the month is taken in local time. For users west of UTC this gives the previous month at month start. It does not affect Egypt (UTC+2); noted for completeness. Tests use mid-month dates so they pass in every time zone.

## Not covered here (next batches)

Remaining pages (inventory transactions, procurement forms, fixed assets, budget grid, reports, the plain list / card pages), then A&P Stage 2.
