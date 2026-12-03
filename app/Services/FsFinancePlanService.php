<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinancePlanService — the live figures of steps 8, 9 and 10
//
//  Manpower (8): pay and people by cost centre. Expenses (9): expenses by type with what is paid, prepaid
//  and payable. CAPEX & Fixed Assets (10): assets bought, paid for, owed, depreciated and sold.
//  Everything comes from FsFinanceEngine (the finance part of the prototype's finRun); this class only
//  totals it and shapes it for the pages.
//
//  📌 METHODOLOGY REFERENCE: ManpowerCostByCostCenter (#75), ExpensePlanningAndPaymentTerms (#76), CapexAndDepreciation (#77)
// ══════════════════════════════════════════════════════════════════

class FsFinancePlanService
{
    public function __construct(private ?FsFinanceEngine $engine = null, private ?FsStatementsEngine $stm = null, private ?FsScenarioService $scen = null)
    {
        $this->engine ??= new FsFinanceEngine();
        $this->stm ??= new FsStatementsEngine($this->engine);
        $this->scen ??= new FsScenarioService(null, $this->stm);
    }

    /** @param string[] $parts any of 'man', 'exp', 'cap', 'open' (opening balance), 'fund' (loans and funding), 'stm' (statements), 'sum' (scenarios and summary, step 13) */
    public function calc(array $P, array $F, array $parts = ['man', 'exp', 'cap']): array
    {
        $P = FsPlanModel::fill($P);
        $F = FsFinModel::fill($F);
        $X = $this->engine->run($P, $F);
        $out = ['meta' => ['months' => $X['ms'], 'scen' => $P['scen'], 'noOpen' => $X['noOpen'], 'onceInfo' => $X['onceInfo']]];
        if (in_array('man', $parts, true)) {
            $out['man'] = $this->man($X);
        }
        if (in_array('exp', $parts, true)) {
            $out['exp'] = $this->exp($X);
        }
        if (in_array('cap', $parts, true)) {
            $out['cap'] = $this->cap($X);
        }
        if (array_intersect(['open', 'fund', 'stm'], $parts)) {
            $S = $this->stm->run($P, $F);
            if (in_array('open', $parts, true)) {
                $out['open'] = $this->open($S, $F);
            }
            if (in_array('fund', $parts, true)) {
                $out['fund'] = $this->fund($S);
            }
            if (in_array('stm', $parts, true)) {
                $out['stm'] = $this->statements($S);
            }
        }

        if (in_array('sum', $parts, true)) {
            $out['sum'] = $this->scen->summary($P, $F);
        }

        return $out;
    }

    // ── small money helpers ───────────────────────────────────────

    private static function sum(array $a): float
    {
        $t = '0.00';
        foreach ($a as $v) {
            $t = bcadd($t, number_format((float) $v, 2, '.', ''), 2);
        }

        return (float) $t;
    }

    private static function add(float $a, float $b): float
    {
        return (float) bcadd(number_format($a, 2, '.', ''), number_format($b, 2, '.', ''), 2);
    }

    private static function sub(float $a, float $b): float
    {
        return (float) bcsub(number_format($a, 2, '.', ''), number_format($b, 2, '.', ''), 2);
    }

    /** a / b × 100 as a plain number, or null when b is 0 */
    private static function pct(float $a, float $b): ?float
    {
        return $b != 0.0 ? $a / $b * 100 : null;
    }

    // ── step 8 ────────────────────────────────────────────────────

    /** 📌 ManpowerCostByCostCenter (#75) */
    private function man(array $X): array
    {
        $N = $X['N'];
        $rows = [];
        for ($i = 0; $i < $N; $i++) {
            $rows[] = ['ym' => $X['ms'][$i], 'hc' => $X['heads'][$i], 'o' => $X['pay']['Operations'][$i], 's' => $X['pay']['Sales & Marketing'][$i],
                'g' => $X['pay']['General'][$i], 't' => $X['payAll'][$i], 'pos' => self::pct($X['payAll'][$i], $X['rev'][$i])];
        }
        $payTot = self::sum($X['payAll']);

        return [
            'tiles'  => ['pay' => $payTot, 'first' => $X['heads'][0] ?? 0.0, 'last' => $X['heads'][$N - 1] ?? 0.0,
                'delta' => ($X['heads'][$N - 1] ?? 0.0) - ($X['heads'][0] ?? 0.0), 'payPct' => self::pct($payTot, $X['tot']['rev'])],
            'rows'   => $rows,
            'totals' => ['o' => self::sum($X['pay']['Operations']), 's' => self::sum($X['pay']['Sales & Marketing']), 'g' => self::sum($X['pay']['General']), 't' => $payTot],
            'pay'    => $X['pay'], 'headsBy' => $X['headsBy'],
        ];
    }

