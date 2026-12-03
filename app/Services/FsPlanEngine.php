<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPlanEngine — the herd forecast of a Financial Study
//
//  Runs every batch of cattle month by month (head, weight, deaths,
//  feed, medicine, cost carried), runs the feed stock (coverage
//  purchases, weighted average cost) and puts the two together
//  exactly as the V8 prototype's planRun does. The Herd Flow and
//  Sales pages (phase F3) read the same result.
//
//  Money is multiplied and added with bcmath (scale 10) and rounded
//  half up to 2 decimals once, in the output. Head, kg and days are
//  ordinary decimals; fractions of a head are kept (expected values).
//
//  📌 METHODOLOGY REFERENCE: HerdBatchForecast (#60)
//  📌 METHODOLOGY REFERENCE: MortalityTiming (#62)
//  📌 METHODOLOGY REFERENCE: FeedStockCoveragePurchasing (#63)
//  📌 METHODOLOGY REFERENCE: UnitEconomicsPerHead (#72)
// ══════════════════════════════════════════════════════════════════

class FsPlanEngine
{
    private const DPM = 30;
    private const SC  = 10;

    public function __construct(private ?FsPriceService $prices = null)
    {
        $this->prices ??= new FsPriceService();
    }

    // ── small helpers ────────────────────────────────────────────

    private static function b($x): string
    {
        return sprintf('%.10F', (float) $x);
    }

    private static function add(string $a, string $b): string { return bcadd($a, $b, self::SC); }
    private static function sub(string $a, string $b): string { return bcsub($a, $b, self::SC); }
    private static function mul(string $a, string $b): string { return bcmul($a, $b, self::SC); }
    private static function div(string $a, string $b): string { return bccomp($b, '0', self::SC) === 0 ? '0' : bcdiv($a, $b, self::SC); }

    /** A money string rounded half up (away from zero) to 2 decimals, as a number. */
    public static function r2(string $v): float
    {
        $neg = bccomp($v, '0', self::SC) < 0;
        $abs = $neg ? bcmul($v, '-1', self::SC) : $v;
        $out = bcadd(bcadd($abs, '0.005', 3), '0', 2);

        return (float) ($neg ? bcmul($out, '-1', 2) : $out);
    }

    private static function num($v): float
    {
        return is_numeric($v) ? (float) $v : 0.0;
    }

    private static function zeros(int $n, $z = 0.0): array { return array_fill(0, $n, $z); }

    private static function itemConv(array $it): float
    {
        return self::num($it['conv'] ?? 0) > 0 ? self::num($it['conv']) : 1.0;
    }

    // ── scenario, price series ───────────────────────────────────

    /** Scenario factors, as V8 scenF. */
    public function scenF(array $P, ?string $key = null, array $ovr = []): array
    {
        $S = $P['scenarios'][$key ?? ($P['scen'] ?? 'base')] ?? [];
        $o = fn ($k) => ! empty($ovr[$k]) ? (float) $ovr[$k] : 1.0;
        $g = fn ($k) => self::num($S[$k] ?? 0);

        return [
            'sell' => (1 + $g('sell') / 100) * $o('sell'), 'buy' => (1 + $g('buy') / 100) * $o('buy'),
            'feed' => (1 + $g('feed') / 100) * $o('feed'), 'adg' => (1 + $g('adg') / 100) * $o('adg'),
            'mortPts' => $g('mort') + (! empty($ovr['mort']) ? (float) $ovr['mort'] : 0.0),
        ];
    }

    /** Forecast price of one stock unit in each month (a blank month keeps the last typed price), times the scenario factor k. */
    public function feedPriceSeries(array $it, array $ms, float $k): array
    {
        $out  = [];
        $last = null;
        foreach ($ms as $ym) {
            $v = $it['prices'][$ym] ?? null;
            if ($v !== null && $v !== '' && is_numeric($v) && (float) $v > 0) {
                $last = (float) $v;
            }
            $out[] = $last;
        }
        $first = null;
        foreach ($out as $v) {
            if ($v !== null) { $first = $v; break; }
        }
        $unit = (self::num($it['openQty'] ?? 0) > 0 && self::num($it['openValue'] ?? 0) > 0) ? self::num($it['openValue']) / self::num($it['openQty']) : 0.0;

        return array_map(fn ($v) => ($v ?? $first ?? $unit) * $k, $out);
    }

