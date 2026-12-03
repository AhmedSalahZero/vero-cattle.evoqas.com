<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FsVarianceService — the Variance step (phase F7)
//
//  Actual compared with the plan, month by month: Variance = Actual − Plan.
//    · the plan is the selected scenario of the study (herd run → finance → statements, exactly as the other steps)
//    · the actual comes from the Data tab month by month (sales, purchases, mortality, expenses, financial statements)
//      and from the figures typed on the Actual figures page, which win over the data
//    · three pages: income statement by month (plan | actual | variance | accumulated), the typed actual figures,
//      and the price and volume analysis (revenue variance split into head, weight and price effects)
//  Money is added and multiplied with bcmath (scale 10, rounded half up to 2 decimals only when it leaves the service);
//  head and kg are carried the same way so nothing drifts, ratios (price per kg, rates) are rounded to 6 decimals on output.
//
//  📌 METHODOLOGY REFERENCE: VarianceAnalysis (#66), VarianceByMonthAccumulated (#67), RevenueHeadWeightPriceEffects (#68)
// ══════════════════════════════════════════════════════════════════

class FsVarianceService
{
    private const SC  = 10;
    private const DPM = 30;

    /** the lines of the analysis page: key, group, decimals, good (+1 more is better, −1 less is better, 0 neither), weight, flags */
    public const LINES = [
        ['k' => 'bought',  'g' => 'Herd', 'd' => 0, 'good' => 0],
        ['k' => 'sold',    'g' => 'Herd', 'd' => 0, 'good' => 1],
        ['k' => 'saleW',   'g' => 'Herd', 'd' => 0, 'good' => 1, 'w' => 'sold'],
        ['k' => 'adg',     'g' => 'Herd', 'd' => 2, 'good' => 1, 'w' => 'sold'],
        ['k' => 'died',    'g' => 'Herd', 'd' => 0, 'good' => -1],
        ['k' => 'mortRate', 'g' => 'Herd', 'd' => 2, 'good' => -1, 'rate' => 1, 'pct' => 1],
        ['k' => 'sellPpk', 'g' => 'Herd', 'd' => 2, 'good' => 1, 'w' => 'kgSold'],
        ['k' => 'buyPpk',  'g' => 'Herd', 'd' => 2, 'good' => -1, 'w' => 'kgBought'],
        ['k' => 'feed',    'g' => 'Herd', 'd' => 0, 'good' => -1],
        ['k' => 'rev',     'g' => 'Income statement and cash', 'd' => 0, 'good' => 1],
        ['k' => 'cos',     'g' => 'Income statement and cash', 'd' => 0, 'good' => -1],
        ['k' => 'gp',      'g' => 'Income statement and cash', 'd' => 0, 'good' => 1, 'derived' => 1],
        ['k' => 'sm',      'g' => 'Income statement and cash', 'd' => 0, 'good' => -1],
        ['k' => 'ga',      'g' => 'Income statement and cash', 'd' => 0, 'good' => -1],
        ['k' => 'ebitda',  'g' => 'Income statement and cash', 'd' => 0, 'good' => 1, 'derived' => 1],
        ['k' => 'ni',      'g' => 'Income statement and cash', 'd' => 0, 'good' => 1],
        ['k' => 'cash',    'g' => 'Income statement and cash', 'd' => 0, 'good' => 1, 'stock' => 1],
    ];
    /** the lines whose actual can be read from the data or loaded (not the ones worked out from the others) */
    private const INPUT_KEYS = ['bought', 'sold', 'saleW', 'adg', 'died', 'sellPpk', 'buyPpk', 'feed', 'rev', 'cos', 'sm', 'ga', 'ni', 'cash'];
    /** the cost of sales lines typed on the Actual figures page: key, label, income statement line of the plan */
    public const A2_COS = [['cPur', 'cPur'], ['feed', 'cFeed'], ['med', 'cMed'], ['mloss', 'mloss']];
    /** herd figures typed per cattle type */
    public const A2_HF = ['bh', 'bkg', 'be', 'sh', 'skg', 'se', 'd'];

    private FsPlanEngine $herd;
    private FsStatementsEngine $stm;

    public function __construct(?FsPlanEngine $herd = null, ?FsStatementsEngine $stm = null)
    {
        $this->herd = $herd ?? new FsPlanEngine();
        $this->stm  = $stm ?? new FsStatementsEngine(new FsFinanceEngine($this->herd));
    }

    // ── number helpers: numbers are numeric strings (or null), added and multiplied with bcmath ──

    private static function n(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }

