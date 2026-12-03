<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPriceAndPlanModelTest — Financial Studies F1: prices by month and the shape of the plan
//
//  Business questions:
//   1  Is the price of every month the one the prototype gives (typed, copied forward, then grown a year at a time)?
//   2  Is a zero, blank, text or negative price treated as "not typed"?
//   3  Does a typed cycle split into whole-month phases in the same proportions, as the prototype does?
//   4  Does a plan always have a head cell and a price cell for every month, an opening row for every type in the
//      plan and a feed price for every month — and does completing it twice change nothing?
//   5  Do rounded figures follow JavaScript's rounding (the prototype is the reference)?
//
//  📌 METHODOLOGY REFERENCE: MonthlyPriceWithYearlyGrowth (#61), CycleFitToPhases (#71)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsPlanModel;
use App\Services\FsPriceService;
use Tests\Support\FsGolden;
use Tests\TestCase;

class FsPriceAndPlanModelTest extends TestCase
{
    use FsGolden;

    private FsPriceService $px;

    protected function setUp(): void
    {
        parent::setUp();
        $this->px = new FsPriceService();
    }

    // ── 1. Prices ──
    public function test_every_prototype_price_case_gives_the_same_series(): void
    {
        foreach ($this->golden()['price'] as $i => $c) {
            $got = $this->px->series($c['tbl'], $c['start'], $c['L'], (float) $c['g']);
            $this->assertCount($c['L'], $got, "case $i");
            $this->assertNear($c['result'], $got, "case $i", [], 1e-9);
        }
    }

    public function test_nothing_typed_gives_zero_everywhere(): void
    {
        $this->assertSame(array_fill(0, 24, 0.0), $this->px->series([], '2027-01', 24, 5));
    }

    public function test_a_first_price_typed_late_fills_the_months_before_it(): void
    {
        $s = $this->px->series(['2027-05' => 50], '2027-01', 12, 0);
        $this->assertSame(array_fill(0, 12, 50.0), $s);
    }

    public function test_a_blank_month_copies_the_month_before(): void
    {
        $s = $this->px->series(['2027-01' => 40, '2027-04' => 45], '2027-01', 6, 0);
        $this->assertSame([40.0, 40.0, 40.0, 45.0, 45.0, 45.0], $s);
    }

    public function test_the_second_year_grows_from_the_same_month_of_the_first(): void
    {
        $s = $this->px->series(['2027-01' => 100], '2027-01', 36, 10);
        $this->assertEqualsWithDelta(100, $s[11], 1e-9);
        $this->assertEqualsWithDelta(110, $s[12], 1e-9);
        $this->assertEqualsWithDelta(121, $s[24], 1e-9);        // growth compounds each year
    }

    public function test_a_typed_price_in_year_two_replaces_the_grown_one_and_year_three_grows_from_it(): void
    {
        $s = $this->px->series(['2027-01' => 100, '2028-03' => 200], '2027-01', 36, 10);
        $this->assertEqualsWithDelta(200, $s[14], 1e-9);
        $this->assertEqualsWithDelta(110, $s[13], 1e-9);        // the month before is still grown
        $this->assertEqualsWithDelta(220, $s[26], 1e-9);        // year 3 grows from the typed 200
    }

    public function test_a_negative_growth_lowers_the_price(): void
    {
        $s = $this->px->series(['2027-01' => 100], '2027-01', 24, -5);
        $this->assertEqualsWithDelta(95, $s[12], 1e-9);
    }

    public function test_a_plan_shorter_than_a_year_never_grows(): void
    {
        $s = $this->px->series(['2027-01' => 100], '2027-01', 8, 50);
        $this->assertSame(array_fill(0, 8, 100.0), $s);
        $this->assertSame([], $this->px->series(['2027-01' => 100], '2027-01', 0, 5));
    }

    public function test_the_series_starts_at_the_plan_start_whatever_the_calendar_year(): void
    {
        $s = $this->px->series(['2027-11' => 10, '2028-01' => 20], '2027-11', 6, 0);
        $this->assertSame([10.0, 10.0, 20.0, 20.0, 20.0, 20.0], $s);
    }