    // ── step 9 ────────────────────────────────────────────────────

    /** 📌 ExpensePlanningAndPaymentTerms (#76) */
    private function exp(array $X): array
    {
        $N = $X['N'];
        $rows = [];
        for ($i = 0; $i < $N; $i++) {
            $rows[] = ['ym' => $X['ms'][$i], 'c' => $X['ex']['COGS'][$i], 'm' => $X['ex']['Marketing'][$i], 's' => $X['ex']['Sales'][$i], 'g' => $X['ex']['General'][$i],
                't' => $X['exAll'][$i], 'pd' => $X['expPaid'][$i], 'pre' => $X['expPre'][$i], 'ap' => $X['expAP'][$i], 'bl' => $X['expBill'][$i],
                'pos' => self::pct($X['exAll'][$i], $X['rev'][$i])];
        }
        $byType = [];
        foreach (FsFinModel::ETYPES as $t) {
            $byType[$t] = self::sum($X['ex'][$t]);
        }

        return [
            'tiles'  => ['total' => self::sum($X['exAll']), 'byType' => $byType, 'paid' => self::sum($X['expPaid']),
                'preEnd' => $X['expPre'][$N - 1] ?? 0.0, 'apEnd' => $X['expAP'][$N - 1] ?? 0.0],
            'rows'   => $rows,
            'totals' => ['c' => $byType['COGS'], 'm' => $byType['Marketing'], 's' => $byType['Sales'], 'g' => $byType['General'], 't' => self::sum($X['exAll']), 'pd' => self::sum($X['expPaid'])],
        ];
    }

    // ── step 10 ───────────────────────────────────────────────────

    /** 📌 CapexAndDepreciation (#77) */
    private function cap(array $X): array
    {
        $N = $X['N'];
        $rows = [];
        $gr = [];
        for ($i = 0; $i < $N; $i++) {
            $gr[$i] = self::add(self::add($X['gross']['Land'][$i], $X['gross']['Buildings and pens'][$i]), $X['gross']['Machinery and vehicles'][$i]);
            $rows[] = ['ym' => $X['ms'][$i], 'cx' => $X['capex'][$i], 'pd' => $X['assetPaid'][$i], 'ap' => $X['assetAP'][$i],
                'ii' => $X['instInt'][$i] != 0.0 ? $X['instInt'][$i] : null, 'pr' => $X['proceeds'][$i], 'gl' => $X['gainLoss'][$i] != 0.0 ? $X['gainLoss'][$i] : null,
                'dp' => $X['dep'][$i], 'gr' => $gr[$i], 'ad' => $X['accDep'][$i], 'nb' => self::sub($gr[$i], $X['accDep'][$i])];
        }
        $last = $N - 1;

        return [
            'tiles'  => ['capex' => self::sum($X['capex']), 'paid' => self::sum($X['assetPaid']), 'owedEnd' => $X['assetAP'][$last] ?? 0.0, 'dep' => self::sum($X['dep']),
                'proceeds' => self::sum($X['proceeds']), 'nbvEnd' => $N ? self::sub($gr[$last], $X['accDep'][$last]) : 0.0],
            'rows'   => $rows,
            'totals' => ['cx' => self::sum($X['capex']), 'pd' => self::sum($X['assetPaid']), 'ii' => self::sum($X['instInt']), 'pr' => self::sum($X['proceeds']),
                'gl' => self::sum($X['gainLoss']), 'dp' => self::sum($X['dep'])],
        ];
    }

    // ── step 11 ───────────────────────────────────────────────────

