# Financial Studies — Full Scope and Building Phases

Product: **Cattle Analysis & Planning** (`cattle_ap`) · Source: `Financial_Studio_Vero_Cattle_V8.html` (Forecast, Financial Planning, Variance, Save & Share)
Status: **Built through F9** (F0–F9 delivered; F9 built without named versions or frozen links, by decision). Methodology numbers #60 onward are reserved for this work.

---

## 1. What the user asked for

1. A new A&P tab **Financial Studies** replaces the two V8 tabs *Forecast* and *Financial Planning*.
2. The tab opens on an **index page** listing every study. A company can create **many studies**.
3. Opening a study shows its work as **13 ordered steps**, plus a **Variance** tab belonging to that study.
4. Every study has its **own Variance**: variance against plan, entering actuals, and price-volume analysis.
5. Every study row in the index has a **Share** button. It creates a link for investors, banks or other stakeholders. They can **open and read** the study, never edit it. The link has an **expiry date**, the owner can **delete it**, and a stakeholder who opens an expired or deleted link sees a clear message.

## 2. The 13 steps (all inside one study)

| # | Step | V8 source | What it holds |
|---|---|---|---|
| 1 | Assumptions | Forecast | Cattle types, plan start and length, capacity, price growth, mortality, scenario drivers, how starting figures were taken from history |
| 2 | Purchase Plan | Forecast | Batches: cattle type × month, head, average weight, purchase price |
| 3 | Feed Stock | Forecast | Feed items, opening stock, forecast prices, coverage days, what the herd needs, weighted-average cost |
| 4 | Feeding & Health | Forecast | Up to 4 feeding phases per type (daily gain, feed cost), vaccination and medicine per head, mortality rate |
| 5 | Herd Flow | Forecast | Read-only monthly herd movement (bought, grown, died, sold, closing) |
| 6 | Selling Prices | Forecast | Monthly sale price per kg per type, yearly growth |
| 7 | Sales & Cost of Sales | Forecast | Read-only revenue and cost of sales by month |
| 8 | Manpower | Financial Planning | Departments and cost centres, title, salary, count, new hires |
| 9 | Expenses | Financial Planning | Four ways to plan an expense, payment terms |
| 10 | CAPEX & Fixed Assets | Financial Planning | Purchases, depreciation, loans taken against assets |
| 11 | Opening Balance & Fundings | Financial Planning | Opening balance sheet, settlement schedules, new loans and equity |
| 12 | Financial Statements | Financial Planning | Monthly income statement, balance sheet, cash flow, by year |
| 13 | Scenarios & Summary | Financial Planning | Low / Base / High, sensitivity, break-even price per kg, peak funding need, cash low point |

Plus, per study: **Variance** (section 6) and **Share** (section 7).

Study-level setting: **one scenario (Low / Base / High) per study**, applied to every step.

## 3. Rules that carry over from the project

- All calculations run **on the server in PHP** (services, thin controllers); money uses **bcmath** strings, physical measures (head, kg, days) stay float. The page does no arithmetic.
- Every calculation gets a written **methodology reference before code** (section 8).
- **Bilingual**, one language at a time; results are written by the server in one language and refetched on language change (same as Reports and Pivot).
- A&P look (`financial-studio.css`), a **Component Plan** at the top of every new page.
- `company_id` always from the server. Excel is only a data source and an export.
- Each phase ships features + PHP tests + JS tests + a doc file + a zip of changed files only. Mutation checks on the calculation tests, as in Stage 2.

## 4. Data model (as built in F0, later tables in their own phase)

| Table | Phase | Purpose |
|---|---|---|
| `fs_studies` | F0 | One row per study: `company_id`, name, notes, plan start month, months, scenario, status (draft / active / archived), created_by, last_opened_at |
| `fs_study_docs` | F0 | The inputs of a study as **three documents with V8's own keys**: `plan` (Forecast), `fin` (Financial Planning), `var` (actuals, notes). One row per study per document, JSON, with a `version` so a stale save is refused |
| `fs_versions` | F9 | Named snapshots of a study's three documents (comparison, and frozen share links) |
| `fs_share_links` | F8 | `study_id`, token (hashed + encrypted copy so the owner can copy it again), label, `expires_at`, `revoked_at`, mode (live / frozen), allowed sections, `version_id` when frozen, created_by, `last_viewed_at`, `view_count` |

Typed actual figures (Variance) live in the `var` document (`a2`), exactly as in V8, so there is no separate actuals table.
Results (herd, statements, variance) are **never stored**: they are recomputed from inputs by the services, so a study can never show numbers that disagree with its own inputs.
Every V8 input and the place it is stored: `docs/FINANCIAL_STUDIES_INPUT_INVENTORY.md`.

