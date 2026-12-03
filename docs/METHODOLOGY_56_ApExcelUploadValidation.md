# 📌 METHODOLOGY AND LOGIC REFERENCE

**Reference Name:** `ApExcelUploadValidation` (#56)
**Owner:** `ApWorkbookReader` (reads and checks) · `ApDataStore` (saves) · `AnalysisDataController`
**Stage:** Analysis & Planning — Stage 2a (data layer). Ported from Financial Studio V8, same rules.

## Business question
When a user uploads one of the five Excel files, which rows are good enough to analyse, which are
rejected (and why), and what is only a warning to review?

## Formulas

Month balance check for the financial statements (every month that has balance-sheet data):

$$\Delta_m = \sum_{\text{assets}} v_m - \Big(\sum_{\text{liabilities}} v_m + \sum_{\text{equity}} v_m\Big)\qquad \text{warn if } |\Delta_m| > 1\ \text{EGP}$$

Days fed (sales file, template layout): $d = \text{sale date} - \text{purchase date}$ in whole days.

Feeding bucket label: $\text{range} = \max(1,\lceil d/30 \rceil)$ months.

## Variables

| Symbol | Meaning |
|---|---|
| $v_m$ | Amount of a balance-sheet line in month $m$ (EGP) |
| $\Delta_m$ | Difference between assets and liabilities + equity in month $m$ |
| $d$ | Days between purchase and sale |

## Step-by-step
1. **Input** — one `.xlsx` / `.xls` / `.csv` file and the dataset name (`sales`, `purchases`, `mortality`, `expenses`, `statements`).
2. **Processing**
   1. Pick the sheet named `Data`, otherwise the first sheet.
   2. *Sales only:* if any of the first 15 rows contains the Arabic header `اسم العميل`, read the **original Farm House layout** by fixed column positions. Otherwise use the template layout.
   3. *Template layout:* in the first 25 rows find the row whose headers match the most known column names (English label or alias, ignoring case, spaces and symbols). Required columns that are missing stop the read with a clear list.
   4. For every following non-empty row: required value missing → error; wrong type (number, date, month) → error; then the dataset's own rules (below). A row with any error is **rejected**; warnings keep the row.
   5. *Statements:* header row needs `Statement`, `Section`, `Line item` and at least one month column (`2025-01`). A row with no amounts is skipped silently. Statement names are normalised (IS, P&L, BS, CF …).
   6. Cattle type names: Arabic or English names of the 13 known types are mapped to English; any other name is kept and produces a warning ("new cattle type").
3. **Output** — `layout`, `sheet`, `missing[]`, `issues[] {row, level, message}`, `rows[]`, `read` count, and for statements `months[]`. Nothing is saved until the user confirms.
4. **Saving** — confirmed rows **replace** the dataset for the company, except Mortality, which is **added** to what is already there. Everything happens in one database transaction. Each save is written to the upload log.

## Dataset rules (errors reject the row)

| Dataset | Errors | Warnings |
|---|---|---|
| Sales | sale before purchase; weights, prices ≤ 0; negative medicine or feed | — |
| Purchases | head not a whole number ≥ 1; weight, price ≤ 0 | new cattle type |
| Mortality | head died not a whole number ≥ 1 | — |
| Expenses | type not COGS / Marketing / Sales / General; amount = 0 | negative amount (credit) |
| Statements | statement name unknown; section or line missing; non-numeric amount | balance sheet out of balance by more than 1 EGP in a month |

## Assumptions
- Dates written day-first (`15/06/2025`) are read as day/month/year (Egypt); `2025-06-15` is year first.
- Arabic-Indic digits and separators in numbers are accepted; a trailing `EGP` is ignored.
- Money is stored with 2 decimals; the balance check uses `bcmath`.

## Why chosen
Same rules as the approved V8 prototype, so a file that loaded there loads here with the same result.

## Edge cases
- Empty file or missing required columns → clear message, nothing saved.
- Wrong or empty month headers on the statements sheet → error, nothing saved.
- Same head number bought twice on the same date → warning in the data checks (not a rejection).
- A second upload replaces the first; the previous rows are not kept (the upload log keeps counts only).

## Pseudocode
```
read(file, dataset):
    rows = sheet(file)
    if dataset == statements: return readStatements(rows)
    if dataset == sales and has "اسم العميل" in first 15 rows: return readOriginalSales(rows)
    map = bestHeaderRow(rows, dataset.columns)
    if missing required columns: return {missing}
    for each non-empty row after header:
        rec = parse each column by its type (text, number, date, month, cattle type)
        record errors / warnings
        if no error: dataset.rules(rec); if still no error: keep rec
    return {issues, rows, read}
```

Logic Reference saved. You can reuse this exact methodology by asking me to reference: `ApExcelUploadValidation`
