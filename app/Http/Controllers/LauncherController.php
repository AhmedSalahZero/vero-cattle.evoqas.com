<?php

namespace App\Http\Controllers;

use App\Models\CompanyProduct;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  LauncherController — the intro page shown after login
//
//  One card per product the company has subscribed to (and that is
//  still valid today):
//      Cattle ERP                      → /dashboard
//      Cattle Analysis & Planning      → /analysis
//
//  A company with only ONE valid product never sees this page: it is
//  sent straight into that product.
// ══════════════════════════════════════════════════════════════════

class LauncherController extends Controller
{
    public function __construct(private ProductAccessService $access) {}

    public function index(Request $request)
    {
        $user    = $request->user();
        $company = $this->access->companyFor($request);

        // Super Admin must enter a company first — the cards depend on that company.
        if ($user->is_super_admin && ! $company) {
            return redirect()->route('companies.index');
        }

        $active = $this->access->activeProducts($company);

        // One product only → no choice to make, go straight in (keeping any message to show).
        if (count($active) === 1 && ! $request->boolean('stay')) {
            $request->session()->reflash();
            return $this->access->redirectTo($request, $this->access->homeRoute($active[0]));
        }

        $today = Carbon::today();

        return Inertia::render('Launcher/Index', [
            'company'  => $company ? [
                'id'      => $company->id,
                'name_en' => $company->name_en,
                'name_ar' => $company->name_ar,
            ] : null,
            'products' => collect($active)->map(function (string $key) use ($company, $today) {
                $row  = $company?->products->firstWhere('product', $key);
                $ends = $row?->ends_at;

                return [
                    'key'       => $key,
                    'href'      => route($this->access->homeRoute($key)),
                    'ends_at'   => $ends?->format('Y-m-d'),
                    'days_left' => $ends ? max(0, (int) round($today->diffInDays($ends->copy()->startOfDay(), false))) : null,
                ];
            })->values(),
        ]);
    }
}