    // ── 2. What counts as typed ──
    public function test_only_a_number_above_zero_counts_as_a_typed_price(): void
    {
        foreach ([1, 0.01, '12.5', ' 7 ', 1e3] as $v) {
            $this->assertTrue(FsPriceService::isTyped($v), var_export($v, true));
        }
        foreach ([0, 0.0, '0', '', null, 'abc', -5, '-1', 'INF', true, [], '1,000'] as $v) {
            $this->assertFalse(FsPriceService::isTyped($v), var_export($v, true));
        }
    }

    public function test_a_price_per_type_uses_its_own_table_and_the_right_growth(): void
    {
        $P = FsPlanModel::fill([
            'start' => '2027-01', 'n' => 24, 'growth' => ['buy' => 10, 'sell' => 20, 'feed' => 0],
            'types' => [
                ['name' => 'A', 'active' => true, 'buys' => ['ppk' => ['2027-01' => 100]], 'sells' => ['ppk' => ['2027-01' => 200]]],
                ['name' => 'B', 'active' => true, 'buys' => ['ppk' => ['2027-01' => 50]], 'sells' => ['ppk' => []]],
            ],
        ]);
        $all = $this->px->forPlan($P);
        $this->assertSame(['A', 'B'], array_keys($all));
        $this->assertCount(84, $all['A']['buy']);                                       // plan length + 60
        $this->assertEqualsWithDelta(110, $all['A']['buy'][12], 1e-9);
        $this->assertEqualsWithDelta(240, $all['A']['sell'][12], 1e-9);
        $this->assertEqualsWithDelta(55, $all['B']['buy'][12], 1e-9);
        $this->assertSame(0.0, $all['B']['sell'][5]);
    }

    // ── 3. Cycle ──
    public function test_every_prototype_cycle_case_gives_the_same_phases(): void
    {
        foreach ($this->golden()['fits'] as $f) {
            $spec = ['phases' => array_map(fn ($m) => ['m' => $m, 'adg' => 1, 'ration' => []], $f['base'])];
            $spec['pbase'] = $spec['phases'];
            $out  = FsPlanModel::fitPhases($spec, $f['D']);
            $this->assertSame($f['result'], array_column($out['phases'], 'm'), json_encode($f));
        }
    }

    public function test_the_phases_always_add_up_to_the_cycle_and_none_is_empty(): void
    {
        foreach ([[3, 3], [2, 3, 1], [5, 1], [1, 1, 1, 1], [4, 4, 4]] as $base) {
            foreach (range(1, 36) as $D) {
                $spec = ['phases' => array_map(fn ($m) => ['m' => $m, 'adg' => 1, 'ration' => []], $base)];
                $ms   = array_column(FsPlanModel::fitPhases($spec, $D)['phases'], 'm');
                $this->assertSame(min($D, 36) >= count($base) ? $D : $D, array_sum($ms), json_encode([$base, $D]));
                $this->assertGreaterThanOrEqual(1, min($ms));
            }
        }
    }

    public function test_the_phases_keep_their_own_gain_and_ration(): void
    {
        $spec = ['phases' => [['m' => 3, 'adg' => 1.3, 'ration' => ['f1' => 7.5]], ['m' => 3, 'adg' => 1.0, 'ration' => ['f1' => 10]]]];
        $out  = FsPlanModel::fitPhases($spec, 8);
        $this->assertSame([4, 4], array_column($out['phases'], 'm'));
        $this->assertSame([1.3, 1.0], array_column($out['phases'], 'adg'));
        $this->assertSame(7.5, $out['phases'][0]['ration']['f1']);
        $this->assertSame([3, 3], array_column($out['pbase'], 'm'));                    // the base is kept for the next fit
    }

    public function test_the_base_proportions_survive_a_round_trip(): void
    {
        $spec = ['phases' => [['m' => 2, 'adg' => 1, 'ration' => []], ['m' => 4, 'adg' => 1, 'ration' => []]]];
        $a    = FsPlanModel::fitPhases($spec, 12);                                      // 4 + 8
        $b    = FsPlanModel::fitPhases($a, 6);                                          // back to 2 + 4 from the base
        $this->assertSame([4, 8], array_column($a['phases'], 'm'));
        $this->assertSame([2, 4], array_column($b['phases'], 'm'));
    }