    /** EGP a head costs to feed per day at the price of the first plan month (a reference for the screens). */
    private function feedRefDay(array $P, array $ph): string
    {
        $ms = FsPlanModel::months($P['start'], (int) $P['n']);
        $f  = $this->scenF($P);
        $c  = '0';
        foreach ($P['feed']['items'] ?? [] as $it) {
            $kg = self::num(($ph['ration'] ?? [])[$it['id']] ?? 0);
            if ($kg) {
                $first = $this->feedPriceSeries($it, $ms, $f['feed'])[0] ?? 0;
                $c = self::add($c, self::mul(self::b($kg / self::itemConv($it)), self::b($first ?: 0)));
            }
        }

        return $c;
    }

    // ── one batch ────────────────────────────────────────────────

    private function newR(int $N): array
    {
        $z = fn () => self::zeros($N);
        $m = fn () => self::zeros($N, '0');

        return [
            'N' => $N, 'px' => null, 'headDays' => $z(), 'open' => $z(), 'bought' => $z(), 'died' => $z(), 'sold' => $z(), 'close' => $z(),
            'revByType' => [], 'cPur' => $m(), 'cFeed' => $m(), 'cMed' => $m(), 'revenue' => $m(), 'cogs' => $m(), 'mloss' => $m(), 'purch' => $m(), 'vacc' => $m(),
            'feed' => $m(), 'med' => $m(), 'inv' => $m(), 'batches' => [], 'openHead' => 0.0, 'openCost' => '0',
        ];
    }