    /** 📌 OpeningBalanceSettlement (#79): the opening balance sheet, how each balance settles and the loans you have. */
    private function open(array $S, array $F): array
    {
        $fa = array_map(fn ($r) => ['id' => $r['id'] ?? null, 'monthly' => FsPlanEngine::r2(FsFinModel::faMonthly($r)),
            'nbv' => FsPlanEngine::r2(bcsub((string) (float) ($r['gross'] ?? 0), (string) (float) ($r['acc'] ?? 0), 6))], $F['ob']['fa']);

        return ['fa' => $fa, 'O' => $S['O'], 'problems' => $S['problems'], 'sched' => $S['sched'], 'openRows' => $S['openRows'], 're0' => $S['re0'], 'res' => $this->res($S),
            'loans' => $S['LR']['rows'], 'loanTot' => array_intersect_key($S['LR'], array_flip(['beg', 'prin', 'end', 'cur', 'lt', 'ie', 'ip', 'accBeg', 'accEnd', 'cash'])),
            'balances' => abs($S['O']['diff']) < 1];
    }

    /** one line of a table by month and by year: kind beg = first month of the year, end = last month, flow = sum */
    private static function line(array $ms, string $id, string $kind, array $m, ?string $label = null, string $cls = '', ?string $ref = null): array
    {
        $y = [];
        foreach ($ms as $i => $ym) {
            $yr = substr($ym, 0, 4);
            $v = (float) $m[$i];
            if ($kind === 'flow') {
                $y[$yr] = self::add($y[$yr] ?? 0.0, $v);
            } elseif ($kind === 'end' || ! isset($y[$yr])) {
                $y[$yr] = $v;
            }
        }

        return ['id' => $id, 'ref' => $ref, 'label' => $label, 'kind' => $kind, 'cls' => $cls, 'm' => array_map('floatval', $m), 'y' => array_values($y)];
    }

    private static function any(array $a): bool
    {
        foreach ($a as $v) {
            if ((float) $v != 0.0) {
                return true;
            }
        }

        return false;
    }

    /** What the opening balances turn into: cash collected and paid, what is released, and the loan statements (page 3 of step 11). */
    private function res(array $S): array
    {
        $ms = $S['ms'];
        $LR = $S['LR'];
        $neg = fn (array $a) => array_map(fn ($v) => -(float) $v, $a);
        $settle = [];
        if (self::any($S['collRecv'])) {
            $settle[] = self::line($ms, 'collRecv', 'flow', $S['collRecv']);
        }
        foreach ($S['openRows'] as $r) {
            if ($r['kind'] === 'in') {
                $settle[] = self::line($ms, 'in', 'flow', $r['a'], $r['label'], '', $r['ref']);
            }
        }
        if (self::any($S['payroll0'])) {
            $settle[] = self::line($ms, 'payroll0', 'flow', $neg($S['payroll0']));
        }
        foreach ($S['openRows'] as $r) {
            if ($r['kind'] === 'out') {
                $settle[] = self::line($ms, 'out', 'flow', $r['a'], $r['label'], '', $r['ref']);
            }
        }
        $settle[] = self::line($ms, 'loanPrin', 'flow', $neg($LR['prin']));
        $settle[] = self::line($ms, 'loanIp', 'flow', $neg($LR['ip']));
        $rel = self::any($S['relPre']) ? [self::line($ms, 'relPre', 'flow', $S['relPre'])] : [];

        return ['years' => array_values(array_unique(array_map(fn ($ym) => substr($ym, 0, 4), $ms))), 'ms' => $ms, 'settle' => $settle, 'release' => $rel,
            'loanStmt' => [self::line($ms, 'beg', 'beg', $LR['beg']), self::line($ms, 'prin', 'flow', $LR['prin']), self::line($ms, 'end', 'end', $LR['end'], null, 'tot'),
                self::line($ms, 'cur', 'end', $LR['cur']), self::line($ms, 'lt', 'end', $LR['lt'])],
            'loanInt' => [self::line($ms, 'accBeg', 'beg', $LR['accBeg']), self::line($ms, 'ie', 'flow', $LR['ie']), self::line($ms, 'ip', 'flow', $LR['ip']),
                self::line($ms, 'accEnd', 'end', $LR['accEnd'], null, 'tot'), self::line($ms, 'cash', 'flow', $LR['cash'], null, 'sub')]];
    }

