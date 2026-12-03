# Stage F4 — Manpower, Expenses, and CAPEX & Fixed Assets (steps 8, 9, 10)

## What you can now do
- **Step 8 Manpower:** set on-cost %, yearly increase % and its month; add positions by cost centre with people today and monthly salary; type new hires by month; see total pay, people first/last month, pay as % of revenue, a chart and a month table with totals.
- **Step 9 Expenses:** yearly cost increase %; expense lines by type and category with four methods (fixed, % of sales, per head sold, one-time with month and spread) and payment terms (monthly, advance quarterly/semi-annual/annual, customized schedule); tiles for total, by type, paid, prepaid and payable.
- **Step 10 CAPEX & Fixed Assets:** assets with class, month, cost, life, depreciation, salvage, sale month and proceeds; payment terms cash, customized, installments, or against a loan (terms typed; the loan itself comes in F5); tiles, chart and month table.
- A shared strip shows saved state, where starting figures came from, **Rebuild from data** (asks first) and Print; a note leads to the Purchase Plan when no opening herd exists.
- First open builds starting expenses and salaries from your expenses file. Changing the plan bar (first month, length, scenario) reloads the figures.

## What is not here yet (by design)
Loans against assets, tax, funding facility, opening balance, the whole-statement KPI strip and the statements themselves come in F5; scenarios and summary in F6.

## Files
Server: `FsFinModel`, `FsFinanceEngine`, `FsFinancePlanService`, `FsFinSeedService`, `AnalysisStudyController` (`finOpen`, `finCalc`, `finReseed`), 3 routes. Screens: `Steps/Manpower.vue`, `Steps/Expenses.vue`, `Steps/CapexAssets.vue`, `Fields/ScheduleEditor.vue`, `FinToolbar.vue`, `useFinDoc.js`, `finEdit.js`, `Show.vue`, `steps.js`.

## Tests (all pass)
- PHP: `FsFinanceEngineTest` (24, equals V8 to the cent on 9 cases), `FsFinSeedServiceTest` (8), `AnalysisStudyFinControllerTest` (11). All Financial Studies PHP tests: 266 pass.
- JS: `analysisStudyFinance.test.js` (53). Whole JS suite: 1,569 pass. Production build succeeds.
- Mutation-checked: 13 JS and 5 PHP deliberate breakages, all caught.

Run:
```
php vendor/bin/phpunit --filter "Fs|AnalysisStudy"
npx vitest run
npm run build
```
