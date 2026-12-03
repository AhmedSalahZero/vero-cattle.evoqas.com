<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinanceEngine — pay, expenses and fixed assets by month (the finance part of V8 finRun, phase F4)
//
//  Inputs: the plan (herd, prices, months) and the finance document.
//  Outputs by month: pay by cost centre and people; expenses by type with what is billed, paid, prepaid and
//  payable; assets bought, paid for, owed, depreciated, sold, with gross cost and net book value.
//  Loans, tax, the opening balance and the statements are added by phase F5 on top of these figures.
//
//  Money is added, multiplied and divided with bcmath (scale 10) and rounded half up to 2 decimals once, at the end.
//
//  📌 METHODOLOGY REFERENCE: ManpowerCostByCostCenter (#75), ExpensePlanningAndPaymentTerms (#76), CapexAndDepreciation (#77)
// ══════════════════════════════════════════════════════════════════

class FsFinanceEngine
{
    private const SC = 10;

    public function __construct(private ?FsPlanEngine $herd = null)
    {
        $this->herd ??= new FsPlanEngine();
    }

    // ── bcmath helpers on number texts ───────────────────────────

    private static function b($x): string
    {
        return sprintf('%.' . self::SC . 'F', (float) $x);
    }

    private static function add(string $a, string $b): string { return bcadd($a, $b, self::SC); }
    private static function sub(string $a, string $b): string { return bcsub($a, $b, self::SC); }
    private static function mul(string $a, string $b): string { return bcmul($a, $b, self::SC); }
    private static function div(string $a, string $b): string { return bccomp($b, '0', self::SC) === 0 ? '0' : bcdiv($a, $b, self::SC); }
    private static function isZero(string $a): bool { return bccomp($a, '0', self::SC) === 0; }
    private static function min(string $a, string $b): string { return bccomp($a, $b, self::SC) <= 0 ? $a : $b; }
    private static function max(string $a, string $b): string { return bccomp($a, $b, self::SC) >= 0 ? $a : $b; }
    private static function z(int $n): array { return array_fill(0, $n, '0'); }

    private static function r2(string $v): float { return FsPlanEngine::r2($v); }
    private static function r2s(array $a): array { return array_map(fn ($v) => self::r2($v), $a); }
    private static function sumF(array $a): float
    {
        $t = '0';
        foreach ($a as $v) {
            $t = self::add($t, $v);
        }

        return self::r2($t);
    }

    /** The index of the month the days after the first day of month j fall in; -1 when outside the plan. */
    private static function payAt(array $ms, int $j, $d): int
    {
        $days = max(0, FsPlanModel::round(FsFinModel::num($d)));
        $date = (new \DateTimeImmutable($ms[$j] . '-01 00:00:00 UTC'))->modify('+' . $days . ' days')->format('Y-m');
        $i    = array_search($date, $ms, true);

        return $i === false ? -1 : (int) $i;
    }

    // ── the run ───────────────────────────────────────────────────

