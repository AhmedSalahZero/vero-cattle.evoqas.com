# Methodology references — phase F7 (Variance)

Code: `FsVarianceService` (variance engine), `FsVarModel` (the variance document). Plan side: `FsPlanEngine` → `FsFinanceEngine` → `FsStatementsEngine` (the same chain that builds the statements). Actual side: the company's data tables (`ap_sales`, `ap_purchases`, `ap_mortality`, `ap_expenses`, `ap_statement_lines`) and the figures typed on the Actual figures page. Money is added and multiplied with bcmath (scale 10) and rounded half up for the page. Checked against V8's own code on 8 cases (`tests/fixtures/financial_studies/var.json`).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #66 `VarianceAnalysis`
**Reference Name:** VarianceAnalysis

### What it answers
For a month (and for the year to date), how far did the actual figures of each line land from the plan, and was that good or bad?

### Formulas
For a line $k$ and a set of months $S$ (one month, or January to the month in view):

$$V_k=A_k-P_k,\qquad V\%_k=\frac{V_k}{|P_k|}\times100\ (P_k\neq0)$$

How $A_k$ and $P_k$ are formed over $S$ (only months that have an actual $S_a\subseteq S$ count, on both sides):
- flows (head, revenue, costs, profit): $A=\sum_{i\in S_a}a_i,\ P=\sum_{i\in S_a}p_i$
- cash at month end (a stock): the value of the last month of $S_a$
- weighted averages (sale weight, daily gain, prices): $A=\dfrac{\sum a_iw^a_i}{\sum w^a_i}$ and $P=\dfrac{\sum p_iw^p_i}{\sum w^p_i}$ with the line's weight $w$ (head sold, kg sold, kg bought)
- mortality rate: $A=\dfrac{\sum died^a_i}{\sum avgHerd_i}\times100,\ P=\dfrac{\sum died^p_i}{\sum avgHerd_i}\times100$
- gross profit and EBITDA: $GP=Rev-COS$, $EBITDA=GP-S\&M-G\&A$ for the actual side as well

Effect (favorable / unfavorable): with $g_k\in\{+1,-1,0\}$ the direction that helps (+1 revenue, profit, head sold, prices of sale; −1 costs, deaths, purchase price; 0 head bought)

$$eff_k=\operatorname{sign}(V_k\cdot g_k)\ \text{ (0 when }|V_k|<10^{-9}\text{ or }g_k=0)$$

### Variables
| Symbol | Meaning |
|---|---|
| $a_i,p_i$ | actual and plan figure of month $i$ |
| $S,S_a$ | months of the period, and those that have an actual |
| $g_k$ | which direction helps profit or cash |
| $w_i$ | weight of the line in month $i$ |

### Step by step
1. **Input:** plan, finance document, variance document (typed figures), company data.
2. **Processing:** run the plan; read the actual of each month — a typed figure wins, then the financial statements entered for the month, then the data files; derive gross profit and EBITDA; aggregate each line over the month and the year to date; compute variance, % and effect.
3. **Output:** one row per line with actual, plan, variance, %, effect for the month and the year to date; tiles; charts.

### Assumptions
Plan = the scenario chosen in the plan bar. A month counts as "with an actual" when any actual figure exists for it. A blank cost line in a month that has typed figures counts as zero.

### Why chosen
It is the V8 variance meeting page, so numbers and colours agree with the prototype.

### Edge cases
No month with an actual → `has = false` (the page shows the way to the Actual figures page). Plan $=0$ → no %. Weights of zero → the average is unavailable (empty). A line with no actual in the period → `null` row. The chosen month outside the plan → the last month with an actual.

