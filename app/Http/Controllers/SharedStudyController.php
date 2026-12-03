<?php

namespace App\Http\Controllers;

use App\Models\FsShareLink;
use App\Models\FsStudy;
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
use Illuminate\Http\Request;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  SharedStudyController — a Financial Study opened through a share link (phase F8)
//
//  Outside the login group. The viewer has no account and no permissions, only the link.
//
//  show       the page (counts one view)               GET  /shared/{token}
//  planOpen   Forecast document + figures (steps 1–7)  GET  /shared/{token}/plan        needs section fc
//  planCalc   more Forecast figures for one step       GET  /shared/{token}/plan/calc
//  finOpen    Financial Planning document + figures    GET  /shared/{token}/fin         needs section fp
//  finCalc    more Financial Planning figures          GET  /shared/{token}/fin/calc
//  varOpen    Variance document + figures              GET  /shared/{token}/var         needs section var
//  varCalc    more Variance figures                    GET  /shared/{token}/var/calc
//
//  📌 METHODOLOGY REFERENCE: StudyShareLinkLifecycle (#69) — read-only by construction:
//   • only GET routes exist here; nothing in this class calls docSave, the plan bar or any create/update/delete
//   • figures are calculated from the SAVED documents only (a viewer never sends a document in)
//   • a document that was never saved is built in memory from the history and is NOT saved
//   • a bad, deleted or expired token, a deleted study: the same page and the same status (410)
//   • a section the link does not include is refused (403) even when the address is typed by hand
//   • the company's other data (history lists, company name) is never sent
// ══════════════════════════════════════════════════════════════════

class SharedStudyController extends Controller
{
    public function __construct(
        private FsShareService $shares,
        private FsStudyService $studies,
        private ?FsPlanSeedService $seeds = null,
        private ?FsPurchasePlanService $purchases = null,
        private ?FsFeedStockService $feedStock = null,
        private ?FsFlowSalesService $flowSales = null,
        private ?FsFinSeedService $finSeeds = null,
        private ?FsFinancePlanService $finPlan = null,
        private ?FsVarianceService $variance = null,
    ) {
        $this->seeds     ??= new FsPlanSeedService();
        $this->purchases ??= new FsPurchasePlanService();
        $this->feedStock ??= new FsFeedStockService();
        $this->flowSales ??= new FsFlowSalesService();
        $this->finSeeds  ??= new FsFinSeedService();
        $this->finPlan   ??= new FsFinancePlanService();
        $this->variance  ??= new FsVarianceService();
    }

    /** The viewer page. A link that cannot be used shows the plain "expired or removed" page (410). */
    public function show(Request $request, string $token)
    {
        $link = $this->shares->resolve($token);
        if ($link === null) {
            return Inertia::render('Analysis/Studies/Shared', ['gone' => true])->toResponse($request)->setStatusCode(410);
        }

        $this->shares->recordView($link);
        $s = $this->studies->format($link->study);

        return Inertia::render('Analysis/Studies/Shared', [
            'gone'       => false,
            'token'      => $token,
            'study'      => [
                'name'     => $s['name'],
                'start_ym' => $s['start_ym'],
                'end_ym'   => $s['end_ym'],
                'months'   => $s['months'],
                'scenario' => $s['scenario'],
            ],
            'sections'   => $link->sectionList(),
            'allowPrint' => (bool) $link->allow_print,
            'expiresOn'  => $link->expires_at->format('Y-m-d'),
        ]);
    }

    // ── Forecast (steps 1–7) ──────────────────────────────────────

    public function planOpen(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'fc');
        if ($deny) {
            return $deny;
        }
        $study = $link->study;
        $doc   = $this->studies->docGet($study, 'plan');
        $plan  = $doc === null ? $this->seeds->seed($study->company_id, $this->barOf($study)) : FsPlanModel::fill($doc['payload']);

