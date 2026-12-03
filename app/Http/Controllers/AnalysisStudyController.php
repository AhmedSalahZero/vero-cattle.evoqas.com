<?php

namespace App\Http\Controllers;

use App\Exceptions\FsStaleVersionException;
use App\Models\CompanyProduct;
use App\Models\FsStudy;
use App\Services\FsExportService;
use App\Services\FsFeedStockService;
use App\Services\FsFinancePlanService;
use App\Services\FsFinModel;
use App\Services\FsFinSeedService;
use App\Services\FsFlowSalesService;
use App\Services\FsPlanModel;
use App\Services\FsPlanSeedService;
use App\Services\FsPurchasePlanService;
use App\Services\FsShareService;
use App\Services\FsStudyService;
use App\Services\FsVarianceService;
use App\Services\FsVarModel;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyController — Financial Studies (phase F0)
//
//  index      the list of studies (one row each, with its action buttons)
//  store      create a study
//  show       open one study: the 13 steps, Variance and Share
//  update     name, notes, status
//  planBar    scenario, first month, length
//  duplicate  a full copy
//  destroy    delete
//  docShow    read one input document (plan | fin | var)   — JSON
//  docSave    save one input document with the version it was based on — JSON
//  planOpen   the plan document, built from the company's history the first time (F1) — JSON
//  planCalc   the live figures of steps 1–2 for a plan, saved or not yet saved (F1) — JSON
//  planReseed rebuild the plan from the history, keeping the plan bar (F1) — JSON
//  planType   the starting figures of one cattle type, from the history (F1) — JSON
//  planCycle  the feeding phases fitted to a typed cycle (F1) — JSON
//  finOpen    the finance document (steps 8–12), built from the company's expenses the first time (F4) — JSON
//  finCalc    the live figures of steps 8–12 for a finance document, saved or not yet saved (F4) — JSON
//  finReseed  rebuild the finance document from the expenses (F4) — JSON
//  finObFill  start the opening balance from the last month of the uploaded statements (F5) — JSON
//  (finCalc part 'sum' = step 13, Scenarios & Summary (F6))
//  shareList    the share links of one study, with their status (F8) — JSON
//  shareStore   create a link: expiry day, sections, print (F8) — JSON, the clear address comes back
//  shareDestroy delete a link: it stops working at once (F8) — JSON
//  (links need 'edit financial_studies' — Company Admin and Super Admin always may)
//  varTemplate  download the Actual figures template, with the figures already typed filled in (F9) — .xlsx
//  varUpload    read a filled template; returns the figures for the page to put in the document (F9) — JSON, saves nothing
//  exportBook   the whole study as an Excel workbook, English or Arabic (F9) — .xlsx
//  varBook      the variance and notes as an Excel workbook (F9) — .xlsx
//  pack         the Board pack page (F9);  packData  its tables for the sections chosen (F9) — JSON
//  (exports read the SAVED documents and need only 'view financial_studies'; the upload needs 'edit')
//
//  The company always comes from the server. A study of another company
//  is never found (404), whatever id the request carries.
//  Permissions: 'view / create / edit / delete financial_studies'
//  (Super Admin and the Company Admin role always may).
// ══════════════════════════════════════════════════════════════════

class AnalysisStudyController extends Controller
{
    /** The 13 steps, in order. The page shows them with their own names. */
    public const STEPS = ['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales', 'man', 'exp', 'cap', 'open', 'stm', 'sum'];

    /** Pages of a study that are not numbered steps. */
    public const EXTRA = ['var', 'share'];

    public function __construct(
        private ProductAccessService $access,
        private FsStudyService $studies,
        private ?FsPlanSeedService $seeds = null,
        private ?FsPurchasePlanService $purchases = null,
        private ?FsFeedStockService $feedStock = null,
        private ?FsFlowSalesService $flowSales = null,
        private ?FsFinSeedService $finSeeds = null,
        private ?FsFinancePlanService $finPlan = null,
        private ?FsVarianceService $variance = null,
        private ?FsShareService $shares = null,
        private ?FsExportService $exports = null,
    ) {
        $this->seeds     ??= new FsPlanSeedService();
        $this->purchases ??= new FsPurchasePlanService();
        $this->feedStock ??= new FsFeedStockService();
        $this->flowSales ??= new FsFlowSalesService();
        $this->finSeeds  ??= new FsFinSeedService();
        $this->finPlan   ??= new FsFinancePlanService();
        $this->variance  ??= new FsVarianceService();
        $this->shares    ??= new FsShareService();
        $this->exports   ??= new FsExportService($this->variance, $this->finPlan, $this->flowSales, $this->feedStock);
    }