## 5. Services (all in `app/Services`, prefix `Fs`)

| Service | Owns | V8 methodology it ports |
|---|---|---|
| `FsStudySeedService` | Starting figures from loaded history (Excel data), blank start when no history | "starting figures taken from the history" |
| `FsPriceService` | Monthly price, blank month copies previous, yearly growth | `MonthlyPriceWithYearlyGrowth` |
| `FsHerdForecastService` | Batches, feeding phases, growth, mortality timing, herd flow, sales, cost of sales | `HerdBatchForecast`, `MortalityTiming` |
| `FsFeedStockService` | Consumption, coverage purchasing, weighted-average cost | `FeedStockCoveragePurchasing` |
| `FsFinancialPlanService` | Manpower, expenses with payment terms, CAPEX, loans, opening balance settlement, monthly statements | `MonthlyFinancialPlan` |
| `FsScenarioService` | Low / Base / High, sensitivity, break-even price, peak funding, cash low point | scenarios part of the plan engine |
| `FsVarianceService` | Plan vs actual by month and year to date | `VarianceAnalysis`, `VarianceByMonthAccumulated` |
| `FsPriceVolumeService` | Revenue variance split into head, weight and price effects (sum equals actual minus plan exactly) | revenue explanation in V8 |
| `FsShareService` | Create, expire, revoke, resolve links; builds the read-only view | new |
| `FsExportService` | Excel workbook and Board pack data | Save & Share |

## 6. Variance (inside each study)

Three pages, as in V8, now per study and against that study's own plan and scenario:

1. **Income statement variance** — actual minus plan by month and year to date for herd lines (head bought and sold, sale weight, daily gain, mortality, prices per kg, feed cost) and for income statement lines (revenue, cost of sales, gross profit, S&M, G&A, EBITDA …). Each line knows whether higher is good or bad.
2. **Actual figures** — type the actuals of a closed month, or take them from the Data tab; typed figures win. Template download and upload.
3. **Price and volume analysis** — revenue variance explained by head, weight and price effects.

## 7. Sharing (new, not in V8)

**In the index table:** a *Share* button per study opens a dialog:
- choose the **expiry date** (default 30 days, maximum set in settings), a label (e.g. "Bank — Misr"), which **sections** the viewer may see, and live or frozen;
- *Create link* → the link is shown with a Copy button;
- below it, the study's existing links: label, created, expires, views, status (active / expired / deleted) and a **Delete** button.

**For the stakeholder (no account, no login):**
- The link opens a **read-only** view of the study: all pages the owner allowed, charts, statements, print. No input fields, no save, no export unless the owner allowed it.
- **Expired or deleted link** → a plain page: "This link has expired or was removed. Please ask the sender for a new one." The message is the same for both, so an outsider learns nothing.
- Wrong / guessed token → same message.

**Security design:** long random token (≥ 40 characters), looked up by hash; the view route is outside the login group, rate-limited, `noindex`, no cookies needed, read-only by construction (the shared controller exposes only GET and only the allowed sections, and never touches the edit routes). The view shows no company data beyond that study. Every open is counted.

**Decisions (confirmed by the owner on 2 Dec 2026):**

| Question | Recommendation |
|---|---|
| Live or frozen? | **Live is the default**: the viewer always sees the current plan (a bank following the plan month by month). Frozen stays available as a per-link option for a fixed snapshot |
| Can viewers see Variance and actuals? | **Confirmed:** hidden by default; the owner ticks "show Variance" per link |
| Download for viewers? | **Confirmed:** off by default; the owner allows PDF / print per link |
| Who may create links | **Confirmed:** Company Admin and users with the new permission `edit financial studies` |
| What the owner can tick per link *(as built in F8)* | Three parts — Forecast (steps 1–7), Financial Planning (steps 8–13), Variance — because they are the three stored documents; hiding a single step would only hide it on screen. Frozen links wait for named versions (F9); the maximum life of a link is a setting (365 days default) |

## 8. Methodologies to write (before the matching code)

#60 `HerdBatchForecast` · #61 `MonthlyPriceWithYearlyGrowth` · #62 `MortalityTiming` · #63 `FeedStockCoveragePurchasing` · #64 `MonthlyFinancialPlan` · #65 `ScenarioAndSensitivity` · #66 `VarianceAnalysis` · #67 `VarianceByMonthAccumulated` · #68 `RevenueHeadWeightPriceEffects` · #69 `StudyShareLinkLifecycle`.
Each has formulas, variables, step-by-step, assumptions, edge cases and pseudocode, derived from the V8 code line by line (the V8 file refers to an earlier scope document that is not in this project, so the code is the source).