    /**
     * @param array|null $R the herd run of the plan when the caller already has it
     */
    public function run(array $P, array $F, ?array $R = null, bool $raw = false): array
    {
        $P  = FsPlanModel::fill($P);
        $F  = FsFinModel::fill($F);
        $R ??= $raw ? $this->herd->runRaw($P) : $this->herd->run($P);
        $ms = FsPlanModel::months($P['start'], (int) $P['n']);
        $N  = count($ms);
        $idx = fn (string $ym): int => ($i = array_search($ym, $ms, true)) === false ? -1 : (int) $i;
        $calM = fn (int $i): int => (int) substr($ms[$i], 5, 2);
        $infl = fn (int $i): string => self::b(pow(1 + FsFinModel::num($F['infl']) / 100, $i / 12));

        $rev  = array_map([self::class, 'b'], $R['revenue']);
        $sold = array_map([self::class, 'b'], $R['sold']);

        // ── manpower by cost centre ──
        $rf = []; $c = 0;
        $raise = self::b(1 + $F['sal']['raise'] / 100);
        for ($i = 0; $i < $N; $i++) {
            if ($i > 0 && $calM($i) === (int) $F['sal']['raiseMonth']) {
                $c++;
            }
            $rf[$i] = bcpow($raise, (string) $c, self::SC);
        }
        $onc  = self::b(1 + $F['sal']['oncost'] / 100);
        $pay  = array_fill_keys(FsFinModel::CCS, self::z($N));
        $headsBy = array_fill_keys(FsFinModel::CCS, self::z($N));
        $heads = self::z($N);
        foreach ($F['man'] as $m) {
            $cum = '0';
            for ($i = 0; $i < $N; $i++) {
                $cum = self::add($cum, self::b(FsFinModel::num($m['hire'][$ms[$i]] ?? 0)));
                $hc  = self::add(self::b(FsFinModel::num($m['head'])), $cum);
                $heads[$i] = self::add($heads[$i], $hc);
                $headsBy[$m['cc']][$i] = self::add($headsBy[$m['cc']][$i], $hc);
                $pay[$m['cc']][$i] = self::add($pay[$m['cc']][$i], self::mul(self::mul(self::mul($hc, self::b(FsFinModel::num($m['sal']))), $rf[$i]), $onc));
            }
        }
        $payAll = [];
        for ($i = 0; $i < $N; $i++) {
            $payAll[$i] = self::add(self::add($pay['Operations'][$i], $pay['Sales & Marketing'][$i]), $pay['General'][$i]);
        }

        // ── other expenses, each line with its own payment terms ──
        $ex = array_fill_keys(FsFinModel::ETYPES, self::z($N));
        $expBill = self::z($N); $expPaid = self::z($N); $expPre = self::z($N); $expAP = self::z($N);
        $onceInfo = [];
        $lineE = [];
        foreach ($F['exp'] as $li => $e) {
            $E = array_fill(0, $N + 24, '0');
            $a = self::b(FsFinModel::num($e['amt']));
            $bill0 = null;
            if ($e['method'] === 'once') {
                $bill0 = self::z($N);
                $s0 = $idx($e['ym']);
                $n0 = max(1, FsPlanModel::round(FsFinModel::num($e['n']) ?: 1));
                if ($s0 >= 0) {
                    $bill0[$s0] = $a;
                    for ($k = 0; $k < $n0 && $s0 + $k < $N; $k++) {
                        $E[$s0 + $k] = self::div($a, (string) $n0);
                    }
                }
                $onceInfo[$li] = $s0 < 0 ? ['state' => 'choose'] : [
                    'state' => 'ok', 'perMonth' => self::r2(self::div($a, (string) $n0)), 'from' => $ms[$s0], 'to' => $ms[min($N - 1, $s0 + $n0 - 1)],
                    'months' => $n0, 'spills' => $s0 + $n0 > $N,
                ];
            } else {
                for ($i = 0; $i < $N; $i++) {
                    $E[$i] = match ($e['method']) {
                        'pctSales' => self::div(self::mul($a, $rev[$i]), '100'),
                        'perHead'  => self::mul(self::mul($a, $sold[$i]), $infl($i)),
                        default    => self::mul($a, $infl($i)),
                    };
                }
            }
            for ($k = $N; $k < $N + 24; $k++) {
                $E[$k] = $e['method'] === 'fixed' ? $E[$N - 1] : '0';
            }
            $lineE[$li] = array_slice($E, 0, $N);
            $terms = (isset(FsFinModel::PT_ADV[$e['terms']]) && $e['method'] !== 'fixed') ? 'monthly' : $e['terms'];
            $fl = $this->termFlows($E, $terms, $e['custom'], $ms, $bill0);
            $cb = $cp = $ce = '0';
            for ($i = 0; $i < $N; $i++) {
                $ex[$e['etype']][$i] = self::add($ex[$e['etype']][$i], $E[$i]);
                $cb = self::add($cb, $fl['bill'][$i]); $cp = self::add($cp, $fl['paid'][$i]); $ce = self::add($ce, $E[$i]);
                $expBill[$i] = self::add($expBill[$i], $fl['bill'][$i]);
                $expPaid[$i] = self::add($expPaid[$i], $fl['paid'][$i]);
                $expAP[$i]   = self::add($expAP[$i], self::sub($cb, $cp));
                $expPre[$i]  = self::add($expPre[$i], self::max('0', self::sub($cb, $ce)));
            }
        }
        $exAll = [];
        for ($i = 0; $i < $N; $i++) {
            $exAll[$i] = self::add(self::add($ex['COGS'][$i], $ex['Marketing'][$i]), self::add($ex['Sales'][$i], $ex['General'][$i]));
        }

        // ── fixed assets: the ones owned before the plan, then the ones bought in it ──
        $ob = $F['ob'];
        $O  = ['gross' => array_fill_keys(FsFinModel::CLASSES, '0'), 'acc0' => '0'];
        foreach ($ob['fa'] as $r) {
            $O['gross'][FsFinModel::lineOfCat((string) ($r['cat'] ?? ''))] = self::add($O['gross'][FsFinModel::lineOfCat((string) ($r['cat'] ?? ''))], self::b(FsFinModel::num($r['gross'] ?? 0)));
            $O['acc0'] = self::add($O['acc0'], self::b(FsFinModel::num($r['acc'] ?? 0)));
        }
        $depOpen = self::z($N);
        foreach ($ob['fa'] as $r) {
            if (($r['cat'] ?? '') === 'land') {
                continue;
            }
            $left   = self::max('0', self::sub(self::b(FsFinModel::num($r['gross'] ?? 0)), self::b(FsFinModel::num($r['acc'] ?? 0))));
            $mo     = FsFinModel::faMonthly($r);
            $rem    = FsPlanModel::round(FsFinModel::num($r['rem'] ?? 0));
            $months = $rem > 0 ? $rem : (bccomp($mo, '0', self::SC) > 0 ? (int) ceil((float) self::div($left, $mo)) : 0);
            for ($k = 0; $k < $months && $k < $N && bccomp($left, '0.000000001', self::SC) > 0; $k++) {
                $x = self::min($mo, $left);
                $depOpen[$k] = self::add($depOpen[$k], $x);
                $left = self::sub($left, $x);
            }
        }

        $capex = self::z($N); $proceeds = self::z($N); $gainLoss = self::z($N); $depNew = self::z($N); $remAcc = self::z($N);
        $assetBill = self::z($N); $assetPaid = self::z($N); $instInt = self::z($N);
        $held = array_fill_keys(FsFinModel::CLASSES, self::z($N));
        foreach ($F['cap'] as $a) {
            $s = $idx($a['ym']);
            $d = $a['disp'] !== '' ? $idx($a['disp']) : -1;
            $cost = self::b(FsFinModel::num($a['cost']));
            if ($s < 0 || bccomp($cost, '0', self::SC) <= 0) {
                continue;
            }
            $cls    = in_array($a['cls'], FsFinModel::CLASSES, true) ? $a['cls'] : 'Machinery and vehicles';
            $salv   = self::div(self::mul($cost, self::b(FsFinModel::num($a['salv']))), '100');
            $life   = self::mul(self::b(max(1.0, FsFinModel::num($a['life']) ?: 1.0)), '12');
            $method = $cls === 'Land' ? 'none' : $a['method'];
            $acc    = '0';
            $capex[$s] = self::add($capex[$s], $cost);
            $assetBill[$s] = self::add($assetBill[$s], $cost);
            if ($a['terms'] === 'custom') {
                foreach ($a['custom'] as $x) {
                    $t = self::payAt($ms, $s, $x['d']);
                    if ($t >= 0 && $t < $N) {
                        $assetPaid[$t] = self::add($assetPaid[$t], self::mul($cost, self::b(FsFinModel::num($x['p']))));
                    }
                }
            } elseif ($a['terms'] === 'inst') {
                $I  = $a['inst'];
                $iv = FsFinModel::FA_IV[$I['iv']] ?? 3;
                $n  = max(1, FsPlanModel::round(FsFinModel::num($I['n']) ?: 1));
                $dn = self::b(FsFinModel::num($I['down']));
                $assetPaid[$s] = self::add($assetPaid[$s], self::mul($cost, $dn));
                $rest = self::mul($cost, self::sub('1', $dn));
                for ($k = 1; $k <= $n; $k++) {
                    $t = $s + $k * $iv;
                    if ($t < $N) {
                        $assetPaid[$t] = self::add($assetPaid[$t], self::div($rest, (string) $n));
                        $unpaid = self::div(self::mul($rest, (string) ($n - $k + 1)), (string) $n);
                        $instInt[$t] = self::add($instInt[$t], self::div(self::mul(self::mul($unpaid, self::b(FsFinModel::num($I['int']))), (string) $iv), '12'));
                    }
                }
            } else {                                           // cash, or against a loan (the loan itself is phase F5)
                $assetPaid[$s] = self::add($assetPaid[$s], $cost);
            }
            for ($i = $s; $i < $N; $i++) {
                if ($d >= $s && $i === $d) {
                    $nbv = self::sub($cost, $acc);
                    $pr  = self::b(FsFinModel::num($a['proceeds']));
                    $proceeds[$i] = self::add($proceeds[$i], $pr);
                    $gainLoss[$i] = self::add($gainLoss[$i], self::sub($pr, $nbv));
                    $remAcc[$i]   = self::add($remAcc[$i], $acc);
                    break;
                }
                if ($i === $s) {
                    $held[$cls][$i] = self::add($held[$cls][$i], $cost);
                    continue;
                }
                $held[$cls][$i] = self::add($held[$cls][$i], $cost);
                $dp = '0';
                if ($method === 'sl') {
                    $dp = self::div(self::sub($cost, $salv), $life);
                }
                $dp = self::max('0', self::min($dp, self::sub(self::sub($cost, $salv), $acc)));
                $acc = self::add($acc, $dp);
                $depNew[$i] = self::add($depNew[$i], $dp);
            }
        }
        $dep = $accDep = $nbvArr = [];
        $accRun = $O['acc0'];
        $gross = array_fill_keys(FsFinModel::CLASSES, []);
        $assetAP = [];
        $ab = $apd = '0';
        for ($i = 0; $i < $N; $i++) {
            $dep[$i]    = self::add($depOpen[$i], $depNew[$i]);
            $accRun     = self::add($accRun, self::sub($dep[$i], $remAcc[$i]));
            $accDep[$i] = $accRun;
            foreach (FsFinModel::CLASSES as $cl) {
                $gross[$cl][$i] = self::add($O['gross'][$cl], $held[$cl][$i]);
            }
            $ab = self::add($ab, $assetBill[$i]); $apd = self::add($apd, $assetPaid[$i]);
            $assetAP[$i] = self::sub($ab, $apd);
        }

        $out = [
            'N' => $N, 'ms' => $ms, 'rev' => self::r2s(array_map([self::class, 'b'], $R['revenue'])), 'sold' => $R['sold'],
            'heads' => array_map(fn ($v) => (float) $v, $heads),
            'headsBy' => array_map(fn ($a) => array_map(fn ($v) => (float) $v, $a), $headsBy),
            'pay' => array_map([self::class, 'r2s'], $pay), 'payAll' => self::r2s($payAll),
            'ex' => array_map([self::class, 'r2s'], $ex), 'exAll' => self::r2s($exAll),
            'expBill' => self::r2s($expBill), 'expPaid' => self::r2s($expPaid), 'expPre' => self::r2s($expPre), 'expAP' => self::r2s($expAP),
            'onceInfo' => $onceInfo,
            // F7: the plan amount of each expense line by month (what the variance page puts beside the actual)
            'lineE' => array_map([self::class, 'r2s'], $lineE),
            'capex' => self::r2s($capex), 'assetBill' => self::r2s($assetBill), 'assetPaid' => self::r2s($assetPaid), 'assetAP' => self::r2s($assetAP),
            'instInt' => self::r2s($instInt), 'proceeds' => self::r2s($proceeds), 'gainLoss' => self::r2s($gainLoss),
            'dep' => self::r2s($dep), 'depOpen' => self::r2s($depOpen), 'depNew' => self::r2s($depNew), 'accDep' => self::r2s($accDep),
            'gross' => array_map([self::class, 'r2s'], $gross),
            'noOpen' => ! $this->hasOpeningHerd($P),
        ];
        $out['tot'] = ['rev' => self::sumF(array_map([self::class, 'b'], $R['revenue']))];
        if ($raw) {
            // the same figures as number texts, not rounded: the statements of phase F5 are built on them
            $out['raw'] = compact('pay', 'payAll', 'ex', 'exAll', 'expBill', 'expPaid', 'expPre', 'expAP', 'capex', 'assetBill', 'assetPaid', 'assetAP',
                'instInt', 'proceeds', 'gainLoss', 'dep', 'accDep', 'gross') + ['R' => $R, 'O' => $O];
        }

        return $out;
    }

