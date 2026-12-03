# Stage 2d — More Analysis (the pivot builder)

Cattle Analysis & Planning · port of the V8 "More Analysis" pivot. Methodology **#59 `ApPivotAnalysis`**
(`docs/METHODOLOGY_59_ApPivotAnalysis.md`). All arithmetic is on the server in PHP (money with bcmath);
the page only draws.

## What the user can do
- Four views: **Sales · Purchases · Expenses · Profitability (sales + expenses)**.
- Build a table: drag fields (or double-click / Enter) into **Filters, Columns, Rows, Values**.
- Up to 3 row fields, 3 column fields, 6 values. A field is used once (rows win over columns).
- Click a chip to choose which values to show (search, select all, clear).
- Each value can be shown as a value, or as **% of grand / row / column total** (not for ratio measures).
- Grand totals, subtotals (when 2+ row fields), chart of the first value (line, stacked, grouped or bar).
- Quick views (6 for Sales, 3 each for the others), Reset, Export to Excel.
- Click any number → the lines behind it (first 200, with the true count and sum).
- Arabic / English: texts come from the server in the page language and refresh when the language changes.

## Improvements over V8 (documented behaviour changes)
| V8 | Here |
|---|---|
| Groups with equal totals could interleave | Tie broken by name, a group always stays together |
| Purchase year sorted by size | Sorted as a time dimension (oldest first) |
| Weight band "Unknown" sorted first | Sorted last |
| A cell with no lines shown as 0 in merged lines | Always "–" (empty), never zero |
| No limit on table size | 1,000 rows × 60 columns shown, flag + message, totals still cover everything |

## Files
| File | What |
|---|---|
| `app/Services/ApPivotService.php` | engine: clean, load, group, order, percent modes, chart, drill, Excel |
| `app/Http/Controllers/AnalysisPivotController.php` | meta, values, run, drill, export (company from the server only) |
| `app/Http/Controllers/AnalysisController.php` | `pivot()` page action |
| `routes/web.php` | `ap.pivot`, `ap.pivot.meta|values|run|drill|export` |
| `resources/js/Pages/Analysis/Pivot.vue` | the page (component plan at the top of the file) |
| `resources/js/Layouts/AnalysisLayout.vue` | new tab "More Analysis" (5 tabs) |
| `tests/Feature/Services/ApPivotServiceTest.php` | 64 tests |
| `tests/Feature/Cattle/AnalysisPivotControllerTest.php` | 9 tests |
| `tests/js/analysisPivot.test.js` | 53 tests |
| `tests/js/analysisPages.test.js` | layout test updated for 5 tabs |
| `docs/METHODOLOGY_59_ApPivotAnalysis.md`, this file | documentation |

No migration, no new permission. Same access as the other Analysis tabs ("view analysis").

## Tests and checks
- PHP (Analysis suites): 220 pass (pivot service 64, pivot controller 9).
- JS: 1,254 pass, also with `--experimental-webstorage`. `npm run build` succeeds.
- Mutation checks: 27 changes to the engine and 22 to the page were applied one by one
  (wrong percent reference, reversed order, half-year boundary, quarter formula, COGS leaking into
  expenses, selections on unused fields, size limits, empty cells, stale answers, …); every one was caught.
- Hand-worked fixture: one small farm, every number checked on paper (see the header of the test file).

## Notes
- `ApDataSourceServiceTest` needs MySQL like the rest of the ERP tests; it is not part of this stage.
- Money sums are exact inside the engine (bcmath); the final numbers are sent rounded to 4 decimals.