    /** @param array{cost:callable,rec:callable} $FC */
    private function simBatch(array $spec, array $o, array $f, array &$R, array $FC): ?array
    {
        $phases = array_values(array_filter($spec['phases'] ?? [], fn ($p) => self::num($p['m'] ?? 0) > 0));
        $D = (int) array_sum(array_map(fn ($p) => self::num($p['m']), $phases));
        $N = $R['N'];
        if ($D <= 0) {
            return null;
        }
        $mort = self::num($spec['mort'] ?? 0);
        $r    = max(0.0, ($mort + $f['mortPts']) / 100);
        $bt   = ['type' => $spec['name'], 'm0' => $o['m0'], 'head0' => $o['H0'], 'w0' => $o['W0'], 'D' => $D, 'opening' => ! $o['fresh'],
            'soldHead' => 0.0, 'saleW' => 0.0, 'revenue' => '0', 'cogs' => '0', 'mloss' => '0', 'feedC' => '0', 'medC' => '0', 'purchC' => '0', 'vaccC' => '0',
            'died' => 0.0, 'saleMi' => null, 'costPerHead' => '0'];
        $H  = (float) $o['H0'];
        $V  = $o['fresh'] ? '0' : ($o['V0'] ?? '0');
        $W  = (float) $o['W0'];
        $k0 = $o['fresh'] ? 0 : (int) min($o['a'] ?? 0, $D);

        if ($o['fresh']) {
            $pxb = $R['px'] !== null && isset($R['px'][$spec['name']]) ? ($R['px'][$spec['name']]['buy'][max($o['m0'], 0)] ?? 0) : self::num($spec['buyPpk'] ?? 0);
            $pc  = self::mul(self::mul(self::mul(self::b($o['H0']), self::b($o['W0'])), self::b($pxb)), self::b($f['buy']));
            $vc  = self::mul(self::b($o['H0']), self::b(self::num($spec['vacc'] ?? 0)));
            $V   = self::add($pc, $vc);
            $bt['purchC'] = $pc;
            $bt['vaccC']  = $vc;
            if ($o['m0'] >= 0 && $o['m0'] < $N) {
                $R['purch'][$o['m0']]  = self::add($R['purch'][$o['m0']], $pc);
                $R['vacc'][$o['m0']]   = self::add($R['vacc'][$o['m0']], $vc);
                $R['bought'][$o['m0']] += $o['H0'];
            }
        }
        $phaseOf = function (int $k) use ($phases) {
            $c = 0;
            foreach ($phases as $p) {
                $c += self::num($p['m']);
                if ($k < $c) {
                    return $p;
                }
            }

            return $phases[count($phases) - 1];
        };
        $when = $spec['mortWhen'] ?? 'last';
        $med  = self::b(self::num($spec['med'] ?? 0));

        for ($k = $k0; $k < $D; $k++) {
            // 📌 MortalityTiming (#62)
            $left = $D - $k0;
            $tot  = $o['H0'] * $r * ($o['fresh'] ? 1 : $left / $D);
            if ($when === 'last') {
                $dEv = $k === $D - 1 ? $tot : 0.0;
            } elseif ($when === 'early' && $o['fresh'] && $D > 1) {
                $dEv = $k === 0 ? $tot / 2 : $tot / 2 / ($D - 1);
            } else {
                $dEv = $tot / $left;
            }
            $mi     = $o['m0'] + $k;
            $p      = $phaseOf($k);
            $d      = min($H, $dEv);
            $gain   = self::num($p['adg'] ?? 0) * $f['adg'] * self::DPM;
            $feedPH = ($FC['cost'])($p, $mi);
            $Havg   = $H - $d / 2;
            $cm     = self::add($feedPH, $med);
            $u      = $H > 0 ? self::div($V, self::b($H)) : '0';
            $F      = self::mul(self::b($Havg), $cm);
            $loss   = self::mul(self::b($d), self::add($u, self::div($cm, '2')));
            ($FC['rec'])($p, $mi, $Havg);
            $V = self::sub(self::add($V, $F), $loss);
            $H -= $d;
            $W += $gain;
            $bt['feedC'] = self::add($bt['feedC'], self::mul(self::b($Havg), $feedPH));
            $bt['medC']  = self::add($bt['medC'], self::mul(self::b($Havg), $med));
            $bt['mloss'] = self::add($bt['mloss'], $loss);
            $bt['died'] += $d;
            if ($mi >= 0 && $mi < $N) {
                $R['headDays'][$mi] += $Havg * self::DPM;
                $R['feed'][$mi]  = self::add($R['feed'][$mi], self::mul(self::b($Havg), $feedPH));
                $R['med'][$mi]   = self::add($R['med'][$mi], self::mul(self::b($Havg), $med));
                $R['died'][$mi] += $d;
                $R['mloss'][$mi] = self::add($R['mloss'][$mi], $loss);
                $R['close'][$mi] += $H;
                $R['inv'][$mi]   = self::add($R['inv'][$mi], $V);
            }
        }
        $ms  = $o['m0'] + $D;
        $msi = max($ms, 0);
        $bt['saleM'] = $ms;
        $bt['soldHead'] = $H;
        $bt['saleW'] = $W;
        $bt['costPerHead'] = $H > 0 ? self::div($V, self::b($H)) : '0';
        $bt['cogs'] = $V;
        $pxs = $R['px'] !== null && isset($R['px'][$spec['name']]) ? ($R['px'][$spec['name']]['sell'][$msi] ?? 0) : self::num($spec['sellPpk'] ?? 0);
        $bt['revenue'] = self::mul(self::mul(self::mul(self::b($H), self::b($W)), self::b($pxs)), self::b($f['sell']));
        if ($msi < $N) {
            $R['sold'][$msi] += $H;
            $R['revenue'][$msi] = self::add($R['revenue'][$msi], $bt['revenue']);
            // 📌 METHODOLOGY REFERENCE: RevenueByCattleType (#93)
            $R['revByType'][$spec['name']] ??= self::zeros($N, '0');
            $R['revByType'][$spec['name']][$msi] = self::add($R['revByType'][$spec['name']][$msi], $bt['revenue']);
            $R['cogs'][$msi]    = self::add($R['cogs'][$msi], $V);
            $bt['saleMi'] = $msi;
            $pur = $o['fresh'] ? $bt['purchC'] : ($o['V0'] ?? '0');
            $tot2 = self::add(self::add(self::add($pur, $bt['vaccC']), $bt['feedC']), $bt['medC']);
            $sh = bccomp($tot2, '0', self::SC) > 0 ? self::div($V, $tot2) : '0';
            $R['cPur'][$msi]  = self::add($R['cPur'][$msi], self::mul($pur, $sh));
            $R['cFeed'][$msi] = self::add($R['cFeed'][$msi], self::mul($bt['feedC'], $sh));
            $R['cMed'][$msi]  = self::add($R['cMed'][$msi], self::mul(self::add($bt['vaccC'], $bt['medC']), $sh));
        }

        return $bt;
    }

