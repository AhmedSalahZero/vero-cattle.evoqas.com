<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsScenarioService — step 13, Scenarios & Summary (phase F6)
//
//  Runs the whole plan again for Low, Base and High, and again with one driver moved at a time, and answers:
//    · the three scenarios side by side (revenue, gross profit, EBITDA, net income, cash, funding need, head sold)
//    · what moves net income most (sale price, purchase price, feed, daily gain: ±10%; mortality: ±1 point)
//    · the sale price per kg at which the plan makes zero net income (break-even)
//    · the headline figures of the selected scenario (tiles) and the two month charts
//  Every run is the same one that builds the statements: herd run (FsPlanEngine) → finance (FsFinanceEngine) → statements (FsStatementsEngine).
//  Money is added with bcmath (scale 10); ratios and head are ordinary decimals; money is rounded half up to 2 decimals only at the end.
//
//  📌 METHODOLOGY REFERENCE: ScenarioComparison (#84), SensitivityOnNetIncome (#85), BreakEvenSalePrice (#86)
// ══════════════════════════════════════════════════════════════════

class FsScenarioService
{
    private const SC = 10;
    public const KEYS = ['low', 'base', 'high'];
    /** the drivers moved one at a time: id, override key, factor for "up", factor for "down" */
    private const DRIVERS = [['sell', 'sell', 1.1, 0.9], ['buy', 'buy', 1.1, 0.9], ['feed', 'feed', 1.1, 0.9], ['adg', 'adg', 1.1, 0.9]];
    private const BISECT = 36;

    private FsPlanEngine $herd;
    private FsStatementsEngine $stm;

    public function __construct(?FsPlanEngine $herd = null, ?FsStatementsEngine $stm = null)
    {
        $this->herd = $herd ?? new FsPlanEngine();
        $this->stm  = $stm ?? new FsStatementsEngine(new FsFinanceEngine($this->herd));
    }

    private static function r2(string|float $v): float
    {
        return FsPlanEngine::r2(is_string($v) ? $v : sprintf('%.10F', $v));
    }

    /** one whole run (herd → finance → statements) for a scenario key and driver changes */
    private function runWith(array $P, array $F, string $key, array $ovr = [], ?array &$herd = null): array
    {
        $herd = $this->herd->runRaw($P, $key, $ovr);

        return $this->stm->run($P, $F, $herd);
    }

    /** net income of the selected scenario with every sale price moved by the factor s (whole plan) */
    private function niAt(array $P, array $F, string $key, float $s): float
    {
        return (float) $this->runWith($P, $F, $key, ['sell' => $s])['tot']['ni'];
    }

    /**
     * 📌 BreakEvenSalePrice (#86): the factor on every sale price at which net income is zero, or null when it is not reached in the range tested.
     */
    public function breakEvenFactor(array $P, array $F, string $key): ?float
    {
        $f = fn (float $s): float => $this->niAt($P, $F, $key, $s);
        if ($f(1.0) >= 0) {
            $lo = 0.2;
            $hi = 1.0;
            if ($f($lo) > 0) {
                return null;
            }
        } else {
            $lo = 1.0;
            $hi = 2.5;
            if ($f($hi) < 0) {
                return null;
            }
        }
        $neg = $f($lo) < 0;
        for ($k = 0; $k < self::BISECT; $k++) {
            $m = ($lo + $hi) / 2;
            if (($f($m) < 0) === $neg) {
                $lo = $m;
            } else {
                $hi = $m;
            }
        }

        return ($lo + $hi) / 2;
    }

