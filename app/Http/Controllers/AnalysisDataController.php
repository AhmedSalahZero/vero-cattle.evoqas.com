<?php

namespace App\Http\Controllers;

use App\Services\ApDatasets;
use App\Services\ApDataStore;
use App\Services\ApStatementsForm;
use App\Services\ApWorkbookReader;
use App\Services\ApWorkbookWriter;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;

// ══════════════════════════════════════════════════════════════════
//  AnalysisDataController — the Data tab of Analysis & Planning
//
//  data           the page: five data-set cards, data checks, herd table, mortality entry
//  upload         read + check a file (nothing saved); returns what would happen
//  commit         the user confirmed → save (replace, or add for Mortality)
//  clear          remove one data set
//  template       download the empty Excel template
//  export         download the data already loaded
//  rows           one page of a data set (View the data)
//  mortalityStore / mortalityDestroy   the on-screen mortality entry
//
//  Every route sits behind 'product:cattle_ap'. The company is always
//  worked out on the server — never taken from the request.
//
//  📌 METHODOLOGY REFERENCE: ApExcelUploadValidation (#56)
// ══════════════════════════════════════════════════════════════════

class AnalysisDataController extends Controller
{
    private const STAGING_MINUTES = 30;
    private const MAX_ISSUES_SHOWN = 300;

    private const META = [
        ApDatasets::SALES      => ['q' => 'Which cattle, customers and prices earn the money?', 'who' => 'Sales and farm office', 'grain' => 'One row per head sold.'],
        ApDatasets::PURCHASES  => ['q' => 'What was bought, from whom and at what price?', 'who' => 'Purchasing', 'grain' => 'One row per purchase batch.'],
        ApDatasets::MORTALITY  => ['q' => 'How many head are lost, when, and of which type?', 'who' => 'Farm manager', 'grain' => 'One row per month and cattle type.'],
        ApDatasets::EXPENSES   => ['q' => 'Where does the money go?', 'who' => 'Accounts', 'grain' => 'One row per expense.'],
        ApDatasets::STATEMENTS => ['q' => 'How healthy are the finances?', 'who' => 'Accounts', 'grain' => 'One row per statement line, one column per month.'],
    ];

    public function __construct(
        private ProductAccessService $access,
        private ApDataStore $store,
        private ApWorkbookReader $reader,
        private ApWorkbookWriter $writer,
    ) {}

    // ── The page ─────────────────────────────────────────────────────

    public function data(Request $request)
    {
        $this->authorizeView($request);
        $company = $this->company($request);
        $id      = $company->id;

        $summary = $this->store->summary($id);
        $datasets = [];
        foreach (ApDatasets::ORDER as $d) {
            $S = ApDatasets::schema($d);
            $datasets[] = [
                'id' => $d, 'title' => $S['title'], 'append' => (bool) ($S['append'] ?? false),
                'q' => self::META[$d]['q'], 'who' => self::META[$d]['who'], 'grain' => self::META[$d]['grain'],
                'cols' => array_map(fn ($c) => ['l' => $c['l'], 'req' => $c['req'], 'note' => $c['note']], $S['cols']),
                'extra' => $S['extra'] ?? [],
            ] + $summary[$d];
        }

        return Inertia::render('Analysis/Data', [
            'company'  => ['id' => $company->id, 'name_en' => $company->name_en, 'name_ar' => $company->name_ar],
            'datasets' => $datasets,
            'checks'   => $summary[ApDatasets::SALES]['count'] ? $this->store->salesChecks($id) : [],
            'herd'     => $this->store->herdRows($id),
            'mortality' => $this->store->mortality($id),
            'types'    => $this->store->knownTypes($id),
            'statementsForm' => $this->store->statementForm($id) ?? (new ApStatementsForm())->blank(),
            'canEdit'  => $this->mayEdit($request->user()),
            'multiple' => count($this->access->activeProducts($company)) > 1,
            'launcherUrl' => route('launcher'),
        ]);
    }

    // ── Upload: read and check, nothing saved ────────────────────────

    public function upload(Request $request, string $dataset)
    {
        $this->authorizeEdit($request, $dataset);
        $company = $this->company($request);

        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:xlsx,xls,csv,txt']]);

        $file = $request->file('file');
        $res  = $this->reader->read($file->getRealPath(), $dataset, $this->store->knownTypes($company->id));

        $token = (string) Str::uuid();
        Cache::put($this->stagingKey($company->id, $request->user()->id, $token), [
            'dataset' => $dataset, 'read' => $res, 'file' => $file->getClientOriginalName(),
        ], now()->addMinutes(self::STAGING_MINUTES));

        $errors   = array_values(array_filter($res['issues'], fn ($i) => $i['lvl'] === 'error'));
        $warnings = array_values(array_filter($res['issues'], fn ($i) => $i['lvl'] === 'warn'));
        $summary  = $this->store->summary($company->id)[$dataset];

        return response()->json([
            'token'    => $token,
            'dataset'  => $dataset,
            'file'     => $file->getClientOriginalName(),
            'layout'   => $res['layout'],
            'sheet'    => $res['sheet'],
            'missing'  => $res['missing'],
            'read'     => $res['read'],
            'loaded'   => count($res['rows']),
            'rejected' => count(array_unique(array_filter(array_column($errors, 'row')))),
            'warnings' => count($warnings),
            'months'   => $res['months'],
            'blank'    => $res['blank'],
            'append'   => (bool) (ApDatasets::schema($dataset)['append'] ?? false),
            'existing' => $summary['count'],
            'issues'   => array_slice($res['issues'], 0, self::MAX_ISSUES_SHOWN),
            'issues_total' => count($res['issues']),
        ]);
    }

