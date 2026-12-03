# Methodology references — phase F3 (Herd Flow, Selling Prices, Sales & Cost of Sales)

The herd run itself (#60, #62, #63) is in `METHODOLOGY_60_62_63_72_Herd_Feed_Stock.md`; the monthly price with yearly growth (#61) is in `METHODOLOGY_61_70_71_Studies_Prices_Seed_Cycle.md` and gives the **Selling Prices** page its grey figures. This file adds the two summaries the F3 pages show. Money is added and subtracted with bcmath (scale 2 on values already rounded half up by the engine); ratios and head are ordinary decimals.

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #73 `HerdFlowSummary`
**Reference Name:** HerdFlowSummary

### What it answers
How many head are on the farm each month, how many come in, die and leave, how that compares with the pen capacity, and what each cattle type contributes.

### Formulas
Per month $i$ (from the herd run): opening $O_i$, bought $B_i$, died $X_i$, sold $S_i$, closing $E_i$ with $E_i=O_i+B_i-X_i-S_i$.
- Pen use $U_i=E_i/C\times100$ when capacity $C>0$, else not shown.
- Months above capacity $=\#\{i:E_i>C\}$ when $C>0$, else 0.
- Peak on the farm $=\max(E_i,0)$, in month $\arg\min_i\{E_i=\max E\}$ (the first such month).
- Average on the farm $=\frac1N\sum E_i$.
- Died share $=\dfrac{\sum X_i}{\sum B_i+H_{open}}\times100$ when $\sum B_i>0$, else 0 ($H_{open}$ = head of the opening herd).
- By cattle type $t$ over its batches $b$: bought $=\sum head_{0,b}$ over fresh batches bought inside the plan; sold $=\sum soldHead_b$ over batches sold inside the plan; average sale weight $=\operatorname{mean}(saleW_b)$ over batches sold inside the plan with $soldHead_b>0$ (empty → not shown); cycle $D_t$ = months of its feeding phases. A type with nothing bought and nothing sold is left out.

### Variables
| Symbol | Meaning |
|---|---|
| $N$ | months in the plan |
| $C$ | pen capacity (head), 0 = not set |
| $H_{open}$ | head of the opening herd |

### Step by step
1. **Input:** the plan and its herd run for the selected scenario.
2. **Processing:** build the month rows; derive pen use; derive the totals above; group batches by type.
3. **Output:** month rows, type rows, tiles and two notes (no opening herd; months above capacity).

### Assumptions
Fractions of a head are kept (expected values). A batch whose sale falls after the last month is listed under its type's *bought* but not *sold*.

### Why chosen
It is exactly what the V8 prototype shows, so the figures of the prototype and the study agree.

### Edge cases
No capacity → no use column and no capacity note. No batch → empty type table, zero tiles. All closing values equal → the first month is the peak. No head sold of a type → its average sale weight is empty, not 0.

### Pseudocode
```
rows[i] = {open,bought,died,sold,close, use = cap>0 ? close/cap*100 : null}
peak = max(0, max(close)); peakMonth = first i with close[i] == max(close)
avg = mean(close); over = cap>0 ? count(close > cap) : 0
diedPct = totalBought>0 ? totalDied/(totalBought+openHead)*100 : 0
for each type: collect batches; bought, sold, saleW as above; skip if bought==0 and sold==0
```

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #74 `SalesAndCostOfSalesSummary`
**Reference Name:** SalesAndCostOfSalesSummary

### What it answers
Revenue, cost of sales, mortality loss and gross profit of the herd by month, by batch and for the three scenarios side by side; and the herd's cash and its lowest point.

### Formulas
Per month $i$: revenue $R_i$, cost of sales $K_i$, mortality loss $M_i$, gross profit $G_i=R_i-K_i-M_i$.
- Gross margin $=G/R\times100$ when $R>0$, else not shown (monthly and total).
- Margin per head sold $=\sum G_i/\sum S_i$ when $\sum S_i>0$, else not shown.
- Purchases and vaccination paid $=P_i+V_i$; feed purchased $=FP_i$; feed eaten $=F_i$; medicine; herd inventory at month end; net herd cash $=cashIn_i-cashOut_i$; cumulative cash $=\sum net$.
- Peak funding need and its month: the lowest point of cumulative cash (0 and no month when cash never goes negative).
- By batch (sold inside the plan): gross profit $=Rev_b-COGS_b-Mloss_b$; margin per head sold $=GP_b/soldHead_b$ when $soldHead_b>0$; cost per head sold from the herd run. A batch sold after the plan shows no result.
- Scenarios: the whole run is repeated for Low, Base and High and each row shows revenue, cost of sales, mortality loss, gross profit, margin %, head sold, peak funding need and its month; the selected scenario is marked.

### Variables
$R,K,M,G$ in EGP; $S$ head sold; $P,V,FP,F$ in EGP.

### Step by step
1. **Input:** the plan.
2. **Processing:** run the herd for the selected scenario and for each of the three; add money with bcmath; order batches by start month (opening groups first).
3. **Output:** tiles, month rows with totals, batch rows, scenario rows, one note (no opening herd).

### Assumptions
Herd cash counts only the herd (cattle, vaccination, **feed purchases** not feed eaten, medicine, sales). Salaries, overheads, loans and tax belong to the Financial Planning steps.

### Why chosen
Matches V8 and keeps the cost of sales and the cash on the same rules as the herd run.

### Edge cases
No revenue → margin not shown. No head sold → margin per head not shown. Cash never negative → no peak. Batch not sold inside the plan → result cells empty. Scenario overrides missing → treated as 0.

### Pseudocode
```
for scen in (low, base, high): R = run(plan, scen); keep totals, peakNeed, peakIdx
rows[i] = {rev, cogs, ml, gp = rev-cogs-ml, gm = rev>0 ? gp/rev*100 : null,
           buy = purch+vacc, fbuy, feed, med, inv, net, cum}
batch.gp = sold ? revenue-cogs-mloss : null
```

Logic Reference saved. You can reuse these exact methodologies by asking me to reference: HerdFlowSummary, SalesAndCostOfSalesSummary