    /** V8 termFlows: what is billed and what is paid each month for one expense line. */
    private function termFlows(array $E, string $terms, array $custom, array $ms, ?array $bill0): array
    {
        $N = count($ms);
        $bill = self::z($N);
        $paid = self::z($N);
        $k3 = FsFinModel::PT_ADV[$terms] ?? 0;
        if ($k3) {
            for ($j = 0; $j < $N; $j += $k3) {
                $t = '0';
                for ($q = $j; $q < $j + $k3; $q++) {
                    $t = self::add($t, $E[$q] ?? '0');
                }
                $bill[$j] = $t;
                $paid[$j] = $t;
            }

            return ['bill' => $bill, 'paid' => $paid];
        }
        for ($j = 0; $j < $N; $j++) {
            $bill[$j] = $bill0 !== null ? $bill0[$j] : $E[$j];
        }
        $sched = $terms === 'custom' ? array_map(fn ($x) => ['p' => self::b(FsFinModel::num($x['p'])), 'd' => $x['d']], $custom) : [['p' => '1', 'd' => 0]];
        for ($j = 0; $j < $N; $j++) {
            if (self::isZero($bill[$j])) {
                continue;
            }
            foreach ($sched as $sc) {
                $t = self::payAt($ms, $j, $sc['d']);
                if ($t >= 0 && $t < $N) {
                    $paid[$t] = self::add($paid[$t], self::mul($bill[$j], $sc['p']));
                }
            }
        }

        return ['bill' => $bill, 'paid' => $paid];
    }

    private function hasOpeningHerd(array $P): bool
    {
        return count($P['open'] ?? []) > 0;
    }
}