### Pseudocode
```
for each line k:
  for period in [month, yearToDate]:
     (A, P) = aggregate(k, months of period that have an actual)
     V = A - P ; pct = V / |P| * 100 if P != 0 ; eff = sign(V * good[k])
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: VarianceAnalysis

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #67 `VarianceByMonthAccumulated`
**Reference Name:** VarianceByMonthAccumulated

### What it answers
The income statement by month with plan beside actual, the variance of each month, the variance added up from the first month with an actual (accumulated), and the same by year.

### Formulas
For a row $r$ and month $i$ with an actual:

$$v_i=a_i-p_i\ (p_i=0\text{ if missing}),\qquad acc_i=\sum_{j\le i,\ a_j\ne\text{null}}v_j\ \ (\text{shown from the second month; not for averages and prices})$$

By year $y$ with months $I_y$ and months with an actual $I_y^a$:
- totals: full-year plan $=\sum_{I_y}p$; plan of the months with actual $=\sum_{I^a_y}p$; actual $=\sum_{I^a_y}a$; variance $=$ actual $-$ plan; $Var\%=\text{variance}/|\text{plan of months with actual}|\times100$
- averages and prices ("noacc" rows): plan and actual are the **means** over $I^a_y$; no full-year plan and no %.

Actual of each row: revenue by cattle type = typed sales revenue (or, in a month with statements, the statements' revenue not split by type); cost of sales = typed cost lines + direct labor + other direct expenses (feed falls back to the feed bought by item; a month with statements and nothing typed uses the statements' cost of sales); selling and G&A = salaries + expense lines (or the statements); EBITDA and net income as in the statements.

### Variables
| Symbol | Meaning |
|---|---|
| $a_i,p_i,v_i$ | actual, plan, variance of month $i$ |
| $acc_i$ | accumulated variance |
| $I_y,I_y^a$ | months of year $y$ / those with an actual |

### Step by step
1. **Input:** plan run, typed figures, statements and data of each month.
2. **Processing:** build the rows (income statement, herd by type, feed by item) with plan and actual per month; mark months with an actual; compute $v$, $acc$ and the yearly columns on the server.
3. **Output:** rows `plan[] act[] v[] acc[] yr[]`, the four headline variances (revenue, cost of sales, EBITDA, net income) for the months with an actual.

### Assumptions
Favorable = more revenue or less cost than the plan. Sold animals are compared as typed; nothing is re-opened.

### Why chosen
Same grid as V8 (plan | actual | variance | accumulated), so a finance meeting can follow it line by line. The year columns are calculated here, not in the browser.

### Edge cases
Months without an actual stay empty (not zero). Rows with no plan and no actual are hidden (`empty`). Averages never accumulate. An unknown line is ignored. Notes on a line and month are kept in the variance document only.

### Pseudocode
```
run = 0
for i in months:
   if act[i] is null: continue
   v[i] = act[i] - (plan[i] or 0)
   if row is not average/price: run += v[i]; acc[i] = run if i > 0 else null
for year y: sums (or means for averages) over months with an actual
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: VarianceByMonthAccumulated

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #68 `RevenueHeadWeightPriceEffects`
**Reference Name:** RevenueHeadWeightPriceEffects

### What it answers
How much of the revenue variance of the herd comes from selling more or fewer head, heavier or lighter head, or a higher or lower price per kg.

### Formulas
For each month $i$ with an actual, plan head $H_p$, weight $W_p$, price $P_p$ and actual $H_a,W_a,P_a$ (an actual weight or price that is missing is taken as the plan's):

$$Plan=H_pW_pP_p,\quad Act=H_aW_aP_a$$
$$E_{head}=(H_a-H_p)\,W_pP_p,\quad E_{weight}=H_a(W_a-W_p)\,P_p,\quad E_{price}=H_aW_a(P_a-P_p)$$
$$E_{head}+E_{weight}+E_{price}=Act-Plan\ \text{ exactly},\qquad E_{volume}=E_{head}+E_{weight}$$

When the plan sold no head in the month ($H_p=0$): $W_p=\bar W=\dfrac{\sum_j H_{p,j}W_{p,j}}{\sum_j H_{p,j}}$ and $P_p=\bar P=\dfrac{\sum plan\ revenue}{\sum_j H_{p,j}W_{p,j}}$ over the whole plan, so a sale that was not planned is still split into the three effects.

### Variables
| Symbol | Meaning |
|---|---|
| $H,W,P$ | head sold, average sale weight (kg), selling price per kg |
| $\bar W,\bar P$ | plan averages used when no head was planned in the month |

### Step by step
1. **Input:** plan and actual head, weight and price of each month.
2. **Processing:** compute the three effects per month with an actual; add them for the month in view and for the year to date.
3. **Output:** plan, head, weight, price, actual and volume effect (month and year to date); the chart of the three effects.

### Assumptions
Effects are measured in this order (head, then weight, then price) so they add up with no remainder.

### Why chosen
Same three-effect split as V8 so the monthly meeting reads the same story.

### Edge cases
No head sold in actual and plan → all zero. **Deviation from V8:** V8's plan-average weight summed `sold×saleW` without the month index (a typing slip that made $\bar W$ and $\bar P$ wrong); this port uses the correct month-by-month total. It only affects months where the plan sold nothing but the actual did. The golden test files carry the same correction.

### Pseudocode
```
for i in months with actual:
   Hp, Wp, Pp = plan (use Wbar, Pbar when Hp == 0) ; Ha, Wa, Pa = actual (missing W or P -> plan)
   head += (Ha-Hp)*Wp*Pp ; weight += Ha*(Wa-Wp)*Pp ; price += Ha*Wa*(Pa-Pp)
volume = head + weight
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: RevenueHeadWeightPriceEffects
