<?php

namespace App\Http\Controllers;

use App\Services\ApPivotService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;

// ══════════════════════════════════════════════════════════════════
//  AnalysisPivotController — "More Analysis" (Methodology #59)
//
//  meta     the four modes, their dimensions, measures and quick views (JSON)
//  values   the values of one dimension, for the filter picker (JSON)
//  run      the pivot table the user built (JSON)
//  drill    the lines behind one number (JSON)
//  export   the same table as an Excel file
//
//  The company always comes from the server (ProductAccessService). Any field
//  the request carries that the engine does not know is dropped, never an error.
// ══════════════════════════════════════════════════════════════════

class AnalysisPivotController extends Controller
{
    public function __construct(
        private ProductAccessService $access,
        private ApPivotService $pivot,
    ) {}

    public function meta(Request $request)
    {
        $company = $this->authorize($request);
        return response()->json($this->pivot->meta($this->lang($request), $company->id));
    }

    public function values(Request $request, string $mode, string $dim)
    {
        $company = $this->authorize($request);
        return response()->json($this->pivot->values($company->id, $mode, $dim, $this->lang($request)));
    }

    public function run(Request $request)
    {
        $company = $this->authorize($request);
        return response()->json($this->pivot->run($company->id, $this->state($request), $this->lang($request)));
    }

    public function drill(Request $request)
    {
        $company = $this->authorize($request);
        return response()->json($this->pivot->drill($company->id, $this->state($request) + [
            'row' => (array) $request->input('row', []),
            'col' => (array) $request->input('col', []),
        ], $this->lang($request)));
    }

    public function export(Request $request)
    {
        $company = $this->authorize($request);
        $lang = $this->lang($request);
        $given = json_decode((string) $request->query('state', '{}'), true);
        $run = $this->pivot->run($company->id, is_array($given) ? $given : [], $lang);

        return response($this->pivot->export($run, $lang), 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="Vero_Pivot_' . $run['state']['mode'] . '.xlsx"',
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

    private function state(Request $request): array
    {
        return $request->only(['mode', 'rows', 'cols', 'vals', 'filters', 'sel', 'totals', 'subtotals', 'chart']);
    }
}