    private function runBatches(array $P, array $f, array &$R, array $FC): void
    {
        $R['px'] = $this->prices->forPlan($P);
        $ms      = FsPlanModel::months($P['start'], (int) $P['n']);
        $specs   = [];
        foreach ($P['types'] as $t) {
            $specs[$t['name']] = $t;
        }
        foreach ($P['open'] ?? [] as $o) {
            $sp   = $specs[$o['type'] ?? ''] ?? null;
            $head = self::num($o['head'] ?? 0);
            if (! $sp || ! ($head > 0)) {
                continue;
            }
            $cost = self::b(self::num($o['cost'] ?? 0));
            $fed  = self::num($o['fed'] ?? 0);
            $R['openHead'] += $head;
            $R['openCost']  = self::add($R['openCost'], $cost);
            $bt = $this->simBatch($sp, ['m0' => (int) -$fed, 'H0' => $head, 'W0' => self::num($o['w'] ?? 0) ?: self::num($sp['w0'] ?? 0), 'a' => $fed, 'V0' => $cost, 'fresh' => false], $f, $R, $FC);
            if ($bt) {
                $R['batches'][] = $bt;
            }
        }
        foreach ($P['types'] as $sp) {
            if (empty($sp['active'])) {
                continue;
            }
            foreach ($ms as $mi => $ym) {
                $h = self::num($sp['buys']['head'][$ym] ?? 0);
                if ($h > 0) {
                    $bt = $this->simBatch($sp, ['m0' => $mi, 'H0' => $h, 'W0' => self::num($sp['w0'] ?? 0), 'fresh' => true], $f, $R, $FC);
                    if ($bt) {
                        $R['batches'][] = $bt;
                    }
                }
            }
        }
    }

    // ── feed stock ───────────────────────────────────────────────

