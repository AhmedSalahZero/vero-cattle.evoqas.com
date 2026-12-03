<?php

namespace App\Http\Controllers;

use App\Services\ApReportService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;

// ══════════════════════════════════════════════════════════════════
//  AnalysisReportController — the 22 analytical reports (Methodology #58)
//
//  catalog   the report list, the groups and each report's options (JSON)
//  run       one report for the chosen period and options (JSON)
//  export    the same report as an Excel file
//
//  The company always comes from the server (ProductAccessService).
//  All calculation lives in ApReportService and its report classes.
// ══════════════════════════════════════════════════════════════════

class AnalysisReportController extends Controller
{
    public function __construct(
        private ProductAccessService $access,
        private ApReportService $reports,
    ) {}

    public function catalog(Request $request)
    {
        $company = $this->authorize($request);
        return response()->json($this->reports->catalog($this->lang($request), $this->reports->saleTypes($company->id)));
    }

    public function run(Request $request, string $id)
    {
        $company = $this->authorize($request);
        return response()->json($this->reports->run($company->id, $id, $this->input($request), $this->lang($request)));
    }

    public function export(Request $request, string $id)
    {
        $company = $this->authorize($request);
        $lang = $this->lang($request);
        $run = $this->reports->run($company->id, $id, $this->input($request), $lang);

        return response($this->reports->export($run, $lang), 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Vero_Report_' . $id . '.xlsx"',
        ]);
    }

    // ── Private ──────────────────────────────────────────────────────

    private function authorize(Request $request)
    {
        $user = $request->user();
        abort_unless($user->is_super_admin || $user->hasRole('Company Admin') || $user->can('view analysis'), 403);

        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');
        return $company;
    }

    private function lang(Request $request): string
    {
        return $request->query('lang') === 'ar' ? 'ar' : 'en';
    }

    private function input(Request $request): array
    {
        $v = $request->validate([
            'preset'   => ['nullable', 'string', 'max:10'],
            'from'     => ['nullable', 'string', 'max:10'],
            'to'       => ['nullable', 'string', 'max:10'],
            'cmp_mode' => ['nullable', 'string', 'max:10'],
            'cmp_from' => ['nullable', 'string', 'max:10'],
            'cmp_to'   => ['nullable', 'string', 'max:10'],
            'params'   => ['nullable', 'array'],
            'params.*' => ['nullable', 'string', 'max:60'],
        ]);
        return $v;
    }
}
