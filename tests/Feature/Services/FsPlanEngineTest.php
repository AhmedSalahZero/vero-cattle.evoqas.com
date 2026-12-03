<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPlanEngineTest — Financial Studies F2: the herd forecast and the feed stock
//
//  Business questions:
//   1  For five plans (the seeded sample with an opening herd, two feed items with minimum purchase
//      and coverage and other mortality timings, no feed item, an item with no price, a short plan),
//      and for all three scenarios, does every month of the herd, the feed stock, the costs, the
//      sales and the herd cash equal what the prototype's own planRun gives?
//   2  Does each batch end with the same head, weight, cost and revenue?
//   3  Do the per-head figures (cost, revenue, margin of one head over a cycle) equal the prototype's?
//   4  Are the rules (mortality timing, coverage, minimum purchase, average cost) right on small
//      plans whose answer can be checked by hand?
//   5  Is money exact (no float drift) and is a result unchanged when the same plan is run twice?
//
//  📌 METHODOLOGY REFERENCE: HerdBatchForecast (#60), MortalityTiming (#62),
//     FeedStockCoveragePurchasing (#63), UnitEconomicsPerHead (#72)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsPlanEngine;
use App\Services\FsPlanModel;
use Tests\TestCase;

class FsPlanEngineTest extends TestCase
{
    private FsPlanEngine $eng;
    private static ?array $cases = null;

