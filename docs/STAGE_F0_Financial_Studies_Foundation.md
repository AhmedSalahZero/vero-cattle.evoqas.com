# Stage F0 — Financial Studies: Foundation

Phase F0 of `docs/FINANCIAL_STUDIES_SCOPE_AND_PHASES.md`. Built, tested, mutation-checked.

## What the user gets

- A new A&P tab **Financial Studies** (after More Analysis). *Forecast* and *Financial Planning* of V8 become steps of one study.
- **Studies list:** table with name, notes, status (Draft / Active / Archived), scenario, plan period and length, which inputs exist (Forecast / Financial plan / Variance), last change. Filters Current / Archived / All, search by name or notes.
- Row buttons: **Open · Share · Edit · Duplicate · Archive / Restore · Delete**. Share is present but disabled until phase F8. Each button shows only to users who may use it. Delete asks first and names the study.
- **New study:** name, notes, plan start month (default next month), length (12/18/24/36/48/60), scenario.
- **One study:** the *plan bar* (scenario, first month, length — works now and applies to the whole study), then the 13 steps in one row of tabs: 1 Assumptions · 2 Purchase Plan · 3 Feed Stock · 4 Feeding & Health · 5 Herd Flow · 6 Selling Prices · 7 Sales & Cost of Sales · 8 Manpower · 9 Expenses · 10 CAPEX & Fixed Assets · 11 Opening Balance & Fundings · 12 Financial Statements · 13 Scenarios & Summary — then **Variance** and **Share**. Back / Next between steps; the address (`?step=`) follows the open step.
- Each page opens now and says which phase builds its screen and exactly which inputs it will hold (taken line by line from V8). Nothing pretends to be finished.

## Behind it

| Item | Detail |
|---|---|
| Migration `…000033` | `fs_studies`, `fs_study_docs` (cascade on company delete) |
| Migration `…000034` | adds the four `financial_studies` permissions to existing databases (idempotent) |
| Models | `FsStudy`, `FsStudyDoc` |
| Service | `FsStudyService` — list, find (company-scoped), create, rename/status, plan bar, duplicate, delete, document read/save |
| Controller | `AnalysisStudyController` — 9 routes under `/analysis/studies`, names `ap.studies*` |
| Permission | module `financial_studies` (view / create / edit / delete). Super Admin and Company Admin always. Added to the seeder, the user form (group *Analysis & Planning*) and `UserController` |
| Input storage | three documents per study — `plan`, `fin`, `var` — with V8's own keys, JSON, each with a **version**. See `FINANCIAL_STUDIES_INPUT_INVENTORY.md` |

## Rules built in

1. **Company safety:** the company always comes from the server; a study of another company answers 404 for every action, including reading or saving its documents.
2. **Nothing typed is lost:** a document is stored exactly as sent (Arabic readable, `22.0` stays `22.0`); a save must name the version it was based on, and a stale save answers **409** with the current version and changes nothing.
3. **One truth for the plan bar:** the study's scenario / start / length columns and the `plan` document's `scen` / `start` / `n` always agree, whichever side changes. Nonsense in the document never reaches the columns.
4. **Names:** trimmed, ≤150 characters, unique per company ignoring case (Arabic too); a copy is "Name (copy)", "(copy 2)", …
5. A copy carries every input but starts at version 1 and never shares anything with the original.
6. Deleting a study deletes its documents; deleting a company deletes its studies.
7. Results are never stored (later phases recompute them).

## Tests

| Suite | Tests |
|---|---|
| `tests/Feature/Services/FsStudyServiceTest.php` (SQLite) | 51 |
| `tests/Feature/Cattle/AnalysisStudyControllerTest.php` (SQLite) | 26 |
| `tests/js/analysisStudies.test.js` | 64 |
| `tests/js/analysisPages.test.js` | updated for six tabs |

Totals now: Analysis PHP 297 pass in the sandbox; JS **1,318** pass (also with `--experimental-webstorage`); `npm run build` OK.

Mutation checks: ~95 deliberate breaks of the service, controller and pages; every one is caught except four that cannot be told apart in the test database: the row lock (`lockForUpdate`, needs MySQL), the explicit document delete (the cascade does the same), and two request filters that the service repeats anyway.

## Not run here (need MySQL on your machine)

`tests/Feature/Platform/ProductAccessFlowTest.php` and the rest of the MySQL suites. After copying the files run:

```
php artisan migrate
php artisan test
npm run test
```

The migration `…000034` gives existing databases the new permissions; tick **Financial Studies** for each non-admin user in the user form.

## Next

F1 — Assumptions and Purchase Plan (steps 1–2), with seeding from history and the price series (#61).
