# Stage 2b — Overview (Analysis & Planning)

## What the user gets
The home page of Analysis & Planning now carries the **Overview**, ported from the approved V8 screen:

- **Period bar** — presets (Last 12 months · Year to date · Last year · All data), start and end dates, and the **comparison**: same dates one year earlier, the period just before, or custom dates. A line states exactly what is compared with what. The presets are counted from the **last sale date in the data**, not from today.
- **8 tiles**, each with its change against the earlier period (green better / red worse): Sales · Head sold · Average sale weight · Sale price per kg · Margin per head · Gross margin (change in points) · Daily gain · Largest customer (turns amber from 40 %).
- **4 charts**: sales by month and cattle type (top 5 + "Other types") · sale vs purchase price per kg · sales by customer (top 7 + "Other") · margin per head by cattle type (types with 5+ head).
- **What deserves attention** — rules worked out from the data (customer concentration ≥ 40 %, gross margin down ≥ 2 points, daily gain down ≥ 10 %, customers who stopped buying (≥ 5 % of earlier sales), cattle types losing money per head, best feeding duration, data checks that need a look).
- Print button; full English and Arabic.

## How it works
All arithmetic is on the **server** in `ApOverviewService` (Methodology **#57 `ApOverviewComparison`**, in `docs/`). Money is summed with bcmath. The page asks `GET /analysis/overview` each time the period changes and only draws the answer. The company always comes from the server; viewing needs "view analysis".

"Open report" buttons from V8 are not shown yet — they appear in Stage 2c when the reports exist. The data-checks line already links to the Data tab.

## Files
| File | Purpose |
|---|---|
| `docs/METHODOLOGY_57_ApOverviewComparison.md` | formulas, rules, edge cases |
| `app/Services/ApOverviewService.php` | periods, measures, charts, attention list |
| `app/Http/Controllers/AnalysisOverviewController.php` | JSON endpoint |
| `routes/web.php` | `ap.overview.data` |
| `resources/js/Components/Analysis/AnalysisOverview.vue` | the Overview |
| `resources/js/Components/Analysis/ApChart.vue` | 4 small SVG charts (approved palette tokens, thin marks, legend for 2+ series, hover text) |
| `resources/js/Pages/Analysis/Home.vue` | now shows status tiles + Overview |

## Tests
- PHP: `ApOverviewServiceTest` 34 (hand-worked farm: 3 sales vs 2) · `AnalysisOverviewControllerTest` 5 — mutation checks on every threshold and period rule
- JS: `analysisOverview.test.js` 34 · `analysisPages.test.js` updated. Full suite 16 files / 1,171 tests; `npm run build` OK.
- One guard in the feeding-duration rule (skip "Unknown") cannot be reached with the current data tables, because the purchase date is required; it stays as a safety net.

## Next
2c — the 22 analytical reports and 16 ratios (each with its own methodology reference), then 2d — the pivot.