    /** 📌 FeedStockCoveragePurchasing (#63) */
    private function feedStockRun(array $P, array $cons, array $f): array
    {
        $N  = (int) $P['n'];
        $ms = FsPlanModel::months($P['start'], $N);
        $S  = ['N' => $N, 'items' => [], 'purch' => self::zeros($N, '0'), 'consCost' => self::zeros($N, '0'), 'stock' => self::zeros($N, '0'),
            'purchQty' => self::zeros($N), 'wac' => [], 'open0' => '0'];
        foreach ($P['feed']['items'] as $it) {
            $price = $this->feedPriceSeries($it, $ms, $f['feed']);
            $c     = $cons[$it['id']] ?? self::zeros($N);
            $cover = max(0.0, self::num($it['cover'] ?? 0));
            $moq   = max(0.0, self::num($it['moq'] ?? 0));
            $A = ['it' => $it, 'openQty' => self::zeros($N), 'purchQty' => self::zeros($N), 'cons' => $c, 'closeQty' => self::zeros($N), 'price' => $price,
                'wac' => self::zeros($N, '0'), 'purchCost' => self::zeros($N, '0'), 'consCost' => self::zeros($N, '0'), 'closeVal' => self::zeros($N, '0'),
                'cover' => self::zeros($N, null), 'minUsed' => self::zeros($N)];
            $qty = self::num($it['openQty'] ?? 0);
            $val = self::b(self::num($it['openValue'] ?? 0));
            $S['open0'] = self::add($S['open0'], $val);
            for ($i = 0; $i < $N; $i++) {
                $A['openQty'][$i] = $qty;
                $next   = $i + 1 < $N ? $c[$i + 1] : $c[$i];
                $target = $cover / self::DPM * $next;
                $pq = $c[$i] + $target - $qty;
                if ($pq < 1e-9) {
                    $pq = 0.0;
                }
                if ($pq > 0 && $moq > 0 && $pq < $moq) {
                    $pq = $moq;
                    $A['minUsed'][$i] = 1;
                }
                $pc  = self::mul(self::b($pq), self::b($price[$i]));
                $den = $qty + $pq;
                $wac = $den > 1e-9 ? self::div(self::add($val, $pc), self::b($den)) : self::b($price[$i]);
                $cc  = self::mul(self::b($c[$i]), $wac);
                $qty = $qty + $pq - $c[$i];
                $val = self::sub(self::add($val, $pc), $cc);
                if (abs($qty) < 1e-9) {
                    $qty = 0.0;
                }
                if (abs((float) $val) < 1e-6) {
                    $val = '0';
                }
                $A['purchQty'][$i] = $pq;
                $A['purchCost'][$i] = $pc;
                $A['wac'][$i] = $wac;
                $A['consCost'][$i] = $cc;
                $A['closeQty'][$i] = $qty;
                $A['closeVal'][$i] = $val;
                $A['cover'][$i] = $next > 0 ? $qty / $next * self::DPM : null;
                $S['purch'][$i]    = self::add($S['purch'][$i], $pc);
                $S['consCost'][$i] = self::add($S['consCost'][$i], $cc);
                $S['stock'][$i]    = self::add($S['stock'][$i], $val);
                $S['purchQty'][$i] += $pq;
            }
            $S['wac'][$it['id']] = $A['wac'];
            $S['items'][] = $A;
        }

        return $S;
    }

    // ── the whole run ────────────────────────────────────────────

