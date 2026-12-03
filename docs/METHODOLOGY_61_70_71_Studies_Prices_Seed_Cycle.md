# Methodologies for Financial Studies — Phase F1

> Source: the V8 prototype (`Financial_Studio_Vero_Cattle_V8.html`), read line by line:
> `priceArr`, `pxOf`, `simBatch` (purchase part), `specFromRows`, `planSeed`, `planFillMonths`, `planFeedEnsure`, `fitPhases`.
> Where the server differs from V8 the difference is stated under **Differences from V8**.

---

## 📌 METHODOLOGY AND LOGIC REFERENCE — #61

**Reference Name:** `MonthlyPriceWithYearlyGrowth`
**Owner:** `FsPriceService` (`app/Services/FsPriceService.php`)
**Used by:** Purchase Plan (step 2), Selling Prices (step 6), Herd Flow and Sales (steps 5, 7)

### What it answers
"What price per kg applies in each month of the plan?" — when the user types the first year month by month and only a yearly growth rate after that.

### Formulas

Plan months are numbered $i = 0 \dots L-1$. $T_i$ is the price the user typed for month $i$ (blank, zero, negative or not a number = **not typed**).
A price is *typed* when $T_i$ is a finite number and $T_i > 0$.

**Year 1** ($0 \le i < \min(12, L)$):

$$
P_i = \begin{cases} T_i & \text{if } T_i \text{ is typed} \\ P_{i-1} & \text{if not typed and a price was typed earlier} \\ 0 & \text{if no price was typed up to } i \end{cases}
$$

Then every leading zero of year 1 takes the **first typed price** of year 1 (if there is one):

$$
P_i = P_{f} \quad \text{for } i < f, \; f = \min\{ j < 12 : P_j > 0 \}
$$

**From year 2** ($12 \le i < L$):

$$
P_i = \begin{cases} T_i & \text{if } T_i \text{ is typed} \\ P_{i-12}\,\bigl(1 + g/100\bigr) & \text{otherwise} \end{cases}
$$

Scenario factors are applied **after** the series, never inside it (see below).

### Variables

| Symbol | Meaning | Unit |
|---|---|---|
| $L$ | number of months of the series (plan length; the engine asks for $n+60$ so a batch sold after the plan end still has a price) | months |
| $i$ | month index from the plan start | — |
| $T_i$ | price typed for month $i$ | EGP per kg |
| $P_i$ | effective price of month $i$ | EGP per kg |
| $g$ | yearly growth from year 2 (`growth.buy` or `growth.sell`) | % per year |
| $f$ | first month of year 1 with a typed price | — |

### Step by step
1. **Input:** the table `{ "YYYY-MM": price }`, the plan start `YYYY-MM`, the length $L$, the growth $g$.
2. **Year 1:** walk the months in order; a typed price becomes the *last price*; a blank month copies it; before the first typed price the value is 0.
3. **Back-fill:** the leading zeros of year 1 take the first typed price of year 1.
4. **Year 2 onward:** typed price, else the price of the same month one year earlier × $(1 + g/100)$. Because $P_{i-12}$ may itself be grown, growth **compounds** each further year.
5. **Output:** the list $P_0 \dots P_{L-1}$.

### Purchase cost per month (the part of the herd engine the Purchase Plan page shows live)
For a cattle type that is **in the plan** (`active`) and whose **cycle is more than 0 months**:

$$
\text{Head}_m = \sum_{\text{types}} H_{t,m}, \qquad
\text{Purchase}_m = \sum_{t} H_{t,m}\,W0_t\,P^{buy}_{t,m}\,(1 + b/100), \qquad
\text{Vacc}_m = \sum_{t} H_{t,m}\,\text{vacc}_t
$$

| Symbol | Meaning |
|---|---|
| $H_{t,m}$ | head bought of type $t$ in month $m$ (`buys.head`) |
| $W0_t$ | purchase weight per head, kg (`w0`) |
| $P^{buy}_{t,m}$ | effective purchase price of month $m$ (series above, growth `growth.buy`) |
| $b$ | scenario change of the purchase price, % (`scenarios.<scen>.buy`; Base = 0) |
| $\text{vacc}_t$ | vaccination and arrival treatment, EGP per head |

