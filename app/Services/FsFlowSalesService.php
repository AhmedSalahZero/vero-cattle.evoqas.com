<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFlowSalesService — the live figures of steps 5 and 7
//
//  Herd Flow (step 5): head by month against the pen capacity, tiles and the table by cattle type.
//  Sales & Cost of Sales (step 7): revenue, cost of sales, mortality loss, gross profit and herd cash by
//  month, by batch and for the Low/Base/High scenarios side by side.
//  Selling Prices (step 6) needs no figures of its own: the grey prices come from FsPurchasePlanService.
//
//  Everything comes from FsPlanEngine (the same herd run as the prototype); this class only summarises it.
//
//  📌 METHODOLOGY REFERENCE: HerdFlowSummary (#73), SalesAndCostOfSalesSummary (#74)
// ══════════════════════════════════════════════════════════════════

class FsFlowSalesService
{
    private const SC = 2;

    public function __construct(private ?FsPlanEngine $engine = null)
    {
        $this->engine ??= new FsPlanEngine();
    }

    /** @param string[] $parts any of 'flow', 'sales' */
    public function calc(array $P, array $parts = ['flow', 'sales']): array
    {
        $P   = FsPlanModel::fill($P);
        $out = [];
        $R   = null;
        if (in_array('flow', $parts, true)) {
            $R = $this->engine->run($P);
            $out['flow'] = $this->flow($P, $R);
        }
        if (in_array('sales', $parts, true)) {
            $out['sales'] = $this->sales($P, $R ?? $this->engine->run($P));
        }

        return $out;
    }

    private static function f(float|int|string $v): string
    {
        return number_format((float) $v, self::SC, '.', '');
    }

    private static function add(float|int|string $a, float|int|string $b): string { return bcadd(self::f($a), self::f($b), self::SC); }
    private static function sub(float|int|string $a, float|int|string $b): string { return bcsub(self::f($a), self::f($b), self::SC); }

    private static function sumMoney(array $a): float
    {
        $t = '0.00';
        foreach ($a as $v) {
            $t = self::add($t, $v);
        }

        return (float) $t;
    }

    private static function noOpen(array $P): bool
    {
        foreach ($P['open'] ?? [] as $o) {
            if ((float) ($o['head'] ?? 0) > 0) {
                return false;
            }
        }

        return true;
    }

    /** 📌 HerdFlowSummary (#73) */
    public function flow(array $P, array $R): array
    {
        $n   = (int) $P['n'];
        $ms  = FsPlanModel::months($P['start'], $n);
        $cap = (float) ($P['capacity'] ?? 0);
        $close = $R['close'];

        $rows = [];
        $over = 0;
        foreach ($ms as $i => $ym) {
            $rows[] = ['ym' => $ym, 'open' => $R['open'][$i], 'bought' => $R['bought'][$i], 'died' => $R['died'][$i], 'sold' => $R['sold'][$i], 'close' => $close[$i],
                'use' => $cap > 0 ? $close[$i] / $cap * 100 : null];
            if ($cap > 0 && $close[$i] > $cap) {
                $over++;
            }
        }
        $max   = $close ? max($close) : 0.0;
        $peakI = $close ? (int) array_search($max, $close, true) : -1;

        $byType = [];
        foreach ($P['types'] as $t) {
            $bs = array_values(array_filter($R['batches'], fn ($b) => $b['type'] === $t['name']));
            $bought = 0.0;
            $sold = 0.0;
            $sw = [];
            foreach ($bs as $b) {
                if (! $b['opening'] && $b['m0'] >= 0 && $b['m0'] < $n) {
                    $bought += $b['head0'];
                }
                if ($b['saleMi'] !== null) {
                    $sold += $b['soldHead'];
                    if ($b['soldHead'] > 0) {
                        $sw[] = $b['saleW'];
                    }
                }
            }
            if ($bought || $sold) {
                $byType[] = ['name' => $t['name'], 'cycle' => FsPlanModel::cycleOf($t), 'bought' => $bought, 'sold' => $sold, 'saleW' => $sw ? array_sum($sw) / count($sw) : null];
            }
        }

        $tb = (float) $R['tot']['bought'];

        return [
            'months' => $ms, 'capacity' => $cap,
            'tiles'  => [
                'bought' => $tb, 'sold' => (float) $R['tot']['sold'], 'died' => (float) $R['tot']['died'],
                'diedPct' => $tb ? $R['tot']['died'] / ($tb + $R['openHead']) * 100 : 0.0,
                'peak' => $max, 'peakYm' => $peakI >= 0 ? $ms[$peakI] : null,
                'avg' => $n ? array_sum($close) / $n : 0.0, 'over' => $over,
            ],
            'rows'   => $rows, 'byType' => $byType, 'totals' => ['bought' => $tb, 'died' => (float) $R['tot']['died'], 'sold' => (float) $R['tot']['sold']],
            'notes'  => ['noOpen' => self::noOpen($P), 'over' => $over],
        ];
    }

