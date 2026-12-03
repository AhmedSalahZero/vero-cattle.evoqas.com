<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// ══════════════════════════════════════════════════════════════════
//  📌 METHODOLOGY REFERENCE: ProductAccessAndLanding  (#54)
//
//  Decides, for one company, WHICH products it may use today
//  (Cattle ERP, Cattle Analysis & Planning), where a user should land
//  after login, and keeps the company-level "account validity" dates
//  (used by the login gate) in step with the product subscriptions.
//
//  This service holds NO accounting maths — only access rules.
// ══════════════════════════════════════════════════════════════════

class ProductAccessService
{
    /** Where each product's first page lives. */
    private const HOME_ROUTES = [
        CompanyProduct::CATTLE_ERP => 'dashboard',
        CompanyProduct::CATTLE_AP  => 'ap.home',
    ];

    // ── Which company is the request working in? ──────────────────

    /**
     * Normal users → their own company.
     * Super Admin  → the company they "entered" (session), or null.
     */
    public function companyFor(Request $request): ?Company
    {
        $user = $request->user();
        if (! $user) {
            return null;
        }

        $id = $user->is_super_admin
            ? (int) $request->session()->get('selected_company_id', 0)
            : (int) $user->company_id;

        return $id > 0 ? Company::find($id) : null;
    }

    // ── What may this company use today? ──────────────────────────

    /**
     * Product keys the company may use on $day (default: today).
     *
     * LEGACY RULE — a company that has NO product rows at all (created
     * before this feature) keeps the ERP, exactly as before. A user with
     * no company at all is treated the same way (nothing to restrict).
     *
     * @return string[]
     */
    public function activeProducts(?Company $company, ?Carbon $day = null): array
    {
        if (! $company) {
            return [CompanyProduct::CATTLE_ERP];
        }

        $rows = $this->rowsFor($company);

        if ($rows->isEmpty()) {
            return [CompanyProduct::CATTLE_ERP];
        }

        // Always in the catalogue order (ERP first, then Analysis & Planning) — the database
        // may hand the rows back in any order, and the launcher cards must not jump around.
        return $rows
            ->filter(fn (CompanyProduct $p) => $p->isActiveOn($day))
            ->pluck('product')
            ->sortBy(fn (string $key) => array_search($key, CompanyProduct::ALL, true))
            ->values()
            ->all();
    }

    public function hasProduct(?Company $company, string $product, ?Carbon $day = null): bool
    {
        // A product that does not exist can never be granted.
        if (! in_array($product, CompanyProduct::ALL, true)) {
            return false;
        }

        // No company (e.g. a Super Admin who has not entered one) → only the legacy ERP rule applies.
        if (! $company) {
            return $product === CompanyProduct::CATTLE_ERP;
        }

        return in_array($product, $this->activeProducts($company, $day), true);
    }

    // ── Where should the user land? ───────────────────────────────

    public function homeRoute(string $product): string
    {
        return self::HOME_ROUTES[$product] ?? 'launcher';
    }

    /**
     * Route NAME the user should be sent to right after login (or from "/").
     *
     *   Super Admin, no company entered  → companies.index
     *   exactly one active product       → that product's first page (no extra click)
     *   two or more, or none             → launcher (the intro page)
     */
    public function landingRoute(?User $user, ?Company $company): string
    {
        if ($user && $user->is_super_admin && ! $company) {
            return 'companies.index';
        }

        $active = $this->activeProducts($company);

        return count($active) === 1
            ? $this->homeRoute($active[0])
            : 'launcher';
    }

    // ── Redirects that may cross from one "shell" to the other ────

    /** Analysis & Planning pages (route names ap.*) have their own page shell and look. */
    public function isAnalysisRoute(string $routeName): bool
    {
        return str_starts_with($routeName, 'ap.');
    }

