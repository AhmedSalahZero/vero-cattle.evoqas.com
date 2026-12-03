# Methodologies 75–78 — Manpower, Expenses, CAPEX & Fixed Assets, the Finance Document

Code: `app/Services/FsFinanceEngine.php` (the calculation), `FsFinancePlanService.php` (totals and shape for the screens), `FsFinSeedService.php` (starting figures), `FsFinModel.php` (the document and its defaults).
All money is bcmath; results are rounded half-up to 2 decimals. The engine reproduces the finance part of the V8 prototype to the cent (9 golden cases).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — ManpowerCostByCostCenter (#75)

**Formulas**

- Raise factor: starts at 1 and is multiplied by (1 + raise/100) in every month i > 0 whose calendar month equals the raise month.
- People of a position in month i: head + hires in months up to and including i.
- Pay of a position in month i = people × salary × raise factor × (1 + on-cost/100).
- Pay of a cost centre = sum over its positions. Total pay = sum over the three centres.
- Pay as % of revenue = total pay ÷ revenue × 100.

**Variables**

| Symbol | Meaning |
|---|---|
| head, sal, hire{ym} | people today, monthly salary, new hires by month of a position |
| oncost, raise, raiseMonth | on-cost %, yearly increase %, calendar month (1–12) the increase applies |

**Steps**: 1 Input: the `man` rows and `sal`. 2 Processing: raise factor by month, people by month, pay by position. 3 Output: pay by cost centre and month, people by month, tiles (total, first and last month people, change, % of revenue).

**Assumptions**: a hire joins for the whole month; the increase applies from its month; month 0 never raises.
**Why**: the V8 rule, so a study keeps the numbers users already know.
**Edge cases**: no positions → zeros; revenue 0 → % of revenue is empty (null); a hire of 0 is removed; an unknown cost centre becomes Operations.

**Pseudocode**
```
f = 1
for i in months: if i>0 and calMonth(i)==raiseMonth: f *= 1+raise/100
  for p in positions: people = p.head + sum(p.hire[<=i]); pay[p.cc][i] += people*p.sal*f*(1+oncost/100)
```

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — ExpensePlanningAndPaymentTerms (#76)

**Formulas** (cost of a month, E_i)

- fixed: amt × infl(i);  per head sold: amt × head sold in i × infl(i);  % of sales: amt × revenue_i ÷ 100;  one-time: amt ÷ n in each of n months from the chosen month, billed once at the chosen month.
- infl(i) = (1 + infl/100)^(i/12).
- Monthly terms: paid in the month of the cost.
- Quarterly / semi-annual / annual in advance (fixed method only): the whole period is paid in its first month, held as prepaid and charged month by month.
- Customized: each line (share p, days d) is paid in the month of (first day of the month + d days); billed − paid = payable.
- Any other method with advance terms falls back to monthly.

**Edge cases**: one-time without a month (nothing is charged, the screen asks to choose a month); one-time spilling past the plan (stated on the screen); shares not adding to 100% (warned on screen); empty schedule = all, after 30 days.

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — CapexAndDepreciation (#77)

**Formulas**

- Depreciable amount = cost × (1 − salvage%/100); monthly depreciation = depreciable amount ÷ (life × 12), from the month after purchase until the amount is used up; land: none.
- Disposal in month s: proceeds received; gain/loss = proceeds − (cost − accumulated depreciation to s); cost and accumulated depreciation leave the books.
- Payment terms: cash = cost paid in the purchase month; customized = shares at days after the first day; installments = down % then n instalments every m/q/s/a months with interest on the unpaid balance; loan = in F4 paid in full in cash (the loan is built in F5).
- Net book value = gross cost − accumulated depreciation, by month.

**Edge cases**: purchase outside the plan months (ignored); life 0 or method none (no depreciation); disposal before purchase (no effect); opening assets depreciate over their remaining months (monthly depreciation if given).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — FinanceDocumentShape (#78)

The finance document is stored as `fs_study_docs.doc = 'fin'` with optimistic versioning (a stale save is refused with 409). `FsFinModel::fill()` completes any saved document (missing keys, bad lists, unknown classes) before it is used, so older documents keep working. Keys: `sal`, `man`, `infl`, `exp`, `cap`, plus the keys reserved for phase F5 (`loans`, `eq`, `ob`, `fac`, `tax`, `basis`), which are kept untouched. First open: the plan is built if it does not exist, then the finance document is seeded from the company's expenses (`FsFinSeedService`): each expense name/category becomes a line with its monthly average over the months on file; salaries come from the same file. A viewer sees the same document, unsaved (version 0).

Logic Reference saved. You can reuse this exact methodology by asking me to reference: ManpowerCostByCostCenter, ExpensePlanningAndPaymentTerms, CapexAndDepreciation, FinanceDocumentShape