    /** 📌 LoansAndFundingFacility (#80): debt, funding need and the lowest cash month. */
    private function fund(array $S): array
    {
        $N = $S['N'];
        $last = $N - 1;

        return ['ms' => $S['ms'], 'lb' => $S['lb'], 'cur' => $S['cur'], 'fac' => $S['fac'], 'need' => $S['need'], 'gap' => $S['gap'], 'draw' => $S['nd'], 'repay' => $S['lp'], 'interest' => $S['li'],
            'intFac' => $S['intFac'], 'cash' => $S['BS']['cash'], 'peakNeed' => $S['peakNeed'], 'peakIdx' => $S['peakIdx'], 'minCash' => $S['minCash'], 'minIdx' => $S['minIdx'],
            'finCost' => $S['IS']['fin'], 'kpi' => $this->kpi($S), 'closingDebt' => $N ? self::add($S['lb'][$last], $S['fac'][$last]) : 0.0, 'totInterest' => $S['tot']['fin'], 'totTax' => $S['tot']['tax']];
    }

    /** The strip shown above steps 11 and 12 */
    private function kpi(array $S): array
    {
        $N = $S['N'];
        $T = $S['tot'];

        return ['rev' => $T['rev'], 'ebitda' => $T['ebitda'], 'ni' => $T['ni'], 'closeCash' => $N ? $S['BS']['cash'][$N - 1] : 0.0, 'minCash' => $S['minCash'], 'minIdx' => $S['minIdx'],
            'peakNeed' => $S['peakNeed'], 'peakIdx' => $S['peakIdx'], 'balanced' => $N === 0 || max(array_map('abs', $S['check'])) < 1];
    }

    // ── step 12 ───────────────────────────────────────────────────

    /** Lines of each statement: [id, kind(line|sub|total|head), flow?]. Labels are chosen by the page from the id. */
    private const IS_ROWS = [
        ['rev', 'line'], ['cPur', 'line'], ['cFeed', 'line'], ['cMed', 'line'], ['lab', 'line'], ['mloss', 'line'], ['cOth', 'line'], ['cos', 'sub'], ['gp', 'total'], ['gm', 'pct'],
        ['smSal', 'line'], ['mkt', 'line'], ['sal', 'line'], ['sm', 'sub'], ['gaSal', 'line'], ['gen', 'line'], ['ga', 'sub'], ['ebitda', 'total'],
        ['dep', 'line'], ['ebit', 'total'], ['other', 'line'], ['fin', 'line'], ['pbt', 'total'], ['tax', 'line'], ['ni', 'total'],
    ];

    private const BS_ROWS = [
        ['cash', 'line'], ['ar', 'line'], ['inv', 'line'], ['feedInv', 'line'], ['prepay', 'line'], ['othCA', 'line'], ['tca', 'sub'],
        ['land', 'line'], ['build', 'line'], ['mach', 'line'], ['accDep', 'line'], ['onc', 'line'], ['nca', 'sub'], ['assets', 'total'],
        ['ap', 'line'], ['accrued', 'line'], ['taxPay', 'line'], ['othCL', 'line'], ['intPay', 'line'], ['stLoans', 'line'], ['tcl', 'sub'], ['ltLoans', 'line'], ['liab', 'total'],
        ['paidIn', 'line'], ['legal', 'line'], ['re', 'line'], ['othEq', 'line'], ['equity', 'total'], ['check', 'total'],
    ];

    private const CF_ROWS = [
        ['coll', 'line'], ['othRecv', 'line'], ['supp', 'line'], ['emp', 'line'], ['othPay', 'line'], ['intp', 'line'], ['taxp', 'line'], ['cfo', 'sub'],
        ['capex', 'line'], ['disp', 'line'], ['cfi', 'sub'],
        ['draw', 'line'], ['rep', 'line'], ['fac', 'line'], ['eq', 'line'], ['cff', 'sub'], ['net', 'total'], ['open', 'line'], ['close', 'total'],
    ];

    private static function addArr(array $a, array $b): array
    {
        return array_map(fn ($x, $y) => self::add((float) $x, (float) $y), $a, $b);
    }