    /**
     * Redirect to a named route.
     *
     * The ERP and Analysis & Planning are two separate page shells (different
     * look, different scripts). When the screen the user is on belongs to one
     * shell and the destination to the other, a normal redirect would try to
     * draw the new page inside the old shell. In that case we ask the browser
     * for a full page load instead (Inertia::location).
     */
    public function redirectTo(Request $request, string $routeName): Response
    {
        $currentIsAp = $request->route() && str_starts_with((string) $request->route()->getName(), 'ap.');
        $crossing    = $this->isAnalysisRoute($routeName) !== $currentIsAp;

        if ($crossing && $request->header('X-Inertia')) {
            return Inertia::location(route($routeName));
        }

        return redirect()->route($routeName);
    }

    // ── Saving the subscriptions (Super Admin screen) ─────────────

    /**
     * Both product rows are ALWAYS written, so "this company has been
     * configured" is never confused with the legacy "no rows" case.
     *
     * @param array{cattle_erp?: array, cattle_ap?: array} $input
     *        each: ['enabled' => bool, 'starts_at' => ?string, 'ends_at' => ?string]
     */
    public function saveProducts(Company $company, array $input): void
    {
        foreach (CompanyProduct::ALL as $product) {
            $row = $input[$product] ?? [];

            CompanyProduct::updateOrCreate(
                ['company_id' => $company->id, 'product' => $product],
                [
                    'is_active' => (bool) ($row['enabled'] ?? false),
                    'starts_at' => $row['starts_at'] ?? null,
                    'ends_at'   => $row['ends_at'] ?? null,
                ]
            );
        }

        $this->syncCompanyDates($company);
    }

    /**
     * The current subscription of a company, in the same shape saveProducts() accepts.
     * Used when only part of it is being changed.
     */
    public function currentAsInput(Company $company): array
    {
        $rows   = $this->rowsFor($company)->keyBy('product');
        $legacy = $rows->isEmpty();
        $out    = [];

        foreach (CompanyProduct::ALL as $product) {
            /** @var CompanyProduct|null $r */
            $r = $rows->get($product);

            if ($legacy && $product === CompanyProduct::CATTLE_ERP) {
                $out[$product] = [
                    'enabled'   => true,
                    'starts_at' => $company->subscription_starts_at?->toDateString(),
                    'ends_at'   => $company->subscription_ends_at?->toDateString(),
                ];
                continue;
            }

            $out[$product] = [
                'enabled'   => $r ? (bool) $r->is_active : false,
                'starts_at' => $r?->starts_at?->toDateString(),
                'ends_at'   => $r?->ends_at?->toDateString(),
            ];
        }

        return $out;
    }

    /**
     * Keeps companies.subscription_starts_at / _ends_at equal to the
     * overall validity of the switched-on products. The login gate
     * (CompanySubscriptionService::isExpired) reads these two columns, so
     * a company can log in as long as ANY of its products is still valid.
     *
     *   no product switched on → ends yesterday  (login blocked)
     *   any switched-on product has no end date → no end date (never expires)
     *   otherwise → latest end date
     *   start → earliest start date (empty if any switched-on product has none)
     */
    public function syncCompanyDates(Company $company): void
    {
        $on = $this->rowsFor($company, fresh: true)->where('is_active', true)->values();

        if ($on->isEmpty()) {
            $start = null;
            $end   = Carbon::yesterday()->toDateString();
        } else {
            // Compared as plain Y-m-d text — avoids any time-zone shift of a calendar date.
            $start = $on->contains(fn ($p) => $p->starts_at === null)
                ? null
                : $on->map(fn ($p) => $p->starts_at->toDateString())->min();

            $end = $on->contains(fn ($p) => $p->ends_at === null)
                ? null
                : $on->map(fn ($p) => $p->ends_at->toDateString())->max();
        }

        $company->forceFill([
            'subscription_starts_at' => $start,
            'subscription_ends_at'   => $end,
        ])->save();
    }

    // ── Helpers ───────────────────────────────────────────────────

    private function rowsFor(Company $company, bool $fresh = false): Collection
    {
        if ($fresh || ! $company->relationLoaded('products')) {
            $company->load('products');
        }

        return $company->products;
    }
}