## 9. Permissions and access

- New permission module **`financial_studies`** (view / create / edit / delete) — the permission total goes from 144 to 148. *create* = new study and copy · *edit* = inputs, plan bar, archive, share · *delete* = delete.
- The study pages open for users with `view financial_studies`; Super Admin and Company Admin always.
- Viewers via share link have **no user and no permissions**; they only reach `/shared/{token}`.
- Studies are scoped by company; a user can never open another company's study or link.

## 10. Building phases

Each phase ends with: tests passing (PHP + JS), mutation checks, `npm run build`, a stage doc, a zip of only the new and changed files.

| Phase | Content | Main deliverables |
|---|---|---|
| **F0 Foundation** ✅ | Tab, index page, create / rename / duplicate / archive / delete study, plan bar, the 13-step frame + Variance + Share placeholders, permission module, `fs_studies` + `fs_study_docs`, document API with version check, input inventory | migrations 000033–000034, `FsStudy` / `FsStudyDoc`, `FsStudyService`, `AnalysisStudyController`, `Studies/Index.vue`, `Studies/Show.vue`, `steps.js`, 74 PHP + 61 JS tests |
| **F1 Assumptions and Purchase Plan** ✅ | Steps 1–2, seeding from history, price series, scenario drivers | `FsStudySeedService`, `FsPriceService`, #61, pages |
| **F2 Feeding, Health and Feed Stock** ✅ | Steps 3–4 | `FsFeedStockService`, #63 |
| **F3 Herd Flow, Selling Prices, Sales & Cost of Sales** ✅ | Steps 5–7, the herd engine | `FsHerdForecastService`, #60, #62 |
| **F4 Manpower, Expenses, CAPEX** ✅ | Steps 8–10 | first part of `FsFinancialPlanService` |
| **F5 Opening Balance, Fundings, Financial Statements** ✅ | Steps 11–12, settlement schedules, loans, statements by month and year | rest of `FsFinancialPlanService`, #64 |
| **F6 Scenarios and Summary** ✅ | Step 13, Low / Base / High, sensitivity, break-even, peak funding | `FsScenarioService`, #65 |
| **F7 Variance** ✅ | Per-study Variance: actuals entry, template/upload, income statement variance, price-volume | `FsVarianceService`, `FsPriceVolumeService`, #66–68, actuals table |
| **F8 Sharing** ✅ | Share dialog in the index, links, expiry, delete, read-only viewer, expired page | `FsShareService`, `fs_share_links` (migration 000035), `SharedStudyController`, `Shared.vue`, `SharePanel.vue`, #69, 59 PHP + 31 JS tests — see `docs/STAGE_F8_Sharing.md` |
| **F9 Excel, Board pack ✅ (versions skipped by decision)** | Named versions and comparison, Excel workbook, printable pack, performance, final audit, master document update | `FsExportService`, docs |

**Order note:** F0 first, then F1→F6 follow the V8 dependency chain (each step feeds the next). F7 needs the plan to exist. F8 can move earlier if you want to demo sharing sooner; it only needs F0 and any readable step.

## 11. How correctness is proven

- **Parity with V8:** for each engine phase, the same inputs are run through the V8 file and through the PHP service; results must match to the cent. The V8 results become the golden fixtures.
- Hand-worked small fixture ("one small farm") with the arithmetic written in the test header.
- Invariants as tests: herd opening + bought − died − sold = closing; balance sheet balances every month; cash flow closing cash = balance sheet cash; head + weight + price effects = actual minus plan revenue exactly.
- Share link: expired, deleted, wrong token, other company's study, edit attempt through a shared URL, all refused.
- Mutation checks on every calculation file.

## 12. Known V8 behaviours to decide on (not silently changed)

1. V8 recalculates live in the browser while typing. On the server this becomes a short-delay request after each change; if it feels slow on large studies, the fallback is a "Recalculate" button for the heavy steps (11–13).
2. V8 keeps one plan per browser. Here a study is saved in the database; autosave per step, with a visible "saved" state.
3. V8 "Save plan as file / open plan file" becomes **Duplicate study**, **Versions**, and **Excel export**. Importing a V8 plan file is not planned unless you ask.
4. The V8 Save & Share tab (versions, comparison, Excel, Board pack) is spread across F9 and the Share dialog; it is no longer a separate tab.

## 13. Out of scope for now

ERP-connected data source for actuals (Data source setting exists but is not connected), Odoo, email delivery of links (the owner copies the link), password-protected links, per-viewer tracking by name.
