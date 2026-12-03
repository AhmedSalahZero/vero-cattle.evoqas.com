# Stage 2c — The 22 Reports

## What you get
A new **Reports** tab in Analysis & Planning with the 22 analytical reports of the V8 prototype, in four groups:

| Group | Reports |
|---|---|
| Sales (9) | Trend over time · Sales breakdown · Two-dimension matrix · Price per kg · Margin per head · Feeding duration and daily gain · Customers: concentration and loyalty · Seasonality · Herd flow |
| Purchasing (4) | By supplier · By cattle type · Purchase price per kg over time · Best months to buy |
| Expenses (5) | Cost breakdown · Biggest cost items · Cost trend · Fixed, variable and break-even · Cost per head and per kg |
| Ratios (4) | Liquidity · Profitability · Leverage · Efficiency (16 ratios) |

Every report has: the period bar (and a comparison where it makes sense), its own options, tiles, charts, tables with a total row and a reading note. Each one can be **exported to Excel** (summary sheet + one sheet per table) and **printed**. Arabic and English: the page asks the server again when you switch the language.

## How it works (simple)
- All numbers are calculated on the server with exact money arithmetic. The page only shows them.
- A report that needs a file you have not loaded (purchases, expenses, statements) says so and links to the Data tab.
- The company always comes from the server: nobody can ask for another company's report.

## Files
**New:** `ApReportKit`, `ApSalesReports`, `ApPurchaseExpenseReports`, `ApRatioReports`, `ApReportService`, `AnalysisReportController`, `Pages/Analysis/Reports.vue`, `docs/METHODOLOGY_58_ApAnalyticalReports.md`, three test files.
**Changed:** `ApOverviewService` (`rows()` public), `ApWorkbookWriter` (`book()` for the export), `AnalysisController` (+ `reports()`), `routes/web.php` (+ `ap.reports`, `ap.reports.catalog`, `ap.reports.run`, `ap.reports.export`), `AnalysisLayout.vue` (Reports tab), `ApChart.vue` (grouped columns, waterfall), `tests/js/analysisPages.test.js` (four tabs).

No new migration and no new permission.

## After unzipping (Windows, in the project folder)
```
composer dump-autoload
npm run build
php artisan route:clear
```
Then open **Analysis & Planning → Reports**.

## Tests
PHP: 147 Analysis tests pass (39 report logic + 8 controller). JS: 1,201 pass (30 for this stage), also with `--experimental-webstorage`. `npm run build` passes.
