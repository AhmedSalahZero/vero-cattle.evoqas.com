<?php

namespace App\Http\Middleware;

use App\Models\CompanyProduct;
use App\Services\ProductAccessService;
use Closure;
use Illuminate\Http\Request;

// ══════════════════════════════════════════════════════════════════
//  EnsureProductAccess — "does this company's subscription include this product?"
//
//  Two ways it is used:
//
//   1. Strict, on a product's own pages:      'product:cattle_ap'
//
//   2. As the ERP guard on the big logged-in group ('erp.access').
//      It is FAIL-CLOSED: every route is treated as an ERP page unless it
//      is on the shared "platform" list below. A new ERP page added later is
//      therefore protected automatically.
//
//  When access is refused:
//      opening a page (GET) → sent to the launcher with a clear message
//      saving / deleting      → 403
//
//  Super Admin with no company entered is not restricted (as before).
// ══════════════════════════════════════════════════════════════════

class EnsureProductAccess
{
    /**
     * Pages every logged-in user may open whatever products the company bought:
     * the launcher, the Analysis & Planning pages (they carry their own guard),
     * profile, the theme / language switches, and company + user administration.
     */
    private const PLATFORM_ROUTES = [
        'launcher',
        'ap.*',
        'profile.*',
        'theme.toggle',
        'language.toggle',
        'companies.*',
        'users.*',
    ];

    public function __construct(private ProductAccessService $access) {}

    public function handle(Request $request, Closure $next, ?string $product = null)
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        // Mode 2 — the ERP guard on the whole group.
        if ($product === null || $product === 'erp') {
            if ($request->routeIs(...self::PLATFORM_ROUTES)) {
                return $next($request);
            }
            $product = CompanyProduct::CATTLE_ERP;
        }

        $company = $this->access->companyFor($request);

        // A Super Admin who has not entered a company has nothing to check against.
        if ($user->is_super_admin && ! $company) {
            return $product === CompanyProduct::CATTLE_ERP
                ? $next($request)
                : $this->refuse($request, 'companies.index', 'Enter a company first. / ادخل إلى شركة أولاً.');
        }

        if ($this->access->hasProduct($company, $product)) {
            return $next($request);
        }

        return $this->refuse(
            $request,
            'launcher',
            'Your company is not subscribed to this product. / شركتك غير مشتركة في هذا المنتج.'
        );
    }

    private function refuse(Request $request, string $route, string $message)
    {
        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            $request->session()->flash('error', $message);
            return $this->access->redirectTo($request, $route);
        }

        abort(403, $message);
    }
}
