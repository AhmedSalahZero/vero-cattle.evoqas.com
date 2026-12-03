<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsScenarioServiceTest — Financial Studies F6: Scenarios & Summary (step 13)
//
//  Business questions:
//   1  For eight plans (costs, loans, tax, a plan that never breaks even, a plan whose prices must rise, each scenario selected, no pen capacity, a short plan, an empty one),
//      do the three scenarios side by side, the sensitivity, the break-even price and the headline figures equal what the prototype gives?
//   2  Is Base exactly the statements of the study, and are Low and High really on the two sides of it?
//   3  Is the break-even price really the price at which net income is zero?
//   4  Is the sensitivity sorted by what matters most, and does moving a driver the right way give the right sign?
//   5  Does a plan that never sells, or never reaches break-even, say "not available" instead of a number?
//   6  Is the plan left unchanged by the calculation?
//
//  📌 METHODOLOGY REFERENCE: ScenarioComparison (#84), SensitivityOnNetIncome (#85), BreakEvenSalePrice (#86)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFinModel;
use App\Services\FsPlanModel;
use App\Services\FsScenarioService;
use App\Services\FsStatementsEngine;
use Tests\TestCase;

class FsScenarioServiceTest extends TestCase
{
    private static ?array $cases = null;
    private static array $memo = [];

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/sum.json')), true);
    }

    private function summary(array $c): array
    {
        return self::$memo[$c['name']] ??= (new FsScenarioService())->summary($c['plan'], $c['fin']);
    }

    private function near(float $e, float $a, string $at): void
    {
        $this->assertEqualsWithDelta($e, $a, max(0.011, abs($e) * 1e-7), "$at expected $e got $a");
    }

    private function find(array $rows, string $id): array
    {
        foreach ($rows as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        $this->fail("row $id missing");
    }

    public function test_the_scenario_table_matches_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->summary($c);
            $this->assertSame($c['sel'], $o['scen'], $c['name']);
            $this->assertSame(array_column($c['scenarios'], 'id'), array_column($o['scenarios'], 'id'), $c['name'] . ' row order');
            foreach ($c['scenarios'] as $row) {
                $got = $this->find($o['scenarios'], $row['id']);
                foreach (['low', 'base', 'high'] as $k) {
                    $this->near((float) $row[$k], (float) $got[$k], "{$c['name']} {$row['id']} $k");
                }
            }
        }
    }

    public function test_the_sensitivity_matches_the_prototype_in_the_same_order(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->summary($c);
            $this->assertSame(array_column($c['drivers'], 'id'), array_column($o['drivers'], 'id'), $c['name'] . ' driver order');
            foreach ($c['drivers'] as $i => $d) {
                $this->near((float) $d['up'], (float) $o['drivers'][$i]['up'], "{$c['name']} {$d['id']} up");
                $this->near((float) $d['dn'], (float) $o['drivers'][$i]['dn'], "{$c['name']} {$d['id']} down");
            }
        }
    }

    public function test_the_headline_figures_match_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $t = $this->summary($c)['tiles'];
            $e = $c['tiles'];
            foreach (['bought', 'sold', 'rev', 'ebitda', 'ni', 'minCash', 'peakNeed', 'peakHerd', 'capacity'] as $k) {
                $this->near((float) $e[$k], (float) $t[$k], "{$c['name']} $k");
            }
            $this->assertSame((int) $e['minIdx'], $t['minIdx'], $c['name'] . ' minIdx');
            $this->assertSame((int) $e['peakIdx'], $t['peakIdx'], $c['name'] . ' peakIdx');
            if ($e['sold'] > 0) {
                $this->assertEqualsWithDelta(round($e['gp'] / $e['sold']), $t['marginPerHead'], 1.0, $c['name'] . ' margin per head');
            } else {
                $this->assertNull($t['marginPerHead']);
            }
            if ($e['returnPct'] === null) {
                $this->assertNull($t['returnPct']);
            } else {
                $this->assertEqualsWithDelta($e['returnPct'], $t['returnPct'], 0.06, $c['name'] . ' return');
            }
            if ($e['be'] === null) {
                $this->assertNull($t['breakEven'], $c['name'] . ' break-even not reached');
            } else {
                $this->assertEqualsWithDelta($e['be'], $t['breakEven']['factor'], 1e-6, $c['name'] . ' break-even factor');
                if ($e['be'] <= 1) {
                    $this->assertEqualsWithDelta(round((1 - $e['be']) * 100), $t['breakEven']['fallPct'], 1.0, $c['name'] . ' prices can fall by');
                    $this->assertNull($t['breakEven']['risePct']);
                } else {
                    $this->assertEqualsWithDelta(round(($e['be'] - 1) * 100), $t['breakEven']['risePct'], 1.0, $c['name'] . ' prices must rise by');
                    $this->assertNull($t['breakEven']['fallPct']);
                }
                if ($e['avgP']) {
                    $this->assertEqualsWithDelta($e['bePrice'], $t['breakEven']['price'], 0.006 + 1e-6 * $e['bePrice'], $c['name'] . ' break-even price');
                }
            }
        }
    }

    public function test_base_is_the_statements_of_the_study_and_low_and_high_are_on_each_side(): void
    {
        $c = $this->cases()[0];
        $P = FsPlanModel::fill($c['plan']);
        $P['scen'] = 'base';
        $S = (new FsStatementsEngine())->run($P, $c['fin']);
        $o = (new FsScenarioService())->summary($P, $c['fin']);
        $this->near($S['tot']['ni'], $this->find($o['scenarios'], 'ni')['base'], 'base net income');
        $this->near($S['tot']['rev'], $o['tiles']['rev'], 'tile revenue');
        $this->near($S['peakNeed'], $o['tiles']['peakNeed'], 'peak funding need');
        $rev = $this->find($o['scenarios'], 'rev');
        $this->assertLessThan($rev['base'], $rev['low']);
        $this->assertGreaterThan($rev['base'], $rev['high']);
        $this->assertSame($S['IS']['rev'], $o['charts']['rev']);
        $this->assertSame($S['BS']['cash'], $o['charts']['cash']);
        $this->assertSame($S['need'], $o['charts']['need']);
    }

    public function test_the_break_even_price_gives_zero_net_income(): void
    {
        $c = $this->cases()[0];
        $svc = new FsScenarioService();
        $f = $svc->breakEvenFactor($c['plan'], $c['fin'], 'base');
        $this->assertNotNull($f);
        $P = FsPlanModel::fill($c['plan']);
        $herd = (new \App\Services\FsPlanEngine())->runRaw($P, 'base', ['sell' => $f]);
        $ni = (new FsStatementsEngine())->run($P, $c['fin'], $herd)['tot']['ni'];
        $this->assertEqualsWithDelta(0.0, (float) $ni, 5.0, 'net income at the break-even price');
    }

    public function test_the_sensitivity_is_sorted_and_signs_make_sense(): void
    {
        $o = $this->summary($this->cases()[0]);
        $big = array_map(fn ($d) => max(abs($d['up']), abs($d['dn'])), $o['drivers']);
        $sorted = $big;
        rsort($sorted);
        $this->assertSame($sorted, $big);
        $by = array_column($o['drivers'], null, 'id');
        $this->assertGreaterThan(0, $by['sell']['up']);       // dearer sales → more profit
        $this->assertLessThan(0, $by['sell']['dn']);
        $this->assertLessThan(0, $by['buy']['up']);           // dearer purchases → less profit
        $this->assertLessThan(0, $by['feed']['up']);
        $this->assertGreaterThan(0, $by['adg']['up']);        // faster gain → more profit
        $this->assertLessThan(0, $by['mort']['up']);          // more deaths → less profit
        $this->assertCount(5, $o['drivers']);
    }

    public function test_a_plan_that_never_breaks_even_or_never_sells_says_not_available(): void
    {
        $loss = collect($this->cases())->firstWhere('name', 'alwaysLoss');
        $this->assertNull($this->summary($loss)['tiles']['breakEven']);
        $empty = collect($this->cases())->firstWhere('name', 'empty');
        $o = $this->summary($empty);
        $this->assertIsArray($o['months']);
        $this->assertCount(8, $o['scenarios']);
    }

    public function test_pen_capacity_zero_means_no_percent(): void
    {
        $c = collect($this->cases())->firstWhere('name', 'highNoCapacity');
        $t = $this->summary($c)['tiles'];
        $this->assertNull($t['herdPct']);
        $with = $this->summary($this->cases()[0])['tiles'];
        $this->assertEqualsWithDelta(round($with['peakHerd'] / $with['capacity'] * 100), $with['herdPct'], 0.5);
    }

    public function test_the_documents_are_not_changed(): void
    {
        $c = $this->cases()[0];
        $P = $c['plan'];
        $F = $c['fin'];
        $copyP = unserialize(serialize($P));
        $copyF = unserialize(serialize($F));
        (new FsScenarioService())->summary($P, $F);
        $this->assertSame($copyP, $P);
        $this->assertSame($copyF, $F);
    }

    public function test_an_unknown_selected_scenario_falls_back_to_base(): void
    {
        $c = $this->cases()[0];
        $P = $c['plan'];
        $P['scen'] = 'nonsense';
        $this->assertSame('base', (new FsScenarioService())->summary($P, $c['fin'])['scen']);
    }
}