    // ── Commit: the user confirmed ───────────────────────────────────

    public function commit(Request $request, string $dataset)
    {
        $this->authorizeEdit($request, $dataset);
        $company = $this->company($request);
        $request->validate(['token' => ['required', 'string', 'max:64']]);

        $key    = $this->stagingKey($company->id, $request->user()->id, $request->input('token'));
        $staged = Cache::get($key);
        abort_unless($staged && $staged['dataset'] === $dataset, 422, 'This check has expired. Please upload the file again.');

        $done = $this->store->save($company->id, $request->user()->id, $dataset, $staged['read'], $staged['file']);
        Cache::forget($key);

        $title = ApDatasets::schema($dataset)['title'];
        return back()->with('success', $done['loaded'] . ' rows loaded into ' . $title . '. / تم تحميل ' . $done['loaded'] . ' صف.');
    }

    public function clear(Request $request, string $dataset)
    {
        $this->authorizeEdit($request, $dataset);
        $this->store->clear($this->company($request)->id, $dataset);
        return back()->with('success', 'Data cleared. / تم حذف البيانات.');
    }

    // ── Downloads ────────────────────────────────────────────────────

    public function template(Request $request, string $dataset)
    {
        $this->authorizeView($request);
        abort_unless(ApDatasets::isDataset($dataset), 404);

        $bytes = $this->writer->template($dataset);
        return $this->download($bytes, ApDatasets::schema($dataset)['file']);
    }

    public function export(Request $request, string $dataset)
    {
        $this->authorizeView($request);
        abort_unless(ApDatasets::isDataset($dataset), 404);

        $aoa = $this->store->exportAoa($this->company($request)->id, $dataset);
        return $this->download($this->writer->data($dataset, $aoa), 'Vero_' . ucfirst($dataset) . '_data.xlsx');
    }

    // ── View the data (one page) ─────────────────────────────────────

    public function rows(Request $request, string $dataset)
    {
        $this->authorizeView($request);
        abort_unless(ApDatasets::isDataset($dataset), 404);

        return response()->json($this->store->page(
            $this->company($request)->id,
            $dataset,
            trim((string) $request->query('q', '')),
            (int) $request->query('page', 1),
        ));
    }

    // ── Statements typed on screen (the other way besides Excel) ─────

    public function statementsStore(Request $request)
    {
        abort_unless($this->mayEdit($request->user()), 403);
        $company = $this->company($request);

        $v = $request->validate([
            'months'           => ['required', 'array', 'min:1', 'max:' . ApStatementsForm::MAX_MONTHS],
            'months.*'         => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'lines'            => ['present', 'array', 'max:' . ApStatementsForm::MAX_LINES],
            'lines.*.stmt'     => ['nullable', 'string', 'max:60'],
            'lines.*.section'  => ['nullable', 'string', 'max:250'],
            'lines.*.line'     => ['nullable', 'string', 'max:250'],
            'lines.*.vals'     => ['nullable', 'array'],
        ]);

        $read = (new ApStatementsForm())->normalize($v['months'], $v['lines']);
        if (! $read['rows']) {
            $this->store->clear($company->id, ApDatasets::STATEMENTS);
            return back()->with('success', 'No amounts entered, so no statements are saved. / لا توجد مبالغ، لم تُحفظ قوائم.');
        }
        $this->store->save($company->id, $request->user()->id, ApDatasets::STATEMENTS, $read, null);

        $warn = collect($read['issues'])->pluck('msg')->all();
        return back()->with('success', trim('Statements saved. / تم حفظ القوائم. ' . implode(' ', $warn)));
    }

    // ── Mortality typed on screen ────────────────────────────────────

    public function mortalityStore(Request $request)
    {
        abort_unless($this->mayEdit($request->user()), 403);
        $company = $this->company($request);
        $this->sanitizeNullableFields($request);

        $v = $request->validate([
            'month' => ['required', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'type'  => ['required', 'string', 'max:255'],
            'count' => ['required', 'integer', 'min:1', 'max:100000'],
            'note'  => ['nullable', 'string', 'max:255'],
        ]);

        $this->store->addMortality($company->id, $request->user()->id, $v['month'], $v['type'], (int) $v['count'], $v['note'] ?? null);
        return back()->with('success', 'Entry added. / تمت الإضافة.');
    }

    public function mortalityDestroy(Request $request, int $id)
    {
        abort_unless($this->mayEdit($request->user()), 403);
        $this->store->deleteMortality($this->company($request)->id, $id);
        return back()->with('success', 'Entry deleted. / تم الحذف.');
    }

    // ── Private ──────────────────────────────────────────────────────

    private function company(Request $request)
    {
        $company = $this->access->companyFor($request);
        abort_unless($company, 422, 'No company selected.');
        return $company;
    }

    private function stagingKey(int $companyId, int $userId, string $token): string
    {
        return "ap-import:{$companyId}:{$userId}:" . preg_replace('/[^a-f0-9\-]/i', '', $token);
    }

    private function download(string $bytes, string $name)
    {
        return response($bytes, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . $name . '"',
        ]);
    }

    // Same rule as the other Analysis pages: Super Admin and Company Admin always may;
    // everyone else needs the 'view analysis' / 'edit analysis' permission.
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
        abort_unless($this->mayView($request->user()), 403);
    }

    private function authorizeEdit(Request $request, string $dataset): void
    {
        abort_unless(ApDatasets::isDataset($dataset), 404);
        abort_unless($this->mayEdit($request->user()), 403);
    }
}
