# Methodology #58 — ApAnalyticalReports

📌 **METHODOLOGY AND LOGIC REFERENCE**
**Reference Name:** `ApAnalyticalReports`
**Owner:** `ApReportService` → `ApSalesReports`, `ApPurchaseExpenseReports`, `ApRatioReports`, with shared tools in `ApReportKit`
**Used by:** Analysis & Planning → *Reports* tab (22 reports) and their Excel export

Port of the 22 reports of the V8 prototype. Every number is worked out on the **server** in PHP. Money is summed with **bcmath** (strings, 4 decimals) and divided at 8 decimals; physical measures (kg, days) are plain numbers.

---

## 1. Shared definitions (all reports)

### Formulas

$$\text{Price per kg}=\frac{\sum \text{sale price}}{\sum \text{sale weight}}\qquad
\text{Margin}_i=\text{Sale price}_i-(\text{Purchase}_i+\text{Feed}_i+\text{Medicine}_i)$$

$$\text{Gross margin \%}=\frac{\sum \text{Margin}}{\sum \text{Sale price}}\times100\qquad
\text{Margin per head}=\frac{\sum \text{Margin}}{n}$$

$$\text{Daily gain}=\frac{\sum(\text{sale wt}-\text{purchase wt})}{\sum \text{days fed}}\ \text{(only head with both weights and days > 0)}$$

$$\text{Change \%}=\Big(\frac{a}{b}-1\Big)\times100\ (b\neq0)\qquad
\text{Share \%}=\frac{a}{\text{total}}\times100$$

### Variables

| Symbol | Meaning |
|---|---|
| period | `from … to` chosen on the page (default: year to date) |
| comparison | `cmp_from … cmp_to` (same dates a year earlier, the period just before, or custom) |
| S / SB | sold head in the period / in the comparison period |
| P / PB | purchase batches in the period / comparison period (by purchase date) |
| E / EB | expense lines in the period / comparison period |
| all | every sold head of the company (for first-purchase dates and the herd flow) |
| gran | month · quarter · year |

### Steps
1. **Input:** company (always from the server), period, comparison, the report's options, language.
2. **Processing:** options outside the allowed list fall back to their default; the needed data sets are loaded for the company only; rows are cut to the period; the report class builds tiles, charts, tables and notes with `ApReportKit`.
3. **Output:** `{missing, tiles, charts, tables, notes}` in **one language** (the page asks again when the language changes). Tile values are ready-made text; table cells are raw numbers formatted by the page by column type.

### Assumptions
- Sales rows carry purchase price, feed and medicine per head (the sales file is the cost source for cattle, feed and medicine).
- Purchase month of a sold head = sale date − days fed when no purchase date is given.
- Statement months are `YYYY-MM`; statements are entered per month.

### Why chosen
Same logic as the approved prototype, moved to the server so the figures are identical for every user, are testable, and use exact money arithmetic.

### Edge cases (all reports)
| Case | Handling |
|---|---|
| Needed data set empty | result `missing = [data set]`; page points to the Data tab |
| No rows in period | same, "No data for this report in this period" |
| Division by zero | value is `null`, shown as "–" |
| Option not allowed | default option used |
| Period start after end | validation error shown on the page |
| Period gap (a month with no rows) | zero for amounts and counts, `null` (a gap in the line) for ratios such as price per kg |
| Another company's data | never read: every query filters on the server-side company |

### Pseudocode
```
run(company, id, input, lang):
    period  = resolvePeriod(company, input)
    params  = clean(report.params, input.params)
    data    = load only what report.needs (sales, purchases, expenses, mortality, statements)
    ctx     = {from,to,cmp_from,cmp_to,S,SB,P,PB,E,EB,all,mort,stmt,params,gran}
    return report(ctx)          // tiles, charts, tables, notes, missing
```

---

## 2. Sales reports

| Id | Reference | What it works out |
|---|---|---|
| s1 | `ApSalesTrend` | One measure (sales, head, kg, price/kg, gross profit, gross margin, margin/head, daily gain) per month/quarter/year; growth vs previous period and vs same period last year (`lag` = 12 months, 4 quarters, 1 year) |
| s2 | `ApSalesBreakdown` | By cattle type, customer, feeding duration, weight band or year: sales, share, head, kg, price/kg, margin/head, gross margin, daily gain, change vs comparison |
| s3 | `ApSalesMatrix` | Two groupings crossed; 8 largest columns + "Other"; 25 largest rows; row and column must differ |
| s4 | `ApPricePerKg` | Purchase price per kg of the head sold = Σ purchase price ÷ Σ purchase weight (head with weight and price only); sale price per kg; spread = sale − purchase; by period and by cattle type; optional third line from the purchases file |
| s5 | `ApMarginPerHead` | Per group: average, lowest, 10th / 50th / 90th percentile, highest, % of head with a loss, total profit; histogram in 10 k steps. Percentile uses linear interpolation between the closest ranks |
| s6 | `ApFeedingDuration` | By duration bucket: head, share, average days, daily gain, sale weight, price, margin/head, **margin per head per month on feed** = Σ margin ÷ Σ(days ÷ 30.4), feed and medicine per kg gained. Reading ignores buckets with fewer than 20 head |
| s7 | `ApCustomerConcentration` | Share, cumulative share, top 1 / 3 / 5 share, **HHI** = Σ(share %)²  (<1,500 low, 1,500–2,500 moderate, >2,500 high). *New* = first purchase in the whole file falls inside the period. *Lost* = bought in the comparison period, not in this one (with days since last purchase) |
| s8 | `ApSeasonality` | Calendar month (1–12) over the years in view: head per year, sale price, purchase price, margin/head, gross margin. Months with < 5 head are not used for highest / lowest |
| s9 | `ApHerdFlow` | Per month: bought, sold, bought − sold, **on the farm at month end** = head with purchase date ≤ month end and sale date > month end; mortality entries; turnover = head sold ÷ average on farm × 12 ÷ months |