    public function test_a_cycle_is_rounded_and_limited(): void
    {
        $spec = ['phases' => [['m' => 3, 'adg' => 1, 'ration' => []]]];
        $this->assertSame([7], array_column(FsPlanModel::fitPhases($spec, 6.6)['phases'], 'm'));
        $this->assertSame([1], array_column(FsPlanModel::fitPhases($spec, 0)['phases'], 'm'));
        $this->assertSame([36], array_column(FsPlanModel::fitPhases($spec, 99)['phases'], 'm'));
    }

    public function test_no_phase_with_months_gives_one_default_phase(): void
    {
        $out = FsPlanModel::fitPhases(['phases' => [['m' => 0, 'adg' => 1, 'ration' => []]]], 5);
        $this->assertSame([5], array_column($out['phases'], 'm'));
        $this->assertSame(1.2, $out['phases'][0]['adg']);
        $this->assertSame(8.75, $out['phases'][0]['ration']['f1']);                     // 70 EGP a day / 8
    }

    public function test_the_cycle_of_a_type_is_the_months_of_its_phases(): void
    {
        $this->assertSame(7, FsPlanModel::cycleOf(['phases' => [['m' => 4], ['m' => 3], ['m' => 0], ['m' => -2]]]));
        $this->assertSame(0, FsPlanModel::cycleOf([]));
    }

    // ── 4. A complete plan ──
    private function bare(array $over = []): array
    {
        return $over + [
            'start' => '2027-01', 'n' => 24, 'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0], 'feed' => ['nid' => 2, 'items' => []],
            'types' => [['name' => 'A', 'active' => true, 'w0' => 250, 'bh' => 20, 'buyPpk' => 30, 'sellPpk' => 40, 'phases' => [['m' => 3, 'adg' => 1, 'ration' => []]]],
                        ['name' => 'B', 'active' => false, 'w0' => 300, 'phases' => []]],
            'open' => [],
        ];
    }

    public function test_filling_gives_every_month_a_head_cell_with_the_default(): void
    {
        $p = FsPlanModel::fill($this->bare());
        $this->assertCount(24, $p['types'][0]['buys']['head']);
        $this->assertSame(20, $p['types'][0]['buys']['head']['2027-06']);               // the type's default head
        $this->assertSame(0, $p['types'][1]['buys']['head']['2027-06']);                // an inactive type has cells too
        $this->assertSame(['2027-01', '2028-12'], [array_key_first($p['types'][0]['buys']['head']), array_key_last($p['types'][0]['buys']['head'])]);
    }

    public function test_a_typed_head_is_never_replaced_by_the_default(): void
    {
        $b = $this->bare();
        $b['types'][0]['buys']['head'] = ['2027-03' => 55, '2027-04' => 0];
        $p = FsPlanModel::fill($b);
        $this->assertSame(55, $p['types'][0]['buys']['head']['2027-03']);
        $this->assertSame(0, $p['types'][0]['buys']['head']['2027-04']);                // a typed zero stays zero
        $this->assertSame(20, $p['types'][0]['buys']['head']['2027-05']);
    }

    public function test_an_old_single_price_becomes_the_first_year_of_prices_once(): void
    {
        $p = FsPlanModel::fill($this->bare());
        $this->assertCount(12, $p['types'][0]['buys']['ppk']);
        $this->assertEquals(30, $p['types'][0]['buys']['ppk']['2027-12']);
        $this->assertArrayNotHasKey('2028-01', $p['types'][0]['buys']['ppk']);
        $this->assertEquals(40, $p['types'][0]['sells']['ppk']['2027-01']);
        $this->assertSame(1, $p['types'][0]['_pm']);
        // typing a new price and filling again does not bring the old price back
        $p['types'][0]['buys']['ppk'] = [];
        $again = FsPlanModel::fill($p);
        $this->assertSame([], $again['types'][0]['buys']['ppk']);
    }

