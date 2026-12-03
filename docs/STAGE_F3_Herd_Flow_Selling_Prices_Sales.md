# Stage F3 — Herd Flow, Selling Prices, Sales & Cost of Sales

## What you get
Steps 5, 6 and 7 of a Financial Study now work, built from V8 and checked against V8's own numbers.

| Step | What it does |
|---|---|
| 5 Herd Flow | How many head are bought, die, are sold and are on the farm each month; peak and average on the farm; pen use against capacity and months above capacity; a table by cattle type; two charts; the notes of V8 (no opening herd, above capacity, when batches are bought and sold). |
| 6 Selling Prices | The sale price per kg for each active cattle type and month. Blank months show the worked-out price in grey. A yearly price change from the second year. "Set the first 12 months to…" with Apply. |
| 7 Sales & Cost of Sales | Revenue, cost of sales, mortality loss, gross profit and margin, margin per head, peak funding need of the herd; month table with totals; results by batch; the three scenarios side by side with the selected one marked; two charts; the "how it is worked out" note. |

Nothing typed in V8 is lost: step 6 holds every V8 field (see the input inventory), and steps 5 and 7 are results only in V8 too.

## How it works
- The browser sends the plan to the server; the server runs the herd engine (the port of V8's planRun) and returns the flow or sales figures. The browser only displays them.
- Money is added with bcmath; the engine rounds half up once, to 2 decimals.
- Methodology references: **#73 HerdFlowSummary** and **#74 SalesAndCostOfSalesSummary** (see `METHODOLOGY_73_74_Herd_Flow_Sales_Summary.md`).

## Checks done
- Golden parity: the server's flow and sales figures equal V8's own functions for all 5 test plans.
- Tests: 13 service tests, 2 controller tests, 41 screen tests (new); all FS PHP tests and all 1,516 screen tests pass; build clean.
- Mutation checks: 19 deliberate breakages of the new screens and 8 of the new service; each is caught by a test (one harmless redundant line was simplified).
- Also fixed: the golden-data generator had been stripping thousands separators from V8's explanation sentences (two older seed tests failed on "8,000"); it now keeps V8's real formatting and uses raw numbers only for flow/sales.

## How to run the tests
```
php vendor/bin/phpunit tests/Feature/Services/FsFlowSalesServiceTest.php
php vendor/bin/phpunit tests/Feature/Services/FsPlanEngineTest.php
php vendor/bin/phpunit tests/Feature/Services/FsPlanSeedServiceTest.php
php vendor/bin/phpunit tests/Feature/Cattle/AnalysisStudyFeedControllerTest.php
npx vitest run tests/js/analysisStudyFlowSales.test.js
npx vitest run
npm run build
```

## Next: F4 — Manpower, Expenses, CAPEX & Fixed Assets