        return is_string($v) ? $v : sprintf('%.10F', (float) $v);
    }

    private static function add(?string $a, ?string $b): string { return bcadd($a ?? '0', $b ?? '0', self::SC); }
    private static function sub(?string $a, ?string $b): string { return bcsub($a ?? '0', $b ?? '0', self::SC); }
    private static function mul(?string $a, ?string $b): string { return bcmul($a ?? '0', $b ?? '0', self::SC); }
    private static function div(?string $a, ?string $b): string { return bcdiv($a ?? '0', $b ?? '0', self::SC); }
    private static function cmp(?string $a, ?string $b): int { return bccomp($a ?? '0', $b ?? '0', self::SC); }
    /** JavaScript truthiness of a number: null and 0 are false */
    private static function tr(?string $a): bool { return $a !== null && bccomp($a, '0', self::SC) !== 0; }
    private static function abs(string $a): string { return bccomp($a, '0', self::SC) < 0 ? bcmul($a, '-1', self::SC) : $a; }
    private static function zeros(int $n): array { return array_fill(0, $n, '0'); }
    private static function nulls(int $n): array { return array_fill(0, $n, null); }
    private static function sumOf(array $a): string { $t = '0'; foreach ($a as $v) { $t = self::add($t, $v); } return $t; }

    /** half up to $dec decimals, as a number for the page */
    private static function out(?string $v, int $dec = 2): ?float
    {
        if ($v === null) {
            return null;
        }
        $neg = bccomp($v, '0', self::SC) < 0;
        $abs = $neg ? bcmul($v, '-1', self::SC) : $v;
        $r   = bcadd(bcadd($abs, '0.' . str_repeat('0', $dec) . '5', $dec + 1), '0', $dec);

        return (float) ($neg ? bcmul($r, '-1', $dec) : $r);
    }

    private static function outs(array $a, int $dec = 2): array { return array_map(fn ($v) => self::out($v, $dec), $a); }

    // ── the whole page model ──────────────────────────────────────

    /**
     * @param  string[]  $parts  'an' (price and volume analysis), 'is' (income statement variance), 'act' (actual figures); none = only the months
     */
    public function calc(int $companyId, array $P, array $F, array $var, array $parts = []): array
    {
        $P   = FsPlanModel::fill($P);
        $F   = FsFinModel::fill($F);
        $var = FsVarModel::fill($var);
        $ms  = FsPlanModel::months($P['start'], (int) $P['n']);
        $out = ['ms' => $ms, 'N' => count($ms), 'scen' => $P['scen'], 'sample' => $var['sample'], 'any' => null];
        $parts = array_values(array_intersect($parts, ['an', 'is', 'act']));

        $ctx = new \stdClass();
        $ctx->data  = $this->data($companyId, $ms);
        $ctx->exps  = $this->expLines($F);
        $ctx->expSrc = $F['exp'];
        $ctx->types = $this->types($P, $var, $ctx->data, $ms);

        if (array_intersect($parts, ['an', 'is'])) {
            $herd = $this->herd->runRaw($P, $P['scen']);
            $X    = $this->stm->run($P, $F, $herd);
            $V    = $this->build($P, $var, $ctx, $herd, $X, $ms);
            $out['any'] = $V['any'];
            if (in_array('is', $parts, true)) {
                $out['is'] = $this->isOut($V);
            }
            if (in_array('an', $parts, true)) {
                $out['an'] = $this->anOut($V, $var);
            }
        }
        if (in_array('act', $parts, true)) {
            $out['act'] = $this->actOut($P, $var, $ctx, $ms);
        }

        return $out;
    }

    // ── every figure that can be typed (V8 a2Defs): the rows of the Excel template ──

    /** English names of the typed figures. The Excel template keeps these names, because the upload finds each row by Section + Item + Field. */
    public const HERD_NAMES = ['bh' => ['Head bought', 'head'], 'bkg' => ['Total weight bought', 'kg, all head'], 'be' => ['Total purchase cost', 'EGP, all head'],
        'sh' => ['Head sold', 'head'], 'skg' => ['Total weight sold', 'kg, all head'], 'se' => ['Total sales revenue', 'EGP, all head'], 'd' => ['Head died', 'head']];
    public const COS_NAMES  = ['cPur' => 'Cattle purchase cost of the head sold', 'feed' => 'Feed eaten by the herd', 'med' => 'Medicine and vaccination', 'mloss' => 'Mortality loss'];
    public const TAIL_NAMES = ['dep' => 'Depreciation', 'oth' => 'Other income / (expense)', 'fin' => 'Finance cost (interest)', 'tax' => 'Income tax'];
    public const COST_CENTRES = ['Operations', 'Sales & Marketing', 'General'];

    /**
     * 📌 METHODOLOGY REFERENCE: ActualsTemplateRoundTrip (#87)
     * Every cell that can be typed on the Actual figures page, in page order: herd by cattle type, feed bought by item, cost of sales,
     * salaries by cost centre, expense lines, and the lines below EBITDA. Each has its path (the key of the document) and the three names
     * (Section, Item, Field) the Excel template uses to find it again on upload.
     *
     * @return array{ms: string[], cells: array<int, array{path: array, sec: string, item: string, field: string, unit: string}>}
     */
    public function cells(int $companyId, array $P, array $F, array $var): array
    {
        $P   = FsPlanModel::fill($P);
        $F   = FsFinModel::fill($F);
        $var = FsVarModel::fill($var);
        $ms  = FsPlanModel::months($P['start'], (int) $P['n']);
        $data = $this->data($companyId, $ms);
        $out = [];
        $add = function (array $path, string $sec, string $item, string $field, string $unit) use (&$out) {
            $out[] = ['path' => $path, 'sec' => $sec, 'item' => $item, 'field' => $field, 'unit' => $unit];
        };
        foreach ($this->types($P, $var, $data, $ms) as $t) {
            foreach (self::A2_HF as $f) {
                $add(['h', $t, $f], 'Herd', $t, self::HERD_NAMES[$f][0], self::HERD_NAMES[$f][1]);
            }
        }
        foreach ($P['feed']['items'] as $it) {
            $name = (string) ($it['name'] ?? '');
            $add(['f', $it['id'], 'q'], 'Feed purchased', $name, 'Quantity bought', (string) (($it['uom'] ?? '') !== '' ? $it['uom'] : 'unit'));
            $add(['f', $it['id'], 'e'], 'Feed purchased', $name, 'Cost', 'EGP');
        }
        foreach (self::A2_COS as [$k]) {
            $add(['c', $k], 'Cost of sales', self::COS_NAMES[$k], 'Amount', 'EGP');
        }
        foreach (self::COST_CENTRES as $cc) {
            $add(['s', $cc], 'Salaries', $cc, 'Amount', 'EGP');
        }
        foreach ($this->expLines($F) as $x) {
            $add(['x', $x['key']], 'Expenses', $x['label'] . ' [' . $x['etype'] . ']', 'Amount', 'EGP');
        }
        foreach (self::TAIL_NAMES as $k => $label) {
            $add(['t', $k], 'Below EBITDA', $label, 'Amount', 'EGP');
        }

        return ['ms' => $ms, 'cells' => $out];
    }

    /** The month of the first sale in the data (the back-test starts the plan there), or null when there are no sales. */
    public function firstSaleMonth(int $companyId): ?string
    {
        $d = DB::table('ap_sales')->where('company_id', $companyId)->min('sale_date');

        return $d ? substr((string) $d, 0, 7) : null;
    }

    /** The invented sample actuals (V8 varSample): the first six months of the plan, a little above and below the plan. */
    public function sample(int $companyId, array $P, array $F): array
    {
        $P  = FsPlanModel::fill($P);
        $F  = FsFinModel::fill($F);
        $ms = FsPlanModel::months($P['start'], (int) $P['n']);
        $ctx = new \stdClass();
        $ctx->data  = $this->data($companyId, $ms);
        $ctx->exps  = $this->expLines($F);
        $ctx->expSrc = $F['exp'];
        $ctx->types = $this->types($P, FsVarModel::newVar(), $ctx->data, $ms);
        $herd = $this->herd->runRaw($P, $P['scen']);
        $X    = $this->stm->run($P, $F, $herd);
        $V    = $this->build($P, FsVarModel::newVar(), $ctx, $herd, $X, $ms);

        return $this->sampleOver($V, $ms);
    }

    // ── the actual figures found in the data, month by month (V8 varData) ──

    private function data(int $companyId, array $ms): array
    {
        $N = count($ms);
        $D = ['hasStm' => array_fill(0, $N, false), 'hasHerd' => array_fill(0, $N, false), 'kgBought' => self::nulls($N), 'revSales' => self::nulls($N), 'sales' => [], 'purchases' => [], 'mortality' => []];
        foreach (self::INPUT_KEYS as $k) {
            $D[$k] = self::nulls($N);
        }
        foreach (['gp', 'ebitda', 'mortRate'] as $k) {
            $D[$k] = self::nulls($N);
        }

        $S  = [];
        foreach (DB::table('ap_sales')->where('company_id', $companyId)->orderBy('id')->get(['sale_date', 'purchase_date', 'cattle_type', 'purchase_weight_kg', 'sale_weight_kg', 'days_fed', 'sale_price']) as $r) {
            $sd   = substr((string) $r->sale_date, 0, 10);
            $pd   = $r->purchase_date ? substr((string) $r->purchase_date, 0, 10) : null;
            $days = $r->days_fed !== null ? (int) $r->days_fed : null;
            $dd   = ($days !== null && $days > 0) ? $days : ($pd ? (int) round((strtotime($sd . ' UTC') - strtotime($pd . ' UTC')) / 86400) : null);
            $pw   = $r->purchase_weight_kg !== null ? (string) $r->purchase_weight_kg : null;
            $sw   = $r->sale_weight_kg !== null ? (string) $r->sale_weight_kg : null;
            $S[]  = ['ym' => substr($sd, 0, 7), 'type' => (string) $r->cattle_type, 'sw' => $sw, 'sp' => (string) $r->sale_price,
                'gain' => ($pw !== null && $sw !== null) ? self::sub($sw, $pw) : null, 'dd' => $dd];
        }
        $PU = [];
        foreach (DB::table('ap_purchases')->where('company_id', $companyId)->orderBy('id')->get(['purchase_date', 'cattle_type', 'head_count', 'total_weight_kg', 'total_price']) as $r) {
            $PU[] = ['ym' => substr((string) $r->purchase_date, 0, 7), 'type' => (string) $r->cattle_type, 'head' => (string) $r->head_count, 'weight' => (string) $r->total_weight_kg, 'price' => (string) $r->total_price];
        }
        $MO = [];
        foreach (DB::table('ap_mortality')->where('company_id', $companyId)->orderBy('id')->get(['month', 'cattle_type', 'head_died']) as $r) {
            $MO[] = ['ym' => (string) $r->month, 'type' => (string) $r->cattle_type, 'count' => (string) $r->head_died];
        }
        $EX = [];
        foreach (DB::table('ap_expenses')->where('company_id', $companyId)->orderBy('id')->get(['expense_date', 'category', 'name', 'amount']) as $r) {
            $EX[] = ['ym' => substr((string) $r->expense_date, 0, 7), 'cat' => (string) $r->category, 'name' => (string) $r->name, 'amount' => (string) $r->amount];
        }
        $D['sales'] = $S;
        $D['purchases'] = $PU;
        $D['mortality'] = $MO;

        $rng = function (array $rows): ?array {
            if (! $rows) {
                return null;
            }
            $y = array_unique(array_column($rows, 'ym'));
            sort($y);

            return [$y[0], $y[count($y) - 1]];
        };
        $inR = fn (?array $r, string $ym): bool => $r !== null && $ym >= $r[0] && $ym <= $r[1];
        $by  = function (array $rows): array { $m = []; foreach ($rows as $r) { $m[$r['ym']][] = $r; } return $m; };
        [$sR, $pR, $mR, $eR] = [$rng($S), $rng($PU), $rng($MO), $rng($EX)];
        [$sBy, $pBy, $mBy, $eBy] = [$by($S), $by($PU), $by($MO), $by($EX)];

        // the statements: sections of the Income Statement and the cash lines of the Balance Sheet, by month
        $isSec = [];   // ym => section => sum
        $bsCash = [];  // ym => sum
        $hasBs = [];
        $hasIs = [];
        foreach (DB::table('ap_statement_lines')->where('company_id', $companyId)->orderBy('id')->get(['statement', 'section', 'line', 'month', 'amount']) as $r) {
            $ym = (string) $r->month;
            if ($r->statement === 'Income Statement') {
                $hasIs[$ym] = true;
                $isSec[$ym][(string) $r->section] = self::add($isSec[$ym][(string) $r->section] ?? '0', (string) $r->amount);
            } elseif ($r->statement === 'Balance Sheet' && (string) $r->section === 'Current assets' && preg_match('/cash|bank/i', (string) $r->line)) {
                $hasBs[$ym] = true;
                $bsCash[$ym] = self::add($bsCash[$ym] ?? '0', (string) $r->amount);
            }
        }

        foreach ($ms as $i => $ym) {
            if ($inR($sR, $ym)) {   // the sales file covers this month: head sold, weights, prices, daily gain
                $s   = $sBy[$ym] ?? [];
                $kg  = self::sumOf(array_map(fn ($r) => $r['sw'], $s));
                $rev = self::sumOf(array_map(fn ($r) => $r['sp'], $s));
                $g   = array_values(array_filter($s, fn ($r) => $r['gain'] !== null && $r['dd'] > 0));
                $D['sold'][$i]     = (string) count($s);
                $D['saleW'][$i]    = $s ? self::div($kg, (string) count($s)) : null;
                $D['sellPpk'][$i]  = self::cmp($kg, '0') > 0 ? self::div($rev, $kg) : null;
                $D['revSales'][$i] = $rev;
                $dd = array_sum(array_map(fn ($r) => $r['dd'], $g));
                $D['adg'][$i]      = $g ? self::div(self::sumOf(array_map(fn ($r) => $r['gain'], $g)), (string) $dd) : null;
                $D['hasHerd'][$i]  = true;
            }
            if ($inR($pR, $ym)) {
                $p = $pBy[$ym] ?? [];
                $D['bought'][$i]   = self::sumOf(array_map(fn ($r) => $r['head'], $p));
                $D['kgBought'][$i] = self::sumOf(array_map(fn ($r) => $r['weight'], $p));
                $D['buyPpk'][$i]   = self::cmp($D['kgBought'][$i], '0') > 0 ? self::div(self::sumOf(array_map(fn ($r) => $r['price'], $p)), $D['kgBought'][$i]) : null;
                $D['hasHerd'][$i]  = true;
            }
            if ($inR($mR, $ym)) {
                $D['died'][$i] = self::sumOf(array_map(fn ($r) => $r['count'], $mBy[$ym] ?? []));
            }
            if ($inR($eR, $ym)) {
                $D['feed'][$i] = self::sumOf(array_map(fn ($r) => $r['amount'], array_filter($eBy[$ym] ?? [], fn ($r) => (bool) preg_match('/feed|fodder/i', $r['cat'] . ' ' . $r['name']))));
            }
            if (! empty($hasIs[$ym])) {
                $D['hasStm'][$i] = true;
                $v   = fn (string $n): string => $isSec[$ym][$n] ?? '0';
                $rev = $v('Revenue');
                $cos = $v('Cost of sales');
                $sm  = $v('Selling and marketing expenses');
                $ga  = $v('General and administrative expenses');
                $ebit = self::sub(self::sub(self::sub(self::sub($rev, $cos), $sm), $ga), $v('Depreciation'));
                $pbt  = self::sub(self::add($ebit, $v('Other income / (expense)')), $v('Finance cost'));
                $D['rev'][$i] = $rev;
                $D['cos'][$i] = $cos;
                $D['sm'][$i]  = $sm;
                $D['ga'][$i]  = $ga;
                $D['ni'][$i]  = self::sub($pbt, $v('Income tax'));
                if (! empty($hasBs[$ym])) {
                    $D['cash'][$i] = $bsCash[$ym];
                }
            } elseif ($D['hasHerd'][$i] && $D['revSales'][$i] !== null) {   // no statements for the month: revenue comes from the sales file
                $D['rev'][$i] = $D['revSales'][$i];
            }
        }

        return $D;
    }

    // ── typed figures (the document's a2) ─────────────────────────

    /** V8 a2get: the typed figure of a path in a month, or null (blank) */
    private function a2get(array $var, array $p, string $ym): ?string
    {
        $v = $var['a2'][json_encode($p, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)][$ym] ?? null;

        return ($v === null || $v === '' || ! is_numeric($v)) ? null : self::n($v);
    }

    /** V8 a2Any: some typed figure of the month whose path passes the test */
    private function a2Any(array $var, string $ym, callable $test): bool
    {
        foreach ($var['a2'] as $key => $m) {
            if (! isset($m[$ym]) || $m[$ym] === '') {
                continue;
            }
            $p = json_decode((string) $key, true);
            if (is_array($p) && $test($p)) {
                return true;
            }
        }

        return false;
    }

    private function a2IsAct(array $var, string $ym): bool
    {
        return $this->a2Any($var, $ym, fn ($p) => ($p[0] === 'h' && ($p[2] ?? '') === 'se') || in_array($p[0], ['c', 's', 'x', 't'], true));
    }

    private function a2HerdAct(array $var, string $ym): bool
    {
        return $this->a2Any($var, $ym, fn ($p) => in_array($p[0], ['h', 'f'], true));
    }

    /** V8 a2Exp: the expense lines of the finance document, one row for each etype / category / name */
    private function expLines(array $F): array
    {
        $seen = [];
        foreach ($F['exp'] as $e) {
            $key = ($e['etype'] ?? '') . '|' . ($e['cat'] ?? '') . '|' . ($e['name'] ?? '');
            if (! isset($seen[$key])) {
                $label = implode(' - ', array_filter([(string) ($e['cat'] ?? ''), (string) ($e['name'] ?? '')], fn ($x) => $x !== ''));
                $seen[$key] = ['key' => $key, 'etype' => (string) ($e['etype'] ?? ''), 'label' => $label !== '' ? $label : 'Expense'];
            }
        }

        return array_values($seen);
    }

    /** V8 a2Types: the cattle types of the plan, then the ones found in the data of the plan months, then the ones with typed figures */
    private function types(array $P, array $var, array $data, array $ms): array
    {
        $names = [];
        foreach ($P['types'] as $t) {
            if (! empty($t['active'])) {
                $names[] = (string) $t['name'];
            }
        }
        foreach ($data['sales'] as $r) {
            if (in_array($r['ym'], $ms, true)) {
                $names[] = $r['type'];
            }
        }
        foreach ($data['purchases'] as $r) {
            if (in_array($r['ym'], $ms, true)) {
                $names[] = $r['type'];
            }
        }
        foreach (array_keys($var['a2']) as $k) {
            $p = json_decode((string) $k, true);
            if (is_array($p) && $p[0] === 'h' && isset($p[1])) {
                $names[] = (string) $p[1];
            }
        }

        return array_values(array_unique(array_filter($names, fn ($x) => $x !== '' && $x !== null)));
    }

    // ── plan and actual side by side (V8 varBuild + varA2Apply) ───

    private function build(array $P, array $var, \stdClass $ctx, array $R, array $X, array $ms): array
    {
        $N  = count($ms);
        $D  = $ctx->data;
        $z  = fn () => self::zeros($N);
        $keys = array_column(self::LINES, 'k');
        $pl = $ac = [];
        foreach ($keys as $k) {
            $pl[$k] = self::nulls($N);
            $ac[$k] = self::nulls($N);
        }
        $pl['kgBought'] = $z();
        $pl['avgHerd']  = $z();

        $sold = $kg = $gainKg = $hd = $z();
        foreach ($R['batches'] as $b) {
            if ($b['saleMi'] === null || (float) $b['soldHead'] <= 0) {
                continue;
            }
            $i    = (int) $b['saleMi'];
            $days = ($b['opening'] ? $b['D'] + $b['m0'] : $b['D']) * self::DPM;
            $sh   = self::n($b['soldHead']);
            $sold[$i]   = self::add($sold[$i], $sh);
            $kg[$i]     = self::add($kg[$i], self::mul($sh, self::n($b['saleW'])));
            $gainKg[$i] = self::add($gainKg[$i], self::mul($sh, self::sub(self::n($b['saleW']), self::n($b['w0']))));
            $hd[$i]     = self::add($hd[$i], self::mul($sh, self::n(max($days, 1))));
        }
        foreach ($R['batches'] as $b) {
            if (! $b['opening'] && $b['m0'] >= 0 && $b['m0'] < $N) {
                $pl['kgBought'][$b['m0']] = self::add($pl['kgBought'][$b['m0']], self::mul(self::n($b['head0']), self::n($b['w0'])));
            }
        }
        $IS = $X['IS'];
        for ($i = 0; $i < $N; $i++) {
            $pl['avgHerd'][$i] = self::div(self::add(self::n($R['open'][$i]), self::n($R['close'][$i])), '2');
            $pl['bought'][$i]  = self::n($R['bought'][$i]);
            $pl['sold'][$i]    = self::n($R['sold'][$i]);
            $pl['saleW'][$i]   = self::tr($sold[$i]) ? self::div($kg[$i], $sold[$i]) : null;
            $pl['adg'][$i]     = self::tr($hd[$i]) ? self::div($gainKg[$i], $hd[$i]) : null;
            $pl['died'][$i]    = self::n($R['died'][$i]);
            $pl['mortRate'][$i] = self::tr($pl['avgHerd'][$i]) ? self::mul(self::div($pl['died'][$i], $pl['avgHerd'][$i]), '100') : null;
            $pl['sellPpk'][$i] = self::tr($kg[$i]) ? self::div(self::n($R['revenue'][$i]), $kg[$i]) : null;
            $pl['buyPpk'][$i]  = self::tr($pl['kgBought'][$i]) ? self::div(self::n($R['purch'][$i]), $pl['kgBought'][$i]) : null;
            $pl['feed'][$i]    = self::n($R['feed'][$i]);
            foreach (['rev', 'cos', 'gp', 'sm', 'ga', 'ebitda', 'ni'] as $k) {
                $pl[$k][$i] = self::n($IS[$k][$i]);
            }
            $pl['cash'][$i] = self::n($X['BS']['cash'][$i]);
        }

        foreach (self::INPUT_KEYS as $k) {
            for ($i = 0; $i < $N; $i++) {
                $o = $var['over'][$k][$ms[$i]] ?? null;
                $ac[$k][$i] = ($o !== null && $o !== '' && is_numeric($o)) ? self::n($o) : $D[$k][$i];
            }
        }
        for ($i = 0; $i < $N; $i++) {
            if ($ac['rev'][$i] !== null && $ac['cos'][$i] !== null) {
                $ac['gp'][$i] = self::sub($ac['rev'][$i], $ac['cos'][$i]);
            }
            if ($ac['gp'][$i] !== null && $ac['sm'][$i] !== null && $ac['ga'][$i] !== null) {
                $ac['ebitda'][$i] = self::sub(self::sub($ac['gp'][$i], $ac['sm'][$i]), $ac['ga'][$i]);
            }
            $ac['mortRate'][$i] = ($ac['died'][$i] !== null && self::tr($pl['avgHerd'][$i])) ? self::mul(self::div($ac['died'][$i], $pl['avgHerd'][$i]), '100') : null;
        }
        $kgBA = [];
        for ($i = 0; $i < $N; $i++) {
            $kgBA[$i] = $D['kgBought'][$i] !== null ? $D['kgBought'][$i] : $ac['bought'][$i];
        }

        $V = ['ms' => $ms, 'N' => $N, 'R' => $R, 'X' => $X, 'plan' => $pl, 'act' => $ac, 'data' => $D, 'kgBoughtA' => $kgBA];
        $V['grid'] = $this->isData($V, $P, $var, $ctx);

        // the typed figures also drive the analysis page (head, weights, prices, revenue and net income of the months entered)
        $G  = $V['grid'];
        $g  = function (string $id) use ($G) { foreach ($G['rows'] as $r) { if ($r['id'] === $id) { return $r; } } return null; };
        foreach ($ms as $i => $ym) {
            if ($G['hA'][$i]) {
                $T = fn (string $f): string => self::sumOf(array_map(fn ($t) => $this->a2get($var, ['h', $t, $f], $ym) ?? '0', $ctx->types));
                $bh = $T('bh'); $sh = $T('sh'); $skg = $T('skg'); $se = $T('se'); $bkg = $T('bkg'); $be = $T('be');
                $V['act']['bought'][$i]  = $bh;
                $V['act']['sold'][$i]    = $sh;
                $V['act']['saleW'][$i]   = self::tr($sh) ? self::div($skg, $sh) : null;
                $V['act']['sellPpk'][$i] = self::tr($skg) ? self::div($se, $skg) : null;
                $V['act']['buyPpk'][$i]  = self::tr($bkg) ? self::div($be, $bkg) : null;
                $V['act']['died'][$i]    = $T('d');
                $V['kgBoughtA'][$i]      = self::tr($bkg) ? $bkg : $V['act']['bought'][$i];
            }
            if ($G['isA'][$i] && $this->a2IsAct($var, $ym)) {
                foreach (['rev', 'cos', 'sm', 'ga', 'ni'] as $k) {
                    $V['act'][$k][$i] = $g($k)['act'][$i];
                }
                $V['act']['feed'][$i]   = $g('cos|feed')['act'][$i];
                $V['act']['gp'][$i]     = self::sub($V['act']['rev'][$i], $V['act']['cos'][$i]);
                $V['act']['ebitda'][$i] = self::sub(self::sub($V['act']['gp'][$i], $V['act']['sm'][$i]), $V['act']['ga'][$i]);
            }
        }
        $V['any'] = [];
        for ($i = 0; $i < $N; $i++) {
            $any = false;
            foreach ($keys as $k) {
                if ($V['act'][$k][$i] !== null) {
                    $any = true;
                    break;
                }
            }
            $V['any'][$i] = $any;
        }

        return $V;
    }

    // ── the income statement by month, plan beside actual (V8 varISbuild + varIsData) ──

    private function isData(array $V, array $P, array $var, \stdClass $ctx): array
    {
        $ms = $V['ms'];
        $N  = $V['N'];
        $X  = $V['X'];
        $R  = $V['R'];
        $D  = $V['data'];
        $z  = fn () => self::zeros($N);
        $types = $ctx->types;
        $exps  = $ctx->exps;
        $isA = $hA = [];
        foreach ($ms as $i => $ym) {
            $isA[$i] = $this->a2IsAct($var, $ym) || $D['hasStm'][$i];
            $hA[$i]  = $this->a2HerdAct($var, $ym);
        }
        $T  = fn (array $p, int $i): ?string => $this->a2get($var, $p, $ms[$i]);
        $Tn = fn (array $p, int $i): string => $this->a2get($var, $p, $ms[$i]) ?? '0';
        $an = fn (int $i, callable $f): ?string => $isA[$i] ? $f($i) : null;
        $IS = $X['IS'];
        $isN = fn (string $k): array => array_map([self::class, 'n'], $IS[$k]);
        $rows = [];
        $add = function (array $r) use (&$rows): array { $rows[] = $r; return $r; };
        $planBy = function (string $name, callable $f) use ($R, $N): array { $a = self::zeros($N); foreach ($R['batches'] as $b) { if ($b['type'] === $name) { $f($b, $a); } } return $a; };
        $sumA = fn (array $kids, int $i): ?string => $isA[$i] ? self::sumOf(array_map(fn ($k) => $k['act'][$i], $kids)) : null;

        // revenue
        $revKids = [];
        foreach ($types as $t) {
            $revKids[] = ['id' => 'rev|' . $t, 'label' => $t, 'lvl' => 1, 'parent' => 'rev', 'good' => 1,
                'plan' => $planBy($t, function ($b, &$a) { if ($b['saleMi'] !== null) { $a[$b['saleMi']] = self::add($a[$b['saleMi']], self::n($b['revenue'])); } }),
                'act' => array_map(fn ($i) => $an($i, fn () => $Tn(['h', $t, 'se'], $i)), array_keys($ms))];
        }
        $noSplit = ['id' => 'rev|x', 'label' => 'Not split by type (from the statements)', 'lvl' => 1, 'parent' => 'rev', 'good' => 1, 'plan' => $z(),
            'act' => array_map(fn ($i) => $an($i, function () use ($D, $types, $T, $i) {
                if ($D['hasStm'][$i] && ! $this->anyOf($types, fn ($t) => $T(['h', $t, 'se'], $i) !== null) && $D['rev'][$i] !== null) {
                    return $D['rev'][$i];
                }

                return '0';
            }), array_keys($ms))];
        $allRev = array_merge($revKids, [$noSplit]);
        $rev = $add(['id' => 'rev', 'label' => 'Revenue: cattle sales', 'lvl' => 0, 'tot' => 1, 'good' => 1, 'grp' => 1, 'plan' => $isN('rev'), 'act' => array_map(fn ($i) => $sumA($allRev, $i), array_keys($ms))]);
        foreach ($allRev as $r) { $add($r); }

        // cost of sales
        $feedBuy = fn (int $i): string => self::sumOf(array_map(fn ($it) => $T(['f', $it['id'], 'e'], $i) ?? '0', $P['feed']['items']));
        $cosKids = [];
        $cosLab = ['cPur' => 'Cattle purchase cost of the head sold', 'feed' => 'Feed eaten by the herd', 'med' => 'Medicine and vaccination', 'mloss' => 'Mortality loss'];
        foreach (self::A2_COS as [$k, $ik]) {
            $cosKids[] = ['id' => 'cos|' . $k, 'label' => $cosLab[$k], 'lvl' => 1, 'parent' => 'cos', 'good' => -1, 'plan' => $isN($ik),
                'act' => array_map(fn ($i) => $an($i, fn () => ($k === 'feed' && $T(['c', 'feed'], $i) === null) ? $feedBuy($i) : $Tn(['c', $k], $i)), array_keys($ms))];
        }
        $cosKids[] = ['id' => 'cos|lab', 'label' => 'Direct labor (Operations salaries)', 'lvl' => 1, 'parent' => 'cos', 'good' => -1, 'plan' => $isN('lab'),
            'act' => array_map(fn ($i) => $an($i, fn () => $Tn(['s', 'Operations'], $i)), array_keys($ms))];
        $lineKeys = array_map(fn ($e) => ($e['etype'] ?? '') . '|' . ($e['cat'] ?? '') . '|' . ($e['name'] ?? ''), $ctx->expSrc);
        $expPlan = function (string $key) use ($X, $N, $lineKeys): array {   // the plan of one expense line: every finance line with the same key, added
            $a = self::zeros($N);
            foreach ((array) ($X['lineE'] ?? []) as $li => $E) {
                if (($lineKeys[$li] ?? null) === $key) {
                    for ($i = 0; $i < $N; $i++) { $a[$i] = self::add($a[$i], self::n($E[$i] ?? 0)); }
                }
            }

            return $a;
        };
        $expKids = function (string $et) use ($exps, $expPlan, $an, $Tn, $ms): array {
            $out = [];
            foreach ($exps as $x) {
                if ($x['etype'] === $et) {
                    $out[] = ['id' => 'x|' . $x['key'], 'label' => $x['label'], 'lvl' => 1, 'parent' => 'et|' . $et, 'good' => -1, 'plan' => $expPlan($x['key']),
                        'act' => array_map(fn ($i) => $an($i, fn () => $Tn(['x', $x['key']], $i)), array_keys($ms))];
                }
            }

            return $out;
        };
        $cOth = array_map(fn ($k) => array_merge($k, ['parent' => 'cos', 'label' => 'Other direct: ' . $k['label']]), $expKids('COGS'));
        $cosAll = array_merge($cosKids, $cOth);
        $typedCos = function (int $i) use ($cosAll, $T, $feedBuy): bool {
            foreach ($cosAll as $k) {
                if ($k['id'] !== 'cos|feed') {
                    $v = str_starts_with($k['id'], 'x|') ? $T(['x', substr($k['id'], 2)], $i) : ($k['id'] === 'cos|lab' ? $T(['s', 'Operations'], $i) : $T(['c', substr($k['id'], 4)], $i));
                    if ($v !== null) {
                        return true;
                    }
                } elseif ($T(['c', 'feed'], $i) !== null || self::cmp($feedBuy($i), '0') > 0) {
                    return true;
                }
            }

            return false;
        };
        $cosRem = ['id' => 'cos|r', 'label' => 'Not itemised (from the statements)', 'lvl' => 1, 'parent' => 'cos', 'good' => -1, 'plan' => $z(),
            'act' => array_map(fn ($i) => $an($i, fn () => ($D['hasStm'][$i] && ! $typedCos($i) && $D['cos'][$i] !== null) ? $D['cos'][$i] : '0'), array_keys($ms))];
        $allCos = array_merge($cosAll, [$cosRem]);
        $cos = $add(['id' => 'cos', 'label' => 'Cost of sales', 'lvl' => 0, 'tot' => 1, 'good' => -1, 'grp' => 1, 'plan' => $isN('cos'), 'act' => array_map(fn ($i) => $sumA($allCos, $i), array_keys($ms))]);
        foreach ($allCos as $r) { $add($r); }
        $add(['id' => 'gp', 'label' => 'Gross profit', 'lvl' => 0, 'tot' => 2, 'good' => 1, 'plan' => $isN('gp'),
            'act' => array_map(fn ($i) => $an($i, fn () => self::sub($rev['act'][$i], $cos['act'][$i])), array_keys($ms))]);

        // selling and marketing, general and administrative
        $grpOpex = function (string $id, string $label, string $cc, array $ets, string $ik, string $key, string $dkey) use ($add, $isN, $an, $Tn, $T, $expKids, $sumA, $D, $z, $exps, $ms): array {
            $kids = [['id' => $id . '|sal', 'label' => 'Salaries', 'lvl' => 1, 'parent' => $id, 'good' => -1, 'plan' => $isN($ik), 'act' => array_map(fn ($i) => $an($i, fn () => $Tn(['s', $cc], $i)), array_keys($ms))]];
            foreach ($ets as $et) {
                $kids = array_merge($kids, $expKids($et));
            }
            $typed = function (int $i) use ($T, $cc, $ets, $exps): bool {
                if ($T(['s', $cc], $i) !== null) {
                    return true;
                }
                foreach ($ets as $et) {
                    foreach ($exps as $x) {
                        if ($x['etype'] === $et && $T(['x', $x['key']], $i) !== null) {
                            return true;
                        }
                    }
                }

                return false;
            };
            $rem = ['id' => $id . '|r', 'label' => 'Not itemised (from the statements)', 'lvl' => 1, 'parent' => $id, 'good' => -1, 'plan' => $z(),
                'act' => array_map(fn ($i) => $an($i, fn () => ($D['hasStm'][$i] && ! $typed($i) && $D[$dkey][$i] !== null) ? $D[$dkey][$i] : '0'), array_keys($ms))];
            $all = array_merge($kids, [$rem]);
            $g = $add(['id' => $id, 'label' => $label, 'lvl' => 0, 'tot' => 1, 'good' => -1, 'grp' => 1, 'plan' => $isN($key), 'act' => array_map(fn ($i) => $sumA($all, $i), array_keys($ms))]);
            foreach ($all as $r) { $r['parent'] = $id; $add($r); }

            return $g;
        };
        $sm = $grpOpex('sm', 'Selling and marketing expenses', 'Sales & Marketing', ['Marketing', 'Sales'], 'smSal', 'sm', 'sm');
        $ga = $grpOpex('ga', 'General and administrative expenses', 'General', ['General'], 'gaSal', 'ga', 'ga');
        $ebitda = $add(['id' => 'ebitda', 'label' => 'EBITDA', 'lvl' => 0, 'tot' => 2, 'good' => 1, 'plan' => $isN('ebitda'),
            'act' => array_map(fn ($i) => $an($i, fn () => self::sub(self::sub(self::sub($rev['act'][$i], $cos['act'][$i]), $sm['act'][$i]), $ga['act'][$i])), array_keys($ms))]);
        $tail = [];
        foreach ([['dep', 'Depreciation', 'dep', -1], ['oth', 'Other income / (expense)', 'other', 1], ['fin', 'Finance cost (interest)', 'fin', -1], ['tax', 'Income tax', 'tax', -1]] as [$k, $l, $ik, $gd]) {
            $tail[$k] = $add(['id' => 't|' . $k, 'label' => $l, 'lvl' => 0, 'good' => $gd, 'plan' => $isN($ik), 'act' => array_map(fn ($i) => $an($i, fn () => $Tn(['t', $k], $i)), array_keys($ms))]);
        }
        $noTail = fn (int $i): bool => ! $this->anyOf(['dep', 'oth', 'fin', 'tax'], fn ($k) => $T(['t', $k], $i) !== null);
        $add(['id' => 'ni', 'label' => 'Net income', 'lvl' => 0, 'tot' => 2, 'good' => 1, 'plan' => $isN('ni'),
            'act' => array_map(fn ($i) => $an($i, function () use ($D, $noTail, $i, $ebitda, $tail) {
                if ($D['hasStm'][$i] && $noTail($i) && $D['ni'][$i] !== null) {
                    return $D['ni'][$i];
                }

                return self::sub(self::sub(self::add(self::sub($ebitda['act'][$i], $tail['dep']['act'][$i]), $tail['oth']['act'][$i]), $tail['fin']['act'][$i]), $tail['tax']['act'][$i]);
            }), array_keys($ms))]);

        // herd and inventory block: actual only in months where something was entered for the herd or the feed
        $ha   = fn (callable $f): array => array_map(fn ($i) => $hA[$i] ? $f($i) : null, array_keys($ms));
        $sumT = fn (string $f, int $i): string => self::sumOf(array_map(fn ($t) => $Tn(['h', $t, $f], $i), $types));
        $hrow = fn (string $id, string $label, ?string $parent, array $plan, array $act, $d, $good, array $extra = []): array => array_merge(['id' => $id, 'label' => $label, 'lvl' => $parent ? 1 : 0, 'parent' => $parent, 'good' => $good, 'plan' => $plan, 'act' => $act, 'd' => $d, 'herd' => 1], $extra);
        $pBuyH = $pBuyE = $pSoldH = $pSoldKg = $z();
        $kgB = $z();
        foreach ($R['batches'] as $b) {
            if (! $b['opening'] && $b['m0'] >= 0 && $b['m0'] < $N) {
                $pBuyH[$b['m0']] = self::add($pBuyH[$b['m0']], self::n($b['head0']));
                $pBuyE[$b['m0']] = self::add($pBuyE[$b['m0']], self::n($b['purchC']));
                $kgB[$b['m0']]   = self::add($kgB[$b['m0']], self::mul(self::n($b['head0']), self::n($b['w0'])));
            }
            if ($b['saleMi'] !== null) {
                $pSoldH[$b['saleMi']]  = self::add($pSoldH[$b['saleMi']], self::n($b['soldHead']));
                $pSoldKg[$b['saleMi']] = self::add($pSoldKg[$b['saleMi']], self::mul(self::n($b['soldHead']), self::n($b['saleW'])));
            }
        }
        $hb = [];
        $hb[] = $hrow('hb', 'Head bought', null, $pBuyH, $ha(fn ($i) => $sumT('bh', $i)), 0, 0, ['tot' => 1, 'grp' => 1]);
        foreach ($types as $t) {
            $hb[] = $hrow('hb|' . $t, $t, 'hb', $planBy($t, function ($b, &$a) use ($N) { if (! $b['opening'] && $b['m0'] >= 0 && $b['m0'] < $N) { $a[$b['m0']] = self::add($a[$b['m0']], self::n($b['head0'])); } }), $ha(fn ($i) => $Tn(['h', $t, 'bh'], $i)), 0, 0);
        }
        $hb[] = $hrow('he', 'Purchase cost of the head bought (EGP)', null, $pBuyE, $ha(fn ($i) => $sumT('be', $i)), 0, -1, ['tot' => 1, 'grp' => 1]);
        foreach ($types as $t) {
            $hb[] = $hrow('he|' . $t, $t, 'he', $planBy($t, function ($b, &$a) use ($N) { if (! $b['opening'] && $b['m0'] >= 0 && $b['m0'] < $N) { $a[$b['m0']] = self::add($a[$b['m0']], self::n($b['purchC'])); } }), $ha(fn ($i) => $Tn(['h', $t, 'be'], $i)), 0, -1);
        }
        $hb[] = $hrow('hs', 'Head sold', null, $pSoldH, $ha(fn ($i) => $sumT('sh', $i)), 0, 1, ['tot' => 1, 'grp' => 1]);
        foreach ($types as $t) {
            $hb[] = $hrow('hs|' . $t, $t, 'hs', $planBy($t, function ($b, &$a) { if ($b['saleMi'] !== null) { $a[$b['saleMi']] = self::add($a[$b['saleMi']], self::n($b['soldHead'])); } }), $ha(fn ($i) => $Tn(['h', $t, 'sh'], $i)), 0, 1);
        }
        $hb[] = $hrow('hw', 'Average sale weight (kg per head)', null, array_map(fn ($h, $i) => self::tr($h) ? self::div($pSoldKg[$i], $h) : null, $pSoldH, array_keys($pSoldH)),
            $ha(function ($i) use ($sumT) { $h = $sumT('sh', $i); return self::tr($h) ? self::div($sumT('skg', $i), $h) : null; }), 0, 1, ['noacc' => 1]);
        $hb[] = $hrow('hp', 'Selling price (EGP per kg)', null, array_map(fn ($k, $i) => self::tr($k) ? self::div(self::n($IS['rev'][$i]), $k) : null, $pSoldKg, array_keys($pSoldKg)),
            $ha(function ($i) use ($sumT) { $k = $sumT('skg', $i); return self::tr($k) ? self::div($sumT('se', $i), $k) : null; }), 2, 1, ['noacc' => 1]);
        $hb[] = $hrow('hq', 'Purchase price (EGP per kg bought)', null, array_map(fn ($k, $i) => self::tr($k) ? self::div($pBuyE[$i], $k) : null, $kgB, array_keys($kgB)),
            $ha(function ($i) use ($sumT) { $k = $sumT('bkg', $i); return self::tr($k) ? self::div($sumT('be', $i), $k) : null; }), 2, -1, ['noacc' => 1]);
        $hb[] = $hrow('hd', 'Head died', null, array_map([self::class, 'n'], $R['died']), $ha(fn ($i) => $sumT('d', $i)), 0, -1, ['tot' => 1]);

        $fb = [];
        $fb[] = $hrow('fe', 'Feed purchased (EGP)', null, array_map([self::class, 'n'], $R['stock']['purch']), $ha(fn ($i) => $feedBuy($i)), 0, -1, ['tot' => 1, 'grp' => 1]);
        foreach ($R['stock']['items'] as $A) {
            $fb[] = $hrow('fe|' . $A['it']['id'], (string) ($A['it']['name'] ?? ''), 'fe', array_map([self::class, 'n'], array_slice($A['purchCost'], 0, $N)), $ha(fn ($i) => $Tn(['f', $A['it']['id'], 'e'], $i)), 0, -1);
        }
        $fb[] = $hrow('fq', 'Feed purchased (quantity)', null, array_map([self::class, 'n'], $R['stock']['purchQty']), $ha(fn ($i) => self::sumOf(array_map(fn ($it) => $Tn(['f', $it['id'], 'q'], $i), $P['feed']['items']))), 1, 0, ['tot' => 1, 'grp' => 1]);
        foreach ($R['stock']['items'] as $A) {
            $fb[] = $hrow('fq|' . $A['it']['id'], ($A['it']['name'] ?? '') . ' (' . (($A['it']['uom'] ?? '') !== '' ? $A['it']['uom'] : 'unit') . ')', 'fq', array_map([self::class, 'n'], array_slice($A['purchQty'], 0, $N)), $ha(fn ($i) => $Tn(['f', $A['it']['id'], 'q'], $i)), 1, 0);
        }

        // decimals, variance, accumulated variance, empty rows
        $all = [];
        foreach ([$rows, $hb, $fb] as $list) {
            $set = [];
            foreach ($list as $r) {
                $r['d'] = preg_match('/^(hb|hs)(\||$)|^hd$/', $r['id']) ? 'h' : ($r['d'] ?? 0);
                $r = $this->gridCalc($r);
                $r['empty'] = ! empty($r['parent']) && (bool) preg_match('/^(rev\||hb\||he\||hs\|)|\|[rx]$/', $r['id'])
                    && ! $this->anyOf($r['plan'], fn ($v) => self::tr($v)) && ! $this->anyOf($r['act'], fn ($v) => self::tr($v));
                $set[] = $r;
            }
            $all[] = $set;
        }

        return ['rows' => $all[0], 'hb' => $all[1], 'fb' => $all[2], 'isA' => $isA, 'hA' => $hA];
    }

    private function anyOf(array $a, callable $f): bool
    {
        foreach ($a as $x) {
            if ($f($x)) {
                return true;
            }
        }

        return false;
    }

    /** V8 varGridCalc: variance and accumulated variance of one row, month by month */
    private function gridCalc(array $r): array
    {
        $n = count($r['plan']);
        $v = $acc = self::nulls($n);
        $run = '0';
        for ($i = 0; $i < $n; $i++) {
            if ($r['act'][$i] === null) {
                continue;
            }
            $v[$i] = self::sub($r['act'][$i], $r['plan'][$i] ?? '0');
            if (empty($r['noacc'])) {
                $run = self::add($run, $v[$i]);
                $acc[$i] = $i > 0 ? $run : null;
            }
        }
        $r['v'] = $v;
        $r['acc'] = $acc;

        return $r;
    }

    // ── rows of the analysis page (V8 varW, varAgg, varRow, varPvm) ──

    private function w(array $V, array $line, int $i, string $side): string
    {
        $A = $side === 'a' ? $V['act'] : $V['plan'];
        $w = $line['w'] ?? null;
        if ($w === 'sold') {
            return $A['sold'][$i] ?? '0';
        }
        if ($w === 'kgSold') {
            return self::mul($A['sold'][$i] ?? '0', $A['saleW'][$i] ?? '0');
        }
        if ($w === 'kgBought') {
            return $side === 'a' ? ($V['kgBoughtA'][$i] ?? '0') : $V['plan']['kgBought'][$i];
        }

        return '1';
    }

    /** one line over a set of months (only the months that have an actual figure for the line) */
    private function agg(array $V, array $line, array $idxs): ?array
    {
        $k  = $line['k'];
        $ix = array_values(array_filter($idxs, fn ($i) => $V['act'][$k][$i] !== null));
        if (! $ix) {
            return null;
        }
        if (! empty($line['stock'])) {
            $j = $ix[count($ix) - 1];

            return ['a' => $V['act'][$k][$j], 'p' => $V['plan'][$k][$j], 'n' => count($ix)];
        }
        if (! empty($line['rate'])) {
            $da = self::sumOf(array_map(fn ($i) => $V['act']['died'][$i] ?? '0', $ix));
            $dp = self::sumOf(array_map(fn ($i) => $V['plan']['died'][$i] ?? '0', $ix));
            $h  = self::sumOf(array_map(fn ($i) => $V['plan']['avgHerd'][$i], $ix));

            return ['a' => self::tr($h) ? self::mul(self::div($da, $h), '100') : null, 'p' => self::tr($h) ? self::mul(self::div($dp, $h), '100') : null, 'n' => count($ix)];
        }
        if (! empty($line['w'])) {
            $wa = self::sumOf(array_map(fn ($i) => $this->w($V, $line, $i, 'a'), $ix));
            $wp = self::sumOf(array_map(fn ($i) => $this->w($V, $line, $i, 'p'), $ix));
            $na = self::sumOf(array_map(fn ($i) => self::mul($V['act'][$k][$i], $this->w($V, $line, $i, 'a')), $ix));
            $np = self::sumOf(array_map(fn ($i) => self::mul($V['plan'][$k][$i] ?? '0', $this->w($V, $line, $i, 'p')), $ix));

            return ['a' => self::tr($wa) ? self::div($na, $wa) : null, 'p' => self::tr($wp) ? self::div($np, $wp) : null, 'n' => count($ix)];
        }

        return ['a' => self::sumOf(array_map(fn ($i) => $V['act'][$k][$i], $ix)), 'p' => self::sumOf(array_map(fn ($i) => $V['plan'][$k][$i] ?? '0', $ix)), 'n' => count($ix)];
    }

    private function row(array $V, array $line, array $idxs): ?array
    {
        $r = $this->agg($V, $line, $idxs);
        if ($r === null) {
            return null;
        }
        $r['v']   = ($r['a'] !== null && $r['p'] !== null) ? self::sub($r['a'], $r['p']) : null;
        $r['pct'] = ($r['v'] !== null && self::tr($r['p'])) ? self::mul(self::div($r['v'], self::abs($r['p'])), '100') : null;
        $good = $line['good'];
        $r['eff'] = ($r['v'] === null || ! $good || self::cmp(self::abs($r['v']), '0.000000001') < 0) ? 0 : ((self::cmp(self::mul($r['v'], (string) $good), '0') > 0) ? 1 : -1);

        return $r;
    }

    private function ytd(array $V, int $mi): array
    {
        $y = substr($V['ms'][$mi], 0, 4);
        $out = [];
        foreach ($V['ms'] as $i => $ym) {
            if (str_starts_with($ym, $y) && $i <= $mi) {
                $out[] = $i;
            }
        }

        return $out;
    }

    private function defaultMonth(array $V, array $var): string
    {
        if ($var['month'] && in_array($var['month'], $V['ms'], true)) {
            return $var['month'];
        }
        $j = -1;
        foreach ($V['any'] as $i => $b) {
            if ($b) {
                $j = $i;
            }
        }

        return $V['ms'][$j >= 0 ? $j : 0];
    }

    /**
     * 📌 RevenueHeadWeightPriceEffects (#68): revenue of the herd, actual minus plan, split into head, weight and price effects.
     * Their sum is exactly actual minus plan. A month with no planned sale uses the average planned weight and price of the whole plan.
     */
    private function pvm(array $V, array $idxs): array
    {
        $pl = $V['plan'];
        $ac = $V['act'];
        $tk = '0';
        $sumSold = '0';
        foreach ($V['ms'] as $i => $_) {
            $tk = self::add($tk, self::mul($pl['sold'][$i] ?? '0', $pl['saleW'][$i] ?? '0'));
            $sumSold = self::add($sumSold, $pl['sold'][$i] ?? '0');
        }
        $Wbar = self::tr($sumSold) ? self::div($tk, $sumSold) : '0';
        $Pbar = self::tr($tk) ? self::div(self::sumOf(array_map([self::class, 'n'], $V['R']['revenue'])), $tk) : '0';
        $o = ['plan' => '0', 'head' => '0', 'weight' => '0', 'price' => '0', 'act' => '0', 'n' => 0];
        foreach ($idxs as $i) {
            if ($ac['sold'][$i] === null) {
                continue;
            }
            $Hp = $pl['sold'][$i] ?? '0';
            $Wp = self::tr($Hp) ? $pl['saleW'][$i] : $Wbar;
            $Pp = self::tr($Hp) ? $pl['sellPpk'][$i] : $Pbar;
            $Wp ??= '0';
            $Pp ??= '0';
            $Ha = $ac['sold'][$i];
            $Wa = $ac['saleW'][$i] ?? $Wp;
            $Pa = $ac['sellPpk'][$i] ?? $Pp;
            $o['plan']   = self::add($o['plan'], self::mul(self::mul($Hp, $Wp), $Pp));
            $o['head']   = self::add($o['head'], self::mul(self::mul(self::sub($Ha, $Hp), $Wp), $Pp));
            $o['weight'] = self::add($o['weight'], self::mul(self::mul($Ha, self::sub($Wa, $Wp)), $Pp));
            $o['price']  = self::add($o['price'], self::mul(self::mul($Ha, $Wa), self::sub($Pa, $Pp)));
            $o['act']    = self::add($o['act'], self::mul(self::mul($Ha, $Wa), $Pa));
            $o['n']++;
        }

        return $o;
    }

    // ── what the page receives ────────────────────────────────────

    private function isOut(array $V): array
    {
        $G  = $V['grid'];
        $ms = $V['ms'];
        $mk = function (array $list) use ($ms): array {
            return array_map(function ($r) use ($ms) {
                $dec = $r['d'] === 0 ? 2 : 6;   // money to the cent; head, kg and prices per kg to 6 decimals

                return [
                    'id' => $r['id'], 'parent' => $r['parent'] ?? null, 'label' => $r['label'], 'lvl' => $r['lvl'], 'good' => $r['good'], 'tot' => $r['tot'] ?? 0, 'grp' => ! empty($r['grp']), 'noacc' => ! empty($r['noacc']),
                    'd' => $r['d'], 'empty' => $r['empty'], 'yr' => self::yearly($r, $ms, $dec),
                    'plan' => self::outs($r['plan'], $dec), 'act' => self::outs($r['act'], $dec), 'v' => self::outs($r['v'], $dec), 'acc' => self::outs($r['acc'], $dec),
                ];
            }, $list);
        };
        $ax = array_values(array_filter(array_keys($ms), fn ($i) => $G['isA'][$i]));
        $tops = [];
        foreach (['rev', 'cos', 'ebitda', 'ni'] as $id) {
            $r = null;
            foreach ($G['rows'] as $x) { if ($x['id'] === $id) { $r = $x; } }
            if (! $ax) {
                $tops[$id] = null;
                continue;
            }
            $a = self::sumOf(array_map(fn ($i) => $r['act'][$i], $ax));
            $p = self::sumOf(array_map(fn ($i) => $r['plan'][$i] ?? '0', $ax));
            $v = self::sub($a, $p);
            $tops[$id] = ['a' => self::out($a), 'p' => self::out($p), 'v' => self::out($v), 'pct' => self::tr($p) ? self::out(self::mul(self::div($v, self::abs($p)), '100'), 6) : null,
                'eff' => self::cmp(self::abs($v), '0.000000001') < 0 ? 0 : (self::cmp(self::mul($v, (string) $r['good']), '0') > 0 ? 1 : -1)];
        }

        return ['rows' => $mk($G['rows']), 'hb' => $mk($G['hb']), 'fb' => $mk($G['fb']), 'isA' => $G['isA'], 'hA' => $G['hA'], 'tops' => $tops, 'monthsWithActual' => count($ax)];
    }

    /**
     * The "by year" columns of one row: full-year plan, plan of the months with an actual, actual, variance and variance %.
     * A row of averages or prices (noacc) compares the averages of the months with an actual instead of totals.
     * 📌 METHODOLOGY REFERENCE: VarianceByMonthAccumulated (#67) — by-year view
     */
    private static function yearly(array $r, array $ms, int $dec): array
    {
        $years = [];
        foreach ($ms as $i => $ym) {
            $years[substr($ym, 0, 4)][] = $i;
        }
        $out = [];
        foreach ($years as $y => $ix) {
            $ax = array_values(array_filter($ix, fn ($i) => $r['act'][$i] !== null));
            $cell = ['y' => (string) $y, 'n' => count($ax), 'fp' => null, 'pa' => null, 'a' => null, 'v' => null, 'pct' => null];
            $planOf = fn ($i) => $r['plan'][$i] ?? '0';
            if (! empty($r['noacc'])) {
                if ($ax) {
                    $n  = (string) count($ax);
                    $pp = self::div(self::sumOf(array_map($planOf, $ax)), $n);
                    $a  = self::div(self::sumOf(array_map(fn ($i) => $r['act'][$i], $ax)), $n);
                    $cell['pa'] = self::out($pp, $dec); $cell['a'] = self::out($a, $dec); $cell['v'] = self::out(self::sub($a, $pp), $dec);
                }
            } else {
                $cell['fp'] = self::out(self::sumOf(array_map($planOf, $ix)), $dec);
                if ($ax) {
                    $pa = self::sumOf(array_map($planOf, $ax));
                    $a  = self::sumOf(array_map(fn ($i) => $r['act'][$i], $ax));
                    $v  = self::sub($a, $pa);
                    $cell['pa'] = self::out($pa, $dec); $cell['a'] = self::out($a, $dec); $cell['v'] = self::out($v, $dec);
                    $cell['pct'] = self::tr($pa) ? self::out(self::mul(self::div($v, self::abs($pa)), '100'), 4) : null;
                }
            }
            $out[] = $cell;
        }

        return $out;
    }

    private function anOut(array $V, array $var): array
    {
        $ms  = $V['ms'];
        $has = $this->anyOf($V['any'], fn ($b) => (bool) $b);
        $out = ['has' => $has, 'first' => $ms[0], 'last' => $ms[count($ms) - 1], 'monthsWithActual' => count(array_filter($V['any']))];
        if (! $has) {
            return $out;
        }
        $mi  = array_search($this->defaultMonth($V, $var), $ms, true);
        $ytd = $this->ytd($V, (int) $mi);
        $lines = [];
        foreach (self::LINES as $l) {
            $pack = function (?array $r) use ($l) {
                if ($r === null) {
                    return null;
                }
                $dec = $l['d'] >= 2 ? 6 : 2;

                return ['a' => self::out($r['a'], $dec), 'p' => self::out($r['p'], $dec), 'v' => self::out($r['v'], $dec), 'pct' => self::out($r['pct'], 6), 'eff' => $r['eff'], 'n' => $r['n']];
            };
            $lines[] = ['k' => $l['k'], 'm' => $pack($this->row($V, $l, [$mi])), 'y' => $pack($this->row($V, $l, $ytd))];
        }
        $pv = fn (array $o) => ['plan' => self::out($o['plan']), 'head' => self::out($o['head']), 'weight' => self::out($o['weight']), 'price' => self::out($o['price']), 'act' => self::out($o['act']), 'volume' => self::out(self::add($o['head'], $o['weight'])), 'n' => $o['n']];
        $am = array_values(array_filter(array_keys($ms), fn ($i) => $V['any'][$i]));
        $byMonth = [];
        foreach (['sold', 'rev', 'gp', 'ebitda', 'ni', 'cash'] as $k) {
            $line = null;
            foreach (self::LINES as $l) { if ($l['k'] === $k) { $line = $l; } }
            $cells = [];
            foreach ($am as $i) {
                $r = $this->row($V, $line, [$i]);
                $cells[] = $r ? ['v' => self::out($r['v'], 2), 'eff' => $r['eff']] : null;
            }
            $byMonth[] = ['k' => $k, 'cells' => $cells];
        }
        $series = [];
        foreach (['rev', 'ni'] as $k) {
            $ix = array_values(array_filter($am, fn ($i) => $V['act'][$k][$i] !== null));
            $series[$k] = $ix ? ['months' => array_map(fn ($i) => $ms[$i], $ix), 'act' => array_map(fn ($i) => self::out($V['act'][$k][$i]), $ix), 'plan' => array_map(fn ($i) => self::out($V['plan'][$k][$i] ?? '0'), $ix)] : null;
        }

        return $out + ['mi' => (int) $mi, 'month' => $ms[$mi], 'ytd' => $ytd, 'lines' => $lines, 'pvm' => ['m' => $pv($this->pvm($V, [$mi])), 'y' => $pv($this->pvm($V, $ytd))],
            'months' => array_map(fn ($i) => $ms[$i], $am), 'byMonth' => $byMonth, 'series' => $series, 'mark' => $V['any']];
    }

    /** the Actual figures page: the month, the cattle types, the feed items, the expense lines, what the data already holds, and the two worked-out columns */
    private function actOut(array $P, array $var, \stdClass $ctx, array $ms): array
    {
        $entered = array_map(fn ($ym) => $this->a2IsAct($var, $ym) || $this->a2HerdAct($var, $ym), $ms);
        $entry = in_array($var['entry'], $ms, true) ? $var['entry'] : null;
        if ($entry === null) {
            $entry = $ms[0];
            foreach ($ms as $i => $ym) {
                if ($entered[$i]) {
                    $entry = $ym;
                    break;
                }
            }
        }
        $fb = [];
        $herd = [];
        foreach ($ctx->types as $t) {
            $vals = [];
            foreach (self::A2_HF as $f) {
                $fb[json_encode(['h', $t, $f], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)] = self::out($this->fallback($ctx->data, $t, $f, $entry), 4);
                $x = $this->a2get($var, ['h', $t, $f], $entry);
                $vals[$f] = $x ?? $this->fallback($ctx->data, $t, $f, $entry);
            }
            $sh = $vals['sh']; $skg = $vals['skg']; $se = $vals['se'];
            $herd[$t] = ['avg' => (self::tr($sh) && self::cmp($sh, '0') > 0 && self::cmp($skg, '0') > 0) ? self::out(self::div($skg, $sh), 6) : null,
                'ppk' => (self::cmp($skg, '0') > 0 && self::cmp($se, '0') > 0) ? self::out(self::div($se, $skg), 6) : null];
        }

        return ['entry' => $entry, 'entered' => $entered, 'done' => count(array_filter($entered)), 'types' => $ctx->types, 'exps' => $ctx->exps,
            'feed' => array_map(fn ($it) => ['id' => $it['id'], 'name' => (string) ($it['name'] ?? ''), 'uom' => (string) ($it['uom'] ?? '')], $P['feed']['items']),
            'fallback' => $fb, 'herd' => $herd];
    }

    /** V8 a2Fallback: what the Data tab already holds for a herd figure of a cattle type in a month (the grey hint), or null when nothing */
    private function fallback(array $data, string $t, string $f, string $ym): ?string
    {
        $S  = array_filter($data['sales'], fn ($r) => $r['type'] === $t && $r['ym'] === $ym);
        $PU = array_filter($data['purchases'], fn ($r) => $r['type'] === $t && $r['ym'] === $ym);
        $M  = array_filter($data['mortality'], fn ($r) => $r['type'] === $t && $r['ym'] === $ym);
        $v = match ($f) {
            'bh'  => self::sumOf(array_column($PU, 'head')),
            'bkg' => self::sumOf(array_column($PU, 'weight')),
            'be'  => self::sumOf(array_column($PU, 'price')),
            'sh'  => (string) count($S),
            'skg' => self::sumOf(array_map(fn ($r) => $r['sw'], $S)),
            'se'  => self::sumOf(array_column($S, 'sp')),
            'd'   => self::sumOf(array_column($M, 'count')),
            default => '0',
        };

        return self::tr($v) ? $v : null;
    }

    /** V8 varSample: invented actuals for the first months, a little above and below the plan (the same numbers every time) */
    private function sampleOver(array $V, array $ms): array
    {
        $K = min(6, count($ms));
        $seed = 11;
        $rnd = function () use (&$seed): float { $seed = ($seed * 16807) % 2147483647; return $seed / 2147483647; };
        $dev = fn (float $a): float => 1 + ($rnd() * 2 - 1) * $a;
        $over = [];
        $put = function (string $k, string $ym, $v) use (&$over): void { $over[$k][$ym] = $v; };
        $round = fn (float $x): float => floor($x + 0.5);
        $cd = 0.0;
        $f = fn (?string $s): float => $s === null ? 0.0 : (float) $s;
        for ($i = 0; $i < $K; $i++) {
            $ym = $ms[$i];
            $p  = fn (string $k): float => $f($V['plan'][$k][$i] ?? null);
            $pn = fn (string $k): bool => $V['plan'][$k][$i] !== null && (float) $V['plan'][$k][$i] != 0.0;
            $bought = $round($p('bought') * $dev(.12));
            $sold   = $round($p('sold') * $dev(.1));
            $saleW  = $pn('saleW') ? $round($p('saleW') * $dev(.03)) : null;
            $sell   = $pn('sellPpk') ? round($p('sellPpk') * $dev(.04), 2) : null;
            $put('bought', $ym, $bought);
            $put('sold', $ym, $sold);
            if ($saleW) { $put('saleW', $ym, $saleW); }
            if ($pn('adg')) { $put('adg', $ym, round($p('adg') * $dev(.06), 2)); }
            $put('died', $ym, max(0.0, $round($p('died') * $dev(.4))));
            if ($sell) { $put('sellPpk', $ym, $sell); }
            if ($pn('buyPpk')) { $put('buyPpk', $ym, round($p('buyPpk') * $dev(.03), 2)); }
            $put('feed', $ym, $round($p('feed') * $dev(.05)));
            $rev   = $sold * ($saleW ?: 0) * ($sell ?: 0);
            $ratio = $pn('sold') ? $sold / $p('sold') : 1;
            $cos = $round($p('cos') * $ratio * $dev(.04));
            $sm  = $round($p('sm') * $dev(.06));
            $ga  = $round($p('ga') * $dev(.05));
            $gp  = $round($rev) - $cos;
            $eb  = $gp - $sm - $ga;
            $put('rev', $ym, $round($rev));
            $put('cos', $ym, $cos);
            $put('sm', $ym, $sm);
            $put('ga', $ym, $ga);
            $cd += $eb - $p('ebitda');
            $put('ni', $ym, $round($p('ni') + ($eb - $p('ebitda')) * 0.78));
            $put('cash', $ym, $round($p('cash') + $cd));
        }

        return ['over' => $over, 'month' => $ms[$K - 1]];
    }
}
