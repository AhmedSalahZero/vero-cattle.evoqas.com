<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPurchasePlanService — the live figures of steps 1 and 2
//
//  What the Assumptions and Purchase Plan pages show next to what the
//  user types: the effective price of every month, the head bought and
//  what they cost (purchase + vaccination) by month, the totals of each
//  cattle type, and the weight of each opening group.
//
//  It is the purchase part of the herd forecast; the rest of the herd
//  (feeding, deaths, sales) is built in later phases from the same
//  rules. Money is added with bcmath and rounded to 2 decimals once.
//
//  📌 METHODOLOGY REFERENCE: MonthlyPriceWithYearlyGrowth (#61)
//     — "Purchase cost per month"
// ══════════════════════════════════════════════════════════════════

class FsPurchasePlanService
{
    private const SCALE = 6;

    public function __construct(private ?FsPriceService $prices = null)
    {
        $this->prices ??= new FsPriceService();
    }

    /**
     * @param  array  $P  the plan document (it is completed first, so a plan that lacks months still works)
     * @return array{
     *   months:string[], bought:float[], purch:float[], vacc:float[], cost:float[],
     *   totals:array{bought:float,purch:float,vacc:float,cost:float},
     *   factor:float, types:array[], open:array[]
     * }
     */
    public function calc(array $P): array
    {
        $P  = FsPlanModel::fill($P);
        $n  = (int) $P['n'];
        $ms = FsPlanModel::months($P['start'], $n);
        $px = $this->prices->forPlan($P);

        $scen   = $P['scen'] ?? 'base';
        $buyPct = (float) ($P['scenarios'][$scen]['buy'] ?? 0);
        $factor = sprintf('%.6F', 1 + $buyPct / 100);

        $bought = array_fill(0, $n, 0.0);
        $purch  = array_fill(0, $n, '0');
        $vacc   = array_fill(0, $n, '0');
        $types  = [];

        foreach ($P['types'] as $i => $t) {
            $name    = $t['name'];
            $heads   = [];
            $total   = 0.0;
            $counts  = FsPlanModel::cycleOf($t) > 0 && ! empty($t['active']);
            $w0      = sprintf('%.6F', (float) ($t['w0'] ?? 0));
            $vaccPer = sprintf('%.6F', (float) ($t['vacc'] ?? 0));

            foreach ($ms as $mi => $ym) {
                $h = (float) ($t['buys']['head'][$ym] ?? 0);
                $heads[] = $h;
                $total  += $h;
                if (! $counts || ! ($h > 0)) {
                    continue;
                }
                $hs         = sprintf('%.6F', $h);
                $price      = sprintf('%.6F', $px[$name]['buy'][$mi] ?? 0);
                $pc         = bcmul(bcmul(bcmul($hs, $w0, self::SCALE), $price, self::SCALE), $factor, self::SCALE);
                $purch[$mi] = bcadd($purch[$mi], $pc, self::SCALE);
                $vacc[$mi]  = bcadd($vacc[$mi], bcmul($hs, $vaccPer, self::SCALE), self::SCALE);
                $bought[$mi] += $h;
            }

            $types[] = [
                'index'     => $i,
                'name'      => $name,
                'active'    => ! empty($t['active']),
                'cycle'     => FsPlanModel::cycleOf($t),
                'head'      => $heads,
                'headTotal' => $total,
                'buyEff'    => array_map(fn ($v) => round($v, 4), array_slice($px[$name]['buy'] ?? [], 0, $n)),
                'sellEff'   => array_map(fn ($v) => round($v, 4), array_slice($px[$name]['sell'] ?? [], 0, $n)),
                'buyPpk'    => round($px[$name]['buy'][0] ?? 0, 4),
                'sellPpk'   => round($px[$name]['sell'][0] ?? 0, 4),
            ];
        }

        $open = [];
        foreach ($P['open'] as $j => $o) {
            $open[] = ['index' => $j, 'weight' => (float) $this->round2(bcmul(sprintf('%.6F', (float) ($o['head'] ?? 0)), sprintf('%.6F', (float) ($o['w'] ?? 0)), self::SCALE))];
        }

        $purchOut = array_map(fn ($v) => $this->round2($v), $purch);
        $vaccOut  = array_map(fn ($v) => $this->round2($v), $vacc);
        $cost     = [];
        foreach ($purch as $i => $v) {
            $cost[] = $this->round2(bcadd($v, $vacc[$i], self::SCALE));
        }
        $sumStr = fn (array $a) => array_reduce($a, fn ($c, $v) => bcadd($c, $v, self::SCALE), '0');

        return [
            'months' => $ms,
            'bought' => $bought,
            'purch'  => $purchOut,
            'vacc'   => $vaccOut,
            'cost'   => $cost,
            'totals' => [
                'bought' => array_sum($bought),
                'purch'  => $this->round2($sumStr($purch)),
                'vacc'   => $this->round2($sumStr($vacc)),
                'cost'   => $this->round2(bcadd($sumStr($purch), $sumStr($vacc), self::SCALE)),
            ],
            'factor' => (float) $factor,
            'types'  => $types,
            'open'   => $open,
        ];
    }

    /** A bcmath decimal string rounded half up to 2 decimals (money is never negative here). */
    private function round2(string $v): float
    {
        return (float) bcadd(bcadd($v, '0.005', 3), '0', 2);
    }
}
