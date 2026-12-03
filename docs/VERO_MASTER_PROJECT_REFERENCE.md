# VERO Cattle Management System
## Master Project Reference Document

> **Current Totals (counted from the code, 1 Dec 2026):** 47 controllers · 24 services · 56 models · 89 Vue page files (+ 21 components/layouts) · 59 methodologies · 93 migration files (90 project + 3 Laravel defaults) · 63 CoA accounts · 144 permissions / 7 role labels · 941 PHP tests · 1,254 JS tests
>
> **Two products, one codebase:** **Cattle ERP** (`cattle_erp`) and **Cattle Analysis & Planning** (`cattle_ap`).
>
> ⚠️ The older totals ("35 controllers · 8 services · 71 migrations …") were counted by a different method and are **not comparable** with these. These are the real file counts.

---

## Table of Contents

1. [Project Overview](#1-project-overview)
2. [Architecture & Hierarchy](#2-architecture--hierarchy)
3. [Build Status](#3-build-status)
4. [Non-Negotiable Rules](#4-non-negotiable-rules)
5. [Locale System](#5-locale-system)
6. [Controller Conventions](#6-controller-conventions)
7. [Roles, Permissions & Product Access](#7-roles-permissions--product-access)
8. [Accounting Architecture](#8-accounting-architecture)
9. [Cattle Analysis & Planning (A&P)](#9-cattle-analysis--planning-ap)
10. [Known Bugs Fixed](#10-known-bugs-fixed)
11. [File Locations Reference](#11-file-locations-reference)
12. [Documented Methodologies](#12-documented-methodologies)
13. [Tests](#13-tests)
14. [Session Build Log](#14-session-build-log)
15. [Remaining Work](#15-remaining-work)

---

## 1. Project Overview

| Item | Value |
|---|---|
| **App Name** | VERO Cattle Management System |
| **Products** | Cattle ERP · Cattle Analysis & Planning (A&P) |
| **Stack** | Laravel 12 · Vue 3 · Inertia.js · Tailwind CSS · Spatie Permissions · MySQL · Laravel Herd |
| **Languages** | Arabic (RTL, primary) / English (LTR) — fully bilingual |
| **Currency** | EGP (Egyptian Pound) by default |
| **Accounting Modes** | Standalone **or** Odoo Enterprise 18/19 integration (dual-mode, same codebase) — Odoo not built yet |
| **Architecture** | Company → Farm → Everything |
| **Working method** | Each stage = features + tests + a doc file; methodology reference written **before** calculation code; calculations on the **server** (PHP); Excel upload is a data source only |

---

## 2. Architecture & Hierarchy

```
Company (top-level tenant)
  ├── Products it subscribed to        (company_products: cattle_erp, cattle_ap)
  └── Farm (one company owns many farms)
        ├── Lot               (a pen/batch of animals)
        ├── Animal            (individual or bulk-entry)
        ├── Health / Vaccination / Breeding / Calving
        ├── Feed / Rations / Consumption / Feed Mixing
        ├── Weight Records
        ├── Procurement / Inventory
        └── Slaughter / Sales

Company (also owns)
  ├── Users                   (permissions per user via Spatie)
  ├── Accounting              (Accounts, FiscalYears, JournalEntries, etc.)
  ├── Fixed Assets
  ├── Farm Cost Allocations   (labor & overhead absorption)
  ├── Settings lookups        (animal breeds, inventory item templates)
  ├── Budget / Reports / Statements / Dashboard
  └── A&P data (ap_* tables)  (uploaded Excel data for Analysis & Planning)
```

### Scoping Rules

- Accounting tables scope to `company_id`
- Operational tables scope to both `company_id` **and** `farm_id`
- `journal_lines` bridges to `farm_id / lot_id / animal_id` for cost-centre reporting
- `company_id` is **always** derived server-side — never trusted from user input
- Super Admin has `company_id = null`: they **enter** a company (session `selected_company_id`) and every controller reads it through `Controller::resolveCompanyId($request)` (see §6.5)
- Deleting a company is a real delete (`forceDelete()`): `ON DELETE CASCADE` on `company_id` across all company tables, users set to NULL; blocked only while the company has users

---

## 3. Build Status

### ✅ Completed — Cattle ERP

| Layer | Items |
|---|---|
| **Database Schema** | 93 migration files — complete |
| **Models** | 56 models |
| **Seeders** | `SuperAdminSeeder` · `RolesAndPermissionsSeeder` (144 permissions, 7 role labels) · `ChartOfAccountsSeeder` (63 accounts) · `DatabaseSeeder` |
| **Phase 1** | Company, User, UserTask, Farm |
| **Phase 2** | Lot, Animal (+BornCreate, Show), WeightRecord, Procurement (cattle + inventory POs), HealthRecord, Vaccination, Breeding, Calving, FeedItem, Ration, FeedConsumption, **FeedMixing**, Inventory, InventoryLocation, Slaughter, Sales, FixedAsset |
| **Phase 3 (Accounting)** | Account, FiscalYear, JournalEntry (+Journal Book report), OpeningBalance, ApInvoice, ArInvoice, Payment, BankStatement, Budget, FxRate |
| **Phase 4 (Intelligence)** | FinancialReportService, LivestockIntelligenceService, DashboardService; ReportController, AnalyticsReportController, **StatementController** (Account Ledger, Customer, Supplier, Inventory statements) |
| **Partners** | Suppliers, Customers, Partner Link architecture |
| **Farm Cost Allocation** | `FarmCostAllocationController` · `FarmCostAllocationService` · Methodology #48 |
| **Platform** | `LauncherController` (intro page), `SettingsController` (animal breeds, inventory item templates), `ProfileController`, Auth controllers (9), `CopyCompanyToDevController` |
| **Console commands** | `demo:seed` (full demo company with history, through the app's own routes) · `vero:audit-sa-company` · `vero:post-livestock-receipt-journals` |
| **Middleware** | `CheckSubscriptionActive` · `EnsureProductAccess` (`erp.access` fail-closed guard + `product:cattle_ap`) · `HandleInertiaRequests` |
| **Auto-Posting** | T1 (livestock receipt), T2 (AP accrual match), T3 (health/medicine), T4 (vaccination), T5a/T5b (sale confirm/cancel), farm overhead accrual & settlement, feed mixing start/finish/cancel, fixed asset purchase (payment account selectable) |
| **Audit Fixes** | `bcmath` throughout all financial calculations · `lockForUpdate()` on all concurrent writes · SoftDeletes on 5 financial models · Super Admin company context (27 controllers) |

### ✅ Completed — Cattle Analysis & Planning (see §9)

| Stage | Items |
|---|---|
| **Stage 1** | Product access (`company_products`), launcher, data-source setting (Excel / ERP), Home, Settings, own page shell (`AnalysisLayout`) |
| **2a** | Data layer + Excel upload (5 data sets: sales, purchases, mortality, expenses, statements), checks, templates, export |
| **2b** | Overview (period + comparison, KPIs, charts, attention rules) |
| **2c** | 22 analytical reports (Sales 9 · Purchasing 4 · Expenses 5 · Ratios 4), Excel export per report |
| **2d** | **More Analysis** — the pivot builder (4 views, drag-and-drop, % of totals, subtotals, chart, click-through, Excel) |

### ⏳ Remaining

| Priority | Module | Notes |
|---|---|---|
| Next | **A&P Planning section** | Ported from the V8 HTML file (`Financial_Studio_Vero_Cattle_V8.html`) — calculations on the server |
| Phase 5 | Odoo Integration | `OdooService`, adapters, sync queue, `OdooSyncLog` (model exists) |
| Future | `ForecastService` | Cash flow forecast |
| Future | `OdooJournalSync` | `OdooAccountingDriver` pending |
| Housekeeping | Remove unused `vue-i18n`; vitest upgrade; review leftover files | Not blocking |
| Cancelled | `RationService` | Feed consumption already covers it |

---

## 4. Non-Negotiable Rules

### 4.1 Methodology Rule

> **Every** calculation, formula, algorithm, data transformation, scoring logic, financial computation, or any mathematical/business logic must follow this exact structure.

**Step 1 — Before any code, produce:**

```
📌 METHODOLOGY AND LOGIC REFERENCE
Reference Name: <PascalCaseUniqueName>

Formulas:       KaTeX notation
Variables:      table of all symbols/constants
Step-by-step:   numbered Input → Processing → Output breakdown
Assumptions:    explicit list
Why chosen:     rationale
Edge cases:     explicit handling for each
Pseudocode:     language-agnostic block
```

**Step 2 — Implementation code** with inline comment:

```php
// 📌 METHODOLOGY REFERENCE: <ReferenceName> (#NN)
```

**Step 3 — End with:**

```
Logic Reference saved. You can reuse this exact methodology by asking me to reference: <ReferenceName>
```

#### Calculations Go in Services

`app/Services/` is the **only** place calculations live. Controllers stay thin — they call services, not calculate.

| Service | Owns |
|---|---|
| `FinancialReportService` | Trial Balance, P&L, Balance Sheet, Cash Flow |
| `LivestockIntelligenceService` | ADG/FCR, WAC, COGS, Gross Margin, Break-Even Weight |
| `DashboardService` | KPI assembly, alert counts, chart series |
| `HealthRecordService` | Medicine stock check, decrement, restore, delta on update |
| `InventoryLocationService` | Fan-out new item, sync new location, atomic transfer, stock summary |
| `LivestockReceiptService` | Animal PO receipt confirmation (+ arrival weight record), T1 journal posting, force close |
| `InventoryReceiptService` | Inventory PO receipt confirmation, WAC update, T1 journal posting |
| `FarmCostAllocationService` | Animal-days computation, overhead accrual/settlement, COGS read |
| `FeedMixingService` | Feed mixing start / finish / cancel, WIP posting (#53) |
| `AnimalLotHistoryService` | The only writer of `animal_lot_history` (one open row per animal in a lot) |
| `CompanySubscriptionService` | Expiry, days remaining, expires-soon |
| `ProductAccessService` | Products a company may use, landing page, company validity (#54) |
| `ApDataSourceService` | A&P data source: Excel or ERP-from-date (#55) |
| `ApWorkbookReader` / `ApDatasets` / `ApDataStore` | A&P Excel reading, data-set rules, storing, checks (#56) |
| `ApOverviewService` | A&P overview, period/comparison, sold-head rows (#57) |
| `ApReportKit` + `ApSalesReports` + `ApPurchaseExpenseReports` + `ApRatioReports` + `ApReportService` | A&P 22 reports (#58) |
| `ApPivotService` | A&P pivot "More Analysis" (#59) |
| `ApWorkbookWriter` | Builds .xlsx files (A&P exports) |
| `ForecastService` *(pending)* | Cash flow projections |

#### Monetary Arithmetic Rule — `BcmathMonetaryPrecision` (#38)

All monetary calculations **must** use `bcmath` — never PHP float arithmetic.

**Applies to:** every financial controller and service (journal, invoices, payments, sales, inventory, feed consumption, receipts, farm cost allocation, feed mixing, A&P pivot/reports for money sums).

**Exception:** Physical measurements (kg, days) stay as `float` — `$adg`, `$gain`, `$feedDm` are not monetary values.

---

### 4.2 Bilingual Form Rule

#### Core Principle

All CreateEdit forms show **one language at a time**, driven by the global locale from `useLocale()`.

- `locale === 'en'` → show `_en` fields, English labels/placeholders
- `locale === 'ar'` → show `_ar` fields, Arabic labels/placeholders, `dir="rtl"`
- Both `_en` and `_ar` values are **always submitted together** regardless of active locale
- **Never** show `name_en` and `name_ar` as two simultaneous visible inputs on the same form

#### Validation Rules

- EN mode → `name_en` required, `name_ar` nullable
- AR mode → `name_ar` required, `name_en` nullable
- **Never** mark both `_en` and `_ar` required simultaneously
- Always add a cross-field guard — at least one of the pair must be non-null:

```php
if (empty($validated['name_en']) && empty($validated['name_ar'])) {
    throw \Illuminate\Validation\ValidationException::withMessages([
        'name_en' => __('validation.required', ['attribute' => 'name']),
    ]);
}
```

#### Database Rules

- All `_en` / `_ar` column pairs **must be nullable** at DB level (`->nullable()`)
- Exception only if business explicitly requires both — must be stated explicitly

#### Controller Rules

Every controller with bilingual fields **must**:

1. Call `sanitizeNullableFields()` **before** `validate()` in both `store()` and `update()`
   - Converts `''` → `null` (Inertia always sends empty string; Laravel `nullable` requires actual `null`)
   - `sanitizeNullableFields()` lives in **base `Controller.php` only** — never copy it to individual controllers
2. Set all `_en` / `_ar` validation rules to `nullable|string|max:255`
3. Include the cross-field guard after validation

#### Vue Rules

- Active language field: visible, submitted normally
- Counterpart field: `v-show="false"` with `v-model` — **never** `<input type="hidden">` (Vue 3 does not sync `v-model` on `type="hidden"`)
- Both fields always present in `useForm({})` so both are always submitted
- Same rule for any field that must be submitted but is conditionally hidden: use `v-show`, **never** `v-if` (a removed element is not submitted)

#### Applies To Every Module

`farms` · `lots` · `animals` · `feed_items` · `rations` · `suppliers` · `customers` · `vaccines` · `inventory_items` · `accounts` · `companies` · `fixed_assets` · `animal_breeds` · `inventory_item_templates` · any future table with `_en` / `_ar` pairs

---

### 4.3 Component Plan Rule

Before building any Vue page, produce a Component Plan covering:

```
1. Props shape          — exact data received from controller
2. Actions available    — create / edit / delete / toggle-active / other
3. Table / grid columns — what is displayed and in what order
4. Filters / search     — which fields are filterable
5. Permission guards    — which roles see which actions/sections
6. Mobile / RTL         — responsive breakpoints, dir handling, text alignment
```

(New pages keep this plan as a comment block at the top of the `.vue` file.)

---

### 4.4 Vue Design Standard

#### Theme (Cattle ERP)

- **Dark-first.** Default is dark mode
- `--cv-` CSS tokens from `app.css` are the **only** source of color — never hardcode hex
- Never use plain Tailwind color classes (`bg-green-500`, etc.)
- Tailwind used **only** for spacing, flex, grid, sizing

#### Theme (Cattle Analysis & Planning)

A&P has **its own look**, copied unchanged from the approved V8 prototype: `resources/css/financial-studio.css`
(classes: pagehead, lead, actions, btn / btn-amber / btn-line / sm, tiles / tile, card, dgrid, tw, modal / modal-bg, badge, inp / sel / fld, seg, pbar, note, empty, subtabs, chip, zone, fitem …; chart colours `--c1…--c8`, `--neg`, `--pos`). Page shell is `Layouts/AnalysisLayout.vue`. Charts are plain SVG (`Components/Analysis/ApChart.vue`) — no chart library.

#### Four-Color Accent System (ERP)

| Color | Token | Role |
|---|---|---|
| Green | `var(--cv-green-bright)` | Brand · healthy · active · success |
| Amber | `var(--cv-amber)` | CTAs · eyebrows · warnings · primary buttons |
| Blue | `var(--cv-blue-text)` | All numeric data · metrics · info badges |
| Red | `var(--cv-danger-text)` | Alerts · critical · danger |

#### Page Structure (every ERP module page)

```html
<div class="cv-page-hero">
  <div class="cv-page-hero-eyebrow">Module Name</div>
  <div class="cv-page-hero-title">Page Title</div>
  <div class="cv-page-hero-sub">Subtitle / context line</div>
  <div class="cv-page-hero-actions">
    <!-- Primary CTA: cv-btn cv-btn-amber -->
    <!-- Secondary:   cv-btn cv-btn-ghost -->
  </div>
</div>
<div class="cv-page">
  <!-- content -->
</div>
```

#### Index Pages — Card Grid, Not Tables

- Layout: `repeat(auto-fill, minmax(320px, 1fr))`
- Each card has: colored accent stripe · gradient avatar · bilingual name · status badge · action buttons
- Delete confirmation: modal with blur backdrop, danger icon, `cv-btn-danger` confirm

> **Exception:** Data-heavy modules where a card grid is impractical (Procurement, Budget, AP/AR Invoices) use a compact `cv-table` layout instead.

#### Index-Only Pattern (Panel/Modal CRUD)

**Modules WITH `/create` and `/{id}/edit` routes:**
Farms · Lots · Animals · Companies · Health Records · Procurement · Sales · Feed Mixing · Fixed Assets

**Modules WITHOUT those routes (index-only, panel/modal CRUD):**
Feed Items · Rations · Feed Consumption · Weight Records · Vaccinations · Breeding · Calvings · Payments · Bank Statements

#### CreateEdit Pages — Numbered Section Cards

- `mode` prop: `'create'` or `'edit'` — one component handles both
- Each section in a `cv-card` with gradient number badge (1, 2, 3…)
- Never one giant flat form
- Live preview in hero header (avatar + title update as user types)

#### Key Component Rules

| Element | Rule |
|---|---|
| Status columns | Always `cv-badge` — never plain text |
| Inputs | `cv-input` / `cv-select` / `cv-textarea` |
| Icons | Inline SVG, `viewBox="0 0 24 24"`, `fill="none"`, `stroke="currentColor"`, `stroke-width="1.7"` — must be domain-meaningful |
| Modals | `cv-modal-backdrop` · `cv-modal` · `cv-modal-header/body/footer` |
| Text alignment | Always `text-start` (logical) — never `text-left` |
| Primary button | `cv-btn cv-btn-amber` — never plain green |
| Numbers | Locale-aware formatting for Arabic |
| Scoped CSS | Only for elements genuinely new and not in `app.css` — **never** redefine global `cv-` classes in scoped style blocks |

#### What Never To Do

- No hardcoded hex colors in `.vue` files
- No flat table-only index pages (unless justified by data density)
- No cold white / near-white backgrounds — use `cv-bg-card`
- No `<input type="hidden">` for bilingual counterpart fields
- No inline styles except for dynamic values (widths, percentages)
- No generic placeholder icons
- No scoped CSS overriding global `cv-` classes
- No Options API components with `template: '...'` string — Vite ships without the runtime compiler; string templates render empty silently. Always use inline `v-for` in the parent template (or render functions `h()`)
- No `router.post()` without an explicit error display block — its validation errors are silent otherwise

#### Reference Files

| File | Purpose |
|---|---|
| `app.css` | All `--cv-` tokens — single source of truth (ERP) |
| `financial-studio.css` | A&P look (copied from V8) |
| `AuthenticatedLayout.vue` | ERP shell, sidebar, header, RTL patterns, company chip |
| `AnalysisLayout.vue` | A&P shell, tabs, user menu |
| `Companies/Index.vue` | Card grid index reference |
| `Companies/CreateEdit.vue` | Numbered section form reference |
| `Animals/Index.vue` | Grouped collapsible list reference |
| `Animals/CreateEdit.vue` | Multi-mode form (bulk avg / bulk per-unit / single / purchase from PO) |
| `Health/Index.vue` | Global `cv-` classes used directly — no scoped overrides |
| `Analysis/Reports.vue`, `Analysis/Pivot.vue` | A&P pages with Component Plan header |

---

## 5. Locale System

### `useLocale()` Composable

**File:** `resources/js/Composables/useLocale.js`

- Singleton `ref` — one shared locale for the entire app
- Priority: `localStorage` → `auth.user.language` (DB) → `'en'` (fallback)
- `setLocale(lang)` — explicit switch; writes to `localStorage`, updates `<html lang dir>`
- `toggle()` — flips `en` ↔ `ar`
- `n(obj, field)` — bilingual field picker: `n(farm, 'name')` → `farm.name_en` or `farm.name_ar`
- `isRtl` — computed boolean
- `today` — current date string for `:max` on date inputs

### Usage in Every Vue Page

```js
import { useLocale } from '@/Composables/useLocale'
const { locale: lang, isRtl, n, today } = useLocale()
```

**Never** use `usePage().props.auth.user.language` directly for reactive locale — always use `useLocale()`.

### A&P approach

A&P pages use `const L = (en, ar) => (isRtl.value ? ar : en)` for page text. **Report/pivot results are written by the server in ONE language** (`ApReportKit::t(en, ar)`); the page asks the server again when the language changes.

### Route Names

- Language toggle: `route('language.toggle')` → `POST /language`
- Theme toggle: `route('theme.toggle')` → `POST /theme`
- Both return `back()` — never `response()->json()` (would break Inertia)

---

## 6. Controller Conventions

### 6.1 Route Naming

- Toggle active: `route('resource.toggle-active', id)` — kebab-case in route name
- Controller method: `toggleActive()` — camelCase in PHP
- CreateEdit: controller renders `Module/CreateEdit` with `mode` prop — **never** separate `/Create` and `/Edit` Vue files
- A&P routes: prefix `analysis`, names `ap.*`, middleware `product:cattle_ap`

### 6.2 Format Methods

Every controller must have a private `formatX()` method that shapes the model into a consistent array for Vue. This is the single place where model → props transformation happens.

### 6.3 `sanitizeNullableFields()`

Lives in base `Controller.php` only. Must be called before `validate()` in `store()` and `update()` for any controller with nullable or bilingual fields.

### 6.4 Permission Guards

```php
abort_unless($user->hasPermissionTo('permission name'), 403);
// or
abort_unless($user->is_super_admin || $user->hasPermissionTo('...'), 403);
// A&P
abort_unless($user->is_super_admin || $user->hasRole('Company Admin') || $user->can('view analysis'), 403);
```

Dashboard `index()` is **never** permission-gated — it is the landing page for all authenticated users (when ERP is the company's only product).

### 6.5 Super Admin Company Resolution (session context)

Super Admin has `company_id = null`. The Super Admin **enters** a company from the Companies page (`companies.enter` stores `selected_company_id` in the session; `companies.exit` clears it; a blue chip in the header shows the active company). Every controller resolves the company with the single base method:

```php
$companyId = $this->resolveCompanyId($request);   // base Controller.php
```

**Never** use `Company::value('id')`, `$request->input('company_id')` alone, or `Animal::find()->company_id` without a null guard. `php artisan vero:audit-sa-company` checks for the banned pattern.

A&P controllers use `ProductAccessService::companyFor($request)` (same idea: user's company, or the company the Super Admin entered).

### 6.6 Controller Store/Update Skeleton

```php
public function store(Request $request)
{
    $this->sanitizeNullableFields($request);         // 1. sanitize
    $validated = $this->validateX($request);         // 2. validate
    // cross-field bilingual guard                   // 3. guard
    $record = ModelX::create([...]);                 // 4. create
    return redirect()->route('x.index')
        ->with('success', __('messages.x_created')); // 5. redirect
}
```

### 6.7 Concurrent Write Safety

Any method that transitions a record's status (confirm, post, cancel) must use `lockForUpdate()` re-fetch inside `DB::transaction()`:

```php
DB::transaction(function () use ($record) {
    $fresh = ModelX::lockForUpdate()->findOrFail($record->id);
    if ($fresh->status !== 'draft') {
        return; // concurrent request already processed
    }
    // proceed with state transition
});
```

### 6.8 Column names — verify, never assume

Before writing any query, check the real column in the migration / `schema_full.txt`. Past crashes: `inventory_transactions.date` (not `transaction_date`), `sales_records.date` (not `sale_date`), `journal_entries` has no `farm_id`, `accounts` has no `deleted_at`.

---

## 7. Roles, Permissions & Product Access

### 7.1 Permissions

- **144 permissions** = 36 modules × 4 actions (`view`, `create`, `edit`, `delete`), e.g. `view farms`, `edit analysis`.
- Modules: companies, farms, users, animals, lots, health, vaccinations, breeding, calvings, feed, rations, weight, procurement, slaughter, sales, inventory, accounts, journal_entries, ap_invoices, ar_invoices, payments, bank_statements, fiscal_years, budgets, reports, statements, analytics, settings, odoo-sync, audit-logs, tasks, customers, fx_rates, suppliers, fixed_assets, **analysis**.
- **Access is assigned per user** (UserController `syncPermissions`), not by role bundles. Roles are **labels** (display in the user form): Company Admin · Farm Owner · Farm Manager · Veterinarian · Feed Manager · Data Entry · Accountant. Super Admin is a flag (`is_super_admin`), not a role row.
- `analysis`: **view** = open Analysis & Planning · **edit** = change its settings. Super Admin and the Company Admin role always may.

### 7.2 Products & landing (Methodology #54 `ProductAccessAndLanding`)

- `company_products` has one row per product per company: `cattle_erp`, `cattle_ap` with `is_active`, `starts_at`, `ends_at`. A company with no rows is an old company → ERP only.
- A product is active on day D when switched on and D is within its dates. The company's overall validity (`companies.subscription_starts_at / ends_at`, used by the login gate `CheckSubscriptionActive`) is recomputed from its rows.
- After login: Super Admin without an entered company → companies list; one active product → straight to that product's home; otherwise the **launcher** (`/launcher`, one card per product).
- `EnsureProductAccess`: `erp.access` on the big logged-in group is **fail-closed** (every route is an ERP page unless on the shared "platform" list); `product:cattle_ap` on A&P routes. Refused GET → redirected to the launcher with a message; refused save/delete → 403.

---

## 8. Accounting Architecture

### 8.1 Dual Mode

```
AccountingDriverInterface
├── StandaloneAccountingDriver  (default)
└── OdooAccountingDriver        (when accounting_mode = 'odoo')  — pending
```

All accounting operations go through the interface — never call a driver directly from a controller.

### 8.2 Double-Entry Rules

- Every journal entry must balance: `|Σ debit − Σ credit| ≤ 0.005`
- Balance check uses `bcmath`: `bccomp(ltrim(bcsub($d, $c, 4), '-'), '0.0050', 4) <= 0`
- Entries cannot be deleted after posting — must be reversed
- Reversal: mirror entry with debits ↔ credits swapped, linked by `reversal_of_id` (column added by migration `…000026`); `entry_type` enum includes `reversal`
- Fiscal year lifecycle: `open` → `closed` → `locked`; locked years block all posting
- `post()` re-checks fiscal year status at post time — cannot post into a closed or locked year
- **Correction entries carry the date of the original transaction** (e.g. fixed-asset purchase corrections use `purchase_date`), otherwise the Balance Sheet (as-of date) and the Trial Balance disagree

### 8.3 Auto-Posting Journal Entry Map

| Event | Dr | Cr | Method |
|---|---|---|---|
| Animal PO receipt | Livestock WIP 1310 | AP Accruals 2230 | `LivestockReceiptService::postReceiptJournalEntry()` (soft-fail is logged with the fix command) |
| AP accrual match | AP Accruals 2230 | Accounts Payable 2210 ± Variance 5200 | `ApInvoiceController::postAccrualMatchJournalEntry()` |
| Inventory PO receipt (feed) | Feed Inventory 1320 | AP Accruals 2230 | `InventoryReceiptService::confirmReceipt()` |
| Inventory PO receipt (medicine) | Medicine Inventory 1330 | AP Accruals 2230 | `InventoryReceiptService::confirmReceipt()` |
| Inventory PO receipt (vaccine) | Vaccine Inventory 1340 | AP Accruals 2230 | `InventoryReceiptService::confirmReceipt()` |
| Feed consumption | Livestock WIP 1310 | Feed Inventory 1320 | `FeedConsumptionController::batchStore()` |
| Health / medicine use | Livestock WIP 1310 | Medicine Inventory 1330 | `HealthRecordService::create()` |
| Vaccination | Livestock WIP 1310 | Vaccine Inventory 1340 | `VaccinationController::batchStore()` |
| Feed mixing start | Feed Mixing WIP 1360 | Ingredient inventory accounts | `FeedMixingService` (#53) |
| Feed mixing finish | Feed Inventory 1320 | Feed Mixing WIP 1360 | `FeedMixingService` (#53) |
| Feed mixing cancel | mirror entry (`reversal`) | | `FeedMixingService` (#53) |
| Sale confirmed | AR Receivable 1600 | Revenue (user-selected) | `SalesController::postSaleJournalEntries()` |
| Sale confirmed (COGS) | COGS 5100 | Livestock WIP 1310 | `SalesController::postSaleJournalEntries()` |
| Sale cancelled | Reversal of T5a + T5b | — | `SalesController::reverseSaleJournalEntries()` |
| AP Invoice (other type) | Expense/Asset account | AP Payable 2210 | `ApInvoiceController::postOtherInvoiceJournalEntry()` |
| Payment outgoing | AP/Expense account | Cash/Bank | `PaymentController::postPaymentJournalEntry()` |
| Payment incoming | Cash/Bank | AR Receivable | `PaymentController::postPaymentJournalEntry()` |
| Shareholder funding (`funding_from_shareholders`, incoming) | Bank / Cash | Shareholder-Loan 2110 | `PaymentController` (#31) |
| Fixed asset purchase | Asset account | **User-selected payment account** (cash / bank / payables) | `FixedAssetController::postPurchaseJournalEntry()` |
| Farm overhead accrual | WIP 1310 / COGS 5100 | Accrued Labor 2260 / Accrued Overheads 2270 | `FarmCostAllocationService::postMonthEndAccrual()` |
| Farm overhead settlement | Accrued Labor 2260 / Accrued Overheads 2270 | Cash/Bank ± Variance 6310/6320 | `FarmCostAllocationService::settleActual()` |

### 8.4 Odoo Partner Link Architecture

```
suppliers table          customers table
──────────────           ───────────────
is_customer  boolean     is_supplier  boolean
                         supplier_id  FK → suppliers.id
```

A trader who buys and sells can be both a Supplier and a Customer. `syncPartnerLink()` on `CustomerController` handles all sync automatically — server-side only. In Odoo, both map to `res.partner` with `supplier_rank` / `customer_rank` flags.

### 8.5 Procurement Architecture

**Procurement is the single entry point for ALL externally purchased assets** — both cattle and inventory items.

#### Livestock (Cattle) PO Flow

```
PO (draft) → confirmPo() → PO (open)
  → [+ Receive Animals] → Animals/CreateEdit.vue with PO prop (purchase mode)
      → confirmReceipt() → LivestockReceiptService
          → animal rows created · receipt batch created · T1 posted
          → arrival weight written to weight_records (session_ref PO-ARRIVAL/<po>) → ADG has a starting point
  → AP Invoice created (linked via receipt chain) → T2 posted on match
```

Animals/CreateEdit.vue serves **two backends**: normal mode → `animals.storeBulk` (expects `purchase_weight_kg`); purchase mode → `procurement.confirm-receipt` (expects `weight_kg`). Animal status values: sold / slaughtered are set only by the sale / slaughter flows, never chosen in the animal form.

#### Inventory Items PO Flow

```
Inventory PO (draft) → confirmInventoryPo() → PO (open)
  → per-line [Receive] button (Procurement/Show.vue)
      → Inventory/Transactions.vue?po_id=X   (there is NO InventoryReceive.vue)
      → confirmInventoryReceipt() → InventoryReceiptService
          → stock rows updated (WAC) · created automatically at the location if missing · receipt batch created · T1 posted
  → AP Invoice created (linked via receipt chain) → T2 posted on match
```

In PO context the transaction modal is fixed to **receipt**, the cost and supplier are taken from the PO (disabled), and a missing fiscal year shows as an inline `batch_date` error.

#### PO Type Field

`procurement_records.po_type` = `cattle` (default) or `inventory`.

#### Born Animals

Born-on-farm animals are registered via `Animals/BornCreate.vue` (dedicated form, no supplier fields). They create **zero** inventory transaction at birth. Cost accumulates over life through feed, health, and vaccination records.

### 8.6 Inventory Architecture

```
Company
├── InventoryLocation (farm_id = NULL) → Central warehouses
└── Farm
    └── InventoryLocation (farm_id = X) → Farm-level storage

InventoryItem (MASTER ROW)
    is_master = true — carries name, sku, category, unit, feed_item_id

InventoryItem (LOCATION-STOCK ROW)
    is_master = false — carries qty_on_hand, unit_cost, reorder_point
    Auto-created with qty=0 for EVERY active location when master is created
```

Transfers are always atomic pairs — two transaction rows sharing a `transfer_batch_ref`, created in one DB transaction with `lockForUpdate()` on both stock rows. Pre-decrement values are captured before any write; `refresh()` is never called after decrement.

For `livestock_receipt` transactions: `item_id = NULL` by design (#41).
Inventory item templates (Settings) pre-fill the create form; feed mixing adds `mix_out` / `mix_in` transaction types.

### 8.7 AP Invoice Types

| Type | Requires PO? | Journal Entry |
|---|---|---|
| `cattle` | ✅ Yes — at least one unmatched livestock_receipt | Posted via accrual match (T2) |
| `inventory` | ✅ Yes — at least one unmatched inventory receipt | Posted via accrual match (T2) |
| `other` | ❌ No | Posted immediately on save — Dr expense/asset · Cr AP 2210 |

Invoice type is **immutable** after creation. For non-EGP invoices/payments the EGP exchange rate is forced to 1.0 on the server.

### 8.8 AP Accruals — Three-Step Flow

```
Step 1 — Goods Receipt (no invoice yet)
  Dr  Inventory / WIP              receipt value
  Cr  AP Accruals (2230)           receipt value    ← ap_invoice_id = NULL

Step 2 — Invoice Arrives + Match
  Dr  AP Accruals (2230)           matched total
  Cr  Accounts Payable (2210)      invoice total
  Dr/Cr  Price Variance (5200)     difference if any

Step 3 — Payment
  Dr  Accounts Payable (2210)      invoice total
  Cr  Bank / Cash                  invoice total
```

### 8.9 Chart of Accounts

Seeded automatically for every new company via `ChartOfAccountsSeeder::seedForCompany()` (called in `CompanyController::store()`), which also calls `seedNewAccountsForCompany()`.

**63 accounts** (53 base tree + 10 labor/overhead accounts). Highlights:

| Code | Name | Type | Posting |
|---|---|---|---|
| 1220 | Projects Under Progress | asset | ✅ |
| 1310 | Livestock WIP | asset | ✅ |
| 1320 | Feed Inventory | asset | ✅ |
| 1330 | Medicine Inventory | asset | ✅ |
| 1340 | Vaccine Inventory | asset | ✅ |
| 1350 | Other Inventory | asset | ✅ |
| 1360 | Feed Mixing WIP | asset | ✅ |
| 1600 | AR Receivable | asset | ✅ |
| 2210 | Accounts Payable | liability | ✅ |
| 2230 | AP Accruals | liability | ✅ |
| 2260 | Accrued Labor Cost | liability | ✅ |
| 2270 | Accrued Farm Overheads | liability | ❌ group |
| 2271–2273 | Accrued Electricity / Water / Fuel | liability | ✅ |
| 4100 | Revenue — Animal Sales | revenue | ✅ |
| 5100 | COGS | cogs | ✅ |
| 5200 | Purchase Price Variance | cogs | ✅ |
| 6310 | Labor Cost Variance | expense | ✅ |
| 6320 | Farm Overhead Variance | expense | ❌ group |
| 6321–6323 | Electricity / Water / Fuel Variance | expense | ✅ |
| 6900 | G&A Expenses | expense | ❌ group |
| 6910 / 6920 / 6930 | General / Sales / Marketing Expenses | expense | ✅ |

Rules:
- Account codes are split-field at creation: the locked prefix is `parent.code` **with trailing zeros removed** (`significantPrefix()`), the user types only the suffix; server reconstructs `fullCode = parent.code + suffix`.
- Cash (14xx) and Bank (15xx) accounts carry a `currency` field.
- **System accounts (`is_system`) cannot be edited** (button hidden + server guard).
- **Group balances roll up by `parent_id`**, never by code prefix (codes like 1110001 do not start with their group code 1100).
- Existing companies get new accounts through migrations (`…000020`, `…000025`, `…000028`) that are idempotent.

### 8.10 Farm Labor & Overhead Absorption

Animal-days is the allocation driver — exact day counts from `animal_lot_history`, not snapshots.

```
animal_share = (days_alive_in_month / total_farm_animal_days) × monthly_cost
```

- Alive at month end → cost goes to **Dr WIP 1310**
- Exited (sold/slaughtered) in month → cost goes to **Dr COGS 5100**
- Variance between estimate and actual → **Dr/Cr Variance account** (6310/6321–6323)
- Sold animals are **never** reopened for variance adjustments
- Every animal in a lot has exactly one open `animal_lot_history` row; only `AnimalLotHistoryService` writes it.

### 8.11 SoftDeletes on Financial Models

`JournalEntry`, `JournalLine`, `ApInvoice`, `ArInvoice`, `Payment` carry `deleted_at` + `SoftDeletes`. **Companies are the exception: deleted permanently** (cascade, §2).

### 8.12 Fixed Assets

- `net_book_value` is a **MySQL generated column** — never write it.
- Category `land`: server forces `depreciation_method = none`, salvage 0, no life/rate; the form disables those fields and copies the asset account into the two (NOT NULL) depreciation account fields (they stay in the DOM with `v-show`).
- The purchase journal credits the user-selected **payment account** (`payment_account_id`); any edit reverses the old entry and posts a new one, both dated the asset's purchase date.

### 8.13 Feed Mixing (Methodology #53)

Draft → **Start** (ingredients leave stock at their WAC into WIP 1360, `mix_out` rows) → **Finish** (finished kg enters stock, cost per kg and new WAC computed, `mix_in` row) → or **Cancel** (only while in progress; ingredients return at the cost they left, mirror entry). All steps lock stock rows in item-id order; fiscal year and accounts are checked first.

### 8.14 Statements & Journal Book

`StatementController` — four statements in `Accounting/Statements/Index.vue`: Account Ledger (#49), Customer / Supplier statement (#50), Inventory Movement (#51; running value re-derived, `livestock_receipt` rows excluded). The Journal Book (#52) is a printable report of all **posted** entries between two dates from the Journal Entries page.

---

## 9. Cattle Analysis & Planning (A&P)

**Product key:** `cattle_ap` · routes `/analysis/*` (names `ap.*`) · shell `Layouts/AnalysisLayout.vue` · permission module `analysis`.
It is a separate product for managers: **upload Excel data → see overview, reports, pivot (and planning, next)**. Calculations run on the server in PHP; Excel upload is the only data source today (the settings page also allows "ERP from a date", prepared but not connected — `ApDataSourceService`, #55).

### 9.1 Tabs

| Tab | Page | What |
|---|---|---|
| Overview | `Analysis/Home.vue` + `Components/Analysis/AnalysisOverview.vue` | Period + comparison, KPIs, charts, attention list (#57) |
| Reports | `Analysis/Reports.vue` | 22 reports in 4 groups, options per report, period bar, Excel export, print (#58) |
| More Analysis | `Analysis/Pivot.vue` | Pivot builder (#59) |
| Data | `Analysis/Data.vue` | 5 Excel data sets: template → upload → check dialog → confirm; export; data checks; mortality entry (#56) |
| Data source | `Analysis/Settings.vue` | Excel or ERP-from-date (#55) |

### 9.2 Data (migration `…000032`, `…000031`, `…000030`)

`company_products`, `ap_settings`, `ap_sales`, `ap_purchases`, `ap_mortality`, `ap_expenses`, `ap_statement_lines`, `ap_uploads`. Everything scoped by `company_id` taken from the server. Confirming an upload **replaces** the data set (mortality **adds**).

### 9.3 Controllers & routes

`AnalysisController` (pages) · `AnalysisDataController` (data tab) · `AnalysisOverviewController` (overview JSON) · `AnalysisReportController` (`ap.reports.catalog | run | export`, ids `[spre][0-9]`) · `AnalysisPivotController` (`ap.pivot.meta | values | run | drill | export`).

### 9.4 Reports (#58)

Sales s1–s9 (trend, breakdown, 2-D matrix, price per kg, margin per head, feeding duration & daily gain, customers concentration/loyalty, seasonality, herd flow) · Purchasing p1–p4 · Expenses e1–e5 · Ratios r1–r4 (liquidity, profitability, leverage, efficiency).

### 9.5 Pivot (#59)

Four views (Sales / Purchases / Expenses / Profitability = sales + expenses). Rows ≤3, columns ≤3, values ≤6; filters and per-chip value selection; % of grand/row/column total (not for ratios); subtotals; chart of the first value; quick views; click a number → lines behind it (first 200, with true count and sum); Excel export. Table cut at 1,000 rows × 60 columns (flag + message; totals still cover everything).

### 9.6 Conventions specific to A&P

- JSON endpoints return everything the page needs; the page does **no arithmetic**.
- Table cells arrive as raw numbers; the page formats by column type (`text, usd, int, n1, n2, pct, sp, sg, sgi, date, badge`).
- Language of results = `?lang=en|ar`; any other value → English.
- A&P tests run on in-memory SQLite built from the real migration (`Tests\Support\ApSqliteScaffold`).

---

## 10. Known Bugs Fixed

> Do not reintroduce any of these.

| Bug | Fix Applied |
|---|---|
| `AuthenticatedSessionController::store()` wrapped in block comment | Restored clean `store()` with role-aware redirect |
| Phase 2 routes outside `auth` middleware group | All routes confirmed inside the auth group |
| `response()->json()` for language/theme toggles | Changed to `return back()` |
| `abort_unless('view reports')` on dashboard `index()` | Guard removed |
| `<input type="hidden">` for bilingual counterpart | Changed to `v-show="false"` + `v-model` |
| Index.vue calling `route('farms.toggleActive', ...)` | Changed to `route('farms.toggle-active', ...)` |
| Controller rendering `/Create` and `/Edit` separately | Changed to `/CreateEdit` with `mode` prop |
| Index.vue passing `:title` to `AuthenticatedLayout` | Removed |
| Index.vue using `usePage().props.auth.user.language` for locale | Changed to `useLocale()` composable |
| `__callStatic` crash on inventory item create | `company_id = 0` when super admin had no company — fixed by session company context |
| `$this->service` not accessible in closure | Captured as `$service = $this->service` |
| Scoped CSS overriding global `cv-` classes in Feed/Items/Index.vue | Rebuilt using global classes only |
| `watch(() => form.farm_id)` before `const form = useForm()` | Moved `useForm()` declaration above the watch |
| Customers block outside `auth` middleware | Fixed indentation |
| `health.show` route with no controller method | Removed orphan route |
| Duplicate inventory items allowed | `Rule::unique()` scoped to company + 4 DB unique indexes |
| `CheckSubscriptionActive` middleware not on disk | Created |
| Super Admin `company_id = null` crashing all controllers | **Session company context + `resolveCompanyId()` in 27 controllers** |
| `FiscalYearController::formatYear()` returning Carbon objects | `->format('Y-m-d')` |
| Options API string template components rendering empty | Replaced by inline `v-for` |
| `sanitizeNullableFields()` defined privately in 8+ controllers | Moved to base `Controller.php` |
| `formatAccount()` never queried `journal_lines` — balance always 0 | `GROUP BY account_id` balance query |
| Account group balance 0 (code-prefix rollup) | `parent_id` ancestor walk |
| `poster` relationship not found on `JournalEntry` | `postedBy` |
| `BankStatementController::availableBankAccounts()` returning all assets | Restricted to codes starting 14/15 |
| Float monetary arithmetic across financial services/controllers | Full `bcmath` — #38 |
| `InventoryLocationService` stock check post-decrement | Pre-decrement values captured |
| `HealthRecordService` TOCTOU dual-lock gap | Single `whereIn()->lockForUpdate()` |
| `ProcurementController::syncLines()` never called | Built and called inside `DB::transaction()` |
| `destroy()` signature mismatched route binding | Parameter renamed `$procurementRecord` |
| `authorizeFarm()` strict `===` comparison failing | Cast both sides to int |
| Analytics routes outside `auth` middleware | Moved inside the group |
| `FxRateController::latest()` had no permission guard | Added |
| `SalesController::confirm()` had no idempotency guard | `ar_invoice_id` check + `lockForUpdate()` |
| `cogs_per_head` / `gross_margin` always NULL on sales lines | Populated via `costingForAnimal()` |
| `SalesController::syncLines()` missing `$companyId` | Fixed at 3 call sites |
| `FixedAssetController::dispose()` unbalanced JE / missing fiscal year | Balance assertion + FY lookup |
| `fixed_assets.name_en` NOT NULL blocking Arabic saves | Nullable |
| `net_book_value` written explicitly (generated column) | Removed from `create()` |
| Land asset salvage value / dep accounts | Server guard + form watchers + `v-show` |
| Fixed asset purchase JE hard-coded to AP 2100; corrections dated `now()` | User-selected payment account; corrections dated `purchase_date` |
| `slaughter_cost` nullable despite NOT NULL | `required` |
| `InventoryController` WAC using float | `bcmath` scale 6 |
| Sidebar scroll resets on navigation | `cv-scroll` moved to `<nav>` |
| Reports page 403 for Super Admin | `ReportController::index()` + route |
| `fiscal_years` missing `name` column | Migration added |
| Journal Entry FY dropdown camelCase/snake_case mismatch | Fixed |
| `entry_type` enum missing values | Migration expanded the enum |
| Account 6800 used for purchase price variance | 5200 |
| `ProcurementRecord.php` wrong `$table`; `ProcurementLine` / `ProcurementItemLine` missing | Fixed / created |
| `procurement_item_lines.location_id` NOT NULL | Nullable |
| `InventoryLocationService` not copying `category` / `unit` | Copied from master |
| `BudgetController` revenue actuals summed wrong side | Revenue vs cost partition — #44 |
| Feed consumption animal picker "No active animals" | Inertia prop `lotsAnimals` |
| `api.php` using `auth:sanctum` | `auth:web` |
| `FarmCostAllocationController::availableFarms()` querying `name` | `name_en + name_ar` |
| `JournalEntry::create()` writing `farm_id` | Removed |
| Company delete button dimmed / soft-deleted / orphan data | `forceDelete()` + CASCADE migrations (no double cascade paths; SET NULL only on nullable columns) |
| `target_slaughter_date` (wrong business model) | Renamed `target_sale_date` everywhere |
| Dashboard crashes (`sale_date`, `transaction_date`) | `date` columns |
| Lots page crash `toDateString()` on string | Lot model `$casts` + defensive parsing |
| Procurement Index "0 / 0 units" and Price/kg column | `withSum()` on item lines; PO Total column |
| Inventory PO receipt: stock row missing, strict-type `contains()`, both lines shown, fiscal-year raw error | Auto-create stock row; filter by item; `ValidationException` on `batch_date` |
| Arrival weight never in weight records → ADG null | Step 4b in `LivestockReceiptService` |
| Animals bulk save silent failure (duplicate keys, `born` vs `born_on_farm`, wrong weight field per backend, tag collision) | 8 fixes in `Animals/CreateEdit.vue`; error box for `router.post()` |
| `funding_from_shareholders` classified outgoing | Sub-type override → incoming |
| Journal Book route doubled prefix | Path `/report`, name `report` |
| Add-animal form missing PO total (`total_price`) | `useForm` fields + watcher |

---

## 11. File Locations Reference

```
app/
  Console/Commands/
    SeedDemoCompany.php                  (demo:seed)
    AuditSuperAdminCompanyResolution.php (vero:audit-sa-company)
    PostMissingLivestockReceiptJournals.php

  Http/
    Controllers/                          ← 47 controllers + base Controller.php + Auth/ (9)
      ERP:  Company · User · UserTask · Farm · Lot · Animal · WeightRecord · Procurement ·
            HealthRecord · Vaccination · Breeding · Calving · FeedItem · Ration ·
            FeedConsumption · FeedMixing · Inventory · InventoryLocation · Slaughter ·
            Sales · FixedAsset · Supplier · Customer · FarmCostAllocation · Settings ·
            Dashboard · Launcher · Profile · CopyCompanyToDev
      Accounting: Account · FiscalYear · JournalEntry · OpeningBalance · ApInvoice ·
            ArInvoice · Payment · BankStatement · Budget · FxRate · Report ·
            AnalyticsReport · Statement
      A&P:  Analysis · AnalysisData · AnalysisOverview · AnalysisReport · AnalysisPivot
    Middleware/
      CheckSubscriptionActive.php · EnsureProductAccess.php · HandleInertiaRequests.php

  Services/                               ← 24 services (see §4.1 table)
  Models/                                 ← 56 models (incl. AnimalBreed, AnimalLotHistory,
                                             FeedMixingBatch/Line, InventoryItemTemplate,
                                             CompanyProduct, ApSetting, FinancialRatioComment,
                                             OdooSyncLog …)

database/
  Seeders/  SuperAdminSeeder · RolesAndPermissionsSeeder · ChartOfAccountsSeeder · DatabaseSeeder
  Migrations/                             ← 93 files: 3 Laravel defaults +
                                             2026_04_21_* … 2026_06_30_* (base schema, 60)
                                             2026_30_06_000003 … 000032 (30 feature migrations,
                                             last: 000032_create_ap_data_tables)

resources/
  css/ app.css (ERP) · financial-studio.css (A&P)
  js/
    Composables/ useLocale.js · usePermissions.js
    Layouts/ AuthenticatedLayout.vue · AnalysisLayout.vue · GuestLayout.vue
    Components/ (ERP) CoaGroup · CoaSection · Modal · TagInput · SubscriptionAlert …
    Components/Analysis/ ApChart.vue · AnalysisOverview.vue
    Pages/ (89 files)
      Companies · Animals (Index, CreateEdit, BornCreate, Show) · Farms · Lots · Suppliers ·
      Customers · Procurement · Sales · Health · Slaughter · Vaccinations · Breeding · Calvings ·
      Weight · Feed/{Items,Rations,Consumption} · FeedMixing · Inventory (+Locations) ·
      FixedAssets · FarmCostAllocation · Tasks · Users · Settings · Launcher · Profile · Auth ·
      Dashboard
      Accounting/ Accounts · FiscalYears · OpeningBalances · JournalEntries (+Report) ·
                  ApInvoices · ArInvoices · Payments · BankStatements · Budgets · Reports ·
                  Statements · Analytics · FxRates
      Analysis/  Home · Reports · Pivot · Data · Settings

routes/
  web.php   ← all routes (ERP group `erp.access`; A&P group `product:cattle_ap`)
  api.php   ← lot animals API endpoint

tests/
  Unit/Services · Feature/{Services, Cattle, Platform, Auth} · js/ (Vitest)

docs/
  METHODOLOGY_REFERENCE_*.md (#1–#52) · METHODOLOGY_53 … 59 · STAGE_* docs · this file
```

---

## 12. Documented Methodologies

| # | Reference Name | Location | Formula / Description |
|---|---|---|---|
| 1 | `JournalBalanceValidation` | `JournalEntryController` | `\|Σ debit − Σ credit\| ≤ 0.005` (bcmath) |
| 2 | `InvoiceBalanceCalc` | `ApInvoiceController` / `ArInvoiceController` | Subtotal − Discount = Total |
| 3 | `BudgetVariancePercent` | `BudgetController` | `(actual − budget) / budget × 100` |
| 4 | `DepreciationScheduleBuilder` | `FixedAssetController` | Straight-line + declining balance |
| 5 | `TrialBalance` | `FinancialReportService` | Σ all account balances |
| 6 | `ProfitAndLoss` | `FinancialReportService` | Revenue − COGS − Expenses |
| 7 | `BalanceSheet` | `FinancialReportService` | Assets = Liabilities + Equity |
| 8 | `CashFlow` | `FinancialReportService` | Operating + Investing + Financing |
| 9 | `ADG_FCR` | `LivestockIntelligenceService` | ADG = (end_wt − start_wt) / days; FCR = feed_dm / weight_gain |
| 10 | `WAC` | `LivestockIntelligenceService` | WAC = (old_qty × old_cost + new_qty × new_cost) / (old_qty + new_qty) |
| 11 | `GrossMarginBreakEven` | `LivestockIntelligenceService` | Gross Margin = Revenue − COGS; Break-even = COGS / price_per_kg |
| 12 | `BulkAnimalPriceAllocation` | `AnimalController::storeBulk` | Total cost / head count per animal |
| 13 | `AnimalGroupingDisplay` | `Animals/Index.vue` | Group by lot → collapse/expand |
| 14 | `HealthRecordMedicineDecrement` | `HealthRecordService` | `cost = unit_cost × dose`; block if `qty < dose` |
| 15 | `InventoryLocationTransfer` | `InventoryLocationService` | Atomic pair; block if `source < qty` |
| 16 | `RationNutritionalTotals` | `Feed/Rations/Index.vue` | `CP% = Σ(qty × cp%) / Σqty`; `DM kg`; `Cost` |
| 17 | `FeedConsumptionBatchStore` | `FeedConsumptionController` | Atomic batch insert; `variance_kg = qty_kg − planned_qty_kg` |
| 18 | `VaccinationBatchStore` | `VaccinationController` | Animals must belong to lot; atomic bulk insert |
| 19 | `DressingPercentage` | `SlaughterController` | `deadweight / liveweight × 100`; block if deadweight ≥ liveweight |
| 20 | `ROIperLot` + `BatchPriceDistribution` | `SalesController` / `LivestockIntelligenceService` | `ROI = (Revenue − COGS) / COGS × 100`; `P_kg = T / Σw_i` |
| 21 | `OpeningBalanceEquityPlug` | `OpeningBalanceController` | Equity plug = Σ Dr − Σ Cr → RE account |
| 22 | `InventoryReceiptAccrual` | `InventoryController` | Accrual on receipt; cleared when `ap_invoice_id` set |
| 23 | *(WIP reference)* | `JournalEntries/Show.vue` | Auto-entry cost centre reference |
| 24 | `ForeignCurrencyJournalLine` | `JournalEntryController` | EGP = foreign_amount × rate; balance check on EGP only |
| 25 | `InvoiceForeignCurrencyBalance` | AP / AR invoices | EGP equiv at display time; rate locked at creation |
| 26 | `InvoiceAgingBuckets` | AP / AR invoices | Current / 1–30 / 31–60 / 61–90 / 90+ days |
| 27 | `SaleAndSlaughterStatusLifecycle` | `SalesController` + `SlaughterController` | active → reserved → sold / slaughtered; rollback on delete |
| 28 | `SaleConfirmArInvoice` | `SalesController::confirm()` | Idempotent confirm; auto AR invoice; `lockForUpdate()` |
| 29 | `ApAccrualInvoiceMatching` | `ApInvoiceController` | 4-guard match; immutable once matched; variance → 5200 |
| 30 | `CheckCollectionLifecycle` | `PaymentController` | in_safe → under_collection → collected / rejected → returned |
| 31 | `NonPartnerPaymentClassification` | `PaymentController` | 9-category tree; `funding_from_shareholders` = incoming |
| 32 | `FinancialRatioAnalysis` | `AnalyticsReportController` | 10 ratios: Liquidity / Profitability / Leverage / Efficiency |
| 33 | `TopCustomerRanking` | `AnalyticsReportController` | Ranked by `sales_records.total_amount` |
| 34 | `TopCustomerByBreed` | `AnalyticsReportController` | Customer ranking within each breed |
| 35 | `TopSupplierRanking` | `AnalyticsReportController` | Ranked by `ap_invoices.total` |
| 36 | `TopSupplierByInventoryItem` | `AnalyticsReportController` | Supplier ranking within each master item |
| 37 | `FeedingDurationAnalysis` | `AnalyticsReportController` | Duration = (sale − purchase) / 30 → 5 buckets by breed |
| 38 | `BcmathMonetaryPrecision` | All financial controllers + services | bcmath for money; float only for physical measures |
| 39 | `FeedConsumptionInventoryLink` | `FeedConsumptionController` | Atomic T2 link; WAC traceable; `lockForUpdate()` |
| 40 | `LivestockPurchaseOrderLifecycle` | `LivestockReceiptService` · `ProcurementController` | PO → Receipt → AP Invoice three-way match (cattle) |
| 41 | `LivestockReceiptItemIdNullable` | `LivestockReceiptService` | `item_id = NULL` is correct for `livestock_receipt` rows |
| 42 | `LivestockOperationalCostFlow` | Feed / Health / Vaccination / `LivestockIntelligenceService` | Inventory-linked costs; COGS via `animal_lot_history` |
| 43 | `FeedConsumptionAnimalSelection` | `FeedConsumptionController` · pivot table | Explicit animal selection per session |
| 44 | `BudgetPnlSummaryTotals` | `BudgetController` | Revenue vs cost partition; net budget / actual / variance |
| 45 | `InventoryPurchaseOrderLifecycle` | `InventoryReceiptService` · `ProcurementController` | PO → Receipt → AP Invoice (inventory); WAC on receipt |
| 46 | `MultiInvoicePaymentAllocation` | `PaymentController` | One payment → many invoices; Σ allocations = amount ±0.005 |
| 47 | `PaymentJournalEntry` | `PaymentController` | Auto-posts; 14xx cash / 15xx bank enforced |
| 48 | `FarmLaborOverheadAbsorption` | `FarmCostAllocationService` | Animal-days driver; WIP vs COGS; variance; settlement |
| 49 | `AccountLedgerStatement` | `StatementController` | Posted journal lines of one account with running balance |
| 50 | `PartnerStatement` | `StatementController` | Customer / supplier invoices + payments merged, running balance |
| 51 | `InventoryMovementStatement` | `StatementController` | Stock movements; running qty and value re-derived (not from `wac_after`) |
| 52 | `JournalBookReport` | `JournalEntryController::journalReport` | All posted entries between two dates, grand Dr/Cr totals (bcmath) |
| 53 | `FeedMixingWip` | `FeedMixingService` | Cost = Σ qty × WAC; cost per kg; new WAC; start / finish / cancel |
| 54 | `ProductAccessAndLanding` | `ProductAccessService` · `EnsureProductAccess` · `LauncherController` | Active products by date; company validity; landing page |
| 55 | `ApDataSourceSwitch` | `ApDataSourceService` | Excel vs ERP-from-date; ERP needs an active ERP product and a start date |
| 56 | `ApExcelUploadValidation` | `ApWorkbookReader` · `ApDatasets` · `ApDataStore` | Column matching, row errors vs warnings, replace-on-confirm |
| 57 | `ApOverviewComparison` | `ApOverviewService` | Period / comparison, KPIs, attention rules |
| 58 | `ApAnalyticalReports` | `ApReportService` + report classes | 22 reports + 4 ratio families |
| 59 | `ApPivotAnalysis` | `ApPivotService` | Value = Σ num (÷ Σ den for ratios); % of grand / row / column total; ordering; subtotals; drill |

**Pending:** `CashFlowForecast` (`ForecastService`) · `OdooJournalSync` (`OdooAccountingDriver`) · A&P planning methodologies (to be defined).

> ⚠️ **Numbering inconsistencies in code comments to normalise when convenient** (nothing is broken; the doc files are the source of truth): some files cite `LivestockOperationalCostFlow (#43)` while this table has it at #42; `AnimalSoftLock (#27)` and `JournalEntryAutoRef (#27)` reuse 27; `AccountBalanceSufficiencyCheck (#32)` and `FinancialRatioAnalysis (#32)` share 32; `BcmathMonetaryPrecision` is cited as #38 and (in 6 files) #39. Methodology docs on disk: `docs/METHODOLOGY_REFERENCE_20/22/23.04.2026.md` (consolidated #1–#52 — the largest, latest one is authoritative) and one file each for #53–#59.

---

## 13. Tests

| Suite | Where | Count | Notes |
|---|---|---|---|
| PHP — all | `tests/` | **941** | `vendor/bin/phpunit` |
| Unit/Services | `tests/Unit/Services` | LivestockIntelligence · CompanySubscription · ProductAccess · ApWorkbookReader | no DB (or SQLite) |
| Feature/Services | `tests/Feature/Services` | FarmCostAllocation · FinancialReport · HealthRecord · InventoryLocation · LivestockReceipt · FeedMixing · ProductSubscription · ApDataSource · ApDataStore · ApOverview · ApReport · ApPivot | MySQL, except the `Ap*` suites that use SQLite |
| Feature/Cattle | `tests/Feature/Cattle` | 392 tests: sales, procurement, payments, fixed assets, budgets, tenant isolation, access control, reports agree with books … + `Analysis*ControllerTest` | |
| Feature/Platform | `ProductAccessFlowTest` | 55 | launcher, product guard |
| JS (Vitest 3.2 + @vue/test-utils + jsdom) | `tests/js` | **1,254** | also run with `NODE_OPTIONS="--experimental-webstorage"` |

Rules of the test method:
- Hand-worked fixture ("one small farm, every number checked on paper") with the arithmetic written in the file header.
- **Mutation checks**: break the code on purpose, one change at a time; the tests must fail. Survivors must be proven equivalent or get a new test.
- Test helper names must not be `run` / `call` (PHPUnit `TestCase::run()` is final).
- JS: `vi.mock('@inertiajs/vue3', …inertiaMock)`; `route('ap.x')` → `/ap.x`, with an array → `/ap.x/a/b`; unmount mounted pages in `beforeEach` (the locale singleton is shared).
- A&P tests that need a DB use `ApSqliteScaffold` (real migration `…000032`).

---

## 14. Session Build Log

| Session | What Was Built |
|---|---|
| 1 | Project inception, scope document |
| 2 | Schema (36 tables), 36 models, seeders, Phase 1 & 2 controllers (18 total) |
| 3 | `FixedAssetController` — depreciation, #4 |
| 4 | Phase 3 Accounting controllers (8), #1–3 |
| 5 | Phase 4 Financial Intelligence (3 services, 2 controllers), #5–11 |
| 6 | Companies pages, subscription system, design standard |
| 7 | Animals `CreateEdit` (3 modes), `Index` (grouped), `storeBulk`, #12–13 |
| 8–9 | Suppliers, Customers + Partner Link |
| 10 | Procurement `Index` + `CreateEdit` |
| 11 | Health Records + Inventory redesign, #14–15 |
| 12 | Farms + Lots pages |
| 13 | Feed Items / Rations / Consumption, #16–17 |
| 14 | Vaccination, #18 |
| 15 | Breeding + Calving, `api.php` |
| 16 | Slaughter / Sales pages, #19–20 |
| 18–18b | Opening Balances (#21), Fiscal Years, `CheckSubscriptionActive` |
| 19–19b | Sales `CreateEdit` overhaul (#22), Chart of Accounts redesign |
| 20–21 | Journal Entries, foreign currency (#24) |
| 22 | AP/AR Invoices, FX, #25–26 |
| 23–24 | Sales/Slaughter fixes (#27–28), AP accrual matching (#29) |
| 25–26b | Payments & Collections (#30–31), FX Rates, Bank Statements |
| 27–29d | Budget, Reports page, Dashboard, FX auto-fill, fixes |
| 30 | Analytical Reports (#32–37) |
| 31–43 | Audits and fixes: bcmath (#38), FeedConsumption (#39), AP/AR, Payments, Sales, Fixed Assets, Slaughter, Inventory services, SoftDeletes |
| 44–48 | Procurement fixes; Procurement ↔ Animals bridge (#40–41); T1/T2 auto-posting; account 5200 |
| 49–54 | Livestock Operational Cost Flow (#42), Feed Consumption animal selection (#43), animal picker fix |
| 55–58 | Inventory Purchase Order lifecycle (#45), Procurement Vue layer, AP invoice types |
| 59–63 | Sale confirmation accounting, COGS fix, Payments multi-invoice (#46–47), Opening Balances redesign |
| 64 | Farm Labor & Overhead Absorption (#48) |
| 65 series | AR Invoices table redesign (match tags); CoA quality fixes + 5 accounts; `target_sale_date` rename; Dashboard / Lots bug fixes; Statements (#49–51); Super Admin company context (27 controllers); company cascade delete; fixed-asset fixes (land, payment account, dates); CoA balance rollup; Procurement index fixes; inventory PO receipt flow fix |
| Testing sessions | Service test suites for LivestockIntelligence, LivestockReceipt (+ arrival weight fix), FarmCostAllocation, FinancialReport, HealthRecord, InventoryLocation, CompanySubscription, InventoryReceipt |
| 67 | Journal Book report (#52) |
| 69 | Feed Mixing (#53) |
| Platform | Launcher, product access (`company_products`), A&P Stage 1 (#54–55) |
| A&P 2a | Data layer + Excel upload (#56) |
| A&P 2b | Overview (#57) |
| A&P 2c | 22 reports (#58) |
| A&P 2d | More Analysis pivot (#59) |
| Doc | This master document rewritten from the code (1 Dec 2026) |

---

## 15. Remaining Work

### Next — A&P Planning section
Port the planning part of `Financial_Studio_Vero_Cattle_V8.html`. Same method as 2a–2d: read the V8 code, write the methodology (#60+) and component plan first, calculations on the server, tests with mutation checks, stage doc, zip of changed files only.

### Phase 5 — Odoo Integration

| Item | Description |
|---|---|
| `OdooService` | JSON-RPC client for Odoo 18/19 |
| `Odoo18Adapter` + `Odoo19Adapter` | Version-specific adapters |
| `OdooAccountingDriver` | Implements `AccountingDriverInterface` |
| Account mapping wizard | Maps VERO accounts → Odoo accounts |
| Sync queue + retry logic | Background job queue with failure handling |
| `OdooSyncLog` | Audit trail (model exists) |

### Future

- `ForecastService` — cash flow projections (`CashFlowForecast`)
- A&P "ERP from a date" data source (settings exist; not connected)
- Controller feature tests for `SalesController` and the other big flows (service layer is fully tested)

### Housekeeping (not blocking)

- Remove unused `vue-i18n`
- Upgrade vitest
- Review leftover files
- Normalise methodology numbers cited in code comments (see §12 note)

### Open bugs

None tracked.

---

*Document last updated: 1 Dec 2026 — counted from the code: 47 controllers · 24 services · 56 models · 89 Vue page files · 59 methodologies · 93 migration files · 63 CoA accounts · 144 permissions · 941 PHP tests · 1,254 JS tests*
