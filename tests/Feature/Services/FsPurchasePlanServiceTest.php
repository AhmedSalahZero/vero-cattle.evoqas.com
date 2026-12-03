<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPurchasePlanServiceTest — Financial Studies F1: the live figures of steps 1 and 2
//
//  Business questions:
//   1  Do head bought, purchase cost and vaccination by month equal the prototype's herd forecast,
//      for the sample history and for a plan the user has edited (typed prices, growth, low scenario)?
//   2  Is a type that is not in the plan, or that has no feeding cycle, left out of the cost?
//   3  Does the scenario change the purchase price (and only the purchase price)?
//   4  Are totals, opening-group weights and the effective prices right?
//
//  📌 METHODOLOGY REFERENCE: MonthlyPriceWithYearlyGrowth (#61) — "Purchase cost per month"
// ══════════════════════════════════════════════════════════════════

use App\Services\FsPlanModel;
use App\Services\FsPurchasePlanService;
use Tests\Support\FsGolden;
use Tests\TestCase;

class FsPurchasePlanServiceTest extends TestCase
{
    use FsGolden;

    private FsPurchasePlanService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = new FsPurchasePlanService();
    }

    private function plan(array $type = [], array $over = []): array
    {
        return $over + FsPlanModel::fill([
            'start' => '2027-01', 'n' => 12, 'scen' => 'base', 'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0],
            'feed' => ['nid' => 2, 'items' => [], 'cleared' => true],
            'scenarios' => ['low' => ['buy' => 5], 'base' => ['buy' => 0], 'high' => ['buy' => -3]],
            'types' => [array_replace_recursive([
                'name' => 'A', 'active' => true, 'w0' => 200, 'vacc' => 10, 'bh' => 0,
                'phases' => [['m' => 3, 'adg' => 1, 'ration' => []]],
                'buys' => ['head' => ['2027-01' => 10, '2027-02' => 20], 'ppk' => ['2027-01' => 50]],
            ], $type)],
        ]);
    }

    // ── 1. Parity with the prototype ──
    public function test_the_prototypes_sample_plan_gives_the_same_monthly_purchases(): void
    {
        $g    = $this->golden()['sample'];
        $calc = $this->svc->calc($g['plan']);
        $this->assertCount(24, $calc['months']);
        $this->assertNear($g['run']['bought'], $calc['bought'], 'bought', [], 1e-9);
        $this->assertNear($g['run']['purch'], $calc['purch'], 'purch', [], 5e-3);
        $this->assertNear($g['run']['vacc'], $calc['vacc'], 'vacc', [], 5e-3);
    }

    public function test_an_edited_plan_in_the_low_scenario_gives_the_same_figures(): void
    {
        $g    = $this->golden()['edited'];
        $calc = $this->svc->calc($g['plan']);
        $this->assertNear($g['run']['bought'], $calc['bought'], 'bought', [], 1e-9);
        $this->assertNear($g['run']['purch'], $calc['purch'], 'purch', [], 5e-3);
        $this->assertNear($g['run']['vacc'], $calc['vacc'], 'vacc', [], 5e-3);
        $this->assertGreaterThan(0, array_sum($calc['vacc']));                          // the typed vaccination cost is used
        $this->assertEqualsWithDelta(1.05, $calc['factor'], 1e-9);                      // the low scenario: purchase price +5%
    }

    public function test_the_effective_prices_equal_the_prototypes(): void
    {
        foreach (['sample', 'edited'] as $k) {
            $g    = $this->golden()[$k];
            $calc = $this->svc->calc($g['plan']);
            foreach ($g['px'] as $i => $px) {
                $this->assertSame($px['name'], $calc['types'][$i]['name']);
                $this->assertNear($px['buy'], $calc['types'][$i]['buyEff'], "$k {$px['name']} buy", [], 1e-4);
                $this->assertNear($px['sell'], $calc['types'][$i]['sellEff'], "$k {$px['name']} sell", [], 1e-4);
            }
        }
    }

    // ── 2. What is counted ──
    public function test_cost_is_head_times_weight_times_price_plus_vaccination(): void
    {
        $c = $this->svc->calc($this->plan());
        $this->assertEquals([10, 20], [$c['bought'][0], $c['bought'][1]]);
        $this->assertEquals(10 * 200 * 50, $c['purch'][0]);                             // 100,000
        $this->assertEquals(20 * 200 * 50, $c['purch'][1]);                             // the price copies forward
        $this->assertEquals([100, 200], [$c['vacc'][0], $c['vacc'][1]]);
        $this->assertEquals([100100, 200200], [$c['cost'][0], $c['cost'][1]]);
        $this->assertEquals(30, $c['totals']['bought']);
        $this->assertEquals(300000, $c['totals']['purch']);
        $this->assertEquals(300, $c['totals']['vacc']);
        $this->assertEquals(300300, $c['totals']['cost']);
    }

    public function test_a_type_that_is_not_in_the_plan_costs_nothing_but_keeps_its_figures(): void
    {
        $c = $this->svc->calc($this->plan(['active' => false]));
        $this->assertSame(0.0, $c['bought'][0]);
        $this->assertSame(0.0, $c['purch'][0]);
        $this->assertSame(30.0, $c['types'][0]['headTotal']);                           // what was typed is still shown for the type
        $this->assertFalse($c['types'][0]['active']);
    }

    public function test_a_type_without_a_feeding_cycle_buys_nothing(): void
    {
        $c = $this->svc->calc($this->plan(['phases' => [['m' => 0, 'adg' => 1, 'ration' => []]]]));
        $this->assertSame(0.0, $c['bought'][0]);
        $this->assertSame(0.0, $c['cost'][0]);
        $this->assertSame(0, $c['types'][0]['cycle']);
    }

    public function test_a_month_with_no_head_or_a_negative_one_costs_nothing(): void
    {
        $c = $this->svc->calc($this->plan(['buys' => ['head' => ['2027-01' => 0, '2027-02' => -5, '2027-03' => 'abc']]]));
        $this->assertSame(0.0, $c['bought'][0] + $c['bought'][1] + $c['bought'][2]);
        $this->assertEquals(0, array_sum($c['cost']));
    }

    public function test_head_typed_as_text_count_as_numbers(): void
    {
        $c = $this->svc->calc($this->plan(['buys' => ['head' => ['2027-01' => '15']]]));
        $this->assertEquals(15, $c['bought'][0]);
    }

    public function test_no_price_typed_gives_head_but_no_cost(): void
    {
        $c = $this->svc->calc($this->plan(['buys' => ['ppk' => ['2027-01' => 0]]]));
        $this->assertEquals(10, $c['bought'][0]);
        $this->assertEquals(0, $c['purch'][0]);
        $this->assertEquals(100, $c['vacc'][0]);                                        // vaccination is still paid per head
        $this->assertSame(0.0, $c['types'][0]['buyPpk']);
    }

    // ── 3. Scenario ──
    public function test_the_scenario_changes_the_purchase_price_only(): void
    {
        $base = $this->svc->calc($this->plan());
        $low  = $this->svc->calc($this->plan([], ['scen' => 'low']));
        $high = $this->svc->calc($this->plan([], ['scen' => 'high']));
        $this->assertEqualsWithDelta($base['purch'][0] * 1.05, $low['purch'][0], 0.006);
        $this->assertEqualsWithDelta($base['purch'][0] * 0.97, $high['purch'][0], 0.006);
        $this->assertEquals($base['vacc'][0], $low['vacc'][0]);                         // vaccination and head do not change
        $this->assertEquals($base['bought'], $low['bought']);
        $this->assertEquals($base['types'][0]['buyEff'], $low['types'][0]['buyEff']);   // the grey price is the Base price
    }

    public function test_a_scenario_missing_from_the_plan_means_no_change(): void
    {
        $p = $this->plan([], ['scen' => 'none']);
        $this->assertEquals(1, $this->svc->calc($p)['factor']);
    }

    public function test_price_growth_reaches_the_second_year(): void
    {
        $p = $this->plan(['buys' => ['head' => ['2028-01' => 10]]], ['n' => 24, 'growth' => ['buy' => 10, 'sell' => 0, 'feed' => 0]]);
        $c = $this->svc->calc($p);
        $this->assertEquals(10 * 200 * 55, $c['purch'][12]);                            // 50 grown by 10%
    }

    // ── 4. Totals and opening groups ──
    public function test_two_types_add_up_in_each_month(): void
    {
        $p = $this->plan();
        $p['types'][] = array_replace_recursive($p['types'][0], ['name' => 'B', 'w0' => 100, 'vacc' => 0, 'buys' => ['head' => ['2027-01' => 5], 'ppk' => ['2027-01' => 80]]]);
        $c = $this->svc->calc(FsPlanModel::fill($p));
        $this->assertEquals(15, $c['bought'][0]);
        $this->assertEquals(10 * 200 * 50 + 5 * 100 * 80, $c['purch'][0]);
        $this->assertEquals(100, $c['vacc'][0]);
        $this->assertCount(2, $c['types']);
        $this->assertSame([0, 1], array_column($c['types'], 'index'));
    }

    public function test_an_opening_group_weighs_head_times_average_weight(): void
    {
        $p = $this->plan();
        $p['open'] = [['type' => 'A', 'head' => 80, 'w' => 380, 'fed' => 2, 'cost' => 1000], ['type' => 'A', 'head' => 0, 'w' => 300, 'fed' => 0, 'cost' => 0]];
        $c = $this->svc->calc($p);
        $this->assertEquals([30400, 0], array_column($c['open'], 'weight'));
        $this->assertSame([0, 1], array_column($c['open'], 'index'));
    }

    public function test_the_opening_herd_is_not_a_purchase(): void
    {
        $p = $this->plan(['buys' => ['head' => ['2027-01' => 0, '2027-02' => 0]]]);
        $p['open'] = [['type' => 'A', 'head' => 80, 'w' => 380, 'fed' => 2, 'cost' => 1000]];
        $c = $this->svc->calc($p);
        $this->assertEquals(0, $c['totals']['bought']);
        $this->assertEquals(0, $c['totals']['cost']);
    }

    public function test_the_calculation_completes_a_plan_that_lacks_months(): void
    {
        $p = ['start' => '2027-01', 'n' => 6, 'types' => [['name' => 'A', 'active' => true, 'w0' => 100, 'bh' => 7, 'phases' => [['m' => 3, 'adg' => 1, 'ration' => []]]]]];
        $c = $this->svc->calc($p);
        $this->assertSame([7.0, 7.0, 7.0, 7.0, 7.0, 7.0], $c['bought']);                // the type's default head fill the months
        $this->assertCount(6, $c['months']);
    }

    public function test_money_is_exact_to_the_cent_with_repeating_decimals(): void
    {
        // 3 head x 333.33 kg x 33.33 EGP: float arithmetic drifts, bcmath does not
        $p = $this->plan(['w0' => 333.33, 'vacc' => 0.1, 'buys' => ['head' => ['2027-01' => 3], 'ppk' => ['2027-01' => 33.33]]]);
        $c = $this->svc->calc($p);
        $this->assertSame(33329.67, $c['purch'][0]);                                    // 999.99 kg x 33.33 = 33,329.6667
        $this->assertSame(0.3, $c['vacc'][0]);
        $this->assertSame(33329.97, $c['cost'][0]);
    }

    public function test_a_sixty_month_plan_returns_sixty_values_in_every_series(): void
    {
        $c = $this->svc->calc($this->plan([], ['n' => 60]));
        foreach (['months', 'bought', 'purch', 'vacc', 'cost'] as $k) {
            $this->assertCount(60, $c[$k], $k);
        }
        $this->assertCount(60, $c['types'][0]['buyEff']);
        $this->assertCount(60, $c['types'][0]['head']);
    }
}
