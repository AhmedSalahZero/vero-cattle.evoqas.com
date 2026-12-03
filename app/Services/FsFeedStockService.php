<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFeedStockService — the live figures of steps 3 and 4
//
//  Feed Stock page: what the herd eats, what is bought, the stock at
//  each month end, per item and for all items, and the notes that warn
//  the user (no price, minimum purchase used, no feed item, mixed units).
//  Feeding & Health page: one head over a whole cycle for each cattle
//  type (cycle, sale weight, cost, revenue, margin), and for every phase
//  the feed cost per day and the weight gained.
//
//  All numbers come from FsPlanEngine (the same herd run as the
//  prototype); this class only shapes them for the two pages.
//
//  📌 METHODOLOGY REFERENCE: FeedStockCoveragePurchasing (#63), UnitEconomicsPerHead (#72)
// ══════════════════════════════════════════════════════════════════

class FsFeedStockService
{
    public function __construct(private ?FsPlanEngine $engine = null)
    {
        $this->engine ??= new FsPlanEngine();
    }

    private static function sum(array $a): float
    {
        return (float) array_sum($a);
    }

    /** The unit of measure shared by every feed item, or '' when they differ or there is no item. */
    public static function commonUom(array $items): string
    {
        $u = array_values(array_unique(array_map(fn ($i) => trim((string) ($i['uom'] ?? '')), $items)));

        return count($u) === 1 ? $u[0] : '';
    }

    /**
     * @param  string[]  $parts  any of 'stock', 'feed'
     */
    public function calc(array $P, array $parts = ['stock', 'feed']): array
    {
        $P = FsPlanModel::fill($P);
        $out = [];
        $R = null;
        if (in_array('stock', $parts, true)) {
            $R = $this->engine->run($P);
            $out['stock'] = $this->stock($P, $R);
        }
        if (in_array('feed', $parts, true)) {
            $out['feed'] = $this->feed($P);
        }

        return $out;
    }

    public function stock(array $P, array $R): array
    {
        $n     = (int) $P['n'];
        $ms    = FsPlanModel::months($P['start'], $n);
        $items = $P['feed']['items'] ?? [];
        $cu    = self::commonUom($items);
        $S     = $R['stock'];

        $purQty = $cu !== '' ? self::sum($S['purchQty'] ?? []) : null;
        $headDays = self::sum($R['headDays']);
        $totPur = self::sum($R['feedPurch']);
        $totCon = self::sum($R['feed']);

        $rows = [];
        foreach ($ms as $i => $ym) {
            $rows[] = [
                'ym'    => $ym,
                'qty'   => $cu !== '' ? ($S['purchQty'][$i] ?? 0.0) : null,
                'pur'   => $R['feedPurch'][$i],
                'con'   => $R['feed'][$i],
                'stock' => $R['feedStock'][$i],
                'fpd'   => $R['headDays'][$i] > 0 ? round($R['feed'][$i] / $R['headDays'][$i], 6) : null,
            ];
        }

        $detail = [];
        $noPrice = [];
        $minMonths = 0;
        foreach ($S['items'] as $k => $a) {
            $it = $items[$k] ?? [];
            $detail[] = [
                'id' => $a['id'], 'name' => $a['name'], 'uom' => $a['uom'],
                'openQty' => $a['openQty'], 'purchQty' => $a['purchQty'], 'cons' => $a['cons'], 'closeQty' => $a['closeQty'],
                'cover' => $a['cover'], 'price' => $a['price'], 'wac' => $a['wac'],
                'purchCost' => $a['purchCost'], 'consCost' => $a['consCost'], 'closeVal' => $a['closeVal'], 'minUsed' => $a['minUsed'],
                'openCostPerUnit' => (float) ($it['openQty'] ?? 0) > 0 ? round((float) ($it['openValue'] ?? 0) / (float) $it['openQty'], 6) : null,
            ];
            if (self::sum($a['cons']) > 0 && ! ((float) ($a['price'][0] ?? 0) > 0)) {
                $noPrice[] = $a['name'];
            }
            $minMonths += (int) self::sum(array_map('floatval', $a['minUsed']));
        }

        return [
            'months'    => $ms,
            'commonUom' => $cu,
            'tiles'     => [
                'purchased'      => $totPur,
                'purchasedQty'   => $purQty,
                'eaten'          => $totCon,
                'openStock'      => $R['feedOpenStock'],
                'endStock'       => $n > 0 ? $R['feedStock'][$n - 1] : 0.0,
                'costPerHeadDay' => $headDays > 0 ? round($totCon / $headDays, 6) : 0.0,
                'paidMinusEaten' => round($totPur - $totCon, 2),
            ],
            'rows'      => $rows,
            'items'     => $detail,
            'notes'     => [
                'noItems'   => count($items) === 0,
                'noPrice'   => $noPrice,
                'minMonths' => $minMonths,
                'mixedUnits' => $cu === '' && count($items) > 1,
            ],
        ];
    }

    public function feed(array $P): array
    {
        $f     = $this->engine->scenF($P);
        $items = $P['feed']['items'] ?? [];
        $types = [];
        foreach ($P['types'] as $i => $t) {
            $u = $this->engine->unitEcon($P, $t, (float) ($t['w0'] ?? 0));
            $phases = [];
            $gain = 0.0;
            foreach (($t['phases'] ?? []) as $j => $p) {
                $g = (float) $p['m'] * (float) $p['adg'] * $f['adg'] * 30;
                $gain += $g;
                $phases[] = ['feedPerDay' => $this->engine->phaseFeedPerDay($P, $p), 'gain' => $g];
            }
            $types[] = [
                'index'  => $i,
                'active' => ! empty($t['active']),
                'ue'     => $u,
                'phases' => $phases,
                'gain'   => $gain,
            ];
        }

        return [
            'types'    => $types,
            'noItems'  => count($items) === 0,
            'noActive' => count(array_filter($P['types'], fn ($t) => ! empty($t['active']))) === 0,
        ];
    }
}
