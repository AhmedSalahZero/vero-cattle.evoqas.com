# Stage F7 — Variance

## What you can do now
Open **Variance** in a study (after the 13 steps). It has three pages:
1. **Income statement variance** — the income statement by month with the plan, the actual, the variance and the accumulated variance beside each other; By month or By year; open a total (revenue, cost of sales, selling, general) to see its lines; the herd (head, weights, prices by cattle type) and feed bought by item below; headline tiles; a note on any line and month (a ✎ mark shows beside the variance).
2. **Actual figures** — pick a month and type what happened: herd purchases and sales by cattle type (head, kg and EGP, head died), feed bought by item, cost of sales lines, salaries and expense lines, and the lines below EBITDA. The grey figure in a box is what your Data tab already holds; **Fill herd figures from the Data tab**, **Clear this month**, **Clear all typed figures** and **Load sample actual figures** are there. Average sale weight and price per kg are shown by the server.
3. **Price and volume analysis** — the variance of any line for a month and the year to date, favorable or unfavorable; revenue variance split into head, weight and price effects; charts; the variance by month; a note for the meeting.
- If no month has an actual figure, the pages say so and point to the Actual figures page; with sales in the data a button **Start the plan at the first month of the data** (back-test) moves the plan so past months can be compared.
- The plan scenario, first month and length are the ones in the bar above the study (V8's "Plan scenario" selector is that bar).

## Rules kept
Nothing is calculated in the browser (the by-year columns and the volume effect also come from the server); money uses bcmath; Arabic and English both work; a view-only user sees the same figures and cannot type, save, load the sample or move the plan. The variance document (`fs_study_docs`, kind `var`) is saved with the same version check as the other documents (a change made elsewhere shows "Changed elsewhere" with **Load the latest**).

## Files
- Server: `app/Services/FsVarianceService.php`, `FsVarModel.php`; `AnalysisStudyController` (`varOpen`, `varCalc`, `varSample`, `varBacktest`); routes `ap.studies.var`, `.var.calc`, `.var.sample`, `.var.backtest`; `FsFinanceEngine` / `FsStatementsEngine` now also return the plan amount of each expense line by month (`lineE`).
- Screens: `Steps/Variance.vue` (tabs), `VarianceIncome.vue`, `VarianceActuals.vue`, `VariancePriceVolume.vue`; `Fields/VarGrid.vue`, `Fields/ActInput.vue`; `useVarDoc.js`, `varLabels.js`; `Show.vue` and `steps.js` updated.
- Methodologies #66 `VarianceAnalysis`, #67 `VarianceByMonthAccumulated`, #68 `RevenueHeadWeightPriceEffects` — `docs/METHODOLOGY_66_68_Variance.md`.

## Tests
- PHP: `php artisan test --filter "Fs|AnalysisStudy"` (new: `FsVarianceServiceTest`, 16 tests on 8 cases checked against V8's own code; `AnalysisStudyVarControllerTest`, 10 tests).
- JS: `npx vitest run` (new: `tests/js/analysisStudyVariance.test.js`, 43 tests). Old placeholder tests that used the Variance page now use the Share page.
- Build: `npm run build`.
- To regenerate the golden file after changing the prototype: from `tests/fixtures/financial_studies/` run `node make_var_golden.cjs <path to V8 html> .` (needs `engine.json` in the same folder).
- Mutation checks on the new service and screens: every change that mattered was caught by a test (the one survivor, a guard repeated in two places, behaves the same).

## Notes
- **Not in this phase (F9):** V8's Excel template download, upload of a filled template, and "Download in Excel" for the variance grid, the Board-pack print of the variance and notes, and named versions.
- One deliberate difference from V8: the plan-average weight and price used for sales that were not planned (see methodology #68).
- F8 (Sharing) and F9 (versions, Excel, Board pack) follow.
