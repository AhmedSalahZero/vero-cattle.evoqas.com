# 📌 METHODOLOGY AND LOGIC REFERENCE

**Reference Name:** `ApOverviewComparison` (#57)
**Owner:** `ApOverviewService` · `AnalysisOverviewController`
**Stage:** Analysis & Planning — Stage 2b (Overview). Ported from Financial Studio V8 (`viewOverview`, `overviewInsights`).

## Business question
For a chosen period, how did the farm sell — and how does that compare with an earlier period?
What should management look at first?

## Formulas

For a set of sold head $S$ (rows of the sales data set), per row: sale price $sp$, sale weight $sw$, purchase weight $pw$,
purchase price $pp$, medicine $med$, feed $feed$, days fed $dd$.

$$\text{cost}=pp+med+feed\qquad \text{margin}=sp-\text{cost}$$
$$\text{Sales}=\sum sp\qquad \text{Head}=|S|\qquad \text{AvgWeight}=\frac{\sum sw}{|S|}$$
$$\text{PricePerKg}=\frac{\sum sp}{\sum sw}\qquad \text{MarginPerHead}=\frac{\sum \text{margin}}{|S|}\qquad \text{GrossMargin\%}=\frac{\sum \text{margin}}{\sum sp}\times 100$$
$$\text{DailyGain}=\frac{\sum (sw-pw)}{\sum dd}\quad\text{(only rows with both weights and } dd>0)$$
$$dd=\begin{cases}\text{days fed}&\text{if }>0\\ \text{sale date}-\text{purchase date}&\text{otherwise}\end{cases}$$

Change against the earlier period $B$:
$$\Delta\% = \Big(\frac{x_S}{x_B}-1\Big)\times 100\ \ (\text{blank if } x_B=0)\qquad \Delta_{pts}=GM_S-GM_B$$

Purchase price per kg (of head sold): $\sum pp / \sum pw$ over rows with $pw$ present and $pp>0$.

## Variables

| Symbol | Meaning |
|---|---|
| $S$ | Sold head with sale date inside the analysed period |
| $B$ | Sold head inside the comparison period |
| $sp, pp, med, feed$ | Money (EGP) — computed with **bcmath** |
| $sw, pw, dd$ | Physical measures (kg, days) — plain numbers |
| $x_S, x_B$ | A measure for $S$ and $B$ |

## Period rules
1. **Presets** (relative to the last sale date, $asOf$): *Last 12 months* = 12 whole months ending at the end of $asOf$'s month · *Year to date* = 1 Jan of $asOf$'s year to the end of $asOf$'s month · *Last year* = previous calendar year · *All data* = first month with a sale to the end of $asOf$'s month.
2. **Comparison** — *Same dates, one year earlier*: both dates move back 12 months (day clamped to month end). *The period just before*: $n$ = number of calendar months in the period; ends the day before the start and begins $n$ months earlier.
3. Custom dates are allowed; a start after the end is refused.

## Step-by-step
1. **Input:** company (from the server session), period dates or a preset, comparison mode or custom comparison dates.
2. **Processing:** load sales in both periods; derive $dd$, margin; compute the 7 measures for $S$ and $B$; build the four charts; run the attention rules.
3. **Output:** tiles with change vs $B$, monthly stacked sales by cattle type (top 5 + "Other types"), monthly sale vs purchase price per kg, sales by customer (top 7 + "Other"), margin per head by cattle type (≥ 5 head, top 10), and the attention list.

## Attention rules (same thresholds as V8)
| Code | Flag (needs attention) when | Otherwise |
|---|---|---|
| customer concentration | largest customer ≥ 40 % of sales | "spread" (shows top-1 and top-3 shares) |
| gross margin | fell by ≥ 2 points vs $B$ | up / stable |
| daily gain | fell by ≥ 10 % vs $B$ | steady |
| lost customers | customers in $B$ absent in $S$ whose $B$ sales ≥ 5 % of $B$ sales | no line |
| losing types | cattle types with ≥ 10 head and negative margin per head | no line |
| best feeding duration | — (always good news): bucket with ≥ 20 head, not "Unknown", highest margin per head | no line |
| data checks | any sales data check has rows | no line |

Feeding buckets use months $=dd/30.4$: ≤3, ≤6, ≤9, ≤12, over 12, Unknown.

## Assumptions
- Only the Excel-loaded sales data set is used (Stage 2 is Excel only).
- A blank customer is shown as "(no name)". Blank weights count as 0 in sums but excluded from daily gain.
- The comparison needs the earlier period to have sales; otherwise its changes are blank.

## Why chosen
Same measures and thresholds as the approved V8 prototype so the board sees the same story; money is summed with bcmath so totals tie to the books.

## Edge cases
| Case | Handling |
|---|---|
| No sales in the period | Page says so, shows the sales date range, no tiles |
| No sales at all | Page points to the Data tab |
| Earlier period empty | Change chips blank; "lost customers" and trend lines skipped |
| Division by zero (no weight, no sales) | Measure is blank (null), never 0 or an error |
| Start date after end date | Refused (422), previous period stays |
| Month with no sales in the charts | Zero in the stacked chart, gap in the price lines |
| Many customers | Top 7 + "Other" |

## Pseudocode
```
S = sales[from..to] ; B = sales[cmpFrom..cmpTo]
for each row: dd, margin
k1 = measures(S) ; k0 = measures(B)
change[m] = k0[m] ? (k1[m]/k0[m]-1)*100 : null ; gm_points = k1.gm - k0.gm
months = every month from..to
stack[type][month] = sum(sp)/1e6 for top 5 types, rest -> "Other types"
price lines per month: sale = sum(sp)/sum(sw) ; purchase = sum(pp)/sum(pw) (pw present, pp>0)
customers = group by customer, sort desc, top 7 + Other
types = group by type, keep >=5 head, sort by margin per head desc, top 10
insights = rules above
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `ApOverviewComparison`
