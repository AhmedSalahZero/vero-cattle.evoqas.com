# 📌 METHODOLOGY AND LOGIC REFERENCE
**Reference Name:** `StatementsOnScreenEntry` (#90)
**Where:** `ApStatementsForm` (service) · `AnalysisDataController::statementsStore()` · `Analysis/Studies/Fields/StatementsEntry.vue` (Data tab)
**What it does:** lets the user TYPE the Income Statement, Balance Sheet and Cash Flow month by month, as an alternative to the Excel upload. Both paths save into the same table (`ap_statement_lines`), so every report and plan reads them identically.

## Formulas
- Income Statement (screen total): $NI_m = \sum Rev_m + \sum OtherInc_m - \sum OtherSections_m$
- Balance Sheet: $Diff_m = \sum Assets_m - (\sum Liabilities_m + \sum Equity_m)$ — warning if $|Diff_m| > 1$ EGP
- Cash Flow: $\Delta Cash_m = Operating_m + Investing_m + Financing_m$

## Variables
| Symbol | Meaning |
|---|---|
| m | a month, `YYYY-MM` (1 to 36 months) |
| line | statement + section + line name + amount per month |
| Diff | balance sheet difference, bcmath, 4 decimals |

## Step-by-step
1. **Input:** first month, number of months (3–36 on screen), lines (statement, section, name, amounts).
2. **Processing:** keep only months in the list; a line with no amount is ignored; amounts without a name, section or valid statement are errors; a non-numeric amount is an error (nothing is saved).
3. Balance sheet checked per month with bcmath; a difference above 1 EGP is a **warning**, never a block.
4. **Output:** same shape as an Excel read → saved with the existing replace-all logic (layout `form`). If no amount at all is typed, the saved statements are cleared.

## Assumptions
Amounts in EGP; section names containing "asset", "liabilit", "equity/capital" drive the balance check; saving replaces everything already loaded.
## Why chosen
The user is a business person: typing directly is simpler than preparing a workbook, and sharing one storage table keeps reports identical.
## Edge cases
No amounts → clear; duplicate/invalid months dropped; > 36 months or > 400 lines → rejected; viewer role → 403.

## Pseudocode
```
months = unique valid(months); fail if empty or > 36
for line in lines:
    vals = numeric amounts in months
    if none: skip
    require statement, section, name
rows = valid lines; warn for each month where |assets - (liab+equity)| > 1
if rows empty: clear dataset else: replace dataset with rows
```
Logic Reference saved. You can reuse this exact methodology by asking me to reference: StatementsOnScreenEntry
