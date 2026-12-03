# 📌 METHODOLOGY AND LOGIC REFERENCE

**Reference Name:** `ApPivotAnalysis` (#59)
**Owner:** `app/Services/ApPivotService.php` · Page: `Analysis/Pivot.vue` ("More Analysis")
**Source:** the V8 prototype pivot (`pvCompute`, `pvCellVal`, `PV` definitions), moved to the server.

## What it does (business words)
The user builds their own table: picks what goes down the side (rows), across the top (columns), what to
filter, and which numbers to show (values). Four views of the data: **Sales**, **Purchases**, **Expenses**, and
**Profitability** (sales and expenses together by time). Any number can be shown as a value or as a
percentage of the grand, row or column total. Clicking a number lists the lines behind it.

## Formulas

For a measure $m$ and a group of source lines $G$ (one cell, one row, one column or everything):

$$n_G=\sum_{r\in G} num_m(r)\qquad d_G=\sum_{r\in G} den_m(r)$$

$$\text{Value}(G)=\begin{cases} n_G & \text{amount / quantity measure}\\[2pt] \dfrac{n_G}{d_G}\,(\times 100 \text{ if the measure is a percentage}) & \text{ratio measure; empty if } d_G=0\end{cases}$$

$$\text{Percent of total}(G)=\frac{n_G}{n_{ref}}\times 100,\qquad ref\in\{\text{grand},\ \text{row},\ \text{column}\}$$

Percent-of-total is **not offered for ratio measures** (a ratio of ratios has no meaning); they always show the plain value.

Profitability measures (one line = one sale head, or one expense line):

$$\text{Gross profit}=S-D,\qquad \text{Operating profit}=S-D-O,\qquad GM\%=\frac{S-D}{S},\qquad OM\%=\frac{S-D-O}{S}$$

$S$ = sales, $D$ = purchase + feed + medicine of sold head, $O$ = Marketing, Sales and General expenses.
COGS-type expenses are shown for information only: the sales file already carries feed and medicine for each head.

## Variables

| Symbol | Meaning |
|---|---|
| $num_m, den_m$ | what a source line adds to the numerator / denominator of measure $m$ |
| $n_G, d_G$ | sums over the group |
| $S, D, O$ | sales, direct cost, operating expenses (EGP) |
| dimension | a way to group: Year, Half-year, Quarter, Month, cattle type, customer, … |

## Step by step
1. **Input**: mode, rows[], columns[], values[{measure, as}], filters{dim: values}, selections{dim: values}, switches (totals, subtotals, chart).
2. **Clean**: unknown modes, dimensions and measures are dropped; a dimension is used once (rows win over columns); at most 3 row and 3 column dimensions and 6 values; ratio measures are forced to "Value".
3. **Load** the lines of the mode from the company's uploaded data (company comes from the server only). Half-year and quarter keys are added from the date (`2025 H1`, `2025 Q3`).
4. **Filter**: a line stays if it passes every *filter* and every *selection* (selections only apply to dimensions currently in rows/columns).
5. **Group** each line by its row key and column key; add $n,d$ into the cell, the row total, the column total and the grand total — money with bcmath (4 dp), kg/days/head as numbers.
6. **Sort** rows and columns: time-like dimensions (Year, Half-year, Quarter, Month, Purchase year) ascending; Feeding duration and Weight band in their natural order; anything else by the first value's total, largest first. With several row dimensions, groups of the first dimension are ordered by their group total, then the rest inside the group.
7. **Subtotals** (when 2+ row dimensions): one line after each first-dimension group, merging the group's rows. **Grand total** line and **Total** column when switched on.
8. **Output**: header, lines, per-cell value and line count (for click-through), the chart of the first value, and the total of lines considered.
9. **Click-through**: the same filters + the row key prefix + the column key prefix → at most 200 source lines, with their full count and sum.
10. **Excel**: the same table written as one sheet (numbers, not text).

## Assumptions
- One source line = one sold head / one purchase batch / one expense line.
- Dates drive all time dimensions; a line without a date cannot exist (the upload refuses it).
- Percent of total uses the numerator only (as V8).

## Why chosen
It reproduces the approved V8 behaviour exactly, but the arithmetic is done on the server in PHP with bcmath
for money, as agreed for the whole product (the page only draws).

## Edge cases
| Case | Handling |
|---|---|
| No values chosen | Empty result with the message "choose a value" |
| No line passes the filters | Empty result "no lines match" |
| Ratio with $d=0$ | cell empty ("–"), never zero, never an error |
| Percent of a total that is 0 | cell empty |
| Negative amounts (loss) | shown negative; the chart uses grouped columns so negatives are drawn |
| More than 1,000 rows or 60 columns | first ones shown, `truncated = true`, totals still cover everything |
| Unknown measure / dimension in a request | silently dropped (cleaned), never an error |
| Selection on a dimension not in rows/columns | ignored (as V8) |
| Drill-down over 200 lines | first 200 shown, true count and sum reported |
| Another company's data | impossible: company comes from the session, not the request |

## Pseudocode
```
clean(state)
lines = load(mode)                          # + h, q keys
for line in lines:
    if not passes(filters) or not passes(selections): continue
    rk = [dim(line) for dim in rows]; ck = [dim(line) for dim in cols]
    for i, v in values:
        add(cell[rk,ck][i], rowTot[rk][i], colTot[ck][i], grand[i], num_v(line), den_v(line))
rows = sort(rows); cols = sort(cols)
for each output line, each column, each value:
    show = (as == 'n' or ratio) ? ratioOrSum(acc) : acc.n / ref.n * 100
chart = firstValue by rows (x columns)
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `ApPivotAnalysis`