The page shows *Head bought* per month, *Purchase cost and vaccination* $=\text{Purchase}_m+\text{Vacc}_m$, row totals per type, and the opening group weight $= \text{head} \times \text{average weight}$.

### Assumptions
- The first plan month has index 0; months are calendar months from `start`.
- A price of 0 or blank always means "not typed" (so a typed 0 never lowers a price to zero).
- The scenario changes prices by one factor $(1+b/100)$; it is not applied inside the series, so the grey "effective price" shown to the user is the **Base** price.
- One growth rate per kind (buy, sell) for all cattle types.

### Why chosen
It is the V8 rule the business already uses: type the near future by hand, let one yearly rate carry the rest. It is predictable: a user who types every month never sees growth.

### Edge cases
| Case | Result |
|---|---|
| nothing typed anywhere | every $P_i = 0$ (the page shows the amber "enter the prices" badge) |
| first price typed in month 5 | months 0–4 take that price; months 5–11 copy forward |
| price typed as `0` or `""` or `"abc"` | not typed |
| negative price | not typed |
| plan shorter than 12 months ($L<12$) | year 1 only; no growth |
| growth negative (e.g. −5) | allowed; $P_i = P_{i-12} \times 0.95$ |
| year-2 month typed | replaces the grown value; year 3 then grows from the typed value |
| cycle of a type is 0 months | that type buys nothing (no cost, no head counted) |
| head typed as text or negative | counted as 0 |

### Pseudocode
```
function priceSeries(table, start, L, g):
    out = zeros(L); last = null
    for i in 0 .. min(12, L)-1:
        v = table[month(start, i)]
        if typed(v): last = v
        out[i] = last ?? 0
    first = first value > 0 among out[0 .. min(12,L)-1]
    if first: for i in 0 .. min(12,L)-1 while out[i] == 0: out[i] = first
    for i in 12 .. L-1:
        v = table[month(start, i)]
        out[i] = typed(v) ? v : out[i-12] * (1 + g/100)
    return out
```

### Differences from V8
- Money results are rounded to 2 decimals **after** the sums with `bcmath`; V8 keeps floating point. The tests compare with a tolerance of 0.01 EGP.
- The server also returns the effective series for every type so the page can show the grey placeholder (V8 computes it in the browser).

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `MonthlyPriceWithYearlyGrowth`

---

## 📌 METHODOLOGY AND LOGIC REFERENCE — #70

**Reference Name:** `PlanSeedFromHistory`
**Owner:** `FsPlanSeedService` + `FsPlanModel`

### What it answers
"What starting figures should a new study have?" — taken from the company's uploaded sales, purchases and mortality history, so the user changes figures instead of typing everything.

### Rules (all derived from V8 `planSeed` and `specFromRows`)

**Window.** $asOf$ = the latest sale date. $win$ = sales with `sale_date` after $asOf - 24$ months; if fewer than 30 rows, all sales.
**Types.** Group $win$ by cattle type. Keep types with at least 10 rows, largest first, at most **6**. If none has 10 rows, take the 3 largest.
**Plan start.** The month after $asOf$ (a company with no sales: next calendar month).
**Pen capacity.** The busiest month end in the history, plus 10 %, rounded **up** to a multiple of 10:

$$ \text{capacity} = 10\,\bigl\lceil 1.1 \cdot \max_{m} n_m / 10 \bigr\rceil, \qquad n_m = \#\{\text{head with } pd \le \text{end}(m) < sd\} $$

**Per cattle type** (rows $R$ of the type, only sales inside the window):