    public function index(Request $request)
    {
        $company = $this->company($request, 'view');

        return Inertia::render('Analysis/Studies/Index', $this->base($request, $company) + [
            'studies' => $this->studies->list($company->id),
        ]);
    }

    public function store(Request $request)
    {
        $company = $this->company($request, 'create');
        $this->sanitizeNullableFields($request);

        $study = $this->studies->create($company->id, $request->user()->id, $request->only(['name', 'notes', 'start_ym', 'months', 'scenario']));

        return redirect()->route('ap.studies.show', $study->id)->with('success', 'Study created. / تم إنشاء الدراسة.');
    }

    public function show(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);
        $this->studies->touchOpened($row);

        $step = (string) $request->query('step', 'assump');
        if (! in_array($step, array_merge(self::STEPS, self::EXTRA), true)) {
            $step = 'assump';
        }

        return Inertia::render('Analysis/Studies/Show', $this->base($request, $company) + [
            'study' => $this->studies->format($row),
            'step'  => $step,
            'sub'   => in_array($request->query('sub'), ['is', 'act', 'an'], true) ? $request->query('sub') : 'is',
        ]);
    }

    public function update(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $this->sanitizeNullableFields($request);
        $row = $this->studies->find($company->id, $study);

        $this->studies->updateMeta($row, $request->only(['name', 'notes', 'status']));

        return back()->with('success', 'Saved. / تم الحفظ.');
    }

    public function planBar(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row = $this->studies->find($company->id, $study);

        $this->studies->updatePlanBar($row, $request->only(['scenario', 'start_ym', 'months']), $request->user()->id);

        return back();
    }

    public function duplicate(Request $request, int $study)
    {
        $company = $this->company($request, 'create');
        $row = $this->studies->find($company->id, $study);

        $copy = $this->studies->duplicate($row, $request->user()->id);

        return redirect()->route('ap.studies')->with('success', 'Copy created: ' . $copy->name);
    }

    public function destroy(Request $request, int $study)
    {
        $company = $this->company($request, 'delete');
        $row = $this->studies->find($company->id, $study);

        $this->studies->delete($row);

        return redirect()->route('ap.studies')->with('success', 'Study deleted. / تم حذف الدراسة.');
    }

    public function docShow(Request $request, int $study, string $doc)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);

        return response()->json($this->studies->docGet($row, $doc) ?? ['version' => 0, 'payload' => null]);
    }

    public function docSave(Request $request, int $study, string $doc)
    {
        $company = $this->company($request, 'edit');
        $row = $this->studies->find($company->id, $study);

        $payload = $request->input('payload');
        if (! is_array($payload)) {
            return response()->json(['message' => 'Nothing to save.'], 422);
        }
        $version = $request->input('version');

        try {
            $new = $this->studies->docSave($row, $doc, $payload, $version === null ? null : (int) $version, $request->user()->id);
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }

        return response()->json(['version' => $new]);
    }


    // ── Phase F1: the plan document (steps 1 and 2) ──────────────

    /**
     * The plan of the study. The first time (nothing saved) it is built from the company's history
     * and saved as version 1 — only for a user who may edit; a viewer gets the same plan unsaved (version 0).
     */
    public function planOpen(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);
        $canEdit = $this->may($request->user(), 'edit');

        $doc     = $this->studies->docGet($row, 'plan');
        $seeded  = false;
        $version = $doc['version'] ?? 0;

        if ($doc === null) {
            $plan   = $this->seeds->seed($company->id, $this->barOf($row));
            $seeded = true;
        } else {
            $plan = FsPlanModel::fill($doc['payload']);
        }

        // a new or incomplete plan is saved so everyone sees the same figures
        if ($canEdit && ($seeded || json_encode($plan) !== json_encode($doc['payload']))) {
            try {
                $version = $this->studies->docSave($row, 'plan', $plan, $doc === null ? null : $version, $request->user()->id);
            } catch (FsStaleVersionException $e) {
                return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
            }
        }

        return response()->json([
            'plan'       => $plan,
            'version'    => $version,
            'seeded'     => $seeded,
            'hasHistory' => $this->seeds->hasHistory($company->id),
            'knownTypes' => $this->seeds->knownTypes($company->id),
            'knownFeed'  => $this->seeds->knownFeedItems($company->id),
            'calc'       => $this->purchases->calc($plan),
        ]);
    }

    /** The live figures for the plan as it is on the screen (it may not be saved yet). */
    public function planCalc(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);

        $plan = $request->input('plan');
        if ($plan === null) {
            $doc  = $this->studies->docGet($row, 'plan');
            $plan = $doc['payload'] ?? null;
        }
        if (! is_array($plan) || ! isset($plan['start'], $plan['n']) || ! preg_match('/^\d{4}-\d{2}$/', (string) $plan['start']) || (int) $plan['n'] < 1 || (int) $plan['n'] > 120) {
            return response()->json(['message' => 'There is no plan to calculate.'], 422);
        }

        // parts: which extra figures the page wants ('stock' = step 3, 'feed' = step 4, 'flow' = step 5, 'sales' = step 7);
        // none = the purchase figures of steps 1–2 and 6 only, as before
        $parts = array_values(array_intersect((array) $request->input('parts', []), ['stock', 'feed', 'flow', 'sales']));
        $out   = ['calc' => $this->purchases->calc($plan)];
        if (array_intersect($parts, ['stock', 'feed'])) {
            $out += $this->feedStock->calc($plan, $parts);
        }
        if (array_intersect($parts, ['flow', 'sales'])) {
            $out += $this->flowSales->calc($plan, $parts);
        }

        return response()->json($out);
    }

    /** Rebuild the plan from the history. Every typed figure is replaced; the plan bar stays. */
    public function planReseed(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);
        $current = $this->studies->docGet($row, 'plan');

        $plan = $this->seeds->seed($company->id, $this->barOf($row));
        try {
            $version = $this->studies->docSave($row, 'plan', $plan, $current['version'] ?? null, $request->user()->id);
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }

        return response()->json(['plan' => $plan, 'version' => $version, 'calc' => $this->purchases->calc($plan)]);
    }

    /** The starting figures of one cattle type from the history (a type the user adds by hand). */
    public function planType(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $this->studies->find($company->id, $study);

        $name = trim((string) $request->input('name'));
        $name = preg_replace('/\s+/u', ' ', $name);
        if ($name === '' || mb_strlen($name) > 150) {
            return response()->json(['message' => 'Type a cattle type of up to 150 characters.'], 422);
        }

        return response()->json(['type' => $this->seeds->typeSpec($company->id, $name)]);
    }

    /** The feeding phases of a type fitted to the cycle the user typed. */
    public function planCycle(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $this->studies->find($company->id, $study);

        $cycle = $request->input('cycle');
        if (! is_numeric($cycle) || (float) $cycle < 1) {
            return response()->json(['message' => 'The cycle must be at least 1 month.'], 422);
        }
        $phases = $request->input('phases');
        $pbase  = $request->input('pbase');
        if (! is_array($phases) || ($pbase !== null && ! is_array($pbase))) {
            return response()->json(['message' => 'There are no feeding phases.'], 422);
        }

        $spec = FsPlanModel::fitPhases(['phases' => $phases, 'pbase' => $pbase ?? []], (float) $cycle);

        return response()->json(['phases' => $spec['phases'], 'pbase' => $spec['pbase']]);
    }

    // ── Phase F4: the finance document (steps 8, 9 and 10) ───────

    /**
     * The finance document of the study. The first time (nothing saved) it is built from the company's expenses
     * and saved as version 1 — only for a user who may edit; a viewer gets the same document unsaved (version 0).
     * The plan (herd, months) it belongs to is built the same way if it does not exist yet.
     */
    public function finOpen(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);
        $canEdit = $this->may($request->user(), 'edit');
        $userId  = $request->user()->id;

        try {
            $plan = $this->planFor($row, $company->id, $canEdit, $userId);

            $doc     = $this->studies->docGet($row, 'fin');
            $seeded  = false;
            $version = $doc['version'] ?? 0;
            if ($doc === null) {
                $fin    = $this->finSeeds->seed($company->id, $plan);
                $seeded = true;
            } else {
                $fin = FsFinModel::fill($doc['payload']);
            }
            if ($canEdit && ($seeded || json_encode($fin) !== json_encode($doc['payload']))) {
                $version = $this->studies->docSave($row, 'fin', $fin, $doc === null ? null : $version, $userId);
            }
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }

        return response()->json([
            'fin'         => $fin,
            'version'     => $version,
            'seeded'      => $seeded,
            'hasExpenses' => $this->finSeeds->hasExpenses($company->id),
            'hasStatements' => $this->finSeeds->hasStatements($company->id),
            'calc'        => $this->finPlan->calc($plan, $fin, []),
        ]);
    }

    /**
     * The live figures of steps 8–10 for the finance document as it is on the screen (it may not be saved yet).
     * parts: 'man' = step 8, 'exp' = step 9, 'cap' = step 10; none = only the months, the scenario and the notes.
     */
    public function finCalc(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);

        $fin = $request->input('fin');
        if ($fin === null) {
            $doc = $this->studies->docGet($row, 'fin');
            $fin = $doc['payload'] ?? null;
        }
        if (! is_array($fin)) {
            return response()->json(['message' => 'There is no finance document to calculate.'], 422);
        }
        $plan  = $this->planFor($row, $company->id, false, null);
        $parts = array_values(array_intersect((array) $request->input('parts', []), ['man', 'exp', 'cap', 'open', 'fund', 'stm', 'sum']));

        return response()->json($this->finPlan->calc($plan, $fin, $parts));
    }

    /** Rebuild the finance document from the expenses. Everything typed in steps 8–10 is replaced. */
    public function finReseed(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);
        $userId  = $request->user()->id;

        try {
            $plan    = $this->planFor($row, $company->id, true, $userId);
            $current = $this->studies->docGet($row, 'fin');
            $fin     = $this->finSeeds->seed($company->id, $plan);
            $version = $this->studies->docSave($row, 'fin', $fin, $current['version'] ?? null, $userId);
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }

        return response()->json(['fin' => $fin, 'version' => $version, 'calc' => $this->finPlan->calc($plan, $fin, [])]);
    }

    /**
     * F5: start the opening balance from the last month of the uploaded financial statements.
     * Only the opening balance part of the finance document changes (everything typed there is replaced). 422 when no statements are loaded.
     */
    public function finObFill(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);
        $userId  = $request->user()->id;

        try {
            $plan    = $this->planFor($row, $company->id, true, $userId);
            $current = $this->studies->docGet($row, 'fin');
            $fin     = FsFinModel::fill($current['payload'] ?? $this->finSeeds->seed($company->id, $plan));
            if (! $this->finSeeds->obFromStatements($company->id, $plan, $fin)) {
                return response()->json(['message' => 'There are no financial statements loaded for this company.', 'code' => 'noStatements'], 422);
            }
            $fin     = FsFinModel::fill($fin);
            $version = $this->studies->docSave($row, 'fin', $fin, $current['version'] ?? null, $userId);
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }

        return response()->json(['fin' => $fin, 'version' => $version, 'calc' => $this->finPlan->calc($plan, $fin, [])]);
    }

    // ── Phase F7: Variance (actual compared with the plan) ───────

    /**
     * The variance document (typed actual figures, notes, page state). A study that never had one gets an empty document (version 0, saved on the first edit).
     * The plan and the finance document it compares with are built the same way as in the other steps if they do not exist yet.
     */
    public function varOpen(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);
        $canEdit = $this->may($request->user(), 'edit');
        $userId  = $request->user()->id;

        try {
            $plan = $this->planFor($row, $company->id, $canEdit, $userId);
            $fin  = $this->finFor($row, $company->id, $plan, $canEdit, $userId);
        } catch (FsStaleVersionException $e) {
            return response()->json(['message' => $e->getMessage(), 'version' => $e->currentVersion], 409);
        }
        $doc = $this->studies->docGet($row, 'var');
        $var = FsVarModel::fill($doc['payload'] ?? null);

        return response()->json([
            'var'     => $var,
            'version' => $doc['version'] ?? 0,
            'hasData' => $this->variance->firstSaleMonth($company->id) !== null,
            'calc'    => $this->variance->calc($company->id, $plan, $fin, $var, []),
        ]);
    }

    /** The live figures of the variance pages for the document as it is on the screen. parts: 'an', 'is', 'act'. */
    public function varCalc(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row     = $this->studies->find($company->id, $study);

        $var = $request->input('var');
        if (! is_array($var)) {
            $doc = $this->studies->docGet($row, 'var');
            $var = $doc['payload'] ?? null;
        }
        $plan  = $this->planFor($row, $company->id, false, null);
        $fin   = $this->finFor($row, $company->id, $plan, false, null);
        $parts = array_values(array_intersect((array) $request->input('parts', []), ['an', 'is', 'act']));

        return response()->json($this->variance->calc($company->id, $plan, $fin, is_array($var) ? $var : [], $parts));
    }

    /** The invented sample actuals for the first months of the plan (the page puts them in the document). */
    public function varSample(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);
        $plan    = $this->planFor($row, $company->id, false, null);
        $fin     = $this->finFor($row, $company->id, $plan, false, null);

        return response()->json($this->variance->sample($company->id, $plan, $fin));
    }

    /** Start the plan at the first month of the sales data, so past months can be compared (back-test). 422 when there are no sales. */
    public function varBacktest(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);
        $ym      = $this->variance->firstSaleMonth($company->id);
        if ($ym === null) {
            return response()->json(['message' => 'There are no sales in the data.', 'code' => 'noSales'], 422);
        }
        $this->studies->updatePlanBar($row, ['start_ym' => $ym], $request->user()->id);

        return back();
    }

    // ── Phase F8: share links ────────────────────────────────────

    /** The links of the study. The address is a secret, so the list needs the same right as creating one (edit). */
    public function shareList(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);

        return response()->json([
            'links'    => $this->shares->list($row),
            'defaults' => ['days' => FsShareService::DEFAULT_DAYS, 'max_days' => $this->shares->maxDays()],
        ]);
    }

    public function shareStore(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $this->sanitizeNullableFields($request);
        $row = $this->studies->find($company->id, $study);

        $made = $this->shares->create($row, $request->user()->id, $request->only(['label', 'expires_on', 'sections', 'allow_print']));

        return response()->json($made, 201);
    }

    public function shareDestroy(Request $request, int $study, int $link)
    {
        $company = $this->company($request, 'edit');
        $row     = $this->studies->find($company->id, $study);

        $this->shares->revoke($row, $link);

        return response()->json(['links' => $this->shares->list($row)]);
    }

    // ── Private ───────────────────────────────────────────────────

    /** The saved finance document of the study; when there is none it is built from the expenses (and saved when the user may edit). */
    private function finFor(FsStudy $row, int $companyId, array $plan, bool $save, ?int $userId): array
    {
        $doc = $this->studies->docGet($row, 'fin');
        if ($doc !== null) {
            return FsFinModel::fill($doc['payload']);
        }
        $fin = $this->finSeeds->seed($companyId, $plan);
        if ($save) {
            $this->studies->docSave($row, 'fin', $fin, null, $userId);
        }

        return $fin;
    }

    /** The saved plan of the study; when there is none it is built from the history (and saved when the user may edit). */
    private function planFor(FsStudy $row, int $companyId, bool $save, ?int $userId): array
    {
        $doc = $this->studies->docGet($row, 'plan');
        if ($doc !== null) {
            return FsPlanModel::fill($doc['payload']);
        }
        $plan = $this->seeds->seed($companyId, $this->barOf($row));
        if ($save) {
            $this->studies->docSave($row, 'plan', $plan, null, $userId);
        }

        return $plan;
    }

    /** Checks the permission for the action and returns the company of the request. */
    private function company(Request $request, string $action)
    {
        $user = $request->user();
        abort_unless($this->may($user, $action), 403);

        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');

        return $company;
    }

    // ── F9: Excel and Board pack ──────────────────────────────────

    /** The saved plan, finance and variance documents of a study (nothing is saved by an export). */
    private function savedDocs(FsStudy $row, int $companyId): array
    {
        $plan = $this->planFor($row, $companyId, false, null);
        $fin  = $this->finFor($row, $companyId, $plan, false, null);
        $doc  = $this->studies->docGet($row, 'var');

        return [$plan, $fin, FsVarModel::fill($doc['payload'] ?? null)];
    }

    private static function fileName(string $name, string $suffix): string
    {
        $base = trim((string) preg_replace('#[\\\\/:*?"<>|\r\n]+#u', '_', $name));

        return 'Vero_' . mb_substr($base !== '' ? $base : 'Study', 0, 60) . '_' . $suffix . '.xlsx';
    }

    private function download(string $bytes, string $name)
    {
        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store, private']);
    }

    private static function langOf(Request $request): string
    {
        return $request->query('lang') === 'ar' ? 'ar' : 'en';
    }

    /** The Actual figures template (V8 "Template"). */
    public function varTemplate(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);
        [$plan, $fin, $var] = $this->savedDocs($row, $company->id);

        return $this->download($this->exports->actualsTemplate($company->id, $plan, $fin, $var), 'Vero_Template_Actual_Figures.xlsx');
    }

    /**
     * Read a filled template. Nothing is saved here: the page puts the figures in the document it already saves (with its version check).
     * 422 with a code when the file cannot be used: noFile · tooBig · unreadable · notTemplate.
     */
    public function varUpload(Request $request, int $study)
    {
        $company = $this->company($request, 'edit');
        $row = $this->studies->find($company->id, $study);
        $file = $request->file('file');
        if (! $file || ! $file->isValid()) {
            return response()->json(['message' => 'Choose the filled template.', 'code' => 'noFile'], 422);
        }
        if (! in_array(strtolower((string) $file->getClientOriginalExtension()), ['xlsx', 'xls', 'csv'], true)) {
            return response()->json(['message' => 'The file must be an Excel file (.xlsx).', 'code' => 'unreadable'], 422);
        }
        [$plan, $fin, $var] = $this->savedDocs($row, $company->id);
        $r = $this->exports->readActuals($file->getRealPath(), $company->id, $plan, $fin, $var);
        if (! $r['ok']) {
            $msg = ['tooBig' => 'The file is too big (2 MB at most).', 'unreadable' => 'The file could not be read.', 'notTemplate' => 'This is not the Actual figures template. Download the template again and copy your figures into it.'];

            return response()->json(['message' => $msg[$r['code']] ?? 'The file could not be used.', 'code' => $r['code']], 422);
        }

        return response()->json($r);
    }

    /** The whole study as an Excel workbook. ?lang=en|ar and ?sections[]=key&sections[]=stm … (none = all). */
    public function exportBook(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);
        [$plan, $fin, $var] = $this->savedDocs($row, $company->id);
        $lang = self::langOf($request);
        $bytes = $this->exports->workbook($company->id, ['name' => $row->name], $plan, $fin, $var, $lang, array_map('strval', (array) $request->query('sections', [])));

        return $this->download($bytes, self::fileName($row->name, 'Workbook'));
    }

    /** The variance and the notes of the meeting as an Excel workbook (V8 "Download in Excel"). */
    public function varBook(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);
        [$plan, $fin, $var] = $this->savedDocs($row, $company->id);

        return $this->download($this->exports->varianceWorkbook($company->id, ['name' => $row->name], $plan, $fin, $var, self::langOf($request)), self::fileName($row->name, 'Variance'));
    }

    /** The Board pack page; its tables come from packData. */
    public function pack(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);

        return Inertia::render('Analysis/Studies/Pack', $this->base($request, $company) + [
            'study'    => ['id' => $row->id, 'name' => $row->name, 'scenario' => $row->scenario, 'start_ym' => $row->start_ym, 'months' => (int) $row->months],
            'sections' => array_map(fn ($k) => ['key' => $k, 'en' => FsExportService::sectionTitle($k, 'en'), 'ar' => FsExportService::sectionTitle($k, 'ar')], FsExportService::SECTIONS),
        ]);
    }

    /** The tables of the Board pack for the sections chosen, in the language asked. */
    public function packData(Request $request, int $study)
    {
        $company = $this->company($request, 'view');
        $row = $this->studies->find($company->id, $study);
        [$plan, $fin, $var] = $this->savedDocs($row, $company->id);
        $want = array_values(array_intersect(array_map('strval', (array) $request->query('sections', [])), FsExportService::SECTIONS));

        return response()->json(['sections' => $this->exports->sections($company->id, ['name' => $row->name], $plan, $fin, $var, self::langOf($request), $want)]);
    }

    /** The study's own plan bar, in the plan document's names. */
    private function barOf(FsStudy $row): array
    {
        return ['start' => $row->start_ym, 'n' => (int) $row->months, 'scen' => $row->scenario];
    }

    private function may($user, string $action): bool
    {
        return $user->is_super_admin || $user->hasRole('Company Admin') || $user->can($action . ' financial_studies');
    }

    private function base(Request $request, $company): array
    {
        $user   = $request->user();
        $active = $this->access->activeProducts($company);

        return [
            'company' => ['id' => $company->id, 'name_en' => $company->name_en, 'name_ar' => $company->name_ar],
            'can'     => [
                'create' => $this->may($user, 'create'),
                'edit'   => $this->may($user, 'edit'),
                'delete' => $this->may($user, 'delete'),
            ],
            'lengths'     => FsStudy::LENGTHS,
            'multiple'    => count($active) > 1,
            'launcherUrl' => route('launcher'),
            'erpUrl'      => in_array(CompanyProduct::CATTLE_ERP, $active, true) ? route('dashboard') : null,
        ];
    }
}
