<?php

namespace App\Http\Controllers;

use App\Models\ApSetting;
use App\Models\CompanyProduct;
use App\Services\ApDataSourceService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  AnalysisController — Cattle Analysis & Planning (Stage 1 shell)
//
//  home      the first page of the product
//  settings  where the company admin chooses the data source
//            (Excel upload, or live from the ERP from a given date)
//
//  Every route here sits behind 'product:cattle_ap', so a company
//  without this subscription never reaches it.
// ══════════════════════════════════════════════════════════════════

class AnalysisController extends Controller
{
    public function __construct(
        private ProductAccessService $access,
        private ApDataSourceService $source,
    ) {}

    public function home(Request $request)
    {
        $this->authorizeView($request);

        return Inertia::render('Analysis/Home', $this->basePayload($request));
    }

    public function reports(Request $request)
    {
        $this->authorizeView($request);

        return Inertia::render('Analysis/Reports', $this->basePayload($request));
    }

    public function pivot(Request $request)
    {
        $this->authorizeView($request);

        return Inertia::render('Analysis/Pivot', $this->basePayload($request));
    }

    public function settings(Request $request)
    {
        $this->authorizeView($request);

        return Inertia::render('Analysis/Settings', $this->basePayload($request));
    }

    public function updateSettings(Request $request)
    {
        $user = $request->user();
        abort_unless($this->mayEdit($user), 403);

        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');

        $this->sanitizeNullableFields($request);

        $validated = $request->validate([
            'data_source'    => ['required', 'in:' . ApSetting::SOURCE_EXCEL . ',' . ApSetting::SOURCE_ERP],
            'erp_start_date' => ['nullable', 'date'],
        ]);

        $this->source->update(
            $company,
            $user,
            $validated['data_source'],
            $validated['erp_start_date'] ?? null
        );

        return back()->with('success', 'Data source saved. / تم حفظ مصدر البيانات.');
    }

    // ── Private ───────────────────────────────────────────────────

    /**
     * Super Admin and the Company Admin of the company always may (the company admin is the person
     * who chooses the data source, and carries full user management already). Everyone else needs
     * the 'view analysis' / 'edit analysis' permission ticked on their user.
     */
    private function mayView($user): bool
    {
        return $user->is_super_admin || $user->hasRole('Company Admin') || $user->can('view analysis');
    }

    private function mayEdit($user): bool
    {
        return $user->is_super_admin || $user->hasRole('Company Admin') || $user->can('edit analysis');
    }

    private function authorizeView(Request $request): void
    {
        $user = $request->user();
        abort_unless($this->mayView($user), 403);
    }

    /** Everything both pages need. */
    private function basePayload(Request $request): array
    {
        $user    = $request->user();
        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');

        $setting = $this->source->settingFor($company);
        $active  = $this->access->activeProducts($company);

        return [
            'company' => [
                'id'      => $company->id,
                'name_en' => $company->name_en,
                'name_ar' => $company->name_ar,
            ],
            'source' => [
                'data_source'    => $setting->data_source,
                'erp_start_date' => $this->ymd($setting->erp_start_date),
                'effective'      => $this->source->effectiveSource($company),
                'erp_available'  => $this->source->erpAvailable($company),
            ],
            'canEdit'     => $this->mayEdit($user),
            'multiple'    => count($active) > 1,   // show the "Products" link back to the launcher
            'launcherUrl' => route('launcher'),
            'erpUrl'      => in_array(CompanyProduct::CATTLE_ERP, $active, true) ? route('dashboard') : null,
        ];
    }
}
