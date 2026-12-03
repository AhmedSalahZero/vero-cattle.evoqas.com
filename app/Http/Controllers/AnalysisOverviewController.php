<?php

namespace App\Http\Controllers;

use App\Services\ApOverviewService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;

// ══════════════════════════════════════════════════════════════════
//  AnalysisOverviewController — the Overview numbers (Methodology #57)
//
//  data   JSON for the Overview on the home page: the period, the
//         comparison, eight tiles, four charts, the attention list.
//         The page asks again whenever the user changes the period.
//
//  The company always comes from the server (ProductAccessService).
//  All calculation lives in ApOverviewService.
// ══════════════════════════════════════════════════════════════════

class AnalysisOverviewController extends Controller
{
    public function __construct(
        private ProductAccessService $access,
        private ApOverviewService $overview,
    ) {}

    public function data(Request $request)
    {
        $user = $request->user();
        abort_unless($user->is_super_admin || $user->hasRole('Company Admin') || $user->can('view analysis'), 403);

        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');

        $input = $request->validate([
            'preset'   => ['nullable', 'string', 'max:10'],
            'from'     => ['nullable', 'string', 'max:10'],
            'to'       => ['nullable', 'string', 'max:10'],
            'cmp_mode' => ['nullable', 'string', 'max:10'],
            'cmp_from' => ['nullable', 'string', 'max:10'],
            'cmp_to'   => ['nullable', 'string', 'max:10'],
        ]);

        $period = $this->overview->resolvePeriod($company->id, $input);

        return response()->json($this->overview->overview($company->id, $period));
    }
}