        return response()->json([
            'plan'       => $plan,
            'version'    => $doc['version'] ?? 0,
            'seeded'     => false,
            'hasHistory' => false,
            'knownTypes' => [],
            'calc'       => $this->purchases->calc($plan),
        ]);
    }

    public function planCalc(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'fc');
        if ($deny) {
            return $deny;
        }
        $plan  = $this->planFor($link->study);
        $parts = array_values(array_intersect((array) $request->query('parts', []), ['stock', 'feed', 'flow', 'sales']));
        $out   = ['calc' => $this->purchases->calc($plan)];
        if (array_intersect($parts, ['stock', 'feed'])) {
            $out += $this->feedStock->calc($plan, $parts);
        }
        if (array_intersect($parts, ['flow', 'sales'])) {
            $out += $this->flowSales->calc($plan, $parts);
        }

        return response()->json($out);
    }

    // ── Financial Planning (steps 8–13) ───────────────────────────

    public function finOpen(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'fp');
        if ($deny) {
            return $deny;
        }
        $study = $link->study;
        $plan  = $this->planFor($study);
        $doc   = $this->studies->docGet($study, 'fin');
        $fin   = $doc === null ? $this->finSeeds->seed($study->company_id, $plan) : FsFinModel::fill($doc['payload']);

        return response()->json([
            'fin'           => $fin,
            'version'       => $doc['version'] ?? 0,
            'seeded'        => false,
            'hasExpenses'   => false,
            'hasStatements' => false,
            'calc'          => $this->finPlan->calc($plan, $fin, []),
        ]);
    }

    public function finCalc(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'fp');
        if ($deny) {
            return $deny;
        }
        $study = $link->study;
        $plan  = $this->planFor($study);
        $fin   = $this->finFor($study, $plan);
        $parts = array_values(array_intersect((array) $request->query('parts', []), ['man', 'exp', 'cap', 'open', 'fund', 'stm', 'sum']));

        return response()->json($this->finPlan->calc($plan, $fin, $parts));
    }

    // ── Variance ──────────────────────────────────────────────────

    public function varOpen(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'var');
        if ($deny) {
            return $deny;
        }
        $study = $link->study;
        $plan  = $this->planFor($study);
        $fin   = $this->finFor($study, $plan);
        $doc   = $this->studies->docGet($study, 'var');
        $var   = FsVarModel::fill($doc['payload'] ?? null);

        return response()->json([
            'var'     => $var,
            'version' => $doc['version'] ?? 0,
            'hasData' => $this->variance->firstSaleMonth($study->company_id) !== null,
            'calc'    => $this->variance->calc($study->company_id, $plan, $fin, $var, []),
        ]);
    }

    public function varCalc(Request $request, string $token)
    {
        [$link, $deny] = $this->open($token, 'var');
        if ($deny) {
            return $deny;
        }
        $study = $link->study;
        $plan  = $this->planFor($study);
        $fin   = $this->finFor($study, $plan);
        $doc   = $this->studies->docGet($study, 'var');
        $var   = FsVarModel::fill($doc['payload'] ?? null);
        $parts = array_values(array_intersect((array) $request->query('parts', []), ['an', 'is', 'act']));

        return response()->json($this->variance->calc($study->company_id, $plan, $fin, $var, $parts));
    }

    // ── Private ───────────────────────────────────────────────────

    /**
     * The usable link and no refusal, or no link and the refusal to send.
     * 410 = bad, deleted or expired link (one answer for all); 403 = the link does not include this section.
     */
    private function open(string $token, string $section): array
    {
        $link = $this->shares->resolve($token);
        if ($link === null) {
            return [null, response()->json(['gone' => true, 'message' => 'This link has expired or was removed.'], 410)];
        }
        if (! $this->shares->allows($link, $section)) {
            return [null, response()->json(['message' => 'This part of the study is not included in the link.'], 403)];
        }

        return [$link, null];
    }

    private function barOf(FsStudy $s): array
    {
        return ['start' => $s->start_ym, 'n' => (int) $s->months, 'scen' => $s->scenario];
    }

    /** The saved plan; none saved yet = built in memory from the history, never saved from here. */
    private function planFor(FsStudy $s): array
    {
        $doc = $this->studies->docGet($s, 'plan');

        return $doc !== null ? FsPlanModel::fill($doc['payload']) : $this->seeds->seed($s->company_id, $this->barOf($s));
    }

    private function finFor(FsStudy $s, array $plan): array
    {
        $doc = $this->studies->docGet($s, 'fin');

        return $doc !== null ? FsFinModel::fill($doc['payload']) : $this->finSeeds->seed($s->company_id, $plan);
    }
}
