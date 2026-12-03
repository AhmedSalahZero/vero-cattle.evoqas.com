# Methodology references — phase F6 (Scenarios & Summary, step 13)

Code: `FsScenarioService`. Every run is the one that builds the statements: herd run (`FsPlanEngine`) → finance (`FsFinanceEngine`) → statements (`FsStatementsEngine`). Money is added with bcmath (scale 10) and rounded half up to 2 decimals at the end; head, kilograms and ratios are ordinary decimals. The figures match V8's own code on eight finance documents (`tests/fixtures/financial_studies/sum.json`).

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #84 `ScenarioComparison`
**Reference Name:** ScenarioComparison

### What it answers
How the same plan looks under Low, Base and High, and what the headline figures of the selected scenario are.

### Formulas
For each scenario $s\in\{Low,Base,High\}$ the plan is run again with its factors (sale price $1+a_s/100$, purchase price, feed price, daily gain, mortality $+\,m_s$ points) and the whole finance chain on top. Rows shown: revenue, gross profit, EBITDA, net income (sums over the plan), closing cash (last month), lowest cash, peak funding need, head sold.
Headline figures of the selected scenario:
- Margin per head sold $=GP/\text{head sold}$ (rounded to whole EGP); EBITDA % $=EBITDA/Revenue\times100$.
- Over sold batches $b$: $kg=\sum soldHead_b\cdot saleW_b$; $GP_B=\sum(rev_b-cogs_b-mloss_b)$; $Cost_B=\sum(cogs_b+mloss_b)$; Return per cycle $=GP_B/Cost_B\times100$; average sale price $=Revenue/kg$.
- Herd against capacity $=\max(0,\max_i close_i)/capacity\times100$ when capacity $>0$.

### Variables
| Symbol | Meaning |
|---|---|
| $a_s,m_s$ | the scenario's percentage changes and mortality points (step 1) |
| $close_i$ | head on the farm at the end of month $i$ |
| $capacity$ | pen capacity (head), 0 = not set |

### Step by step
1. **Input:** plan, finance document, selected scenario.
2. **Processing:** run the chain three times; take the rows above; for the selected scenario also sum the sold batches.
3. **Output:** the scenario table, the tiles, and the month series (revenue, EBITDA, net income, cash, funding need).

### Assumptions
Base means the assumptions as entered; Low and High change prices, gain and mortality as set in step 1; the selected scenario is the one chosen in the study bar.

### Why chosen
It is exactly what V8 shows, so plan and study agree.

### Edge cases
No head sold → margin per head and return are "n/a"; no sold batches → average price unavailable (no break-even price); capacity 0 → no percent, just the peak head; an unknown selected scenario is read as Base; plan with no herd → all figures zero.

### Pseudocode
```
for s in [low, base, high]: X[s] = chain(plan, fin, scenario=s)
table[row][s] = pick(X[s]) ; tiles from X[selected] and its sold batches
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: ScenarioComparison

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #85 `SensitivityOnNetIncome`
**Reference Name:** SensitivityOnNetIncome

### What it answers
Which driver moves net income most, and by how much, when it goes up or down.

### Formulas
For the selected scenario with net income $NI_0$: for each driver $d$ ∈ {sale price, purchase price, feed cost, daily gain} the chain is run with the driver multiplied by 1.1 and by 0.9 giving $NI_d^{+},NI_d^{-}$; mortality is moved by +1 and −1 point. Shown: $\Delta^{+}=NI_d^{+}-NI_0$, $\Delta^{-}=NI_d^{-}-NI_0$ (whole plan). Drivers are sorted by $\max(|\Delta^{+}|,|\Delta^{-}|)$, largest first (ties keep the order sale price, purchase price, feed, gain, mortality).

### Variables
$NI_0$ base net income of the selected scenario; ±10% and ±1 point are fixed.

### Step by step
Run 10 times (two per driver); subtract the base; sort.

### Assumptions
One driver at a time; everything else as in the selected scenario.

### Why chosen
Same as V8.

### Edge cases
Driver with no effect → 0 and sorted last; empty plan → all zeros.

### Pseudocode
```
for d in drivers: up = NI(chain(d*1.1)) - NI0 ; dn = NI(chain(d*0.9)) - NI0
mortality: up = NI(+1 point) - NI0 ; dn = NI(-1 point) - NI0 ; sort desc by max(|up|,|dn|)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: SensitivityOnNetIncome

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #86 `BreakEvenSalePrice`
**Reference Name:** BreakEvenSalePrice

### What it answers
The average sale price per kg at which net income over the whole plan is zero, and how far prices can fall (or must rise) to get there.

### Formulas
Let $f(s)$ = net income of the selected scenario with every sale price multiplied by $s$.
- If $f(1)\ge 0$: search between 0.2 and 1 (if $f(0.2)>0$ the break-even is not reached); else search between 1 and 2.5 (if $f(2.5)<0$ not reached).
- 36 halvings of the interval, keeping the side where the sign of $f$ is unchanged; $s^*=(lo+hi)/2$.
- Break-even price per kg $=\overline{p}\times s^*$ with $\overline{p}=Revenue/kg$ sold; if $s^*\le1$ prices can fall $(1-s^*)\times100\%$, otherwise must rise $(s^*-1)\times100\%$.

### Variables
$s$ factor on every sale price; $\overline p$ average sale price per kg of the selected scenario.

### Step by step
Evaluate $f$ at the start, pick the side, bisect 36 times, multiply by the average price.

### Assumptions
Net income is increasing in the sale price; every sale price moves by the same percentage.

### Why chosen
Same as V8; a fixed number of halvings gives the same answer to far better than a cent.

### Edge cases
Not reached in 0.2–2.5 → "n/a"; no kilograms sold → no price; $f(1)=0$ exactly → counts as profitable side (search 0.2–1).

### Pseudocode
```
if f(1) >= 0: lo=0.2, hi=1; if f(lo) > 0: return none  else: lo=1, hi=2.5; if f(hi) < 0: return none
neg = f(lo) < 0 ; repeat 36: m=(lo+hi)/2 ; if (f(m)<0)==neg: lo=m else hi=m
return (lo+hi)/2
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: BreakEvenSalePrice

Note: the scope document called this phase's reference #65 `ScenarioAndSensitivity`; it is now split into #84–#86 so each rule can be reused on its own.