    /**
     * @return array the page's figures: months, tiles, charts, the scenario table, the sensitivity table
     */
    public function summary(array $P, array $F): array
    {
        $P = FsPlanModel::fill($P);
        $F = FsFinModel::fill($F);
        $sel = in_array($P['scen'] ?? 'base', self::KEYS, true) ? $P['scen'] : 'base';

        // 📌 ScenarioComparison (#84): the whole plan under each scenario
        $runs = [];
        $selHerd = null;
        foreach (self::KEYS as $k) {
            $h = null;
            $runs[$k] = $this->runWith($P, $F, $k, [], $h);
            if ($k === $sel) {
                $selHerd = $h;
            }
        }
        $X = $runs[$sel];
        $T = $X['tot'];
        $N = (int) $X['N'];
        $base = (string) sprintf('%.10F', $T['ni']);

        // sold batches: kilograms sold, gross profit and cost of what was sold
        $kg = '0';
        $gpB = '0';
        $costB = '0';
        foreach ($selHerd['batches'] as $b) {
            if ($b['saleMi'] === null) {
                continue;
            }
            $kg = bcadd($kg, bcmul(sprintf('%.10F', $b['soldHead']), sprintf('%.10F', $b['saleW']), self::SC), self::SC);
            $cg = bcadd((string) $b['cogs'], (string) $b['mloss'], self::SC);
            $gpB = bcadd($gpB, bcsub((string) $b['revenue'], $cg, self::SC), self::SC);
            $costB = bcadd($costB, $cg, self::SC);
        }
        $rev = sprintf('%.10F', $T['rev']);
        $avgP = bccomp($kg, '0', self::SC) > 0 ? (float) bcdiv($rev, $kg, self::SC) : null;

        // 📌 BreakEvenSalePrice (#86)
        $be = $this->breakEvenFactor($P, $F, $sel);

        // 📌 SensitivityOnNetIncome (#85): one driver at a time on the selected scenario
        $drivers = [];
        foreach (self::DRIVERS as [$id, $ok, $up, $dn]) {
            $u = $this->runWith($P, $F, $sel, [$ok => $up])['tot']['ni'];
            $d = $this->runWith($P, $F, $sel, [$ok => $dn])['tot']['ni'];
            $drivers[] = ['id' => $id, 'up' => self::r2(bcsub(sprintf('%.10F', $u), $base, self::SC)), 'dn' => self::r2(bcsub(sprintf('%.10F', $d), $base, self::SC))];
        }
        $mu = $this->runWith($P, $F, $sel, ['mort' => 1])['tot']['ni'];
        $md = $this->runWith($P, $F, $sel, ['mort' => -1])['tot']['ni'];
        $drivers[] = ['id' => 'mort', 'up' => self::r2(bcsub(sprintf('%.10F', $mu), $base, self::SC)), 'dn' => self::r2(bcsub(sprintf('%.10F', $md), $base, self::SC))];
        usort($drivers, fn ($a, $b) => max(abs($b['up']), abs($b['dn'])) <=> max(abs($a['up']), abs($a['dn'])));

        // the three scenarios side by side
        $pick = [
            'rev' => fn ($x) => $x['tot']['rev'], 'gp' => fn ($x) => $x['tot']['gp'], 'ebitda' => fn ($x) => $x['tot']['ebitda'], 'ni' => fn ($x) => $x['tot']['ni'],
            'closeCash' => fn ($x) => $x['BS']['cash'][$x['N'] - 1] ?? 0.0, 'minCash' => fn ($x) => $x['minCash'], 'peakNeed' => fn ($x) => $x['peakNeed'], 'sold' => fn ($x) => $x['tot']['sold'],
        ];
        $scenarios = [];
        foreach ($pick as $id => $fn) {
            $row = ['id' => $id];
            foreach (self::KEYS as $k) {
                $row[$k] = (float) $fn($runs[$k]);
            }
            $scenarios[] = $row;
        }

        // the headline tiles
        $cap = (float) ($P['capacity'] ?? 0);
        $peakHerd = max(array_merge([0.0], array_map('floatval', $selHerd['close'])));
        $sold = (float) $T['sold'];
        $tiles = [
            'bought' => (float) $T['bought'],
            'sold' => $sold,
            'rev' => (float) $T['rev'],
            'marginPerHead' => $sold > 0 ? round((float) $T['gp'] / $sold, 0) : null,
            'ebitda' => (float) $T['ebitda'],
            'ebitdaPct' => (float) $T['rev'] != 0.0 ? round((float) $T['ebitda'] / (float) $T['rev'] * 100, 0) : null,
            'ni' => (float) $T['ni'],
            'minCash' => (float) $X['minCash'], 'minIdx' => (int) $X['minIdx'],
            'peakNeed' => (float) $X['peakNeed'], 'peakIdx' => (int) $X['peakIdx'],
            'returnPct' => bccomp($costB, '0', self::SC) !== 0 ? round((float) bcdiv(bcmul($gpB, '100', self::SC), $costB, self::SC), 1) : null,
            'peakHerd' => $peakHerd, 'capacity' => $cap,
            'herdPct' => $cap > 0 ? round($peakHerd / $cap * 100, 0) : null,
            'breakEven' => ($be !== null && $avgP !== null) ? [
                'price' => round($avgP * $be, 2), 'factor' => $be,
                'fallPct' => $be <= 1 ? round((1 - $be) * 100, 0) : null, 'risePct' => $be > 1 ? round(($be - 1) * 100, 0) : null,
            ] : null,
        ];

        return [
            'scen' => $sel, 'months' => $X['ms'], 'tiles' => $tiles,
            'charts' => ['rev' => $X['IS']['rev'], 'ebitda' => $X['IS']['ebitda'], 'ni' => $X['IS']['ni'], 'cash' => $X['BS']['cash'], 'need' => $X['need']],
            'scenarios' => $scenarios, 'drivers' => $drivers,
        ];
    }
}
