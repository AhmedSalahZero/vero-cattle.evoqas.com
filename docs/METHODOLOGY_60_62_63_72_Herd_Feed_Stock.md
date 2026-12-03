# Methodology references — phase F2 (Herd batches, Mortality timing, Feed stock, Unit economics)

Ported from the V8 prototype (`simBatch`, `runBatches`, `planRun`, `feedStockRun`, `feedPriceSeries`, `unitEcon`). Money is added and multiplied with bcmath (scale 10) and rounded half up to 2 decimals once, at the output. Head, kg and days stay as ordinary decimals (physical measures). A forecast keeps fractions of a head (expected values), so these figures are estimates, not postings.

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #60 `HerdBatchForecast`
**Reference Name:** HerdBatchForecast

### What it answers
For every batch of cattle (one purchase month of one type, or an opening group): how many head are on the farm each month, what has been spent on them, and what they earn when sold. Summed over batches this gives herd flow, feed eaten, medicine, cost of sales and revenue by month.

### Formulas
For a batch with $H_0$ head, purchase weight $W_0$, cycle $D$ months, starting at plan month $m_0$ (a negative number for an opening group already fed $a$ months; first month simulated $k_0=\min(a,D)$, else 0):

- Purchase (fresh batch only): $C^{buy}=H_0\,W_0\,P^{buy}_{m_0}\,(1+b/100)$ and $C^{vac}=H_0\cdot vacc$; cost carried $V_0=C^{buy}+C^{vac}$ (opening group: $V_0$ is the typed cost to date).
- Each month $k=k_0\ldots D-1$, month index $m=m_0+k$, phase $p$ of month $k$:
  - deaths $d=\min(H,\,d_k)$ with $d_k$ from #62
  - average head $\bar H=H-d/2$
  - feed per head per month $f=\text{FeedCost}(p,m)$, medicine $\mu$ (EGP per head per month), $c=f+\mu$
  - cost per head $u=V/H$ (0 if $H=0$)
  - month cost $F=\bar H\,c$, mortality loss $\ell=d\,(u+c/2)$
  - $V\leftarrow V+F-\ell$, $H\leftarrow H-d$, $W\leftarrow W+adg_p\,(1+g/100)\,30$
- Sale at the start of month $m_s=m_0+D$: revenue $=H\,W\,P^{sell}_{m_s}\,(1+s/100)$; cost of sales $=V$.
- Cost of the head sold is split over purchase / feed / medicine in proportion to what was spent: $sh=V/(C^{pur}+C^{vac}+\sum F_{feed}+\sum F_{med})$.