| Figure | Rule |
|---|---|
| `w0` purchase weight | $\text{round}(\text{mean}(pw))$ over rows with a purchase weight and a purchase price; default 300 |
| `buyPpk` | $\sum pp / \sum pw$ over rows bought in the latest 12 months of purchase dates (if at least 8 such rows, else all rows) |
| `sellPpk` | $\sum sp / \sum sw$ over rows sold in the latest 12 months (if at least 8 such rows, else all rows) |
| cycle $D$ | $\text{clamp}(\text{round}(\text{mean}(dd)/30.4), 3, 14)$ months, $dd$ = days fed |
| daily gain $a$ | $\sum \text{gain} / \sum dd$ over rows with a gain and $dd>0$ (default 1.0) |
| feed per head per day | $\sum feed / \sum dd$ (default 70 EGP) |
| medicine average | mean of `med` per head |
| phases | $D \le 3$: one phase of $D$ months, gain $a$, ration $f$. $D>3$: first phase $\text{round}(D/2)$ months at $1.15a$ and $0.85f$; second phase the rest at $0.85a$ and $1.15f$ |
| `vacc` | $\text{round}(0.25 \times \text{medicine average})$ |
| `med` | $\text{round}(0.75 \times \text{medicine average} / D)$ |
| `bh` monthly head | $\text{round}(\#\text{rows with purchase date in the latest 12 months} / 12)$ |
| `mort` | deaths ÷ head bought × 100 (1 decimal) when the company has both mortality and purchase data and at least 50 head bought of that type; else 2 |

The ration (kg of feed per head per day) is the feed cost per day divided by the reference price of a kg (`8000 EGP/ton` = 8 EGP/kg) and rounded to 2 decimals.

**Yearly change.** In %, limited to −10 … +40, 1 decimal; 0 when either period has no data. For the sale price and the feed cost per day: the last 12 months against the 12 months before them. For the purchase price (by purchase date): the 12 months that ended a year ago against the 12 months before those (one year further back), as V8 does.

**Feed item.** One item "Mixed feed" (unit ton, ration unit kg, 1,000 kg per ton, coverage 15 days) with the reference price grown by the feed yearly change month by month.

### Edge cases
| Case | Result |
|---|---|
| no sales history | blank plan: no types, starts next month, `feed.cleared = true`, one explanatory note |
| a type with no rows (user adds it by hand) | $w0=300$, prices 0, generic two phases (3 months, 1.3 kg/day, 60 EGP feed; 3 months, 1.0 kg/day, 80 EGP) and the note "No history for this type" |
| fewer than 8 recent rows | the whole history of the type is used and the note says so |
| a ratio with a zero denominator | the figure stays 0 / default |

### Pseudocode
```
seed(company):
    S = sales of company
    if S empty: return blank(nextMonth)
    asOf = max(S.sale_date); win = S where sale_date > asOf-24m, or S if < 30 rows
    types = top 6 types of win with >= 10 rows (else top 3)
    for each type: spec = specFromRows(rows)
    growth = change(last12, previous12) for sell, buy, feed, clamped -10..40
    capacity = ceil(1.1 * busiestMonthEnd / 10) * 10
    fill(plan)          # months, prices, feed item, opening rows
```

### Differences from V8
- The history comes from the database tables `ap_sales`, `ap_purchases`, `ap_mortality` of the company, not from the browser.
- The explanatory notes (`basis`) are stored in **both languages** (`{en, ar}`); V8 stores English only.
- "Rebuild from the data" keeps the study's plan bar (scenario, first month, length). V8 resets them because it has only one plan.

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `PlanSeedFromHistory`

---

## 📌 METHODOLOGY AND LOGIC REFERENCE — #71

**Reference Name:** `CycleFitToPhases`
**Owner:** `FsPlanModel::fitPhases`

### What it answers
"The user typed a cycle of $D$ months. How long is each feeding phase?" — the phases keep their proportions, in whole months, each at least 1.

### Formulas
Let the base phases (`pbase`, kept from when the phases were last edited by hand) have months $m_1 \dots m_k$ (only those with $m>0$), $S=\sum m_j$, and the cycle $D = \text{clamp}(\text{round}(D),1,36)$.

$$ r_j = m_j \cdot D / S, \qquad f_j = \max(1, \lfloor r_j \rfloor) $$

If $\sum f_j < D$: add 1 month to the phases with the largest fractional part $r_j-\lfloor r_j\rfloor$, in that order, round-robin until the sum is $D$.
If $\sum f_j > D$: take 1 month from the longest phase while it has more than 1 month.
If $D < k$: only the first $D$ phases are kept.

### Edge cases
| Case | Result |
|---|---|
| no phases with months | one phase of $D$ months, gain 1.2, ration 70 EGP-equivalent |
| $D$ = 1 with 2 phases | first phase only, 1 month |
| $D > 36$ or $D<1$ | clamped |
| proportions 3 : 3 and $D$ = 7 | 4 : 3 (the earlier phase gets the extra month on equal fractions) |

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `CycleFitToPhases`
