# Stage JS-02 — Accounting forms: JavaScript tests

**What this stage adds:** one test file, `tests/js/accountingForms.test.js` (92 tests).
No application file was changed.

**Run it:** `npm test` (all JS tests) or `npx vitest run tests/js/accountingForms.test.js`.

## What is protected

These are the screens where a person types money and the screen works out
numbers *before* anything reaches the server. The server (bcmath) stays the
final judge; these tests protect what the user **sees** and what the screen **sends**.

| Screen | Methodology | What is checked |
|---|---|---|
| Journal Entry form | #1 JournalBalanceValidation | Balanced = difference of 0.005 or less, and something entered. Empty entry is not "balanced". 0.10 + 0.20 against 0.30 is balanced (no decimal drift). One piaster out is refused. |
| Journal Entry form | #24 ForeignCurrencyJournalLine | EGP = foreign amount × rate, rounded to the piaster, on the debit or credit side. Missing rate counts as 1. Picking a foreign account asks for today's rate; a slow, outdated answer is ignored. Clearing an account resets the line. |
| Journal Entry form | save flow | Draft sends `post_immediately = false`; Post opens only when balanced; edit uses PUT; system entries are read-only; never fewer than two lines. |
| AP and AR invoice forms | #25 InvoiceForeignCurrencyBalance | Starts EGP / rate 1. Foreign currency empties the rate then fills the stored one. No stored rate, or server offline: rate stays empty, no crash. Only the newest answer counts. A rate that is empty, zero, negative or not a number blocks saving. Edit uses PUT. |
| AR invoice form | display | 1,000 USD × 48.5 shows 48,500.00 EGP; EGP invoices show no conversion box; number format follows the language. |
| AP invoice form | PO rules | Switching away from "other" clears the expense account; open orders shown for the chosen supplier only. |
| Payments page | #46 MultiInvoicePaymentAllocation | Added invoice defaults to its full balance; no duplicates; category change empties the table; allocation total, difference and "balanced" flag; invoices in another currency are converted exactly as the server does (rows × invoice rate ÷ payment rate); "Exceeds balance" marker; bar turns green / amber. |
| Payments page | save rules | Date inside a fiscal year; bank name for bank methods; rate for foreign currency; allocations sent as numbers, or `null` when the category has no invoices; Arabic messages; close resets everything. |
| Payments page | account choices | Cash offers safes (14xx), other methods banks (15xx); sub-types per category; shareholder sub-type picks equity or liability accounts; Super Admin company change reloads invoices and empties the table. |

## Hand-worked numbers used

| Case | Working | Result |
|---|---|---|
| USD line | 1,000 × 48.55 | 48,550.00 |
| Rounding | 100.10 × 30.4567 = 3,048.71567 | 3,048.72 |
| Allocation | 600 + 400 against 1,000 | difference 0, balanced |
| One piaster off | 1,000.00 − 999.99 | 0.01, not balanced |
| USD invoice on EGP payment | 100 × 48 ÷ 1 | 4,800 |
| EGP row on USD payment | 5,000 × 1 ÷ 50 | 100 |
| Non-round conversion | 1,000 ÷ 48.5 | 20.6186 |

## Safety check performed

Eight deliberate mistakes were put into the application code one at a time; the tests caught every one, and the code was restored afterwards:
looser balance tolerance, empty entry counted as balanced, no rounding of the EGP amount, currency conversion the wrong way round, tolerance boundary moved, rate guard removed, outdated rate answer accepted, `[]` sent instead of `null`.

## Finding — resolved in Stage JS-04

The Payments "balanced" light used to accept a difference below 0.01 while the server requires ±0.005.
Fixed in Stage JS-04 (the screen now uses the server's rule); see `STAGE_JS_04_Money_Rule_Fixes.md`.

## Not covered here (next batches)

Feed and costing previews, bulk animal price and weight split, and the remaining pages.