---

## 3. Purchasing reports

| Id | Reference | What it works out |
|---|---|---|
| p1 / p2 | `ApPurchasesBySupplier` / `ApPurchasesByType` | Batches, head, kg, average weight, spend, share, price/kg = Σ price ÷ Σ weight, price/head, spend change vs comparison |
| p3 | `ApPurchasePriceTrend` | Price per kg per period for all purchases and the 5 types with most head; head bought; first-to-last change |
| p4 | `ApBestMonthsToBuy` | Calendar-month averages over the years in view; cheapest and dearest month use months with **≥ 10 head** only; deviation from the overall price per kg |

## 4. Expense reports

| Id | Reference | What it works out |
|---|---|---|
| e1 | `ApCostBreakdown` | By expense type / category / item: amount, share, % of sales in the period, lines, change vs comparison (a rise is bad) |
| e2 | `ApBiggestCostItems` | Items ranked by amount, cumulative share, number of items that make **80 %** |
| e3 | `ApCostTrend` | Total and by expense type per period; growth vs previous and vs last year |
| e4 | `ApBreakEven` | Variable = direct costs of the sales file (cattle, feed, medicine) + expense types set *variable*; Fixed = expense types set *fixed*; contribution = sales − variable; **contribution margin** = contribution ÷ sales; **break-even sales** = fixed ÷ contribution margin; margin of safety = (sales − break-even) ÷ sales; break-even head = fixed ÷ contribution per head. COGS-type expenses are left out by default (already in the sales file) |
| e5 | `ApCostPerHeadAndKg` | Expenses ÷ head sold, ÷ kg sold, and as % of sales, per period; optional exclusion of COGS-type expenses |

## 5. Ratios (`ApLiquidityRatios`, `ApProfitabilityRatios`, `ApLeverageRatios`, `ApEfficiencyRatios`)

Per month, from the financial statements: Revenue, Cost of sales, Gross profit = Revenue − Cost of sales, Operating profit = Gross profit − Selling & marketing − G&A − Depreciation, Net income = Operating profit + Other income − Finance cost − Tax; Current assets/liabilities, Total assets = Current + Non-current, Total liabilities, Equity; cash, receivables, livestock inventory and payables are found by line-name patterns.

| Ratio | Formula | Good / Watch / Weak |
|---|---|---|
| Current ratio | CA ÷ CL | ≥1.5 / ≥1 / below |
| Quick ratio | (cash + receivables) ÷ CL | ≥1 / ≥0.6 / below |
| Cash ratio | cash ÷ CL | ≥0.3 / ≥0.1 / below |
| Working capital | CA − CL | ≥0 / – / below |
| Gross margin | gross profit ÷ revenue | no rule |
| Operating margin | operating profit ÷ revenue | ≥10 % / >0 / below |
| Net margin | net income ÷ revenue | ≥8 % / >0 / below |
| Return on assets | net income × 12 ÷ total assets | ≥8 % / >0 / below |
| Return on equity | net income × 12 ÷ equity | ≥12 % / >0 / below |
| Debt to equity | total liabilities ÷ equity | ≤1 / ≤2 / above |
| Debt to assets | total liabilities ÷ total assets | ≤50 % / ≤70 % / above |
| Interest coverage | operating profit ÷ finance cost | ≥3 / ≥1.5 / below |
| Asset turnover | revenue × 12 ÷ total assets | no rule |
| Herd days on hand | livestock ÷ cost of sales × 30 | no rule |
| Receivable days | receivables ÷ revenue × 30 | ≤30 / ≤60 / above |
| Payable days | payables ÷ cost of sales × 30 | no rule |
| Cash conversion cycle | herd days + receivable days − payable days | no rule |

Only statement months inside the period are shown (latest 12 in the table). If there are none, the page says which months the statements cover. The Good / Watch / Weak marks are common rules of thumb, a guide for discussion.

---

## 6. Tests

`tests/Feature/Services/ApReportServiceTest.php` (39 tests, hand-computed fixture), `tests/Feature/Cattle/AnalysisReportControllerTest.php` (8), `tests/js/analysisReports.test.js` (30).
Mutation checks (20 PHP, 7 JS) were run by scripted source replacement; every survivor was either killed by a new test or is equivalent (float division vs bcdiv for ordinary values).

Logic Reference saved. You can reuse this exact methodology by asking me to reference: **ApAnalyticalReports**