    /** Raw run (money as bcmath strings). Use run() for the rounded result. */
    public function runRaw(array $P, ?string $key = null, array $ovr = []): array
    {
        $P = FsPlanModel::fill($P);
        $f = $this->scenF($P, $key, $ovr);
        $N = (int) $P['n'];
        $R = $this->newR($N);
        $cons = [];
        $conv = [];
        foreach ($P['feed']['items'] as $it) {
            $cons[$it['id']] = self::zeros($N);
            $conv[$it['id']] = self::itemConv($it);
        }
        // pass 1: how many units of each item the herd eats each month
        $rec = function (array $p, int $mi, float $H) use (&$cons, $conv, $N) {
            if ($mi < 0 || $mi >= $N) {
                return;
            }
            foreach (($p['ration'] ?? []) as $id => $kg) {
                if (isset($cons[$id])) {
                    $cons[$id][$mi] += $H * self::num($kg) * self::DPM / $conv[$id];
                }
            }
        };
        $R1 = $this->newR($N);
        $this->runBatches($P, $f, $R1, ['cost' => fn () => '0', 'rec' => $rec]);
        $st = $this->feedStockRun($P, $cons, $f);
        // pass 2: the herd is charged what it eats at the average cost of the month
        $cost = function (array $p, int $mi) use ($st, $conv, $N) {
            $k = (int) max(0, min($N - 1, $mi));
            $c = '0';
            foreach (($p['ration'] ?? []) as $id => $kg) {
                if (isset($st['wac'][$id])) {
                    $c = self::add($c, self::mul(self::b(self::num($kg) * self::DPM / $conv[$id]), $st['wac'][$id][$k]));
                }
            }

            return $c;
        };
        $this->runBatches($P, $f, $R, ['cost' => $cost, 'rec' => fn () => null]);
        $R['stock'] = $st;
        $R['feedPurch'] = $st['purch'];
        $R['feedStock'] = $st['stock'];
        $R['feedOpenStock'] = $st['open0'];
        $R['open'][0] = $R['openHead'];
        for ($i = 1; $i < $N; $i++) {
            $R['open'][$i] = $R['close'][$i - 1];
        }
        $R['gp'] = [];
        $R['cost'] = [];
        for ($i = 0; $i < $N; $i++) {
            $R['gp'][$i]   = self::sub(self::sub($R['revenue'][$i], $R['cogs'][$i]), $R['mloss'][$i]);
            $R['cost'][$i] = self::add(self::add(self::add($R['purch'][$i], $R['vacc'][$i]), $R['feedPurch'][$i]), $R['med'][$i]);
        }
        $cs = FsPlanModel::round(self::num($P['custDays'] ?? 0) / self::DPM);
        $ss = FsPlanModel::round(self::num($P['suppDays'] ?? 0) / self::DPM);
        $cin = self::zeros($N, '0');
        $cout = self::zeros($N, '0');
        for ($i = 0; $i < $N; $i++) {
            if ($i + $cs < $N) { $cin[$i + $cs] = self::add($cin[$i + $cs], $R['revenue'][$i]); }
            if ($i + $ss < $N) { $cout[$i + $ss] = self::add($cout[$i + $ss], $R['cost'][$i]); }
        }
        $R['cashIn'] = $cin;
        $R['cashOut'] = $cout;
        $R['net'] = [];
        $R['cum'] = [];
        $c = '0';
        $mn = '0';
        $mnIdx = -1;
        for ($i = 0; $i < $N; $i++) {
            $R['net'][$i] = self::sub($cin[$i], $cout[$i]);
            $c = self::add($c, $R['net'][$i]);
            $R['cum'][$i] = $c;
            if (bccomp($c, $mn, self::SC) < 0) {
                $mn = $c;
                $mnIdx = $i;
            }
        }
        $R['peakNeed'] = self::sub('0', $mn);
        $R['peakIdx'] = $mnIdx;
        $sum = fn (array $a) => array_reduce($a, fn ($s, $v) => self::add($s, $v), '0');
        $R['tot'] = ['revenue' => $sum($R['revenue']), 'cogs' => $sum($R['cogs']), 'mloss' => $sum($R['mloss']), 'gp' => $sum($R['gp']),
            'bought' => array_sum($R['bought']), 'sold' => array_sum($R['sold']), 'died' => array_sum($R['died']), 'cost' => $sum($R['cost'])];

        return $R;
    }

