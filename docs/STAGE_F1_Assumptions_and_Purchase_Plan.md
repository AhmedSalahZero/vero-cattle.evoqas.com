# Stage F1 — Assumptions and Purchase Plan (steps 1 and 2)

## What you can do now
Open a study → **1. Assumptions** and **2. Purchase Plan** are live. The first time you open one, the plan is built from your own history (sales, purchases, mortality). If you have no sales yet, you get a blank plan to type into.

**Step 1 Assumptions:** pen capacity and payment days · cattle types (in the plan or not, purchase weight, cycle in months; add a type, remove a type) · yearly price change for sale, purchase and feed · the Low / Base / High scenario table · a list explaining how each starting figure was worked out.

**Step 2 Purchase Plan:** yearly purchase-price change · for each type, head and price per kg by month (a grey price is the one the system works out; type your own to replace it) · "set every month to" and "price for the first 12 months" shortcuts · totals for head bought and purchase cost plus vaccination · the opening herd (head, average weight, months already fed, cost to date, extra batches).

**Both steps:** figures save by themselves about a second after you stop typing, with a status chip (Saved / Saving / Not saved yet / View only / Changed elsewhere). If another person saved the plan first, nothing is overwritten: you are offered "Load the latest". **Rebuild from data** replaces everything you typed (it asks first). Changing the scenario, first month or length at the top saves your waiting figures first, then the server adds or drops months.

## Methodologies (docs/METHODOLOGY_61_70_71_Studies_Prices_Seed_Cycle.md)
- **#61 MonthlyPriceWithYearlyGrowth** — year 1 typed or copied forward; from year 2, typed else same month last year × (1 + growth).
- **#70 PlanSeedFromHistory** — the starting figures from your history (window, top types, growth, capacity). The buy-growth windows are corrected in this stage's doc fix.
- **#71 CycleFitToPhases** — re-fits feeding phases when the cycle changes.

Checked against V8: its own code was run on your 1,148-row sample and the PHP figures match (types, prices, phases, growth, capacity, basis text, purchase cost series).

## New and changed files
PHP: `FsPlanModel`, `FsPriceService`, `FsPlanSeedService`, `FsPurchasePlanService`, `AnalysisStudyController` (+5 actions), `FsStudyService` (plan bar refill), `routes/web.php` (+5 routes).
Vue: `Studies/Show.vue`, `steps.js`, `usePlanDoc.js`, `planFormat.js`, `PlanToolbar.vue`, `Fields/PlanInput.vue`, `Steps/Assumptions.vue`, `Steps/PurchasePlan.vue`.
Tests: PHP — `FsPlanSeedServiceTest` (26), `FsPriceAndPlanModelTest` (34), `FsPurchasePlanServiceTest` (18), `AnalysisStudyPlanControllerTest` (19), `FsStudyServiceTest` (updated); fixtures `tests/fixtures/financial_studies/*` and `tests/Support/FsGolden.php`. JS — `analysisStudyPlan.test.js` (99), `analysisStudies.test.js` (updated), `vuePages.test.js` (parts of a page need no layout).
Mutation check: 31 deliberate breakages of the new code were each caught by a test.

## Run the tests
```
php artisan test tests/Feature/Services/FsPlanSeedServiceTest.php tests/Feature/Services/FsPriceAndPlanModelTest.php tests/Feature/Services/FsPurchasePlanServiceTest.php tests/Feature/Services/FsStudyServiceTest.php
php artisan test tests/Feature/Cattle/AnalysisStudyPlanControllerTest.php tests/Feature/Cattle/AnalysisStudyControllerTest.php
php artisan test tests/Feature/Platform
npx vitest run tests/js/analysisStudyPlan.test.js tests/js/analysisStudies.test.js tests/js/vuePages.test.js
npm run build
```
Then once: `php artisan test` and `npx vitest run`.

## Still open (your decision, recommendations in the scope doc)
Sharing: frozen vs live default · Variance visible to viewers · downloads · who creates links.

## Changes after your first review
- **Cattle types** now come only from your uploaded data (sales, purchases, mortality). No built-in type names are suggested. With no data you simply type the type name.
- The **cattle type box** is wider (at least 260 px, up to 420 px) and the type name column has room.
- **Card colours follow V8**: steps 1–7 (Forecast) green, steps 8–13 (Financial Planning) orange, Share cyan, Variance blue; the step pills, buttons and card top-bars follow.
