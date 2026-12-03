# STAGE JS-05 — Accounting pages (batch 3a)

**What this stage adds:** one new test file, `tests/js/accountingPages.test.js` — **111 tests**.
No application file was changed in this stage (the mutation checks edit the pages temporarily and put them back).

## What is protected

| Screen | What a mistake would cost | Tests |
|---|---|---|
| **Opening Balances** (methodology #21) | Wrong equity plug shown/posted; partner rows not summed; stock lines rounded differently from the server; date left outside the fiscal year | ~35 |
| **Budgets** (methodology #3) | Good result painted as bad (and the reverse); wrong rows after filtering; editing a closed year; a refused save losing what was typed; double click saving twice | ~33 |
| **Fixed Asset form** | Land depreciating; leaving Land keeping its "no depreciation"; wrong monthly charge preview | ~15 |
| **Fixed Asset page** | Wrong gain/loss on sale; % depreciated above 100 or dividing by zero; wrong month posted | ~14 |
| **Chart of Accounts** | Wrong locked digits when adding a sub-account (1100→`11`, 1110→`111`); wrong next code; wrong normal side per type | ~14 |

## Hand-worked examples (written beside the tests)

- Dr 1,000 − Cr 400 → plug **600** on the **credit** side; Dr 100 − Cr 300 → plug **−200** on the **debit** side.
- Customer rows 300 + 200.50 → **500.50**, and the typed account amount is ignored.
- Stock: 3 × 33.33 = **99.99**; two rows of 1 × 0.005 → **0.02** (each row rounded first, like the server).
- Straight-line preview: (120,000 − 12,000) ÷ 60 = **1,800.00**; 60,000 ÷ 36 = **1,666.67**.
- Sale: 80,000 vs book value 70,000 → **+10,000**; 55,000 → **−15,000**; scrapped → **−70,000**.
- Depreciated: 30,000 of 90,000 → **33%**; 60,000 → **67%**; above base → **100%**.
- Next account code under 1100 with children 1110 and 1130 → **1131**; first child of 1400 → **1401**.

## Mutation proof

21 deliberate breakages of the pages (sides swapped, rounding removed, status check removed, double-click guard removed, wrong total formula, wrong clamp, wrong next code, and so on). Two were first missed (date **after** year end; expense side); tests were added and both are now caught. All 21 are caught.

## Findings
None — every page behaved as its comments say.
Note (not a bug): `grandVariancePct` / `grandVarianceFlag` in Budgets/Index.vue are unused leftovers.

## How to run
`npm test` — expected now: **9 files, 422 tests passing**.