    public function test_the_first_month_prices_follow_the_tables(): void
    {
        $b = $this->bare();
        $b['types'][0]['buys']['ppk'] = ['2027-01' => 77];
        $b['types'][0]['_pm'] = 1;
        $p = FsPlanModel::fill($b);
        $this->assertEquals(77, $p['types'][0]['buyPpk']);
        $this->assertEquals(0, $p['types'][0]['sellPpk']);
    }

    public function test_an_opening_row_exists_for_each_type_in_the_plan_only(): void
    {
        $p = FsPlanModel::fill($this->bare());
        $this->assertSame([['type' => 'A', 'head' => 0, 'w' => 250, 'fed' => 0, 'cost' => 0]], $p['open']);
        $b = $this->bare(['open' => [['type' => 'A', 'head' => 80, 'w' => 380, 'fed' => 2, 'cost' => 5000], ['type' => 'A', 'head' => 10, 'w' => 300, 'fed' => 0, 'cost' => 0]]]);
        $this->assertCount(2, FsPlanModel::fill($b)['open']);                           // an extra batch of a type is kept, none added
    }

    public function test_a_default_feed_item_is_made_with_prices_that_grow_by_the_feed_rate(): void
    {
        $b = $this->bare();
        $b['growth']['feed'] = 12;
        $p  = FsPlanModel::fill($b);
        $it = $p['feed']['items'][0];
        $this->assertSame(['f1', 'Mixed feed', 'ton', 'kg', 1000, 15], [$it['id'], $it['name'], $it['uom'], $it['rUom'], $it['conv'], $it['cover']]);
        $this->assertCount(24, $it['prices']);
        $this->assertSame(8000, $it['prices']['2027-01']);
        $this->assertSame((int) (round(8000 * pow(1.12, 11 / 12) / 10) * 10), $it['prices']['2027-12']);
    }

    public function test_a_plan_whose_feed_was_cleared_stays_without_feed(): void
    {
        $b = $this->bare();
        $b['feed']['cleared'] = true;
        $this->assertSame([], FsPlanModel::fill($b)['feed']['items']);
    }

    public function test_a_feed_item_gets_the_units_it_lacks(): void
    {
        $b = $this->bare();
        $b['feed']['cleared'] = true;
        $b['feed']['items'] = [
            ['id' => 'f1', 'name' => 'Hay', 'prices' => []],
            ['id' => 'f2', 'name' => 'Oil', 'uom' => 'liter', 'prices' => []],
            ['id' => 'f3', 'name' => 'Corn', 'uom' => 'Tons', 'rUom' => '', 'conv' => 0, 'prices' => []],
        ];
        $it = FsPlanModel::fill($b)['feed']['items'];
        $this->assertSame(['ton', 'kg', 1000], [$it[0]['uom'], $it[0]['rUom'], $it[0]['conv']]);
        $this->assertSame(['liter', 'liter', 1], [$it[1]['uom'], $it[1]['rUom'], $it[1]['conv']]);
        $this->assertSame(['Tons', 'kg', 1000], [$it[2]['uom'], $it[2]['rUom'], $it[2]['conv']]);
    }

    public function test_feed_prices_copy_forward_and_back(): void
    {
        $b = $this->bare(['n' => 12]);
        $b['feed']['cleared'] = true;
        $b['feed']['items'] = [['id' => 'f1', 'name' => 'Hay', 'uom' => 'ton', 'rUom' => 'kg', 'conv' => 1000, 'prices' => ['2027-03' => 100, '2027-06' => 120]]];
        $pr = FsPlanModel::fill($b)['feed']['items'][0]['prices'];
        $byMonth = array_map(fn ($ym) => (int) $pr[$ym], FsPlanModel::months('2027-01', 12));
        $this->assertSame([100, 100, 100, 100, 100, 120, 120, 120, 120, 120, 120, 120], $byMonth);
    }