    private const MONEY = ['cPur', 'cFeed', 'cMed', 'revenue', 'cogs', 'mloss', 'purch', 'vacc', 'feed', 'med', 'inv', 'gp', 'cost', 'cashIn', 'cashOut', 'net', 'cum', 'feedPurch', 'feedStock'];
    private const PHYS  = ['headDays', 'open', 'bought', 'died', 'sold', 'close'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->eng = new FsPlanEngine();
    }

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/engine.json')), true);
    }

    private function near($exp, $act, string $path, float $abs): void
    {
        if (is_array($exp)) {
            $this->assertIsArray($act, $path);
            $this->assertCount(count($exp), $act, "$path length");
            foreach ($exp as $k => $v) {
                $this->near($v, $act[$k], "$path.$k", $abs);
            }

            return;
        }
        if ($exp === null) {
            $this->assertNull($act, $path);

            return;
        }
        $this->assertEqualsWithDelta((float) $exp, (float) $act, max($abs, abs((float) $exp) * 1e-9), "$path expected $exp got $act");
    }

    // ── 1 the whole run equals the prototype's ───────────────────
    public function test_every_month_of_every_plan_and_scenario_equals_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            foreach (['low', 'base', 'high'] as $scen) {
                $exp = $c['runs'][$scen];
                $act = $this->eng->run($c['plan'], $scen);
                $at  = "{$c['name']}/$scen";
                foreach (self::MONEY as $k) {
                    $this->near($exp[$k], $act[$k], "$at.$k", 0.011);
                }
                foreach (self::PHYS as $k) {
                    $this->near($exp[$k], $act[$k], "$at.$k", 1e-6);
                }
                foreach (['openHead'] as $k) {
                    $this->near($exp[$k], $act[$k], "$at.$k", 1e-6);
                }
                foreach (['openCost', 'feedOpenStock', 'peakNeed'] as $k) {
                    $this->near($exp[$k], $act[$k], "$at.$k", 0.011);
                }
                $this->assertSame($exp['peakIdx'], $act['peakIdx'], "$at.peakIdx");
                foreach (['revenue', 'cogs', 'mloss', 'gp', 'cost'] as $k) {
                    $this->near($exp['tot'][$k], $act['tot'][$k], "$at.tot.$k", 0.05);
                }
                foreach (['bought', 'sold', 'died'] as $k) {
                    $this->near($exp['tot'][$k], $act['tot'][$k], "$at.tot.$k", 1e-6);
                }
            }
        }
    }

    // ── 2 batches ────────────────────────────────────────────────
    public function test_every_batch_ends_with_the_prototypes_head_weight_cost_and_revenue(): void
    {
        foreach ($this->cases() as $c) {
            $exp = $c['runs']['base']['batches'];
            $act = $this->eng->run($c['plan'], 'base')['batches'];
            $this->assertCount(count($exp), $act, $c['name']);
            foreach ($exp as $i => $b) {
                $a = $act[$i];
                $at = "{$c['name']}.batch$i";
                $this->assertSame($b['type'], $a['type'], $at);
                $this->assertSame((bool) $b['opening'], $a['opening'], $at);
                $this->assertSame($b['saleMi'], $a['saleMi'], "$at.saleMi");
                foreach (['head0', 'w0', 'D', 'soldHead', 'saleW', 'died'] as $k) {
                    $this->near($b[$k], $a[$k], "$at.$k", 1e-6);
                }
                foreach (['revenue', 'cogs', 'mloss', 'feedC', 'medC', 'purchC', 'vaccC', 'costPerHead'] as $k) {
                    $this->near($b[$k], $a[$k], "$at.$k", 0.011);
                }
            }
        }
    }

    public function test_the_feed_stock_of_every_item_equals_the_prototypes(): void
    {
        foreach ($this->cases() as $c) {
            $exp = $c['runs']['base']['stock']['items'];
            $act = $this->eng->run($c['plan'], 'base')['stock']['items'];
            $this->assertCount(count($exp), $act, $c['name']);
            foreach ($exp as $i => $A) {
                foreach (['openQty', 'purchQty', 'cons', 'closeQty', 'price', 'minUsed'] as $k) {
                    $this->near($A[$k], $act[$i][$k], "{$c['name']}.item$i.$k", 1e-6);
                }
                foreach (['wac', 'purchCost', 'consCost', 'closeVal'] as $k) {
                    $this->near($A[$k], $act[$i][$k], "{$c['name']}.item$i.$k", 0.011);
                }
                foreach ($A['cover'] as $m => $v) {
                    $v === null ? $this->assertNull($act[$i]['cover'][$m]) : $this->near($v, $act[$i]['cover'][$m], "{$c['name']}.item$i.cover$m", 1e-6);
                }
            }
        }
    }

    // ── 3 one head over a cycle, and the live phase figures ──────
    public function test_unit_economics_and_feed_cost_per_day_equal_the_prototypes(): void
    {
        foreach ($this->cases() as $c) {
            foreach ($c['plan']['types'] as $i => $t) {
                $u = $this->eng->unitEcon($c['plan'], $t, (float) $t['w0']);
                $e = $c['ue'][$i];
                if ($e === null) {
                    $this->assertNull($u, "{$c['name']}.type$i");
                    continue;
                }
                foreach (['D', 'saleW', 'sold'] as $k) {
                    $this->near($e[$k], $u[$k], "{$c['name']}.ue$i.$k", 1e-6);
                }
                foreach (['cost', 'rev', 'margin', 'perSold', 'perMonth', 'buyCost', 'feedCost', 'medCost'] as $k) {
                    $this->near($e[$k], $u[$k], "{$c['name']}.ue$i.$k", 0.011);
                }
                foreach ($t['phases'] as $j => $p) {
                    $this->near($c['fd'][$i][$j], $this->eng->phaseFeedPerDay($c['plan'], $p), "{$c['name']}.fd$i.$j", 0.011);
                }
            }
        }
    }

    public function test_a_type_without_a_feeding_phase_has_no_unit_economics(): void
    {
        $P = $this->cases()[2]['plan'];
        $this->assertNull($this->eng->unitEcon($P, $P['types'][2], 100.0));
    }

    // ── 4 hand-checkable plans ───────────────────────────────────
    private function small(array $type = [], array $over = []): array
    {
        $t = array_replace_recursive([
            'name' => 'A', 'active' => true, 'w0' => 100, 'buyPpk' => 10, 'sellPpk' => 20, 'vacc' => 0, 'med' => 0, 'mort' => 0, 'bh' => 0, '_pm' => 1,
            'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => ['f1' => 10]]], 'pbase' => [],
            'buys' => ['head' => ['2027-01' => 10], 'w' => [], 'ppk' => ['2027-01' => 10]], 'sells' => ['ppk' => ['2027-01' => 20]],
        ], $type);

        return FsPlanModel::fill($over + [
            'start' => '2027-01', 'n' => 6, 'scen' => 'base', 'capacity' => 0, 'custDays' => 0, 'suppDays' => 0,
            'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0],
            'feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'kg', 'rUom' => 'kg', 'conv' => 1, 'openQty' => 0, 'openValue' => 0, 'cover' => 0, 'moq' => 0, 'prices' => ['2027-01' => 2]]]],
            'scenarios' => ['low' => ['sell' => -10, 'buy' => 5, 'feed' => 10, 'adg' => -8, 'mort' => 1], 'base' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => 0, 'mort' => 0], 'high' => ['sell' => 10, 'buy' => -3, 'feed' => -5, 'adg' => 5, 'mort' => -0.5]],
            'types' => [$t], 'open' => [],
        ]);
    }

    public function test_a_simple_batch_by_hand(): void
    {
        // 10 head x 100 kg x 10 = 10,000 bought in Jan. 2 months x 10 head x 10 kg x 30 days x 2 EGP = 12,000 feed.
        // gain 1 kg x 30 days x 2 months = 60 kg, so 160 kg x 10 head x 20 = 32,000 revenue in March.
        $R = $this->eng->run($this->small());
        $this->assertEquals(10000.0, $R['purch'][0]);
        $this->assertEquals([10.0, 0, 0, 0, 0, 0], $R['bought']);
        $this->assertEquals(6000.0, $R['feed'][0]);
        $this->assertEquals(6000.0, $R['feed'][1]);
        $this->assertEquals(32000.0, $R['revenue'][2]);
        $this->assertEquals(22000.0, $R['cogs'][2]);                                          // 10,000 bought + 12,000 feed
        $this->assertEquals(10000.0, $R['gp'][2]);
        $this->assertEquals([10.0, 10.0, 0, 0, 0, 0], $R['close']);
        $this->assertEquals([0, 0, 10.0, 0, 0, 0], $R['sold']);
    }

    public function test_the_three_mortality_timings(): void
    {
        foreach (['last' => [0, 1.0], 'even' => [0.5, 0.5], 'early' => [0.5, 0.5]] as $when => $exp) {
            $R = $this->eng->run($this->small(['mort' => 10, 'mortWhen' => $when, 'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => ['f1' => 0]]]]));
            $this->assertEqualsWithDelta($exp[0], $R['died'][0], 1e-9, $when);
            $this->assertEqualsWithDelta($exp[1], $R['died'][1], 1e-9, $when);
            $this->assertEqualsWithDelta(9.0, $R['sold'][2], 1e-9, $when);
        }
        $R = $this->eng->run($this->small(['mort' => 12, 'mortWhen' => 'early', 'phases' => [['m' => 4, 'adg' => 1.0, 'ration' => ['f1' => 0]]]]));
        $this->assertEqualsWithDelta([0.6, 0.2, 0.2, 0.2], array_slice($R['died'], 0, 4), 1e-9);   // half in the first month, the rest spread
    }

    public function test_the_scenario_moves_mortality_points_and_prices(): void
    {
        $P = $this->small(['mort' => 10, 'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => ['f1' => 0]]]], ['scen' => 'low']);
        $low = $this->eng->run($P);
        $this->assertEqualsWithDelta(11 / 100 * 10, $low['died'][1], 1e-9);                 // +1 point
        $this->assertEquals(10500.0, $low['purch'][0]);                                      // +5% purchase price
        $this->assertSame($this->eng->run($P)['revenue'], $this->eng->run($P, 'low')['revenue']);
        $this->assertNotSame($this->eng->run($P, 'high')['revenue'], $low['revenue']);
    }

    public function test_negative_mortality_after_the_scenario_means_no_deaths(): void
    {
        $R = $this->eng->run($this->small(['mort' => 0.2], ['scen' => 'high']));              // 0.2 - 0.5 < 0
        $this->assertEquals(0.0, array_sum($R['died']));
    }

    public function test_feed_is_bought_to_cover_the_month_plus_the_coverage_days(): void
    {
        // eats 10 head x 10 kg x 30 = 3,000 kg a month for two months; cover 15 days = half of next month's 3,000
        $P = $this->small([], ['feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'kg', 'rUom' => 'kg', 'conv' => 1, 'openQty' => 0, 'openValue' => 0, 'cover' => 15, 'moq' => 0, 'prices' => ['2027-01' => 2]]]]]);
        $R = $this->eng->run($P);
        $it = $R['stock']['items'][0];
        $this->assertEquals([3000.0, 3000.0, 0, 0, 0, 0], $it['cons']);
        $this->assertEquals(4500.0, $it['purchQty'][0]);                                      // 3,000 + 1,500
        $this->assertEquals(1500.0, $it['purchQty'][1]);                                      // 3,000 + 0 - 1,500 left
        $this->assertEquals(1500.0, $it['closeQty'][0]);
        $this->assertEquals(15.0, $it['cover'][0]);                                           // 1,500 kg / 3,000 per month x 30
        $this->assertEquals(9000.0, $R['feedPurch'][0]);                                      // paid for 4,500 kg
        $this->assertEquals(6000.0, $R['feed'][0]);                                           // but only 3,000 kg eaten
    }

    public function test_the_minimum_purchase_raises_a_small_purchase(): void
    {
        $P = $this->small([], ['feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'kg', 'rUom' => 'kg', 'conv' => 1, 'openQty' => 0, 'openValue' => 0, 'cover' => 0, 'moq' => 5000, 'prices' => ['2027-01' => 2]]]]]);
        $it = $this->eng->run($P)['stock']['items'][0];
        $this->assertEquals(5000.0, $it['purchQty'][0]);
        $this->assertEquals(1, $it['minUsed'][0]);
        $this->assertEquals(2000.0, $it['closeQty'][0]);
        $this->assertEquals(5000.0, $it['purchQty'][1]);                                      // 2,000 left, 1,000 short, raised to the minimum
        $this->assertEquals(1, $it['minUsed'][1]);
        $this->assertEquals(4000.0, $it['closeQty'][1]);
    }

    public function test_the_herd_is_charged_the_weighted_average_cost_not_the_last_price(): void
    {
        $P = $this->small([], ['feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'kg', 'rUom' => 'kg', 'conv' => 1, 'openQty' => 1000, 'openValue' => 1000, 'cover' => 0, 'moq' => 0, 'prices' => ['2027-01' => 3]]]]]);
        $it = $this->eng->run($P)['stock']['items'][0];
        // 1,000 kg at 1.00 in stock, buy 2,000 kg at 3.00 : average (1,000 + 6,000) / 3,000 = 2.3333
        $this->assertEquals(2.33, $it['wac'][0]);
        $this->assertEquals(7000.0, $it['consCost'][0]);
    }

    public function test_a_unit_of_measure_with_a_conversion(): void
    {
        // 10 kg per head per day, 1,000 kg in a ton, 8,000 EGP a ton => 8 EGP a kg
        $P = $this->small(['phases' => [['m' => 1, 'adg' => 1.0, 'ration' => ['f1' => 10]]]], ['feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'ton', 'rUom' => 'kg', 'conv' => 1000, 'openQty' => 0, 'openValue' => 0, 'cover' => 0, 'moq' => 0, 'prices' => ['2027-01' => 8000]]]]]);
        $R = $this->eng->run($P);
        $this->assertEquals([3.0], array_slice($R['stock']['items'][0]['cons'], 0, 1));        // 3,000 kg = 3 tons
        $this->assertEquals(24000.0, $R['feed'][0]);
    }

    public function test_an_opening_herd_is_fed_to_the_end_of_its_cycle_and_sold(): void
    {
        $P = $this->small(['buys' => ['head' => ['2027-01' => 0]], 'phases' => [['m' => 4, 'adg' => 1.0, 'ration' => ['f1' => 0]]]], ['open' => [['type' => 'A', 'head' => 20, 'w' => 200, 'fed' => 3, 'cost' => 50000]]]);
        $R = $this->eng->run($P);
        $this->assertEquals(20.0, $R['openHead']);
        $this->assertEquals(0.0, array_sum($R['bought']));                                    // an opening herd is not a purchase
        $this->assertEquals(20.0, $R['open'][0]);
        $this->assertEquals(20.0, $R['sold'][1]);                                             // 1 month left of 4 -> sold at the start of month 2
        $this->assertEquals(20 * 230 * 20.0, $R['revenue'][1]);                               // 200 kg + 30 kg gained x 20 EGP
        $this->assertEquals(50000.0, $R['cogs'][1]);
    }

    public function test_a_batch_sold_after_the_plan_is_listed_but_not_counted(): void
    {
        $R = $this->eng->run($this->small([], ['n' => 2]));
        $b = $R['batches'][0];
        $this->assertNull($b['saleMi']);
        $this->assertEquals(0.0, array_sum($R['revenue']));
        $this->assertEquals(10.0, $R['close'][1]);
    }

    public function test_herd_cash_follows_the_payment_days(): void
    {
        $R = $this->eng->run($this->small([], ['custDays' => 60, 'suppDays' => 30]));
        $this->assertEquals(0.0, $R['cashOut'][0]);
        $this->assertEquals(16000.0, $R['cashOut'][1]);                                       // 10,000 purchase + 6,000 feed bought in Jan, paid a month later
        $this->assertEquals(32000.0, $R['cashIn'][4]);                                        // sale in March, paid after 2 months
        $this->assertEqualsWithDelta(0.0, $R['cum'][5] - array_sum($R['net']), 0.011);
        $this->assertGreaterThan(0.0, $R['peakNeed']);
    }

    public function test_no_feed_item_means_feed_costs_nothing(): void
    {
        $P = $this->small([], ['feed' => ['nid' => 2, 'items' => [], 'cleared' => true]]);
        $R = $this->eng->run($P);
        $this->assertEquals(0.0, array_sum($R['feed']));
        $this->assertSame([], $R['stock']['items']);
    }

    // ── 5 precision and stability ────────────────────────────────
    public function test_money_is_exact_to_the_cent_with_repeating_decimals(): void
    {
        $P = $this->small(['w0' => 333, 'mort' => 3, 'vacc' => 33.33], ['feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Feed', 'uom' => 'kg', 'rUom' => 'kg', 'conv' => 1, 'openQty' => 0, 'openValue' => 0, 'cover' => 7, 'moq' => 0, 'prices' => ['2027-01' => 3.33333]]]]]);
        $R = $this->eng->runRaw($P);
        foreach (['purch', 'vacc', 'feed', 'inv', 'revenue', 'cogs'] as $k) {
            foreach ($R[$k] as $v) {
                $this->assertIsString($v);                                                    // bcmath strings, not floats
                $this->assertMatchesRegularExpression('/^-?\d+(\.\d+)?$/', $v);
            }
        }
        $rounded = $this->eng->run($P);
        $this->assertEquals(round($rounded['revenue'][2], 2), $rounded['revenue'][2]);
    }

    public function test_the_same_plan_gives_the_same_result_twice_and_the_plan_is_not_changed(): void
    {
        $P = $this->cases()[1]['plan'];
        $copy = $P;
        $a = $this->eng->run($P);
        $b = $this->eng->run($P);
        $this->assertSame(json_encode($a), json_encode($b));
        $this->assertSame(json_encode($copy), json_encode($P));
    }

    public function test_a_plan_that_lacks_months_is_completed_first(): void
    {
        $P = $this->small();
        unset($P['types'][0]['buys']['head']['2027-03']);
        $R = $this->eng->run($P);
        $this->assertCount(6, $R['bought']);
    }
}
