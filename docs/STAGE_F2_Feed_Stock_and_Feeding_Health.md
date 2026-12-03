# Stage F2 — Feed Stock (step 3) and Feeding & Health (step 4)

## What you get
- **Step 3, Feed Stock.** Feed items with their unit of measure, opening stock (quantity and value, with the opening cost per unit), coverage days and minimum purchase; the forecast price of each item in each month (the "…" button copies a price to every later month); six result tiles; two charts (purchased vs eaten, stock at month end); a month table for all items; a detail table for one item (pick it with the buttons); and the warnings of V8 (no price, minimum purchase used, no feed item, mixed units).
- **Step 4, Feeding & Health.** For every cattle type in the plan: up to four feeding phases (months, daily gain, kg of each feed item per head per day), with the feed cost per head per day and the weight gained of each phase and for the whole cycle; chips for one head over a cycle (cycle, sale weight, cost, revenue and margin per head sold, margin per month on feed); vaccination, medicine, mortality and when the deaths happen.
- **The herd and feed engine** (`FsPlanEngine`) now exists on the server. It is the same herd run as the V8 prototype: it buys the head you planned, feeds them phase by phase, applies mortality, sells at the end of the cycle, buys feed to cover the month plus the coverage days (never below the minimum purchase), and charges the herd the weighted average cost of the stock. Steps 5–7 (Herd Flow, Selling Prices, Sales) will read from it.

## Rules kept from V8
- A phase is limited to 0–24 whole months; a type has 1–4 phases; mortality 0–100.
- Typing "ton" sets the ration unit to kg and 1,000 per ton; any other unit starts as one ration unit per stock unit; a unit you typed yourself is kept.
- Any phase edit sets the type's base phases, so a later cycle change starts from what you typed.
- All money is added with bcmath on the server and rounded half up once to 2 decimals.

## Methodology
`docs/METHODOLOGY_60_62_63_72_Herd_Feed_Stock.md` — #60 HerdBatchForecast, #62 MortalityTiming, #63 FeedStockCoveragePurchasing, #72 UnitEconomicsPerHead.

## How it was checked
- **Against V8 itself.** `make_golden.cjs` runs V8's own `planRun` on five plans (the seeded sample with an opening herd, two feed items with minimum purchase and coverage and other mortality timings, no feed item, an item with no price, a short plan) in the Low, Base and High scenarios. The PHP engine is compared month by month on 24 series, then batch by batch, item by item, and for the one-head-per-cycle figures. Money agrees to the cent.
- **By hand.** Small plans whose answer can be worked out on paper: a simple batch, the three mortality timings, coverage, minimum purchase, average cost, unit conversion, an opening herd, herd cash lags, no feed item, exact decimals.
- **Mutation check.** Each rule was deliberately broken in turn and the tests had to notice; the few changes that did not matter (equivalent code) are listed in the test notes.

## Tests to run
```
php artisan test tests/Feature/Services/FsPlanEngineTest.php
php artisan test tests/Feature/Services/FsFeedStockServiceTest.php
php artisan test tests/Feature/Cattle/AnalysisStudyFeedControllerTest.php
php artisan test tests/Feature/Cattle/AnalysisStudyPlanControllerTest.php
npx vitest run tests/js/analysisStudyFeed.test.js tests/js/analysisStudyPlan.test.js tests/js/analysisStudies.test.js
npm run build
```
(`AnalysisStudyPlanControllerTest` is unchanged and is run to show F1 still works.)

## Files
New: `app/Services/FsPlanEngine.php`, `app/Services/FsFeedStockService.php`, `Steps/FeedStock.vue`, `Steps/FeedingHealth.vue`, `feedPlan.js`, the three PHP test files, `tests/js/analysisStudyFeed.test.js`, `tests/fixtures/financial_studies/engine.json`, this doc and the methodology doc.
Changed: `AnalysisStudyController.php` (`planCalc` accepts `parts`), `usePlanDoc.js`, `Show.vue`, `steps.js` (steps 3–4 built), `make_golden.cjs`, `analysisStudies.test.js`, `analysisStudyPlan.test.js`, the input inventory.

## Not in this stage
Herd Flow, Selling Prices, Sales & Cost of Sales (F3), Manpower, Expenses, CAPEX (F4), Opening Balance, Fundings, Statements (F5), Scenarios & Summary (F6), Variance (F7), Sharing (F8), Versions/Excel/Board pack (F9).
