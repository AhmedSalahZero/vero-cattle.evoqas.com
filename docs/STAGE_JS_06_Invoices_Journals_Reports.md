# STAGE JS-06 — Invoices, journals, banking, reports (batch 3a-2)

**Adds:** two test files — `accountingPages2.test.js` (81 tests) and `accountingPages3.test.js` (138 tests) — **219 tests**.
**Changes to the app:** one fix in `Accounting/Statements/Index.vue` (see Finding 1).
**Changes to test helpers:** the `useForm` stand-in now supports `delete`, and the `route()` stand-in handles a list of ids.

## What is protected

| Screen | What a mistake would cost |
|---|---|
| AP Invoices (list, page) | Wrong Matched / Unmatched / Direct tag; delete offered on a paid invoice; match-filter sent to the server; wrong total of ticked receipts; un-match hitting the wrong receipt |
| AR Invoices (list, page) | Wrong Collected / Partial / Uncollected grouping; AP permissions leaking into AR |
| Journal Entries (list, page) | Edit/delete offered on automatic entries; reverse offered on a reversed entry; Journal Book allowed with from-date after to-date; wrong default reversal date |
| Journal Book report (#52) | Imbalance flagged (or missed) at the 0.005 boundary |
| Bank Statements | Wrong filter meaning (matched = matched **and not** reconciled); reconciled lines editable; months in wrong order; typing searching too early; upload without an account |
| Fiscal Years | Wrong next year; wrong dates for a typed year; "destroy" sent as a patch; lock warning missing |
| FX Rates | Wrong "how old" colour; blank rows saved; a normal user sending a company |
| Statements | Wrong order of account groups; "all locations" sending an empty location; customer/supplier statement language (Finding 1) |
| Reports | Each tab asking for the wrong dates/route; comparison sent with one date; wrong good/bad colour on variance |
| Analytics | Ratio good / fair / weak at the exact limits; company sent by a normal user; comment saved with the wrong key |

## Hand-worked examples (written beside the tests)

- Ticked receipts 100.25 + 50 = **150.25**.
- Today fixed at 15 June 2026: due 14 June is late, due 15 June is **not** late yet.
- Ratio, higher is better, good from 1.5, weak below 1.0: 1.5 → Good, 1.49 → Fair, 1.0 → Fair, 0.99 → Weak.
- Ratio, lower is better, good up to 0.5, weak above 0.8: 0.5 → Good, 0.51 → Fair, 0.8 → Fair, 0.81 → Weak.
- Journal balance: Dr 0.1 + 0.2 against Cr 0.3 → balanced; Dr 100 vs Cr 100.005 → balanced; 100.006 → not.
- Next fiscal year with years 2024, 2026, 2025 → **2027** (highest + 1, not the count).
- Bank months, newest first: June, May, April, then "No Date".

## Findings

1. **Fixed — Customer and Supplier statements always showed in English and left-to-right, even in Arabic mode.**
   The page handed the statement view a plain `'ar'` / `true`, but the view read `.value` from it, which does not exist, so it always fell back to English. Fix: the view now accepts either a plain value or a reference (`Statements/Index.vue`, the `PartnerStatementView` block). Three tests prove it (Arabic text, Arabic names, `dir="rtl"`).
2. **Not changed — FX Rates fallback list is never used.** `currencies ?? ['USD', …]` can never fall back because the property defaults to an empty list; if the server ever sent no currencies the entry panel would be empty. The server does send them today, so no action needed.
3. **Not changed — AR invoice page balance is always green; AP turns red while something is owed.** Looks deliberate (receivable vs payable); tests pin the AP behaviour only.
4. **Not changed — FX Rates "delete" uses the "edit fx_rates" permission** (there is no separate delete permission). Pinned by a test so a change is noticed.

## Mutation proof
Thirty-six deliberate breakages (boundaries `<` ↔ `<=`, swapped colours, removed guards, wrong sort order, removed debounce time, `.value` fix reverted, and so on). Four were first missed (exact 0.005 on two balance checks, the 450 ms wait, the Journal Book boundary); tests were added and **all are now caught**.

## How to run
`npm test` — expected now: **11 files, 641 tests passing** (on Node 25 as well).