### Variables
| Symbol | Meaning |
|---|---|
| $H_0, H$ | head at the start / now (fractions allowed) |
| $W_0, W$ | average weight per head, kg |
| $D$ | cycle = sum of the feeding phases' months |
| $P^{buy}_m, P^{sell}_m$ | price per kg of month $m$ (#61), $b,s$ scenario % on buy and sell price |
| $adg_p$ | daily gain of phase $p$ (kg/day); $g$ scenario % on daily gain; 30 days a month |
| $\mu$ | medicine, EGP per head per month on feed |
| $V$ | cost carried by the batch (inventory value) |

### Step by step
1. Input: plan, scenario factors, price series, feed cost function. 2. For each opening group and for each (active type, month) with head > 0, simulate the batch month by month. 3. Add the batch's monthly head, feed, medicine, deaths, loss, inventory to the plan totals; add revenue and cost of sales in the sale month if it is inside the plan. Output: monthly arrays and the list of batches.

### Assumptions
Head are bought at the start of a month and sold at the start of the month after the cycle ends. Prices of the month of purchase / sale apply. A type with no feeding phase (cycle 0) is skipped.

### Why chosen
It is how V8 works, so a plan moved from V8 gives the same numbers; per-batch costing keeps cost of sales exact for every batch.

### Edge cases
Cycle ≤ 0 → batch skipped. Months before the plan start (opening groups) or after its end are simulated but not added to plan totals. $H=0$ → $u=0$. Deaths never exceed head on hand. A batch sold after the plan end is listed as "After the plan".

### Pseudocode
```
for each batch:
  V,H,W = start values ; if fresh: pay purchase+vaccination in month m0
  for k in k0..D-1:
     d = min(H, deaths(k)) ; Havg = H - d/2
     f = feedCost(phase(k), m) ; c = f + med
     V += Havg*c - d*(V/H + c/2) ; H -= d ; W += adg*30
     add to plan month m: head-days, feed, medicine, died, loss, closing head, inventory
  sale month ms = m0 + D : revenue = H*W*sellPrice[ms]; cogs = V
```

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #62 `MortalityTiming`
**Reference Name:** MortalityTiming

### Formulas
$r=\max(0,(mort+pts)/100)$; deaths of the batch in total $T=H_0\,r$ for a fresh batch, $T=H_0\,r\,\dfrac{D-k_0}{D}$ for an opening group (remaining deaths pro rata). With $n=D-k_0$ months left:

- **last** (default): $d_k=T$ in month $D-1$, 0 otherwise.
- **even**: $d_k=T/n$.
- **early** (fresh batch, $D>1$): $d_0=T/2$, then $d_k=T/2/(D-1)$. For an opening group "early" behaves as even.

### Variables
$mort$ = mortality over the whole cycle in % (0–100); $pts$ = scenario mortality points; $T$ expected total deaths.

### Why chosen
"last" is the cautious default: the dead head has eaten the whole cycle. The user may choose even or early.

### Edge cases
$mort+pts<0$ → 0 deaths. Fractions of a head are kept (20 head at 2% sell 19.6). Unknown value → last.

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #63 `FeedStockCoveragePurchasing`
**Reference Name:** FeedStockCoveragePurchasing

### What it answers
How much of each feed item the herd eats each month, how much must be bought (to cover the month plus coverage days of the next month), what it costs, what is in stock, and the cost charged to the herd.

### Formulas
For item $i$ and month $t$ ($c_t$ = quantity eaten in stock units, $q_t$ = opening stock quantity, $V_t$ = opening stock value):

- Eaten: $c_t=\sum_{batches}\bar H\cdot ration\cdot 30/conv$ (ration in ration units per head per day, $conv$ ration units in one stock unit).
- Target: $tg=\dfrac{cover}{30}\,c_{t+1}$ (the last month uses $c_t$).
- Purchase: $pq=c_t+tg-q_t$; if $pq<10^{-9}$ then 0; if $pq>0$ and $pq<moq$ then $pq=moq$ (minimum purchase used).
- Price: $pr_t$ = forecast price of month $t$ (a blank month keeps the last typed price; before the first typed price: the first typed price, else opening value / opening quantity) $\times(1+feed\%/100)$.
- Purchase cost $pc=pq\cdot pr_t$; average cost $w_t=(V_t+pc)/(q_t+pq)$ (if the denominator is 0, $w_t=pr_t$).
- Charged to the herd $cc=c_t\,w_t$; closing $q_{t+1}=q_t+pq-c_t$, $V_{t+1}=V_t+pc-cc$ (values below $10^{-9}$ / $10^{-6}$ are set to 0).
- Days of cover at month end $=q_{t+1}/c_{next}\cdot 30$.

### Two passes
Pass 1 simulates the herd with feed cost 0 to find the quantities eaten. Stock is then run. Pass 2 simulates again, charging each head the ration at the month's average cost $w_t$. So feed cost (eaten) and feed paid (purchased) differ.

### Variables
$cover$ coverage days, $moq$ minimum purchase quantity, $conv$ conversion, opening quantity and value typed per item.

### Assumptions / Why chosen
Purchases at the start of the month; weighted-average cost is the usual stock costing and is how V8 charges the herd.

### Edge cases
No feed item → feed costs nothing (a warning is shown). Item with eaten quantity but no price → costs nothing (a warning names it). Negative or non-numeric figures count as 0. Different units across items → quantities are shown per item and only EGP values are added.

### Pseudocode
```
cons = pass1(herd, feedCost = 0)
for item: for t in months:
   pq = max(0, cons[t] + cover/30*cons[t+1] - qty) ; if 0 < pq < moq: pq = moq
   pc = pq*price[t] ; wac = (val+pc)/(qty+pq) ; cc = cons[t]*wac
   qty += pq - cons[t] ; val += pc - cc
pass2(herd, feedCost = ration*30/conv*wac[month])
```

---
## 📌 METHODOLOGY AND LOGIC REFERENCE — #72 `UnitEconomicsPerHead`
**Reference Name:** UnitEconomicsPerHead

### What it answers
What one head bought earns over a full cycle, shown as chips on the Feeding & Health page.

### Formulas
One head ($H_0=1$, $W_0$ = purchase weight) is run through #60 for $D$ months with scenario factors but **no price growth** and the feed charged at the **first plan month's price** (not the stock average): feed per day $=\sum ration/conv\cdot price_{first}$ ($\times(1+feed\%)$), per month $\times30$. Then cost $=C^{buy}+C^{vac}+feed+med$; margin $=revenue-cost$; per head sold $=margin/H_{sold}$; per month $=margin/D$; sale weight, cost and revenue per head sold are shown.

### Edge cases
No phases ($D\le0$) → "Add at least one feeding phase". $H_{sold}=0$ → per-head values n/a.

### Also on that page
Weight gained by a phase $=m\cdot adg\cdot(1+g/100)\cdot30$; feed cost per head per day of a phase $=\sum ration/conv\cdot price_{first}$ (scenario-adjusted). Opening cost per unit of an item $=openValue/openQty$ when openQty > 0.

### Differences from V8
Money is bcmath; V8 floats. Results agree to the cent in the parity tests.