    /** 📌 SalesAndCostOfSalesSummary (#74) */
    public function sales(array $P, array $R): array
    {
        $n   = (int) $P['n'];
        $ms  = FsPlanModel::months($P['start'], $n);
        $T   = $R['tot'];
        $gm  = fn ($gp, $rev) => $rev > 0 ? $gp / $rev * 100 : null;

        $rows = [];
        $buyTotal = '0.00';
        foreach ($ms as $i => $ym) {
            $buy = self::add($R['purch'][$i], $R['vacc'][$i]);
            $buyTotal = self::add($buyTotal, $buy);
            $rows[] = ['ym' => $ym, 'rev' => $R['revenue'][$i], 'cogs' => $R['cogs'][$i], 'ml' => $R['mloss'][$i], 'gp' => $R['gp'][$i], 'gm' => $gm($R['gp'][$i], $R['revenue'][$i]),
                'buy' => (float) $buy, 'fbuy' => $R['feedPurch'][$i], 'feed' => $R['feed'][$i], 'med' => $R['med'][$i], 'inv' => $R['inv'][$i], 'net' => $R['net'][$i], 'cum' => $R['cum'][$i]];
        }

        $batches = $R['batches'];
        usort($batches, fn ($a, $b) => $a['m0'] <=> $b['m0']);
        $bat = [];
        foreach ($batches as $b) {
            $sold = $b['saleMi'] !== null;
            $gp   = $sold ? (float) self::sub(self::sub($b['revenue'], $b['cogs']), $b['mloss']) : null;
            $bat[] = ['type' => $b['type'], 'opening' => (bool) $b['opening'], 'fromYm' => $b['opening'] ? null : ($ms[$b['m0']] ?? null), 'head' => $b['head0'], 'w0' => $b['w0'], 'cycle' => $b['D'],
                'soldYm' => $sold ? $ms[$b['saleMi']] : null, 'soldHead' => $sold ? $b['soldHead'] : null, 'saleW' => $sold ? $b['saleW'] : null,
                'costPerHead' => $sold ? $b['costPerHead'] : null, 'rev' => $sold ? $b['revenue'] : null, 'gp' => $gp,
                'mph' => $sold && $b['soldHead'] > 0 ? $gp / $b['soldHead'] : null];
        }

        $scen = [];
        foreach (['low', 'base', 'high'] as $k) {
            $r = $this->engine->run($P, $k);
            $scen[] = ['key' => $k, 'selected' => ($P['scen'] ?? 'base') === $k, 'rev' => $r['tot']['revenue'], 'cogs' => $r['tot']['cogs'], 'ml' => $r['tot']['mloss'], 'gp' => $r['tot']['gp'],
                'gm' => $gm($r['tot']['gp'], $r['tot']['revenue']), 'sold' => (float) $r['tot']['sold'], 'peak' => $r['peakNeed'], 'peakYm' => $r['peakIdx'] >= 0 ? $ms[$r['peakIdx']] : null];
        }

        return [
            'months' => $ms,
            'tiles'  => ['revenue' => $T['revenue'], 'cogs' => $T['cogs'], 'mloss' => $T['mloss'], 'gp' => $T['gp'], 'gm' => $gm($T['gp'], $T['revenue']),
                'mph' => $T['sold'] > 0 ? $T['gp'] / $T['sold'] : null, 'peakNeed' => $R['peakNeed'], 'peakYm' => $R['peakIdx'] >= 0 ? $ms[$R['peakIdx']] : null],
            'rows'   => $rows,
            'totals' => ['rev' => $T['revenue'], 'cogs' => $T['cogs'], 'ml' => $T['mloss'], 'gp' => $T['gp'], 'gm' => $gm($T['gp'], $T['revenue']), 'buy' => (float) $buyTotal,
                'fbuy' => self::sumMoney($R['feedPurch']), 'feed' => self::sumMoney($R['feed']), 'med' => self::sumMoney($R['med']), 'net' => self::sumMoney($R['net'])],
            'batches' => $bat, 'scenarios' => $scen, 'notes' => ['noOpen' => self::noOpen($P)],
        ];
    }
}
