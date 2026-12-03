<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ApOverviewServiceTest — Methodology #57 ApOverviewComparison
//
//  A small farm with five hand-checkable sales: three in 2025 (the
//  period) and two in 2024 (the comparison). Every number below can be
//  worked out on paper:
//
//    2025: sales 120,000 · 3 head · 1,150 kg · margin 25,000
//    2024: sales 100,000 · 2 head · 1,000 kg · margin 25,000
//
//  Groups
//   1  Periods: presets, comparison modes, custom dates, refusals
//   2  Tiles: the seven measures and their change against the earlier period
//   3  Charts: monthly stack, price lines, customers, margin by type
//   4  Attention list: each rule, each threshold, each "good news" line
//   5  Edge cases: nothing sold, empty earlier period, other company, exact cents
// ══════════════════════════════════════════════════════════════════

use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class ApOverviewServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private ApOverviewService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        $this->svc = new ApOverviewService(new ApDataStore());
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function sale(array $o = []): void
    {
        $o += [
            'company_id' => 1, 'customer' => 'A', 'sale_date' => '2025-02-10', 'cattle_type' => 'Baladi',
            'purchase_weight_kg' => 200, 'sale_weight_kg' => 500, 'days_fed' => 100,
            'sale_price' => 60000, 'purchase_price' => 30000, 'medicine_cost' => 0, 'feed_cost' => 10000,
        ];
        $o['purchase_date'] ??= CarbonImmutable::parse($o['sale_date'])->subDays($o['days_fed'] ?? 100)->format('Y-m-d');
        DB::table('ap_sales')->insert($o + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function farm(): void
    {
        // 2025 (period)
        $this->sale(['sale_date' => '2025-02-10', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 60000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 200, 'purchase_price' => 30000, 'medicine_cost' => 1000, 'feed_cost' => 9000]);   // margin 20,000 · gain 300
        $this->sale(['sale_date' => '2025-03-15', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 40000, 'sale_weight_kg' => 400, 'purchase_weight_kg' => 200, 'purchase_price' => 20000, 'feed_cost' => 10000]);                       // margin 10,000 · gain 200
        $this->sale(['sale_date' => '2025-03-20', 'customer' => 'B', 'cattle_type' => 'Friesian', 'sale_price' => 20000, 'sale_weight_kg' => 250, 'purchase_weight_kg' => 150, 'purchase_price' => 25000, 'feed_cost' => 0]);                      // margin -5,000 · gain 100
        // 2024 (comparison)
        $this->sale(['sale_date' => '2024-03-10', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 50000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 250, 'purchase_price' => 30000, 'feed_cost' => 10000]);                      // margin 10,000 · gain 250
        $this->sale(['sale_date' => '2024-04-10', 'customer' => 'C', 'cattle_type' => 'Baladi', 'sale_price' => 50000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 250, 'purchase_price' => 30000, 'feed_cost' => 5000]);                       // margin 15,000 · gain 250
    }

    private function ov(array $input = ['from' => '2025-01-01', 'to' => '2025-06-30'], int $company = 1): array
    {
        return $this->svc->overview($company, $this->svc->resolvePeriod($company, $input));
    }

    private function codes(array $o): array
    {
        return array_column($o['insights'], 'code');
    }

    private function insight(array $o, string $code): array
    {
        foreach ($o['insights'] as $i) {
            if ($i['code'] === $code) {
                return $i;
            }
        }
        $this->fail("insight {$code} not found in " . implode(',', $this->codes($o)));
    }

    // ── 1 Periods ────────────────────────────────────────────────────

    public function test_presets_are_worked_out_from_the_last_sale_date(): void
    {
        $this->farm();                                    // data 2024-03-10 → 2025-03-20 ; asOf = 2025-03-20
        $p = fn ($k) => $this->svc->resolvePeriod(1, ['preset' => $k]);

        $this->assertSame(['2025-01-01', '2025-03-31', '2024-01-01', '2024-03-31'], array_values(array_intersect_key($p('ytd'), array_flip(['from', 'to', 'cmp_from', 'cmp_to']))));
        $this->assertSame(['2024-04-01', '2025-03-31', '2023-04-01', '2024-03-31'], [$p('l12')['from'], $p('l12')['to'], $p('l12')['cmp_from'], $p('l12')['cmp_to']]);
        $this->assertSame(['2024-01-01', '2024-12-31', '2023-01-01', '2023-12-31'], [$p('ly')['from'], $p('ly')['to'], $p('ly')['cmp_from'], $p('ly')['cmp_to']]);
        $this->assertSame(['2024-03-01', '2025-03-31'], [$p('all')['from'], $p('all')['to']]);
        $this->assertSame(['2024-03-10', '2025-03-20'], [$p('ytd')['data_from'], $p('ytd')['as_of']]);
    }

    public function test_the_period_just_before_has_the_same_number_of_months(): void
    {
        $this->farm();
        $p = $this->svc->resolvePeriod(1, ['preset' => 'ytd', 'cmp_mode' => 'prev']);      // Jan–Mar 2025 = 3 months
        $this->assertSame(['2024-10-01', '2024-12-31', 'prev'], [$p['cmp_from'], $p['cmp_to'], $p['cmp_mode']]);

        $q = $this->svc->resolvePeriod(1, ['from' => '2025-02-15', 'to' => '2025-05-10', 'cmp_mode' => 'prev']);   // 4 calendar months
        $this->assertSame(['2024-10-15', '2025-02-14'], [$q['cmp_from'], $q['cmp_to']]);
        $this->assertNull($q['preset']);
    }

    public function test_one_year_earlier_clamps_to_the_end_of_a_short_month(): void
    {
        $p = $this->svc->resolvePeriod(1, ['from' => '2024-02-29', 'to' => '2024-02-29']);
        $this->assertSame(['2023-02-28', '2023-02-28'], [$p['cmp_from'], $p['cmp_to']]);
    }

    public function test_custom_dates_and_a_custom_comparison_are_kept(): void
    {
        $p = $this->svc->resolvePeriod(1, ['from' => '2025-01-05', 'to' => '2025-01-20', 'cmp_mode' => 'custom', 'cmp_from' => '2024-11-01', 'cmp_to' => '2024-11-30']);
        $this->assertSame(['2025-01-05', '2025-01-20', 'custom', '2024-11-01', '2024-11-30'], [$p['from'], $p['to'], $p['cmp_mode'], $p['cmp_from'], $p['cmp_to']]);
    }

    public function test_custom_mode_without_dates_falls_back_to_one_year_earlier(): void
    {
        $p = $this->svc->resolvePeriod(1, ['from' => '2025-01-05', 'to' => '2025-01-20', 'cmp_mode' => 'custom']);
        $this->assertSame(['ly', '2024-01-05', '2024-01-20'], [$p['cmp_mode'], $p['cmp_from'], $p['cmp_to']]);
    }

    public function test_bad_dates_are_refused(): void
    {
        foreach ([
            ['from' => '2025-03-01', 'to' => '2025-02-01'],
            ['from' => '2025-02-30', 'to' => '2025-03-01'],
            ['from' => 'March', 'to' => '2025-03-01'],
            ['from' => '2025-01-01', 'to' => '2025-03-01', 'cmp_mode' => 'custom', 'cmp_from' => '2024-05-01', 'cmp_to' => '2024-04-01'],
        ] as $i => $in) {
            try {
                $this->svc->resolvePeriod(1, $in);
                $this->fail("input {$i} should be refused");
            } catch (ValidationException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_an_unknown_preset_or_mode_is_ignored(): void
    {
        $this->farm();
        $p = $this->svc->resolvePeriod(1, ['preset' => 'forever', 'cmp_mode' => 'weird']);
        $this->assertSame(['ytd', 'ly'], [$p['preset'], $p['cmp_mode']]);
    }

    public function test_a_company_with_no_sales_still_gets_a_period(): void
    {
        $p = $this->svc->resolvePeriod(1, ['preset' => 'ytd']);
        $this->assertSame(['2025-01-01', '2025-12-31', null, null], [$p['from'], $p['to'], $p['data_from'], $p['as_of']]);
    }

    // ── 2 Tiles ──────────────────────────────────────────────────────

    public function test_the_tiles_match_the_hand_worked_numbers(): void
    {
        $this->farm();
        $t = $this->ov()['tiles'];

        $this->assertEquals(120000, $t['sales']['value']);
        $this->assertSame(3, $t['head']['value']);
        $this->assertEqualsWithDelta(383.3333, $t['avgw']['value'], 0.001);
        $this->assertEqualsWithDelta(104.3478, $t['price']['value'], 0.001);      // 120,000 / 1,150
        $this->assertEqualsWithDelta(8333.3333, $t['mph']['value'], 0.001);       // 25,000 / 3
        $this->assertEqualsWithDelta(20.8333, $t['gm']['value'], 0.001);          // 25,000 / 120,000
        $this->assertEqualsWithDelta(2.0, $t['adg']['value'], 0.0001);            // 600 kg / 300 days
    }

    public function test_every_tile_shows_its_change_against_the_earlier_period(): void
    {
        $this->farm();
        $t = $this->ov()['tiles'];

        $this->assertSame(20.0, $t['sales']['change']);     // 120k vs 100k
        $this->assertSame(50.0, $t['head']['change']);      // 3 vs 2
        $this->assertSame(-23.3, $t['avgw']['change']);     // 383.3 vs 500
        $this->assertSame(4.3, $t['price']['change']);      // 104.35 vs 100
        $this->assertSame(-33.3, $t['mph']['change']);      // 8,333 vs 12,500
        $this->assertSame(-4.2, $t['gm']['points']);        // 20.83 − 25
        $this->assertSame(-20.0, $t['adg']['change']);      // 2.0 vs 2.5
    }

    public function test_the_largest_customer_is_named_with_its_share(): void
    {
        $this->farm();
        $this->assertSame(['share' => 83.3, 'name' => 'A'], $this->ov()['tiles']['top_customer']);
    }

    public function test_daily_gain_uses_the_dates_when_days_fed_is_blank(): void
    {
        $this->sale(['sale_date' => '2025-05-10', 'days_fed' => null, 'purchase_date' => '2025-02-09', 'purchase_weight_kg' => 200, 'sale_weight_kg' => 500]);   // 90 days, gain 300
        $t = $this->ov()['tiles'];
        $this->assertEqualsWithDelta(300 / 90, $t['adg']['value'], 0.0001);
    }

    public function test_daily_gain_ignores_rows_without_a_purchase_weight(): void
    {
        $this->sale(['sale_date' => '2025-02-10', 'purchase_weight_kg' => 200, 'sale_weight_kg' => 500, 'days_fed' => 100]);      // 3.0
        $this->sale(['sale_date' => '2025-02-11', 'purchase_weight_kg' => null, 'sale_weight_kg' => 900, 'days_fed' => 100]);      // no gain data
        $this->assertEqualsWithDelta(3.0, $this->ov()['tiles']['adg']['value'], 0.0001);
    }

    // ── 3 Charts ─────────────────────────────────────────────────────

    public function test_the_monthly_stack_has_one_series_per_type_and_one_value_per_month(): void
    {
        $this->farm();
        $c = $this->ov()['charts'];

        $this->assertSame(['2025-01', '2025-02', '2025-03', '2025-04', '2025-05', '2025-06'], $c['months']);
        $this->assertSame(['Baladi', 'Friesian'], array_column($c['stack'], 'name'));
        $this->assertEquals(0.06, $c['stack'][0]['v'][1]);     // Baladi, Feb
        $this->assertEquals(0.04, $c['stack'][0]['v'][2]);     // Baladi, Mar
        $this->assertEquals(0.02, $c['stack'][1]['v'][2]);     // Friesian, Mar
        $this->assertEquals(0, $c['stack'][1]['v'][1]);
    }

    public function test_more_than_five_types_are_folded_into_other_types(): void
    {
        foreach (range(1, 7) as $i) {
            $this->sale(['sale_date' => '2025-02-10', 'cattle_type' => "T{$i}", 'sale_price' => 1000 * (8 - $i)]);   // T1 biggest … T7 smallest
        }
        $s = $this->ov(['from' => '2025-02-01', 'to' => '2025-02-28'])['charts']['stack'];
        $this->assertCount(6, $s);
        $this->assertSame(['T1', 'T2', 'T3', 'T4', 'T5'], array_column(array_slice($s, 0, 5), 'name'));
        $this->assertTrue($s[5]['other']);
        $this->assertEquals(0.003, $s[5]['v'][0]);               // T6 2,000 + T7 1,000
    }

    public function test_exactly_six_types_still_fold_the_sixth_into_other_types(): void
    {
        foreach (range(1, 6) as $i) {
            $this->sale(['sale_date' => '2025-02-10', 'cattle_type' => "T{$i}", 'sale_price' => 1000 * (7 - $i)]);
        }
        $s = $this->ov(['from' => '2025-02-01', 'to' => '2025-02-28'])['charts']['stack'];
        $this->assertCount(6, $s);
        $this->assertTrue($s[5]['other']);
        $this->assertEquals(0.001, $s[5]['v'][0]);                // only T6 is in "Other types"

        DB::table('ap_sales')->where('cattle_type', 'T6')->delete();
        $this->assertCount(5, $this->ov(['from' => '2025-02-01', 'to' => '2025-02-28'])['charts']['stack']);   // exactly five: no "Other"
    }

    public function test_price_lines_give_sale_and_purchase_price_per_kg_with_gaps(): void
    {
        $this->farm();
        $p = $this->ov()['charts']['price'];
        $this->assertSame(120.0, $p['sale'][1]);                 // Feb 60,000 / 500
        $this->assertSame(92.31, $p['sale'][2]);                 // Mar 60,000 / 650
        $this->assertSame(150.0, $p['purchase'][1]);             // Feb 30,000 / 200
        $this->assertSame(128.57, $p['purchase'][2]);            // Mar 45,000 / 350
        $this->assertNull($p['sale'][0]);                        // Jan: nothing sold
        $this->assertNull($p['purchase'][5]);                    // Jun
    }

    public function test_customers_are_ranked_and_a_long_tail_becomes_other(): void
    {
        $this->farm();
        $c = $this->ov()['charts']['customers'];
        $this->assertSame(['A', 'B'], array_column($c, 'name'));
        $this->assertEquals(0.1, $c[0]['value']);

        foreach (range(1, 9) as $i) {
            $this->sale(['sale_date' => '2025-05-05', 'customer' => "K{$i}", 'sale_price' => 1000 * (10 - $i)]);
        }
        $c = $this->ov(['from' => '2025-05-01', 'to' => '2025-05-31'])['charts']['customers'];
        $this->assertCount(8, $c);
        $this->assertSame('K1', $c[0]['name']);
        $this->assertTrue($c[7]['other']);
        $this->assertEquals(0.003, $c[7]['value']);              // K8 2,000 + K9 1,000
    }

    public function test_margin_by_type_needs_five_head_and_is_sorted_best_first(): void
    {
        $this->farm();
        $this->assertSame([], $this->ov()['charts']['types']);     // nothing has 5 head

        foreach (range(1, 5) as $i) {
            $this->sale(['sale_date' => '2025-04-10', 'cattle_type' => 'Zebu', 'sale_price' => 60000, 'purchase_price' => 30000, 'feed_cost' => 10000]);      // +20,000
            $this->sale(['sale_date' => '2025-04-10', 'cattle_type' => 'Poor', 'sale_price' => 30000, 'purchase_price' => 30000, 'feed_cost' => 10000]);      // −10,000
        }
        foreach (range(1, 4) as $i) {
            $this->sale(['sale_date' => '2025-04-10', 'cattle_type' => 'Few', 'sale_price' => 90000]);        // only 4 head → left out
        }
        $t = $this->ov(['from' => '2025-04-01', 'to' => '2025-04-30'])['charts']['types'];
        $this->assertSame([['name' => 'Zebu', 'head' => 5, 'value' => 20000.0], ['name' => 'Poor', 'head' => 5, 'value' => -10000.0]], $t);
    }

    // ── 4 Attention list ─────────────────────────────────────────────

    public function test_the_hand_made_farm_raises_the_expected_flags(): void
    {
        $this->farm();
        $o = $this->ov();

        $this->assertSame(['customer_concentrated', 'gm_fell', 'adg_dropped', 'customers_lost'], $this->codes($o));
        $this->assertSame(['attn', 'attn', 'attn', 'attn'], array_column($o['insights'], 'cls'));
        $this->assertSame(['name' => 'A', 'share' => 83.0], $this->insight($o, 'customer_concentrated')['p']);
        $this->assertSame(4.2, $this->insight($o, 'gm_fell')['p']['points']);
        $this->assertSame(20.0, $this->insight($o, 'adg_dropped')['p']['pct']);
        $lost = $this->insight($o, 'customers_lost')['p'];
        $this->assertSame([1, 50000.0, 50.0], [$lost['count'], $lost['sales'], $lost['pct']]);
    }

    public function test_customer_concentration_flips_at_forty_percent(): void
    {
        foreach ([['A', 40000], ['B', 60000]] as [$c, $sp]) {
            $this->sale(['customer' => $c, 'sale_price' => $sp]);
        }
        $i = $this->insight($this->ov(), 'customer_concentrated');          // B = 60 %
        $this->assertSame('attn', $i['cls']);

        DB::table('ap_sales')->delete();
        foreach ([['A', 39000], ['B', 39000], ['C', 22000]] as [$c, $sp]) {
            $this->sale(['customer' => $c, 'sale_price' => $sp]);
        }
        $o = $this->ov();
        $i = $this->insight($o, 'customer_spread');
        $this->assertSame('done', $i['cls']);
        $this->assertSame([39.0, 100.0], [$i['p']['share'], $i['p']['top3']]);

        DB::table('ap_sales')->delete();
        foreach ([['A', 40000], ['B', 30000], ['C', 30000]] as [$c, $sp]) {
            $this->sale(['customer' => $c, 'sale_price' => $sp]);
        }
        $this->assertContains('customer_concentrated', $this->codes($this->ov()));    // exactly 40 % counts
    }

    public function test_gross_margin_up_stable_and_fell_thresholds(): void
    {
        // earlier period margin 50 %; this period 50 % (stable → "up", d = 0), 49 % (stable), 48 % (fell, exactly 2 points)
        foreach ([[50000, 'gm_up'], [49000, 'gm_stable'], [48000, 'gm_fell']] as [$mgNow, $code]) {
            DB::table('ap_sales')->delete();
            $this->sale(['sale_date' => '2024-02-01', 'sale_price' => 100000, 'purchase_price' => 50000, 'feed_cost' => 0]);
            $this->sale(['sale_date' => '2025-02-01', 'sale_price' => 100000, 'purchase_price' => 100000 - $mgNow, 'feed_cost' => 0]);
            $this->assertContains($code, $this->codes($this->ov(['from' => '2025-01-01', 'to' => '2025-12-31'])), $code);
        }
    }

    public function test_daily_gain_flags_a_drop_of_ten_percent_or_more(): void
    {
        foreach ([[2.7, 'adg_dropped'], [2.8, 'adg_steady']] as [$gainPerDay, $code]) {      // earlier 3.0 kg/day
            DB::table('ap_sales')->delete();
            $this->sale(['sale_date' => '2024-02-01', 'purchase_weight_kg' => 200, 'sale_weight_kg' => 500, 'days_fed' => 100]);                        // 3.0
            $this->sale(['sale_date' => '2025-02-01', 'purchase_weight_kg' => 200, 'sale_weight_kg' => 200 + $gainPerDay * 100, 'days_fed' => 100]);
            $this->assertContains($code, $this->codes($this->ov(['from' => '2025-01-01', 'to' => '2025-12-31'])), $code);
        }
    }

    public function test_lost_customers_need_five_percent_of_earlier_sales(): void
    {
        $this->sale(['sale_date' => '2024-02-01', 'customer' => 'Old', 'sale_price' => 5000]);
        $this->sale(['sale_date' => '2024-02-02', 'customer' => 'Stay', 'sale_price' => 95000]);
        $this->sale(['sale_date' => '2025-02-01', 'customer' => 'Stay', 'sale_price' => 95000]);
        $this->assertContains('customers_lost', $this->codes($this->ov(['from' => '2025-01-01', 'to' => '2025-12-31'])));      // exactly 5 %

        DB::table('ap_sales')->where('customer', 'Old')->update(['sale_price' => 4900]);
        DB::table('ap_sales')->where('customer', 'Stay')->where('sale_date', '2024-02-02')->update(['sale_price' => 95100]);
        $this->assertNotContains('customers_lost', $this->codes($this->ov(['from' => '2025-01-01', 'to' => '2025-12-31'])));   // 4.9 %
    }

    public function test_cattle_types_that_lose_money_need_ten_head(): void
    {
        foreach (range(1, 9) as $i) {
            $this->sale(['cattle_type' => 'Loser', 'sale_price' => 30000, 'purchase_price' => 40000]);
        }
        $this->assertNotContains('types_losing', $this->codes($this->ov()));
        $this->sale(['cattle_type' => 'Loser', 'sale_price' => 30000, 'purchase_price' => 40000]);
        $i = $this->insight($this->ov(), 'types_losing');
        $this->assertSame(1, $i['p']['count']);
        $this->assertSame([['name' => 'Loser', 'mph' => -20000.0]], $i['p']['types']);        // 30,000 − 40,000 − 10,000 feed
    }

    public function test_the_best_feeding_duration_needs_twenty_head_and_skips_unknown(): void
    {
        foreach (range(1, 20) as $i) {
            $this->sale(['sale_date' => '2025-06-10', 'days_fed' => 100, 'sale_price' => 70000]);      // 3.3 months → "4 to 6 months", +30,000
        }
        foreach (range(1, 25) as $i) {
            $this->sale(['sale_date' => '2025-06-10', 'days_fed' => 400, 'sale_price' => 45000]);      // over 12 months, +5,000
        }
        foreach (range(1, 19) as $i) {
            $this->sale(['sale_date' => '2025-06-10', 'days_fed' => 200, 'sale_price' => 99000]);      // best margin, but only 19 head
        }
        $p = $this->insight($this->ov(), 'best_duration');
        $this->assertSame(['name' => '4 to 6 months', 'mph' => 30000.0, 'head' => 20], $p['p']);
        $this->assertSame('done', $p['cls']);
    }

    public function test_bad_sales_rows_raise_the_data_check_flag(): void
    {
        $this->sale(['sale_date' => '2025-02-10', 'customer' => '']);       // missing customer name is a data check
        $i = $this->insight($this->ov(), 'checks_bad');
        $this->assertSame([1, 'checks'], [$i['p']['count'], $i['goto']]);
        $this->assertSame('attn', $i['cls']);
    }

    // ── 5 Edge cases ─────────────────────────────────────────────────

    public function test_a_period_with_no_sales_says_so(): void
    {
        $this->farm();
        $o = $this->ov(['from' => '2025-07-01', 'to' => '2025-07-31']);
        $this->assertFalse($o['has_sales']);
        $this->assertNull($o['tiles']);
        $this->assertNull($o['charts']);
        $this->assertSame([], $o['insights']);
        $this->assertSame('2025-03-20', $o['period']['as_of']);
    }

    public function test_with_no_earlier_sales_the_changes_are_blank_and_trend_lines_skipped(): void
    {
        $this->sale(['sale_date' => '2025-02-10']);
        $o = $this->ov();
        $this->assertNull($o['tiles']['sales']['change']);
        $this->assertNull($o['tiles']['gm']['points']);
        $this->assertNotContains('gm_fell', $this->codes($o));
        $this->assertNotContains('gm_up', $this->codes($o));
        $this->assertNotContains('adg_steady', $this->codes($o));
        $this->assertNotContains('customers_lost', $this->codes($o));
    }

    public function test_a_blank_customer_is_shown_as_no_name(): void
    {
        $this->sale(['customer' => null]);
        $this->assertSame('(no name)', $this->ov()['tiles']['top_customer']['name']);
    }

    public function test_zero_sales_value_gives_blank_ratios_not_errors(): void
    {
        $this->sale(['sale_price' => 0, 'sale_weight_kg' => 0, 'purchase_price' => 0, 'feed_cost' => 0]);
        $t = $this->ov()['tiles'];
        $this->assertNull($t['price']['value']);
        $this->assertNull($t['gm']['value']);
        $this->assertSame(1, $t['head']['value']);
    }

    public function test_only_this_companys_sales_are_counted(): void
    {
        $this->farm();
        $this->sale(['company_id' => 2, 'sale_date' => '2025-02-10', 'sale_price' => 999999]);
        $this->assertEquals(120000, $this->ov()['tiles']['sales']['value']);
        $this->assertEquals(999999, $this->ov(['from' => '2025-01-01', 'to' => '2025-06-30'], 2)['tiles']['sales']['value']);
        $this->assertSame(['2025-02-10', '2025-02-10'], $this->svc->dataRange(2));
    }

    public function test_cents_add_up_exactly(): void
    {
        foreach ([0.10, 0.20, 0.10, 0.20, 0.10, 0.20] as $sp) {                    // floats would give 0.8999999…
            $this->sale(['sale_price' => $sp, 'purchase_price' => 0, 'feed_cost' => 0, 'sale_weight_kg' => 1]);
        }
        $this->assertSame(0.9, $this->ov()['tiles']['sales']['value']);
    }

    public function test_only_the_chosen_dates_are_counted_boundaries_included(): void
    {
        $this->sale(['sale_date' => '2025-01-31']);
        $this->sale(['sale_date' => '2025-02-01']);
        $this->sale(['sale_date' => '2025-02-28']);
        $this->sale(['sale_date' => '2025-03-01']);
        $this->assertSame(2, $this->ov(['from' => '2025-02-01', 'to' => '2025-02-28'])['tiles']['head']['value']);
    }
}