    public function test_an_older_feed_cost_per_day_becomes_a_ration(): void
    {
        $b = $this->bare();
        $b['feed']['cleared'] = true;
        $b['types'][0]['phases'] = [['m' => 3, 'adg' => 1, 'feed' => 80]];
        $b['types'][0]['pbase']  = [['m' => 3, 'adg' => 1, 'feed' => 80]];
        $p = FsPlanModel::fill($b);
        $this->assertSame(['f1' => 10.0], $p['types'][0]['phases'][0]['ration']);
        $this->assertArrayNotHasKey('feed', $p['types'][0]['phases'][0]);
        $this->assertSame(['f1' => 10.0], $p['types'][0]['pbase'][0]['ration']);
    }

    public function test_filling_twice_changes_nothing(): void
    {
        $once = FsPlanModel::fill($this->bare());
        $this->assertSame(json_encode($once), json_encode(FsPlanModel::fill($once)));
        foreach (['sample', 'edited'] as $k) {
            $plan = $this->golden()[$k]['plan'];
            $a    = FsPlanModel::fill($plan);
            $this->assertSame(json_encode($a), json_encode(FsPlanModel::fill($a)), $k);
        }
    }

    public function test_a_longer_plan_gets_the_extra_months_and_keeps_the_typed_ones(): void
    {
        $b = $this->bare(['n' => 12]);
        $b['types'][0]['buys']['head'] = ['2027-02' => 99];
        $short = FsPlanModel::fill($b);
        $short['n'] = 18;
        $long = FsPlanModel::fill($short);
        $this->assertCount(18, $long['types'][0]['buys']['head']);
        $this->assertSame(99, $long['types'][0]['buys']['head']['2027-02']);
        $this->assertSame(20, $long['types'][0]['buys']['head']['2028-06']);
    }

    public function test_empty_lists_from_json_do_not_break_the_fill(): void
    {
        // JSON {} reaches PHP as [] — the page stores empty maps that way
        $b = $this->bare();
        $b['types'][0]['buys'] = ['head' => [], 'w' => [], 'ppk' => []];
        $b['types'][0]['sells'] = ['ppk' => []];
        $b['feed'] = ['nid' => 2, 'items' => [], 'cleared' => true];
        $b['open'] = [];
        $this->assertCount(24, FsPlanModel::fill($b)['types'][0]['buys']['head']);
    }

    // ── 5. JavaScript rounding ──
    public function test_to_fixed_gives_what_the_prototype_gives(): void
    {
        $cases = [[1.005, 2, 1.0], [2.5, 0, 3.0], [0.125, 2, 0.13], [-1.5, 0, -2.0], [1.45, 1, 1.4], [8.345, 2, 8.35], [10.235, 2, 10.23], [0.285, 2, 0.28], [1.255, 2, 1.25], [5.0049999, 2, 5.0]];
        foreach ($cases as [$x, $d, $want]) {
            $this->assertSame($want, FsPlanModel::toFixed($x, $d), "($x).toFixed($d)");
        }
    }

    public function test_round_goes_up_on_a_half(): void
    {
        $this->assertSame(3, FsPlanModel::round(2.5));
        $this->assertSame(-2, FsPlanModel::round(-2.5));
        $this->assertSame(2, FsPlanModel::round(2.4999));
        $this->assertSame(0, FsPlanModel::round(0.0));
    }

    public function test_month_arithmetic(): void
    {
        $this->assertSame('2028-01', FsPlanModel::addYm('2027-12', 1));
        $this->assertSame('2026-12', FsPlanModel::addYm('2027-01', -1));
        $this->assertSame('2025-01', FsPlanModel::addYm('2027-01', -24));
        $this->assertSame(['2027-11', '2027-12', '2028-01'], FsPlanModel::months('2027-11', 3));
        $this->assertSame('2026-02-28', FsPlanModel::addMonthsIso('2026-01-31', 1));    // the day is cut to the month's last day
        $this->assertSame('2024-02-29', FsPlanModel::addMonthsIso('2024-01-31', 1));    // leap year
        $this->assertSame('2024-12-15', FsPlanModel::addMonthsIso('2025-12-15', -12));
        $this->assertSame('2023-12-31', FsPlanModel::addMonthsIso('2025-12-31', -24));
    }
}