    private static function sumArrs(array ...$list): array
    {
        $o = array_fill(0, count($list[0]), 0.0);
        foreach ($list as $a) {
            $o = self::addArr($o, $a);
        }

        return $o;
    }

    /** by-year figures: flows add up over the calendar year, balances take the year's last month; t is the whole plan (flows only) */
    private static function byYear(array $ms, array $m, bool $flow): array
    {
        $years = [];
        foreach ($ms as $i => $ym) {
            $y = substr($ym, 0, 4);
            $years[$y] = $flow ? self::add($years[$y] ?? 0.0, (float) $m[$i]) : (float) $m[$i];
        }

        return array_values($years);
    }

    /** 📌 ThreeStatementsFromTheModel (#82): income statement, balance sheet and cash flow by month and by year. */
    private function statements(array $S): array
    {
        $ms = $S['ms'];
        $years = array_values(array_unique(array_map(fn ($ym) => substr($ym, 0, 4), $ms)));
        $IS = $S['IS'];
        $IS['gm'] = array_map(fn ($g, $r) => $r != 0.0 ? round((float) $g / (float) $r * 100, 4) : null, $IS['gp'], $IS['rev']);
        $B = $S['BS'];
        $C = $S['CF'];
        $B['tca'] = self::sumArrs($B['cash'], $B['ar'], $B['inv'], $B['feedInv'], $B['prepay'], $B['othCA']);
        $B['nca'] = self::sumArrs($B['land'], $B['build'], $B['mach'], $B['accDep'], $B['onc']);
        $B['assets'] = $S['assets'];
        $B['tcl'] = self::sumArrs($B['ap'], $B['accrued'], $B['taxPay'], $B['othCL'], $B['intPay'], $B['stLoans']);
        $B['liab'] = $S['liab'];
        $B['equity'] = $S['equity'];
        $B['check'] = $S['check'];
        $opening = [];
        $prev = (float) ($S['O']['cash'] ?? 0);
        foreach ($B['cash'] as $i => $v) {
            $opening[$i] = $prev;
            $prev = (float) $v;
        }
        $C['open'] = $opening;
        $C['close'] = $B['cash'];
        $shape = function (array $rows, array $data, bool $flow) use ($ms, $years) {
            return array_map(fn ($r) => ['id' => $r[0], 'kind' => $r[1], 'm' => $data[$r[0]],
                'y' => $r[1] === 'pct' ? array_fill(0, count($years), null) : self::byYear($ms, $data[$r[0]], $flow && ! in_array($r[0], ['open'], true)),
                't' => ($flow && $r[1] !== 'pct' && ! in_array($r[0], ['open', 'close'], true)) ? self::sum($data[$r[0]]) : null], $rows);
        };
        $cfRows = $shape(self::CF_ROWS, $C, true);
        // the opening cash of a year is the opening of its first month
        foreach ($cfRows as &$r) {
            if ($r['id'] === 'open') {
                $r['y'] = [];
                $seen = [];
                foreach ($ms as $i => $ym) {
                    $y = substr($ym, 0, 4);
                    if (! isset($seen[$y])) {
                        $seen[$y] = true;
                        $r['y'][] = $C['open'][$i];
                    }
                }
            }
            if ($r['id'] === 'close') {
                $r['y'] = self::byYear($ms, $C['close'], false);
            }
        }
        unset($r);
        // revenue split by cattle type: sub rows right under Revenue (they add up to it)
        $isRows = $shape(self::IS_ROWS, $IS, true);
        $sub = [];
        foreach ((array) ($S['revTypes'] ?? []) as $name => $m) {
            $m = array_map('floatval', (array) $m);
            $sub[] = ['id' => 'rev|' . $name, 'kind' => 'typerev', 'label' => (string) $name, 'm' => $m, 'y' => self::byYear($ms, $m, true), 't' => self::sum($m)];
        }
        if ($sub) {
            $at = array_search('rev', array_column($isRows, 'id'), true);
            array_splice($isRows, $at === false ? 0 : $at + 1, 0, $sub);
        }

        return ['ms' => $ms, 'years' => $years, 'IS' => $isRows, 'BS' => $shape(self::BS_ROWS, $B, false), 'CF' => $cfRows,
            'kpi' => $this->kpi($S),
            'check' => $S['check']];
    }
}
