<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPlanSeedServiceTest — Financial Studies F1: the starting figures of a study
//
//  Business questions:
//   1  Does a company's own sales history give exactly the starting figures the V8 prototype gives
//      (types, weights, prices, cycle, phases, purchases, yearly changes, pen capacity)?
//   2  Is a company with no history given a blank plan, and never another company's data?
//   3  Does the study's own plan bar (first month, length, scenario) win over the history's suggestion?
//   4  Are mortality figures used only when both purchases and deaths exist, and only for 50+ head?
//   5  Is a type the user adds by hand started from its own history, or generic when it has none?
//   6  Are the explanations stored in both languages?
//
//  📌 METHODOLOGY REFERENCE: PlanSeedFromHistory (#70)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsPlanSeedService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class FsPlanSeedServiceTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private FsPlanSeedService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsPlanSeedService();
        Carbon::setTestNow('2026-12-02');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function sale(int $co, string $type, string $sd, string $pd, array $o = []): void
    {
        DB::table('ap_sales')->insert($o + [
            'company_id' => $co, 'cattle_type' => $type, 'sale_date' => $sd, 'purchase_date' => $pd,
            'purchase_weight_kg' => 300, 'sale_weight_kg' => 450, 'days_fed' => 150, 'sale_price' => 90000, 'purchase_price' => 50000,
            'medicine_cost' => 400, 'feed_cost' => 12000,
        ]);
    }

    // ── 1. Parity with the prototype ──
    public function test_the_sample_history_gives_the_prototypes_starting_figures(): void
    {
        $this->assertSame(1148, $this->loadSampleSales(1));
        $plan = $this->svc->seed(1);
        $g    = $this->golden()['sample']['plan'];

        $this->assertNear($g, $plan, '$', ['basis', '_pm', 'dirty']);
        $this->assertSame('2026-01', $plan['start']);                                  // the month after the last sale
    }

    public function test_the_explanations_match_the_prototype_word_for_word(): void
    {
        $this->loadSampleSales(1);
        $plan = $this->svc->seed(1);
        $g    = $this->golden()['sample']['plan'];

        $this->assertSame($g['basis'], array_column($plan['basis'], 'en'));
        foreach ($g['types'] as $i => $t) {
            $this->assertSame($t['basis'], array_column($plan['types'][$i]['basis'], 'en'), $t['name']);
        }
    }

    public function test_the_prototypes_edited_plan_counts_the_same_after_a_fill(): void
    {
        // the prototype's own plan (with typed prices and a changed scenario) is already complete: filling it changes nothing
        $edited = $this->golden()['edited']['plan'];
        $again  = \App\Services\FsPlanModel::fill($edited);
        $this->assertNear($edited, $again, '$', ['basis']);
    }

    // ── 2. Blank plan ──
    public function test_a_company_without_history_gets_a_blank_plan_starting_next_month(): void
    {
        $plan = $this->svc->seed(3);
        $this->assertSame([], $plan['types']);
        $this->assertSame([], $plan['open']);
        $this->assertSame('2027-01', $plan['start']);
        $this->assertSame(24, $plan['n']);
        $this->assertTrue($plan['feed']['cleared']);
        $this->assertSame([], $plan['feed']['items']);
        $this->assertSame(0, $plan['capacity']);
        $this->assertSame(30, $plan['custDays']);
        $this->assertSame(0, $plan['suppDays']);
        $this->assertSame(['sell' => 0, 'buy' => 0, 'feed' => 0], $plan['growth']);
        $this->assertNear($this->golden()['blank']['plan']['scenarios'], $plan['scenarios']);
        $this->assertCount(1, $plan['basis']);
        $this->assertStringContainsString('starts blank', $plan['basis'][0]['en']);
        $this->assertNotSame('', $plan['basis'][0]['ar']);
    }

    public function test_the_blank_plan_in_december_starts_in_january_of_the_next_year(): void
    {
        Carbon::setTestNow('2026-12-31');
        $this->assertSame('2027-01', $this->svc->seed(3)['start']);
        Carbon::setTestNow('2026-01-31');
        $this->assertSame('2026-02', $this->svc->seed(3)['start']);   // no overflow past a short month
    }

    public function test_another_companys_history_is_never_used(): void
    {
        $this->loadSampleSales(1);
        $this->assertSame([], $this->svc->seed(3)['types']);
        $this->assertFalse($this->svc->hasHistory(3));
        $this->assertTrue($this->svc->hasHistory(1));
        $this->assertSame(300, $this->svc->typeSpec(3, 'Mixed-breed bull calves')['w0']);   // no rows for company 3: generic
    }

    // ── 3. The plan bar of the study wins ──
    public function test_the_study_plan_bar_wins_over_the_history(): void
    {
        $this->loadSampleSales(1);
        $plan = $this->svc->seed(1, ['start' => '2027-03', 'n' => 36, 'scen' => 'high']);
        $this->assertSame(['2027-03', 36, 'high'], [$plan['start'], $plan['n'], $plan['scen']]);
        $this->assertCount(36, $plan['types'][0]['buys']['head']);
        $this->assertSame('2027-03', array_key_first($plan['types'][0]['buys']['head']));
        $this->assertSame('2030-02', array_key_last($plan['types'][0]['buys']['head']));
        // the figures from the history do not depend on the bar
        $default = $this->svc->seed(1);
        $this->assertSame($default['capacity'], $plan['capacity']);
        $this->assertSame($default['growth'], $plan['growth']);
    }

    // ── 4. Mortality ──
    public function test_mortality_is_used_when_purchases_and_deaths_exist(): void
    {
        $this->loadSampleSales(1);
        $this->loadSampleMortality(1);
        $plan = $this->svc->seed(1);
        $g    = $this->golden()['withMortality']['plan'];
        $this->assertNear($g, $plan, '$', ['basis', '_pm']);
        $this->assertEquals(5, $plan['types'][0]['mort']);                              // 35 deaths in 700 head
        $this->assertSame($g['types'][0]['basis'], array_column($plan['types'][0]['basis'], 'en'));
        $this->assertEquals(2, $plan['types'][1]['mort']);                              // no purchases of this type: the default
    }

    public function test_mortality_needs_both_purchases_and_deaths_and_fifty_head(): void
    {
        $this->loadSampleSales(1);
        DB::table('ap_mortality')->insert(['company_id' => 1, 'month' => '2022-04', 'cattle_type' => 'Mixed-breed bull calves', 'head_died' => 20]);
        $this->assertEquals(2, $this->svc->seed(1)['types'][0]['mort']);               // deaths only
        DB::table('ap_mortality')->delete();
        DB::table('ap_purchases')->insert(['company_id' => 1, 'purchase_date' => '2022-03-01', 'supplier' => 'x', 'cattle_type' => 'Mixed-breed bull calves', 'head_count' => 400, 'total_weight_kg' => 1, 'total_price' => 1]);
        $this->assertEquals(2, $this->svc->seed(1)['types'][0]['mort']);               // purchases only
        DB::table('ap_mortality')->insert(['company_id' => 1, 'month' => '2022-04', 'cattle_type' => 'Mixed-breed bull calves', 'head_died' => 20]);
        DB::table('ap_purchases')->delete();
        DB::table('ap_purchases')->insert(['company_id' => 1, 'purchase_date' => '2022-03-01', 'supplier' => 'x', 'cattle_type' => 'Mixed-breed bull calves', 'head_count' => 49, 'total_weight_kg' => 1, 'total_price' => 1]);
        $this->assertEquals(2, $this->svc->seed(1)['types'][0]['mort']);               // 49 head is not enough
        DB::table('ap_purchases')->update(['head_count' => 50]);
        $this->assertEquals(40, $this->svc->seed(1)['types'][0]['mort']);              // 20 / 50
    }

    // ── 5. A type added by hand ──
    public function test_a_type_added_by_hand_starts_from_its_own_history(): void
    {
        $this->loadSampleSales(1);
        $spec = $this->svc->typeSpec(1, 'Holstein bull calves');
        // the page puts the type into the plan, and the plan fills its months (as the prototype does)
        $plan = \App\Services\FsPlanModel::fill(['start' => '2026-01', 'n' => 24, 'growth' => ['feed' => 0], 'types' => [$spec]]);
        $g    = collect($this->golden()['sample']['plan']['types'])->firstWhere('name', 'Holstein bull calves');
        $this->assertNear($g, $plan['types'][0], '$', ['basis', '_pm', 'dirty']);
    }

    public function test_a_type_without_history_is_generic(): void
    {
        $this->loadSampleSales(1);
        $spec = $this->svc->typeSpec(1, 'Wagyu');
        $this->assertSame(['Wagyu', true, 300, 0, 0], [$spec['name'], $spec['active'], $spec['w0'], $spec['buyPpk'], $spec['sellPpk']]);
        $this->assertSame([3, 3], array_column($spec['phases'], 'm'));
        $this->assertEqualsWithDelta(1.3, $spec['phases'][0]['adg'], 1e-9);
        $this->assertEqualsWithDelta(7.5, $spec['phases'][0]['ration']['f1'], 1e-9);    // 60 EGP a day / 8 EGP a kg
        $this->assertEqualsWithDelta(10, $spec['phases'][1]['ration']['f1'], 1e-9);
        $this->assertEquals(2, $spec['mort']);
        $this->assertStringContainsString('No history for this type', $spec['basis'][0]['en']);
    }

    // ── Which types are taken ──
    public function test_at_most_six_types_with_ten_rows_each_biggest_first(): void
    {
        foreach (range(1, 8) as $k) {
            foreach (range(1, 10 + $k) as $i) {
                $this->sale(3, "Type $k", '2026-0' . min(9, 1 + $i % 9) . '-10', '2026-01-05');
            }
        }
        $this->sale(3, 'Rare', '2026-05-05', '2026-01-05');                              // one row only: left out
        $names = array_column($this->svc->seed(3)['types'], 'name');
        $this->assertSame(['Type 8', 'Type 7', 'Type 6', 'Type 5', 'Type 4', 'Type 3'], $names);
    }

    public function test_with_no_type_of_ten_rows_the_three_biggest_are_taken(): void
    {
        foreach ([['A', 5], ['B', 4], ['C', 3], ['D', 2]] as [$t, $n]) {
            foreach (range(1, $n) as $i) {
                $this->sale(3, $t, '2026-05-10', '2026-01-05');
            }
        }
        $this->assertSame(['A', 'B', 'C'], array_column($this->svc->seed(3)['types'], 'name'));
    }

    public function test_equal_sized_types_keep_the_order_they_first_appear(): void
    {
        foreach (['Zebu', 'Angus'] as $t) {
            foreach (range(1, 12) as $i) {
                $this->sale(3, $t, '2026-05-10', '2026-01-05');
            }
        }
        $this->assertSame(['Zebu', 'Angus'], array_column($this->svc->seed(3)['types'], 'name'));
    }

    public function test_only_the_last_two_years_count_when_there_are_enough_rows(): void
    {
        foreach (range(1, 35) as $i) {
            $this->sale(3, 'Fresh', '2026-05-10', '2026-01-05', ['sale_price' => 100000, 'sale_weight_kg' => 500]);
        }
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Old', '2023-01-10', '2022-08-05');                           // older than 24 months
        }
        $names = array_column($this->svc->seed(3)['types'], 'name');
        $this->assertSame(['Fresh'], $names);
    }

    public function test_a_short_history_uses_every_row(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Old', '2023-01-10', '2022-08-05');
        }
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'New', '2026-05-10', '2026-01-05');
        }
        $this->assertSame(['Old', 'New'], array_column($this->svc->seed(3)['types'], 'name'));   // 24 rows < 30: no window
    }

    // ── Figures of one type, small exact cases ──
    public function test_the_figures_of_a_simple_history_are_exact(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Beef', '2026-05-10', '2026-01-05', ['purchase_weight_kg' => 300, 'sale_weight_kg' => 450, 'days_fed' => 150,
                'sale_price' => 90000, 'purchase_price' => 60000, 'medicine_cost' => 400, 'feed_cost' => 12000]);
        }
        $t = $this->svc->seed(3)['types'][0];
        $this->assertSame(300, $t['w0']);                                               // mean purchase weight
        $this->assertEquals(200, $t['buyPpk']);                                         // 60000 / 300 kg
        $this->assertEquals(200, $t['sellPpk']);                                        // 90000 / 450 kg
        $this->assertSame([3, 2], array_column($t['phases'], 'm'));                     // 150 days / 30.4 = 4.9 -> 5 months -> 3 + 2
        $this->assertEquals(1.15 * 1.0, $t['phases'][0]['adg']);                         // 150 kg gain / 150 days = 1.0
        $this->assertEquals(0.85, $t['phases'][1]['adg']);
        $this->assertEquals(100, $t['vacc']);                                           // 25% of 400
        $this->assertEquals(60, $t['med']);                                             // 75% of 400 / 5 months
        $this->assertEquals(1, $t['bh']);                                               // 12 head bought in the last 12 months / 12
        $this->assertEqualsWithDelta(0.85 * 80 / 8, $t['phases'][0]['ration']['f1'], 1e-9);   // 12000 / 150 days = 80 EGP a day
    }

    public function test_a_short_cycle_has_one_phase(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Quick', '2026-05-10', '2026-04-05', ['days_fed' => 60]);
        }
        $t = $this->svc->seed(3)['types'][0];
        $this->assertSame([3], array_column($t['phases'], 'm'));                        // 60 / 30.4 = 2 months, but never under 3
        $this->assertEquals(2.5, $t['phases'][0]['adg']);                               // 150 kg gain / 60 days
    }

    public function test_the_cycle_is_never_over_fourteen_months(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Slow', '2026-05-10', '2024-04-05', ['days_fed' => 900]);
        }
        $this->assertSame(14, array_sum(array_column($this->svc->seed(3)['types'][0]['phases'], 'm')));
    }

    public function test_days_fed_missing_come_from_the_two_dates(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Dated', '2026-05-10', '2025-11-10', ['days_fed' => null]);   // 181 days between the dates
        }
        $t = $this->svc->seed(3)['types'][0];
        $this->assertSame(6, array_sum(array_column($t['phases'], 'm')));               // 181 / 30.4 = 5.95 -> 6
    }

    public function test_a_missing_weight_leaves_the_defaults(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Unweighed', '2026-05-10', '2026-01-05', ['purchase_weight_kg' => null, 'sale_weight_kg' => null]);
        }
        $t = $this->svc->seed(3)['types'][0];
        $this->assertSame(300, $t['w0']);
        $this->assertEquals(0, $t['buyPpk']);
        $this->assertEquals(0, $t['sellPpk']);
        $this->assertEquals(1.15, $t['phases'][0]['adg']);                               // no daily gain known: 1.0 kg a day
    }

    // ── Yearly change and pen capacity ──
    public function test_yearly_changes_are_limited_and_zero_without_two_periods(): void
    {
        // sale price 20 per kg in the earlier year, 100 per kg in the last 12 months: +400% is cut to +40
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Rise', '2025-03-10', '2024-11-05', ['sale_price' => 9000, 'sale_weight_kg' => 450]);
            $this->sale(3, 'Rise', '2026-03-10', '2025-11-05', ['sale_price' => 45000, 'sale_weight_kg' => 450]);
        }
        $g = $this->svc->seed(3)['growth'];
        $this->assertEquals(40, $g['sell']);
        $this->assertEquals(0, $g['feed']);                                              // equal feed cost both years: no change
        $this->svc = new FsPlanSeedService();
        $this->assertEquals(0, (new FsPlanSeedService())->seed(4)['growth']['sell']);    // no history: no change
    }

    public function test_a_fall_is_limited_to_minus_ten(): void
    {
        foreach (range(1, 12) as $i) {
            $this->sale(3, 'Fall', '2025-03-10', '2024-11-05', ['sale_price' => 90000]);
            $this->sale(3, 'Fall', '2026-03-10', '2025-11-05', ['sale_price' => 9000]);
        }
        $this->assertEquals(-10, $this->svc->seed(3)['growth']['sell']);
    }

    public function test_pen_capacity_is_the_busiest_month_end_plus_ten_percent_rounded_up_to_ten(): void
    {
        // the history starts with one earlier sale in January; 10 head are on the farm from January to May
        $this->sale(3, 'Pen', '2026-01-15', '2025-12-01');
        foreach (range(1, 10) as $i) {
            $this->sale(3, 'Pen', '2026-05-10', '2026-01-05');
        }
        $this->assertSame(20, $this->svc->seed(3)['capacity']);                          // 10 * 1.1 = 11 -> 20
        foreach (range(1, 30) as $i) {
            $this->sale(3, 'Pen', '2026-05-10', '2026-01-05');
        }
        $this->assertSame(50, $this->svc->seed(3)['capacity']);                          // 40 * 1.1 = 44 -> 50
    }

    public function test_a_head_sold_in_the_month_it_was_bought_is_never_on_a_month_end(): void
    {
        foreach (range(1, 15) as $i) {
            $this->sale(3, 'Flip', '2026-05-10', '2026-05-02');
        }
        $this->assertSame(0, $this->svc->seed(3)['capacity']);
    }

    // ── 6. Both languages ──
    public function test_every_explanation_comes_in_english_and_arabic(): void
    {
        $this->loadSampleSales(1);
        $plan = $this->svc->seed(1);
        $all  = array_merge($plan['basis'], ...array_column($plan['types'], 'basis'));
        $this->assertGreaterThan(10, count($all));
        foreach ($all as $line) {
            $this->assertNotSame('', trim($line['en']));
            $this->assertMatchesRegularExpression('/\p{Arabic}/u', $line['ar']);
        }
        $this->assertStringContainsString('ديسمبر 2025', $plan['basis'][0]['ar']);        // the Arabic month name
    }
}
