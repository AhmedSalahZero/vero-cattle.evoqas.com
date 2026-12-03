<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFlowSalesServiceTest — Financial Studies F3: Herd Flow and Sales & Cost of Sales
//
//  Business questions:
//   1  For five plans, does every figure of the Herd Flow page (tiles, month table, table by cattle type,
//      notes) equal what the prototype shows?
//   2  Does every figure of the Sales page (tiles, month table with totals, results by batch, the three
//      scenarios side by side) equal what the prototype shows?
//   3  Small plans whose answer is worked out by hand: pen capacity, died share, average sale weight,
//      gross margin, batches sold after the plan, no revenue, no opening herd.
//   4  Money is added exactly and the plan is not changed.
//
//  📌 METHODOLOGY REFERENCE: HerdFlowSummary (#73), SalesAndCostOfSalesSummary (#74)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFlowSalesService;
use App\Services\FsPlanModel;
use Tests\TestCase;

class FsFlowSalesServiceTest extends TestCase
{
    private static ?array $cases = null;

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/engine.json')), true);
    }

    private function near($exp, $act, string $path, float $abs = 0.011): void
    {
        if ($exp === null || $exp === 'n/a' || $exp === '') {
            $this->assertTrue($act === null || $act === '', "$path expected nothing, got " . json_encode($act));

            return;
        }
        $this->assertNotNull($act, "$path expected $exp");
        $this->assertEqualsWithDelta((float) $exp, (float) $act, max($abs, abs((float) $exp) * 1e-6), "$path expected $exp got $act");
    }

    private function rowsNear(array $exp, array $act, array $map, string $at, float $abs = 0.011): void
    {
        $this->assertCount(count($exp), $act, "$at rows");
        foreach ($exp as $i => $e) {
            foreach ($map as $v8 => $mine) {
                $this->near($e[$v8], $act[$i][$mine], "$at.$i.$v8", $abs);
            }
        }
    }

    private function plan(array $type = [], array $over = []): array
    {
        $t = array_replace_recursive([
            'name' => 'A', 'active' => true, 'w0' => 100, 'buyPpk' => 10, 'sellPpk' => 20, 'vacc' => 0, 'med' => 0, 'mort' => 0, 'bh' => 0, '_pm' => 1,
            'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => []]], 'pbase' => [],
            'buys' => ['head' => ['2027-01' => 10], 'w' => [], 'ppk' => ['2027-01' => 10]], 'sells' => ['ppk' => ['2027-01' => 20]],
        ], $type);

        return FsPlanModel::fill($over + [
            'start' => '2027-01', 'n' => 6, 'scen' => 'base', 'capacity' => 0, 'custDays' => 0, 'suppDays' => 0,
            'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0], 'feed' => ['nid' => 2, 'items' => [], 'cleared' => true],
            'scenarios' => ['low' => ['sell' => -10, 'buy' => 5, 'feed' => 10, 'adg' => -8, 'mort' => 1], 'base' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => 0, 'mort' => 0], 'high' => ['sell' => 10, 'buy' => -3, 'feed' => -5, 'adg' => 5, 'mort' => -0.5]],
            'types' => [$t], 'open' => [],
        ]);
    }

    // ── 1 Herd Flow equals the prototype ─────────────────────────
    public function test_the_herd_flow_page_equals_the_prototype_for_every_plan(): void
    {
        $svc = new FsFlowSalesService();
        foreach ($this->cases() as $c) {
            $exp = $c['flow'];
            $act = $svc->calc($c['plan'], ['flow'])['flow'];
            $at  = "{$c['name']}.flow";
            $tiles = array_column($exp['tiles'], 'v', 'l');
            $this->near($tiles['Head bought'], $act['tiles']['bought'], "$at.bought", 1e-6);
            $this->near($tiles['Head sold'], $act['tiles']['sold'], "$at.sold", 1e-6);
            $this->near($tiles['Head died'], $act['tiles']['died'], "$at.died", 1e-6);
            $this->near($tiles['Peak on the farm'], $act['tiles']['peak'], "$at.peak", 1e-6);
            $this->near($tiles['Average on the farm'], $act['tiles']['avg'], "$at.avg", 1e-6);
            if (isset($tiles['Months above capacity'])) {
                $this->assertSame((int) $tiles['Months above capacity'], $act['tiles']['over'], "$at.over");
            } else {
                $this->assertSame(0, $act['tiles']['over'], "$at.noCapacityTile");
            }
            $this->rowsNear($exp['tables'][0]['rows'], $act['rows'], ['open' => 'open', 'bought' => 'bought', 'died' => 'died', 'sold' => 'sold', 'close' => 'close', 'use' => 'use'], "$at.month", 1e-6);
            foreach (['bought', 'died', 'sold'] as $k) {
                $this->near($exp['tables'][0]['total'][$k], $act['totals'][$k], "$at.total.$k", 1e-6);
            }
            $this->rowsNear($exp['tables'][1]['rows'], $act['byType'], ['bought' => 'bought', 'sold' => 'sold', 'sw' => 'saleW', 'D' => 'cycle'], "$at.type", 1e-6);
            foreach ($exp['tables'][1]['rows'] as $i => $r) {
                $this->assertSame($r['g'], $act['byType'][$i]['name'], "$at.type$i name");
            }
            $this->assertSame(count(array_keys($exp['notes'], '', true)) === 2, $act['notes']['noOpen'], "$at.noOpen");   // the prototype shows the no-opening-herd note plus its general note
            $this->assertSame(in_array('bad', $exp['notes'], true), $act['notes']['over'] > 0, "$at.overNote");
        }
    }

    public function test_the_peak_month_is_the_first_month_with_the_most_head(): void
    {
        foreach ($this->cases() as $c) {
            $a = (new FsFlowSalesService())->calc($c['plan'], ['flow'])['flow'];
            $close = array_column($a['rows'], 'close');
            $this->assertSame($a['months'][array_search(max($close), $close, true)], $a['tiles']['peakYm'], $c['name']);
        }
    }

    // ── 2 Sales equals the prototype ─────────────────────────────
    public function test_the_sales_page_equals_the_prototype_for_every_plan(): void
    {
        $svc = new FsFlowSalesService();
        foreach ($this->cases() as $c) {
            $exp = $c['sales'];
            $act = $svc->calc($c['plan'], ['sales'])['sales'];
            $at  = "{$c['name']}.sales";
            $tiles = array_column($exp['tiles'], 'v', 'l');
            $this->near($tiles['Revenue'], $act['tiles']['revenue'], "$at.rev");
            $this->near($tiles['Cost of sales'], $act['tiles']['cogs'], "$at.cogs");
            $this->near($tiles['Mortality loss'], $act['tiles']['mloss'], "$at.ml");
            $this->near($tiles['Gross profit'], $act['tiles']['gp'], "$at.gp");
            $this->near($tiles['Gross margin'], $act['tiles']['gm'], "$at.gm", 1e-6);
            $this->near($tiles['Margin per head sold'], $act['tiles']['mph'], "$at.mph", 0.02);
            $this->near($tiles['Peak funding need of the herd'], $act['tiles']['peakNeed'], "$at.peak");
            $map = ['rev' => 'rev', 'cogs' => 'cogs', 'ml' => 'ml', 'gp' => 'gp', 'gm' => 'gm', 'buy' => 'buy', 'fbuy' => 'fbuy', 'feed' => 'feed', 'med' => 'med', 'inv' => 'inv', 'net' => 'net', 'cum' => 'cum'];
            $this->rowsNear($exp['tables'][0]['rows'], $act['rows'], $map, "$at.month", 0.021);
            foreach (['rev', 'cogs', 'ml', 'gp', 'gm', 'buy', 'fbuy', 'feed', 'med', 'net'] as $k) {
                $this->near($exp['tables'][0]['total'][$k], $act['totals'][$k], "$at.total.$k", 0.3);
            }
            $this->rowsNear($exp['tables'][1]['rows'], $act['batches'], ['head' => 'head', 'w0' => 'w0', 'D' => 'cycle', 'sh' => 'soldHead', 'sw' => 'saleW', 'cph' => 'costPerHead', 'rev' => 'rev', 'gp' => 'gp', 'mph' => 'mph'], "$at.batch", 0.03);
            foreach ($exp['tables'][1]['rows'] as $i => $r) {
                $this->assertSame($r['type'], $act['batches'][$i]['type'], "$at.batch$i type");
                $this->assertSame($r['from'] === 'Opening herd', $act['batches'][$i]['opening'], "$at.batch$i opening");
                $this->assertSame($r['soldIn'] === 'After the plan', $act['batches'][$i]['soldYm'] === null, "$at.batch$i sold");
            }
            $this->rowsNear($exp['tables'][2]['rows'], $act['scenarios'], ['rev' => 'rev', 'cogs' => 'cogs', 'ml' => 'ml', 'gp' => 'gp', 'gm' => 'gm', 'sold' => 'sold', 'peak' => 'peak'], "$at.scen", 0.011);
            foreach ($exp['tables'][2]['rows'] as $i => $r) {
                $this->assertSame(str_contains($r['g'], '(selected)'), $act['scenarios'][$i]['selected'], "$at.scen$i selected");
                $this->assertSame($r['at'] === '' ? null : true, $act['scenarios'][$i]['peakYm'] === null ? null : true, "$at.scen$i at");
            }
            $this->assertSame(['low', 'base', 'high'], array_column($act['scenarios'], 'key'));
        }
    }

    // ── 3 hand-checkable ─────────────────────────────────────────
    public function test_pen_use_and_months_above_capacity(): void
    {
        $F = (new FsFlowSalesService())->calc($this->plan([], ['capacity' => 8]), ['flow'])['flow'];
        $this->assertEquals([10.0, 10.0, 0, 0, 0, 0], array_column($F['rows'], 'close'));
        $this->assertEquals(125.0, $F['rows'][0]['use']);
        $this->assertSame(2, $F['tiles']['over']);
        $this->assertSame(2, $F['notes']['over']);
        $this->assertEquals(10.0, $F['tiles']['peak']);
        $this->assertSame('2027-01', $F['tiles']['peakYm']);                                  // the first of the two equal months
        $this->assertEqualsWithDelta(20 / 6, $F['tiles']['avg'], 1e-9);
        $G = (new FsFlowSalesService())->calc($this->plan(), ['flow'])['flow'];
        $this->assertNull($G['rows'][0]['use']);
        $this->assertSame(0, $G['tiles']['over']);
    }

    public function test_died_share_counts_the_opening_herd_and_the_type_table(): void
    {
        $P = $this->plan(['mort' => 10], ['open' => [['type' => 'A', 'head' => 10, 'w' => 150, 'fed' => 1, 'cost' => 1000]]]);
        $F = (new FsFlowSalesService())->calc($P, ['flow'])['flow'];
        // 10% over the cycle, all in the last month: 1 of the 10 bought; the opening group (1 of 2 months fed) loses 0.5 of its 10 head
        $this->assertEqualsWithDelta(1.5, $F['tiles']['died'], 1e-9);
        $this->assertEqualsWithDelta(7.5, $F['tiles']['diedPct'], 1e-9);                       // 1.5 of the 20 head handled
        $this->assertFalse($F['notes']['noOpen']);
        $this->assertSame([['name' => 'A', 'cycle' => 2, 'bought' => 10.0, 'sold' => 18.5, 'saleW' => (float) $F['byType'][0]['saleW']]], $F['byType']);
        $this->assertEqualsWithDelta((180 + 160) / 2, $F['byType'][0]['saleW'], 1e-6);        // opening group 150 kg + 1 month of gain, bought group 100 kg + 2 months, mean
    }

    public function test_a_type_with_nothing_bought_or_sold_is_left_out_and_a_batch_after_the_plan_is_not_sold(): void
    {
        $P = $this->plan([], ['n' => 2]);
        $P['types'][] = array_replace($P['types'][0], ['name' => 'B', 'buys' => ['head' => [], 'w' => [], 'ppk' => []]]);
        $F = (new FsFlowSalesService())->calc($P, ['flow'])['flow'];
        $this->assertSame(['A'], array_column($F['byType'], 'name'));
        $this->assertEquals(0.0, $F['byType'][0]['sold']);
        $this->assertNull($F['byType'][0]['saleW']);                                           // nothing sold: no average weight, not 0
    }

    public function test_gross_profit_margin_and_margin_per_head(): void
    {
        // 10 head x 100 kg x 10 = 10,000 bought; sold at 160 kg x 20 = 32,000; no feed, no medicine
        $S = (new FsFlowSalesService())->calc($this->plan(), ['sales'])['sales'];
        $this->assertEquals(32000.0, $S['tiles']['revenue']);
        $this->assertEquals(10000.0, $S['tiles']['cogs']);
        $this->assertEquals(22000.0, $S['tiles']['gp']);
        $this->assertEqualsWithDelta(68.75, $S['tiles']['gm'], 1e-9);
        $this->assertEquals(2200.0, $S['tiles']['mph']);
        $this->assertEquals(22000.0, $S['batches'][0]['gp']);
        $this->assertEquals(2200.0, $S['batches'][0]['mph']);
        $this->assertSame('2027-01', $S['batches'][0]['fromYm']);
        $this->assertSame('2027-03', $S['batches'][0]['soldYm']);
        $this->assertEquals(10000.0, $S['totals']['buy']);
        $this->assertEquals(10000.0, $S['rows'][0]['buy']);
        $this->assertEquals(22000.0, $S['rows'][2]['gp']);
        $this->assertEqualsWithDelta(68.75, $S['rows'][2]['gm'], 1e-9);
        $this->assertNull($S['rows'][0]['gm']);                                                // no revenue that month
        $this->assertEquals(10000.0, $S['tiles']['peakNeed']);
        $this->assertSame('2027-01', $S['tiles']['peakYm']);
        $this->assertTrue($S['notes']['noOpen']);
    }

    public function test_no_revenue_no_margin_no_peak(): void
    {
        $P = $this->plan(['buys' => ['head' => ['2027-01' => 0]]]);
        $S = (new FsFlowSalesService())->calc($P, ['sales'])['sales'];
        $this->assertNull($S['tiles']['gm']);
        $this->assertNull($S['tiles']['mph']);
        $this->assertNull($S['tiles']['peakYm']);
        $this->assertEquals(0.0, $S['tiles']['peakNeed']);
        $this->assertSame([], $S['batches']);
    }

    public function test_a_batch_sold_after_the_plan_has_no_result(): void
    {
        $S = (new FsFlowSalesService())->calc($this->plan([], ['n' => 2]), ['sales'])['sales'];
        $b = $S['batches'][0];
        $this->assertNull($b['soldYm']);
        foreach (['soldHead', 'saleW', 'costPerHead', 'rev', 'gp', 'mph'] as $k) {
            $this->assertNull($b[$k], $k);
        }
        $this->assertEquals(10.0, $b['head']);
    }

    public function test_batches_are_listed_by_start_month_with_opening_groups_first(): void
    {
        $P = $this->plan(['buys' => ['head' => ['2027-01' => 5, '2027-03' => 5], 'w' => [], 'ppk' => ['2027-01' => 10]]], ['open' => [['type' => 'A', 'head' => 4, 'w' => 200, 'fed' => 1, 'cost' => 5000]]]);
        $S = (new FsFlowSalesService())->calc($P, ['sales'])['sales'];
        $this->assertSame([true, false, false], array_column($S['batches'], 'opening'));
        $this->assertSame([null, '2027-01', '2027-03'], array_column($S['batches'], 'fromYm'));
        $this->assertFalse($S['notes']['noOpen']);
    }

    public function test_the_three_scenarios_are_in_the_same_order_and_the_selected_one_is_marked(): void
    {
        $S = (new FsFlowSalesService())->calc($this->plan([], ['scen' => 'high']), ['sales'])['sales'];
        $this->assertSame([false, false, true], array_column($S['scenarios'], 'selected'));
        $this->assertEquals(10000.0 * 0.97, $S['scenarios'][2]['cogs']);                       // the high scenario buys 3% cheaper
        $this->assertEquals(10395.0, $S['scenarios'][0]['cogs']);                              // the low one buys 5% dearer (10,500) and loses 1% of the head (105 shown as mortality loss)
        $this->assertEquals(105.0, $S['scenarios'][0]['ml']);
        $this->assertEquals($S['tiles']['revenue'], $S['scenarios'][2]['rev']);                // the selected scenario is the page's own
    }

    // ── 4 exactness and purity ───────────────────────────────────
    public function test_money_stays_exact_to_the_cent_and_the_plan_is_untouched(): void
    {
        $P = $this->plan(['w0' => 333, 'mort' => 3, 'vacc' => 33.33]);
        $copy = $P;
        $S = (new FsFlowSalesService())->calc($P, ['sales'])['sales'];
        foreach ($S['rows'] as $r) {
            foreach (['rev', 'cogs', 'gp', 'buy', 'net', 'cum'] as $k) {
                $this->assertEquals(round($r[$k], 2), $r[$k], $k);
            }
        }
        $this->assertEqualsWithDelta(array_sum(array_column($S['rows'], 'gp')), $S['totals']['gp'], 0.06);
        $this->assertSame(json_encode($copy), json_encode($P));
    }

    public function test_only_the_parts_asked_for_are_returned(): void
    {
        $svc = new FsFlowSalesService();
        $this->assertSame(['flow'], array_keys($svc->calc($this->plan(), ['flow'])));
        $this->assertSame(['sales'], array_keys($svc->calc($this->plan(), ['sales'])));
        $this->assertSame(['flow', 'sales'], array_keys($svc->calc($this->plan())));
        $this->assertSame([], $svc->calc($this->plan(), []));
    }
}
