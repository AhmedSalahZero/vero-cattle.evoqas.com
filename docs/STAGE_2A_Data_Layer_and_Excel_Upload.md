# Stage 2a — Data layer and Excel upload (Analysis & Planning)

## What the user gets
A new **Data** tab in Cattle Analysis & Planning. Five Excel data sets feed the analysis:

| Data set | One row is | Upload does |
|---|---|---|
| Sales and herd data | one head sold | replaces |
| Purchases | one purchase batch | replaces |
| Mortality | one month and cattle type | **adds** (can also be typed in) |
| Expenses | one expense | replaces |
| Financial statements | one statement line, one column per month | replaces |

For each: download template · upload · **check dialog** (missing columns, rows read / loaded / rejected, warnings, every issue with its Excel row number, and "this will replace N rows") · confirm · view data (search, pages) · export · clear (asks first).
Also on the page: sales data-quality list (11 checks), herd on hand (bought − sold − died), mortality entry table.

## Safety rules built in
- Nothing is saved at upload. The file is checked and held for 30 minutes; only **Confirm** saves.
- A check can be confirmed once, only for its own data set, only by the user and company that uploaded it.
- A file with no loadable row cannot be confirmed.
- The company always comes from the server, never from the form.
- Viewing/downloading needs "view analysis"; uploading, clearing, mortality entry need "edit analysis" (Super Admin and Company Admin always).
- Save happens in one database transaction; every upload is logged in `ap_uploads`.

## Files
| File | Purpose |
|---|---|
| `database/migrations/2026_30_06_000032_create_ap_data_tables.php` | 6 tables (run `php artisan migrate`) |
| `app/Services/ApDatasets.php` | column definitions, names, types |
| `app/Services/ApWorkbookReader.php` | reads and validates Excel/CSV |
| `app/Services/ApDataStore.php` | saves, summarises, quality checks, herd |
| `app/Services/ApWorkbookWriter.php` | templates and exports |
| `app/Http/Controllers/AnalysisDataController.php` | the Data tab endpoints |
| `routes/web.php` | `ap.data.*` routes |
| `resources/js/Pages/Analysis/Data.vue` | the page |
| `resources/js/Layouts/AnalysisLayout.vue` | new "Data" tab |
| `docs/METHODOLOGY_56_ApExcelUploadValidation.md` | the rules in detail |

## Tests
- `ApWorkbookReaderTest` 25 · `ApDataStoreTest` 17 · `AnalysisDataControllerTest` 19 (PHP; no MySQL needed — each uses its own in-memory database via `tests/Support/ApSqliteScaffold.php`)
- `analysisData.test.js` 17 (Data page) · `analysisPages.test.js` updated for the third tab
- Full JavaScript suite: 15 files, 1,137 tests pass; `npm run build` OK. Mutation checks on reader, store and page all caught.

## Next
2b Overview → 2c the 22 reports and ratios → 2d pivot.