    /** The run with every money figure rounded to 2 decimals (what the pages and the next phases read). */
    public function run(array $P, ?string $key = null, array $ovr = []): array
    {
        $R = $this->runRaw($P, $key, $ovr);
        $m = fn (array $a) => array_map(fn ($v) => self::r2($v), $a);
        $out = ['N' => $R['N']];
        foreach (['headDays', 'open', 'bought', 'died', 'sold', 'close'] as $k) {
            $out[$k] = $R[$k];
        }
        foreach (['cPur', 'cFeed', 'cMed', 'revenue', 'cogs', 'mloss', 'purch', 'vacc', 'feed', 'med', 'inv', 'gp', 'cost', 'cashIn', 'cashOut', 'net', 'cum', 'feedPurch', 'feedStock'] as $k) {
            $out[$k] = $m($R[$k]);
        }
        $out['openHead'] = $R['openHead'];
        $out['openCost'] = self::r2($R['openCost']);
        $out['feedOpenStock'] = self::r2($R['feedOpenStock']);
        $out['peakNeed'] = self::r2($R['peakNeed']);
        $out['peakIdx'] = $R['peakIdx'];
        $out['tot'] = ['revenue' => self::r2($R['tot']['revenue']), 'cogs' => self::r2($R['tot']['cogs']), 'mloss' => self::r2($R['tot']['mloss']), 'gp' => self::r2($R['tot']['gp']),
            'bought' => $R['tot']['bought'], 'sold' => $R['tot']['sold'], 'died' => $R['tot']['died'], 'cost' => self::r2($R['tot']['cost'])];
        $out['batches'] = array_map(fn ($b) => array_merge($b, [
            'revenue' => self::r2($b['revenue']), 'cogs' => self::r2($b['cogs']), 'mloss' => self::r2($b['mloss']), 'feedC' => self::r2($b['feedC']),
            'medC' => self::r2($b['medC']), 'purchC' => self::r2($b['purchC']), 'vaccC' => self::r2($b['vaccC']), 'costPerHead' => self::r2($b['costPerHead']),
        ]), $R['batches']);
        $out['stock'] = ['items' => array_map(fn ($A) => [
            'id' => $A['it']['id'], 'name' => $A['it']['name'] ?? '', 'uom' => $A['it']['uom'] ?? '', 'openQty' => $A['openQty'], 'purchQty' => $A['purchQty'], 'cons' => $A['cons'],
            'closeQty' => $A['closeQty'], 'price' => $A['price'], 'wac' => $m($A['wac']), 'purchCost' => $m($A['purchCost']), 'consCost' => $m($A['consCost']),
            'closeVal' => $m($A['closeVal']), 'cover' => $A['cover'], 'minUsed' => $A['minUsed'],
        ], $R['stock']['items']), 'purchQty' => $R['stock']['purchQty'], 'open0' => self::r2($R['stock']['open0'])];

        return $out;
    }

    // ── one head over a cycle ────────────────────────────────────

    /** 📌 UnitEconomicsPerHead (#72) — null when the type has no feeding phase. */
    public function unitEcon(array $P, array $spec, float $w0): ?array
    {
        $D = FsPlanModel::cycleOf($spec);
        if ($D <= 0) {
            return null;
        }
        $P  = FsPlanModel::fill($P);
        $R2 = $this->newR($D + 2);
        $FC = ['cost' => fn (array $p) => self::mul($this->feedRefDay($P, $p), (string) self::DPM), 'rec' => fn () => null];
        $bt = $this->simBatch($spec, ['m0' => 0, 'H0' => 1.0, 'W0' => $w0 ?: self::num($spec['w0'] ?? 0), 'fresh' => true], $this->scenF($P), $R2, $FC);
        $cost = self::add(self::add(self::add($bt['purchC'], $bt['vaccC']), $bt['feedC']), $bt['medC']);
        $margin = self::sub($bt['revenue'], $cost);
        $sold = $bt['soldHead'];

        return [
            'D' => $D, 'saleW' => $bt['saleW'], 'sold' => $sold, 'cost' => self::r2($cost), 'rev' => self::r2($bt['revenue']), 'margin' => self::r2($margin),
            'perSold' => $sold > 0 ? self::r2(self::div($margin, self::b($sold))) : null, 'perMonth' => self::r2(self::div($margin, (string) $D)),
            'buyCost' => self::r2(self::add($bt['purchC'], $bt['vaccC'])), 'feedCost' => self::r2($bt['feedC']), 'medCost' => self::r2($bt['medC']),
            'costPerSold' => $sold > 0 ? self::r2(self::div($cost, self::b($sold))) : null, 'revPerSold' => $sold > 0 ? self::r2(self::div($bt['revenue'], self::b($sold))) : null,
        ];
    }

    /** Feed cost of one head per day at the first plan month's price (EGP, 2 decimals) for one feeding phase. */
    public function phaseFeedPerDay(array $P, array $phase): float
    {
        return self::r2($this->feedRefDay(FsPlanModel::fill($P), $phase));
    }
}
