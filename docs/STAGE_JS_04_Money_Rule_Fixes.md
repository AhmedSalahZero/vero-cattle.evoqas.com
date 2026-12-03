# Stage JS-04 — Two money-rule fixes (screen now agrees with server and with Sales)

**Changed application files (2):**
`resources/js/Pages/Accounting/Payments/Index.vue` and `resources/js/Pages/Animals/CreateEdit.vue`.
**Tests updated:** `tests/js/accountingForms.test.js` (94 tests) and `tests/js/operationsCalculations.test.js` (107 tests).
No server file was changed.

---

## 📌 METHODOLOGY AND LOGIC REFERENCE — `BulkAnimalPriceAllocation` (#12, version 2)

**Reference name:** `BulkAnimalPriceAllocation` — v2 adds "the leftover piaster".

**Why a change:** every animal's price was rounded on its own, so the animals could add up to a
piaster or two less (or more) than the purchase total, for example 1,000 over 3 head = 333.33 × 3 = 999.99.
Sales already avoided this; receiving animals did not.

**Formulas**

- Work in whole piasters: C = round(T × 100), where T is the typed total (price, or freight).
- Mode A (same share): e = round(C ÷ n); animals 1…n−1 get e; animal n gets C − e × (n − 1).
- Mode B (by weight): s_i = round(C × w_i ÷ Σw); the **last animal that has a weight** gets s_i + (C − Σ s_i).
- Shown / sent amount = piasters ÷ 100, two decimals.

| Symbol | Meaning |
|---|---|
| T | total typed by the user (EGP) |
| C | the same total in piasters |
| n | number of animals (Mode A) |
| w_i, Σw | weight of animal i, total weight of the table |
| e, s_i | share of one animal in piasters |

**Step by step:** Input = total, count or weights → Processing = convert to piasters, share, put the
difference on the last (weighted) animal → Output = one amount per animal whose sum is exactly the total.

**Assumptions:** amounts are in one currency; weights are positive numbers; the server still re-checks everything (bcmath).

**Why chosen:** same rule the Sales screen already uses; the lines always add up to the document total.

**Edge cases:** no total or no count → no amount (nothing sent); no weights yet → 0.00 for every row;
last row has no weight → the leftover goes to the previous weighted row, never to an empty row;
exact splits (90,000 over 30) are unchanged; shares that round up leave the last animal a piaster *less*
(2.00 over 3 = 0.67 + 0.67 + 0.66).

**Pseudocode**

```
shares = [round(C / n)] * n ; shares[n-1] = C - shares[0] * (n-1)           # Mode A
shares[i] = round(C * w[i] / sumW) ; shares[lastWeighted] += C - sum(shares)  # Mode B
```

---

## Fix 1 — Payments: "balanced" uses the server's rule

| | Before | After |
|---|---|---|
| Screen says balanced when | difference < 0.01 | difference ≤ 0.005 |
| Server accepts when | difference ≤ 0.005 | difference ≤ 0.005 |

A difference of 0.006 used to show green and then be refused on save. The difference is rounded to
4 decimals before comparing, so computer decimal noise cannot decide (0.30 paid against 0.295 is exactly 0.005 off → balanced).
The "Diff" figure shown to the user is unchanged (rounded to the piaster).

## Fix 2 — Animals: bulk price and freight add up exactly

Both modes now use the rule above, for **price and freight**, on screen and in what is sent.
Hand-worked results (all now covered by tests):

| Case | Result |
|---|---|
| 1,000 over 3 equal animals | 333.33 + 333.33 + 333.34 = 1,000.00 |
| 10,000 over 7 head (Mode A) | six × 1,428.57 + 1,428.58 = 10,000.00 |
| 2.00 over 3 head | 0.67 + 0.67 + 0.66 = 2.00 |
| 100 freight over 3 equal animals | 33.33 + 33.33 + 33.34 |
| 1,000 over weights 100 / 100 / 100 / blank | 333.33 / 333.33 / 333.34 / 0.00 |
| 12,345.67 over 7 uneven weights | adds up to exactly 12,345.67 |
| 90,000 over 30 head | 3,000.00 each (unchanged) |

## Safety check performed

Five deliberate mistakes were put into the changed code and all were caught (code restored afterwards):
tolerance back to 0.01, noise guard removed, Mode B leftover dropped, leftover given to an empty last row, Mode A leftover dropped.

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `BulkAnimalPriceAllocation` (v2)
