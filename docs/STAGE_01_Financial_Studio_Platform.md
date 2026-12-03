# Stage 1 — Financial Studio Platform (Products, Launcher, Analysis & Planning shell)

## What this stage does (plain language)
- Each company can now subscribe to **Cattle ERP**, **Cattle Analysis & Planning (A&P)**, or **both**, each with its own start/end dates.
- After login:
  - one active product -> goes straight to it (no intro page)
  - two products -> an intro page (launcher) with a card per product
  - no active product -> launcher shows "No active subscription"
- A&P is a separate product with its own look (the V8 stylesheet, unchanged).
- A&P has a **Data source** setting: Excel upload (default) or ERP from a chosen start date. Switching never deletes data: Excel data before the date and ERP data after it are both kept.
- Companies with no product rows keep working as ERP only. Existing companies are given an ERP row automatically with their old dates.
- A company can only open the products it subscribes to. Anything not on the platform allowlist is blocked for A&P-only companies.
- New permission module `analysis`: "view analysis" opens A&P, "edit analysis" changes the data source.

## Install (baby steps)
1. Copy the files from the zip into the project, keeping the folders.
2. `composer dump-autoload`
3. `php artisan migrate`  (adds company_products and ap_settings; backfills ERP rows)
4. `php artisan db:seed --class=RolesAndPermissionsSeeder`  (adds the analysis permissions)
5. `npm run build`

## Manual check
1. As Super Admin: Companies -> Enter a company -> Edit -> Products: switch on ERP and A&P, save.
2. Log in as that company's user: you see the launcher with two cards.
3. Switch A&P off: login goes straight to the ERP dashboard.
4. Switch ERP off, A&P on: login goes straight to A&P; ERP URLs are refused.
5. In A&P -> Data source: choose ERP with a start date (works only while ERP is subscribed); choose Excel to go back.

## Technical notes
- A&P is a separate page shell (`analysis.blade.php`, `analysis.js`, `financial-studio.css`). Links between ERP and A&P must be full page loads (plain `<a href>`).
- `companies.subscription_*` dates are now a mirror of the products; the existing login gate is unchanged.
- Methodologies added: #54 ProductAccessAndLanding, #55 ApDataSourceSwitch (see METHODOLOGY_54_55 doc).

## Tests (94 new)
- Unit: ProductAccessServiceTest (22)
- Feature: ProductSubscriptionTest, ApDataSourceServiceTest, ProductAccessFlowTest (landing, launcher, fail-closed guard sweep, A&P permissions, data-source saves, Super Admin, legacy date fields)
- Full suite: 715 passing. Migration backfill verified separately.

## Project counts after this stage
38 controllers · 10 services · 55 methodologies · 73 migrations · 46 models · new permission module `analysis`
