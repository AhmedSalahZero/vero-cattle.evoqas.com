<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ApPivotServiceTest — Methodology #59 ApPivotAnalysis ("More Analysis")
//
//  One small farm, every number worked out on paper:
//
//   Sales   2025 : Feb-10 A Baladi 60,000 (cost 40,000 margin 20,000, 500 kg, +300 kg in 100 d)
//                  Mar-15 A Baladi 40,000 (cost 30,000 margin 10,000, 400 kg, +200 kg)
//                  Mar-20 B Friesian 20,000 (cost 25,000 margin -5,000, 250 kg, +100 kg)
//           2024 : A Baladi 50,000 (cost 40,000) · C Baladi 50,000 (cost 35,000)
//   Purchase 2025: Supplier X Baladi 10 head 3,000 kg 300,000 · Supplier Y Friesian 5 head 2,000 kg 200,000
//           2024 : Supplier X Baladi 8 head 2,400 kg 240,000
//   Expenses 2025: COGS 100,000 · Marketing 20,000 · General 30,000 · Sales 10,000 · 2024: General 20,000
//
//  Groups
//   1 Cleaning the request          2 Sums, totals, order
//   3 Percent of total              4 Ratio measures
//   5 Subtotals                     6 Filters and selections
//   7 Time and ordered dimensions   8 Purchases and expenses
//   9 Profitability                10 Chart
//  11 Drill-down                   12 Company isolation, limits, bcmath
//  13 Catalogue, languages, export
// ══════════════════════════════════════════════════════════════════

use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use App\Services\ApPivotService;
use App\Services\ApReportService;
use App\Services\ApWorkbookWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class ApPivotServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private ApPivotService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        $overview = new ApOverviewService(new ApDataStore());
        $writer = new ApWorkbookWriter();
        $this->svc = new ApPivotService($overview, new ApReportService($overview, $writer), $writer);
        $this->farm();
    }

    // ── fixture ──────────────────────────────────────────────────────

    private function sale(array $o): void
    {
        $o += ['company_id' => 1, 'medicine_cost' => 0, 'days_fed' => 100];
        $this->company($o['company_id']);
        $o['purchase_date'] = CarbonImmutable::parse($o['sale_date'])->subDays($o['days_fed'])->format('Y-m-d');
        DB::table('ap_sales')->insert($o + ['created_at' => now(), 'updated_at' => now()]);
    }

    private function farm(): void
    {
        $this->sale(['sale_date' => '2025-02-10', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 60000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 200, 'purchase_price' => 30000, 'medicine_cost' => 1000, 'feed_cost' => 9000]);
        $this->sale(['sale_date' => '2025-03-15', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 40000, 'sale_weight_kg' => 400, 'purchase_weight_kg' => 200, 'purchase_price' => 20000, 'feed_cost' => 10000]);
        $this->sale(['sale_date' => '2025-03-20', 'customer' => 'B', 'cattle_type' => 'Friesian', 'sale_price' => 20000, 'sale_weight_kg' => 250, 'purchase_weight_kg' => 150, 'purchase_price' => 25000, 'feed_cost' => 0]);
        $this->sale(['sale_date' => '2024-03-10', 'customer' => 'A', 'cattle_type' => 'Baladi', 'sale_price' => 50000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 250, 'purchase_price' => 30000, 'feed_cost' => 10000]);
        $this->sale(['sale_date' => '2024-04-10', 'customer' => 'C', 'cattle_type' => 'Baladi', 'sale_price' => 50000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 250, 'purchase_price' => 30000, 'feed_cost' => 5000]);

        foreach ([['2025-01-10', 'Supplier X', 'Baladi', 10, 3000, 300000], ['2025-02-10', 'Supplier Y', 'Friesian', 5, 2000, 200000], ['2024-02-10', 'Supplier X', 'Baladi', 8, 2400, 240000]] as [$d, $s, $t, $h, $w, $p]) {
            DB::table('ap_purchases')->insert(['company_id' => 1, 'purchase_date' => $d, 'supplier' => $s, 'cattle_type' => $t, 'head_count' => $h, 'total_weight_kg' => $w, 'total_price' => $p, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([['2025-01-15', 'COGS', 'Feed', 'Hay', 100000], ['2025-02-15', 'Marketing', 'Ads', 'Online', 20000], ['2025-03-15', 'General', 'Admin', 'Rent', 30000], ['2025-03-20', 'Sales', 'Commission', 'Agents', 10000], ['2024-02-10', 'General', 'Admin', 'Rent', 20000]] as [$d, $t, $c, $n, $a]) {
            $this->expense($d, $t, $c, $n, $a);
        }
    }

    private function company(int $id): void
    {
        if (! DB::table('companies')->where('id', $id)->exists()) {
            DB::table('companies')->insert(['id' => $id]);
        }
    }

    private function expense(string $d, string $t, string $c, string $n, $a, int $co = 1): void
    {
        $this->company($co);
        DB::table('ap_expenses')->insert(['company_id' => $co, 'expense_date' => $d, 'expense_type' => $t, 'category' => $c, 'name' => $n, 'amount' => $a, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pv(array $st, string $lang = 'en', int $co = 1): array
    {
        return $this->svc->run($co, $st, $lang);
    }

    private function sv(array $o = []): array
    {
        return $o + ['mode' => 'sales', 'rows' => ['type'], 'cols' => ['y'], 'vals' => [['m' => 'sales', 'as' => 'n']]];
    }

    /** the number cells of the line with this first label, in order */
    private function line(array $r, string $first, string $kind = 'row'): array
    {
        foreach ($r['lines'] as $l) {
            if ($l['kind'] === $kind && $l['labels'][0] === $first) {
                return array_column($l['cells'], 'v');
            }
        }
        $this->fail("no $kind line starting with '$first'");
    }

    private function labels(array $r): array
    {
        return array_map(fn ($l) => $l['kind'] . ':' . implode('|', $l['labels']), $r['lines']);
    }

    private function heads(array $r): array
    {
        return array_column($r['colHeads'], 'label');
    }

    // ═══ 1 · Cleaning the request ═══════════════════════════════════

    public function test_unknown_things_are_dropped_and_never_an_error(): void
    {
        $c = $this->svc->clean(['mode' => 'nonsense', 'rows' => ['type', 'bogus', 'type'], 'cols' => ['y'], 'vals' => [['m' => 'sales', 'as' => 'zz'], ['m' => 'nope'], 'junk'], 'filters' => ['bogus' => ['x'], 'type' => ['Baladi']]]);
        $this->assertSame('sales', $c['mode']);
        $this->assertSame(['type'], $c['rows']);
        $this->assertSame([['m' => 'sales', 'as' => 'n']], $c['vals']);
        $this->assertSame(['type' => ['Baladi']], $c['filters']);
    }

    public function test_a_dimension_is_used_once_and_rows_win_over_columns(): void
    {
        $c = $this->svc->clean(['mode' => 'sales', 'rows' => ['type'], 'cols' => ['type', 'y']]);
        $this->assertSame(['type'], $c['rows']);
        $this->assertSame(['y'], $c['cols']);
    }

    public function test_ratio_measures_cannot_be_shown_as_percent_of_total(): void
    {
        $c = $this->svc->clean(['mode' => 'sales', 'vals' => [['m' => 'price', 'as' => 'gt'], ['m' => 'sales', 'as' => 'gt']]]);
        $this->assertSame('n', $c['vals'][0]['as']);
        $this->assertSame('gt', $c['vals'][1]['as']);
    }

    public function test_at_most_three_dimensions_per_side_and_six_values(): void
    {
        $c = $this->svc->clean(['mode' => 'sales', 'rows' => ['type', 'cust', 'dur', 'wb'], 'cols' => ['y', 'h', 'q', 'ym'], 'vals' => array_fill(0, 9, ['m' => 'sales'])]);
        $this->assertCount(3, $c['rows']);
        $this->assertCount(3, array_intersect($c['cols'], ['y', 'h', 'q', 'ym']));
        $this->assertCount(6, $c['vals']);
    }

    public function test_switches_default_on_and_can_be_turned_off(): void
    {
        $c = $this->svc->clean(['mode' => 'sales']);
        $this->assertTrue($c['totals'] && $c['subtotals'] && $c['chart']);
        $c = $this->svc->clean(['totals' => 'false', 'subtotals' => false, 'chart' => '0']);
        $this->assertFalse($c['totals'] || $c['subtotals'] || $c['chart']);
    }

    // ═══ 2 · Sums, totals and order ═════════════════════════════════

    public function test_sales_by_type_and_year_with_totals_and_largest_first(): void
    {
        $r = $this->pv($this->sv());
        $this->assertSame(['2024', '2025', 'Total'], $this->heads($r));
        $this->assertSame(['row:Baladi', 'row:Friesian', 'total:Grand total'], $this->labels($r));
        $this->assertEquals([100000, 100000, 200000], $this->line($r, 'Baladi'));
        $this->assertEquals([null, 20000, 20000], $this->line($r, 'Friesian'));    // nothing sold: empty, not zero
        $this->assertEquals([100000, 120000, 220000], $this->line($r, 'Grand total', 'total'));
        $this->assertSame(5, $r['lineCount']);
    }

    public function test_totals_off_removes_the_grand_line_and_the_total_column(): void
    {
        $r = $this->pv($this->sv(['totals' => false]));
        $this->assertSame(['2024', '2025'], $this->heads($r));
        $this->assertSame(['row:Baladi', 'row:Friesian'], $this->labels($r));
    }

    public function test_no_rows_gives_one_all_lines_row(): void
    {
        $r = $this->pv($this->sv(['rows' => []]));
        $this->assertSame(['All'], $r['rowDims']);
        $this->assertSame('All lines', $r['lines'][0]['labels'][0]);
        $this->assertEquals([100000, 120000, 220000], $this->line($r, 'All lines'));
    }

    public function test_no_columns_gives_one_column_per_value(): void
    {
        $r = $this->pv($this->sv(['cols' => [], 'vals' => [['m' => 'sales'], ['m' => 'head'], ['m' => 'gp']]]));
        $this->assertCount(1, $r['colHeads']);
        $this->assertEquals([200000, 4, 55000], $this->line($r, 'Baladi'));      // 60+40+50+50 · 4 head · margin 20+10+10+15
        $this->assertEquals([20000, 1, -5000], $this->line($r, 'Friesian'));
    }

    public function test_several_values_repeat_under_every_column(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'sales'], ['m' => 'head']]]));
        $this->assertEquals([100000, 2, 100000, 2, 200000, 4], $this->line($r, 'Baladi'));
        $this->assertSame(['sales', 'head'], array_column($r['vals'], 'm'));
        $this->assertSame(2, $r['lines'][0]['cells'][1]['n']);
    }

    public function test_a_cell_reports_how_many_lines_stand_behind_it(): void
    {
        $r = $this->pv($this->sv());
        $this->assertSame([2, 2, 4], array_column($r['lines'][0]['cells'], 'n'));
        $this->assertSame([0, 1, 1], array_column($r['lines'][1]['cells'], 'n'));
    }

    // ═══ 3 · Percent of total ═══════════════════════════════════════

    public function test_percent_of_column_total(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'sales', 'as' => 'ct']]]));
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Baladi')[0], 0.0001);          // 2024: only Baladi
        $this->assertEqualsWithDelta(83.3333, $this->line($r, 'Baladi')[1], 0.0001);        // 100,000 / 120,000
        $this->assertEqualsWithDelta(16.6667, $this->line($r, 'Friesian')[1], 0.0001);
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Grand total', 'total')[1], 0.0001);
    }

    public function test_percent_of_row_total(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'sales', 'as' => 'rt']]]));
        $this->assertEqualsWithDelta(50.0, $this->line($r, 'Baladi')[1], 0.0001);           // 100,000 of 200,000
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Baladi')[2], 0.0001);          // its own total column
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Friesian')[1], 0.0001);
    }

    public function test_percent_of_grand_total(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'sales', 'as' => 'gt']]]));
        $this->assertEqualsWithDelta(45.4545, $this->line($r, 'Baladi')[1], 0.0001);        // 100,000 / 220,000
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Grand total', 'total')[2], 0.0001);
    }

    public function test_percent_of_a_total_that_is_zero_is_empty(): void
    {
        $r = $this->pv($this->sv(['rows' => ['type'], 'cols' => ['y'], 'vals' => [['m' => 'gp', 'as' => 'ct']], 'filters' => ['cust' => ['B']]]));
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Friesian')[0], 0.0001);        // one head, margin -5,000 of -5,000
        // a column whose total is exactly 0 gives nothing, never a division error
        $this->sale(['company_id' => 3, 'sale_date' => '2025-05-05', 'customer' => 'Z', 'cattle_type' => 'T', 'sale_price' => 10000, 'sale_weight_kg' => 300, 'purchase_weight_kg' => 200, 'purchase_price' => 10000, 'feed_cost' => 0]);
        $z = $this->pv($this->sv(['vals' => [['m' => 'gp', 'as' => 'ct']]]), 'en', 3);
        $this->assertNull($this->line($z, 'T')[0]);
    }

    // ═══ 4 · Ratio measures ═════════════════════════════════════════

    public function test_price_per_kg_is_total_money_over_total_kg(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'price']]]));
        $this->assertEqualsWithDelta(111.1111, $this->line($r, 'Baladi')[1], 0.0001);        // (60,000 + 40,000) / (500 + 400)
        $this->assertEqualsWithDelta(80.0, $this->line($r, 'Friesian')[1], 0.0001);          // 20,000 / 250
        $this->assertEqualsWithDelta(200000 / 1900, $this->line($r, 'Baladi')[2], 0.0001);   // total column is a ratio of sums, not a sum of ratios
    }

    public function test_margin_per_head_and_gross_margin_percent(): void
    {
        $r = $this->pv($this->sv(['rows' => [], 'vals' => [['m' => 'mph'], ['m' => 'gm']]]));
        // 2025: margin 25,000 over 3 head = 8,333.33 · 25,000 / 120,000 = 20.8333 %
        $l = array_column($r['lines'][0]['cells'], 'v');
        $this->assertEqualsWithDelta(8333.3333, $l[2], 0.0001);
        $this->assertEqualsWithDelta(20.8333, $l[3], 0.0001);
        $this->assertTrue($r['vals'][1]['pc']);
    }

    public function test_daily_gain_and_days_fed(): void
    {
        $r = $this->pv($this->sv(['vals' => [['m' => 'adg'], ['m' => 'days']]]));
        $l = $this->line($r, 'Baladi');
        $this->assertEqualsWithDelta(2.5, $l[2], 0.0001);                                   // 2025: (300 + 200) kg / 200 days
        $this->assertEqualsWithDelta(100.0, $l[3], 0.0001);
    }

    public function test_a_ratio_with_no_denominator_is_empty(): void
    {
        $this->sale(['company_id' => 4, 'sale_date' => '2025-05-05', 'customer' => 'Z', 'cattle_type' => 'T', 'sale_price' => 10000, 'sale_weight_kg' => null, 'purchase_weight_kg' => 200, 'purchase_price' => 1, 'feed_cost' => 0]);
        $r = $this->pv($this->sv(['vals' => [['m' => 'adg']]]), 'en', 4);
        $this->assertNull($this->line($r, 'T')[0]);
    }

    // ═══ 5 · Subtotals ══════════════════════════════════════════════

    public function test_two_row_dimensions_give_group_subtotals(): void
    {
        $r = $this->pv($this->sv(['rows' => ['type', 'cust'], 'cols' => []]));
        $this->assertSame(['row:Baladi|A', 'row:|C', 'sub:Baladi total', 'row:Friesian|B', 'sub:Friesian total', 'total:Grand total'], $this->labels($r));
        $this->assertEquals([150000], $this->line($r, 'Baladi'));
        $this->assertEquals([200000], $this->line($r, 'Baladi total', 'sub'));
        $this->assertEquals([20000], $this->line($r, 'Friesian total', 'sub'));
        $this->assertEquals([220000], $this->line($r, 'Grand total', 'total'));
        $this->assertSame(['Baladi'], $r['lines'][2]['r']);
        $this->assertSame(['Baladi', 'A'], $r['lines'][0]['r']);
    }

    public function test_subtotals_off_keeps_only_the_rows(): void
    {
        $r = $this->pv($this->sv(['rows' => ['type', 'cust'], 'cols' => [], 'subtotals' => false]));
        $this->assertSame(['row:Baladi|A', 'row:|C', 'row:Friesian|B', 'total:Grand total'], $this->labels($r));
    }

    public function test_subtotal_percent_uses_the_group_as_its_own_row_total(): void
    {
        $r = $this->pv($this->sv(['rows' => ['type', 'cust'], 'cols' => ['y'], 'vals' => [['m' => 'sales', 'as' => 'rt']]]));
        $sub = $this->line($r, 'Baladi total', 'sub');
        $this->assertEqualsWithDelta(50.0, $sub[0], 0.0001);                                 // 2024: 100,000 of the group's 200,000
        $this->assertEqualsWithDelta(100.0, $sub[2], 0.0001);
    }

    public function test_groups_are_ordered_by_their_group_total_and_stay_together(): void
    {
        $this->sale(['sale_date' => '2025-04-04', 'customer' => 'B', 'cattle_type' => 'Friesian', 'sale_price' => 500000, 'sale_weight_kg' => 600, 'purchase_weight_kg' => 300, 'purchase_price' => 1, 'feed_cost' => 0]);
        $r = $this->pv($this->sv(['rows' => ['type', 'cust'], 'cols' => []]));
        $this->assertSame('row:Friesian|B', $this->labels($r)[0]);                           // Friesian 520,000 now beats Baladi 200,000
        $this->assertSame('sub:Friesian total', $this->labels($r)[1]);
        $this->assertSame('row:Baladi|A', $this->labels($r)[2]);
    }

    // ═══ 6 · Filters and selections ═════════════════════════════════

    public function test_a_filter_keeps_only_the_chosen_values(): void
    {
        $r = $this->pv($this->sv(['filters' => ['type' => ['Friesian']]]));
        $this->assertSame(1, $r['lineCount']);
        $this->assertEquals([20000, 20000], $this->line($r, 'Grand total', 'total'));      // only 2025 has a column left
    }

    public function test_filters_on_two_dimensions_both_apply(): void
    {
        $r = $this->pv($this->sv(['filters' => ['type' => ['Baladi'], 'y' => ['2024']]]));
        $this->assertSame(2, $r['lineCount']);
    }

    public function test_a_selection_applies_only_to_a_dimension_in_use(): void
    {
        $unused = $this->pv($this->sv(['sel' => ['cust' => ['A']]]));
        $this->assertSame(5, $unused['lineCount']);                                          // customer is not in rows or columns: ignored
        $used = $this->pv($this->sv(['rows' => ['cust'], 'sel' => ['cust' => ['A']]]));
        $this->assertSame(3, $used['lineCount']);
        $this->assertSame(['row:A', 'total:Grand total'], $this->labels($used));
    }

    public function test_nothing_matching_gives_an_empty_result(): void
    {
        $r = $this->pv($this->sv(['filters' => ['type' => ['Goat']]]));
        $this->assertSame('norows', $r['empty']);
        $this->assertSame(0, $r['lineCount']);
        $this->assertSame([], $r['lines']);
    }

    public function test_no_value_chosen_gives_an_empty_result(): void
    {
        $r = $this->pv($this->sv(['vals' => []]));
        $this->assertSame('novalues', $r['empty']);
    }

    // ═══ 7 · Time and ordered dimensions ════════════════════════════

    public function test_quarter_half_and_month_keys(): void
    {
        $q = $this->pv($this->sv(['rows' => [], 'cols' => ['q']]));
        $this->assertSame(['2024 Q1', '2024 Q2', '2025 Q1', 'Total'], $this->heads($q));
        $h = $this->pv($this->sv(['rows' => [], 'cols' => ['h']]));
        $this->assertSame(['2024 H1', '2025 H1', 'Total'], $this->heads($h));
        $m = $this->pv($this->sv(['rows' => [], 'cols' => ['ym']]));
        $this->assertSame(['Mar 24', 'Apr 24', 'Feb 25', 'Mar 25', 'Total'], $this->heads($m));
        $this->assertSame(['2024-03'], $m['colHeads'][0]['key']);                            // the raw key goes back for drill-down
    }

    public function test_second_half_year_is_h2_and_quarter_four_is_q4(): void
    {
        $this->sale(['sale_date' => '2025-12-31', 'customer' => 'Z', 'cattle_type' => 'Baladi', 'sale_price' => 1, 'sale_weight_kg' => 1, 'purchase_weight_kg' => 1, 'purchase_price' => 0, 'feed_cost' => 0]);
        $this->sale(['sale_date' => '2025-07-01', 'customer' => 'Z', 'cattle_type' => 'Baladi', 'sale_price' => 1, 'sale_weight_kg' => 1, 'purchase_weight_kg' => 1, 'purchase_price' => 0, 'feed_cost' => 0]);
        $this->assertContains('2025 H2', $this->heads($this->pv($this->sv(['rows' => [], 'cols' => ['h']]))));
        $q = $this->heads($this->pv($this->sv(['rows' => [], 'cols' => ['q']])));
        $this->assertContains('2025 Q4', $q);
        $this->assertContains('2025 Q3', $q);
    }

    public function test_weight_bands_come_in_natural_order_not_by_size_of_sales(): void
    {
        $r = $this->pv($this->sv(['rows' => ['wb'], 'cols' => [], 'vals' => [['m' => 'head']]]));
        $this->assertSame(['row:Under 350 kg', 'row:350 to 450 kg', 'row:450 to 550 kg', 'total:Grand total'], $this->labels($r));
        $this->assertEquals([3], $this->line($r, '450 to 550 kg'));
    }

    public function test_feeding_duration_is_ordered_and_purchase_year_is_a_time_dimension(): void
    {
        $this->sale(['sale_date' => '2025-06-01', 'customer' => 'Z', 'cattle_type' => 'Baladi', 'sale_price' => 1000000, 'sale_weight_kg' => 500, 'purchase_weight_kg' => 250, 'purchase_price' => 1, 'feed_cost' => 0, 'days_fed' => 60]);
        $r = $this->pv($this->sv(['rows' => ['dur'], 'cols' => [], 'vals' => [['m' => 'sales']]]));
        $this->assertSame('row:1 to 3 months', $this->labels($r)[0]);                        // biggest sale, but ordered by duration
        $this->assertSame('row:4 to 6 months', $this->labels($r)[1]);
        $py = $this->pv($this->sv(['rows' => ['py'], 'cols' => []]));
        $this->assertSame(['row:2023', 'row:2024', 'row:2025', 'total:Grand total'], $this->labels($py));
    }

    // ═══ 8 · Purchases and expenses ═════════════════════════════════

    public function test_purchases_by_supplier_and_year(): void
    {
        $r = $this->pv(['mode' => 'purchases', 'rows' => ['supplier'], 'cols' => ['y'], 'vals' => [['m' => 'spend']]]);
        $this->assertSame(['row:Supplier X', 'row:Supplier Y', 'total:Grand total'], $this->labels($r));
        $this->assertEquals([240000, 300000, 540000], $this->line($r, 'Supplier X'));
        $this->assertEquals([null, 200000, 200000], $this->line($r, 'Supplier Y'));
    }

    public function test_purchase_price_per_kg_per_head_and_average_weight(): void
    {
        $r = $this->pv(['mode' => 'purchases', 'rows' => ['type'], 'cols' => [], 'vals' => [['m' => 'ppk'], ['m' => 'pph'], ['m' => 'avgw'], ['m' => 'batches'], ['m' => 'head'], ['m' => 'kg']]]);
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Baladi')[0], 0.0001);           // 540,000 / 5,400 kg
        $this->assertEqualsWithDelta(30000.0, $this->line($r, 'Baladi')[1], 0.0001);         // 540,000 / 18 head
        $this->assertEqualsWithDelta(300.0, $this->line($r, 'Baladi')[2], 0.0001);           // 5,400 kg / 18 head
        $this->assertEquals([2, 18, 5400], array_slice($this->line($r, 'Baladi'), 3));
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'Friesian')[0], 0.0001);         // 200,000 / 2,000
    }

    public function test_a_purchase_without_a_supplier_is_grouped_as_none(): void
    {
        DB::table('ap_purchases')->insert(['company_id' => 1, 'purchase_date' => '2025-05-01', 'supplier' => '', 'cattle_type' => 'Baladi', 'head_count' => 1, 'total_weight_kg' => 100, 'total_price' => 5000, 'created_at' => now(), 'updated_at' => now()]);
        $r = $this->pv(['mode' => 'purchases', 'rows' => ['supplier'], 'cols' => [], 'vals' => [['m' => 'spend']]]);
        $this->assertContains('row:(none)', $this->labels($r));
    }

    public function test_expenses_by_type_and_category_with_subtotals(): void
    {
        $r = $this->pv(['mode' => 'expenses', 'rows' => ['etype', 'cat'], 'cols' => ['y'], 'vals' => [['m' => 'amount']]]);
        $this->assertSame(['row:COGS|Feed', 'sub:COGS total', 'row:General|Admin', 'sub:General total', 'row:Marketing|Ads', 'sub:Marketing total', 'row:Sales|Commission', 'sub:Sales total', 'total:Grand total'], $this->labels($r));
        $this->assertEquals([null, 100000, 100000], $this->line($r, 'COGS total', 'sub'));
        $this->assertEquals([20000, 30000, 50000], $this->line($r, 'General total', 'sub'));
        $this->assertEquals([20000, 160000, 180000], $this->line($r, 'Grand total', 'total'));
    }

    public function test_expense_cost_structure_as_percent_of_a_quarter(): void
    {
        $r = $this->pv(['mode' => 'expenses', 'rows' => ['etype'], 'cols' => ['q'], 'vals' => [['m' => 'amount', 'as' => 'ct']]]);
        $this->assertSame(['2024 Q1', '2025 Q1', 'Total'], $this->heads($r));
        $this->assertEqualsWithDelta(62.5, $this->line($r, 'COGS')[1], 0.0001);               // 100,000 of 160,000
        $this->assertEqualsWithDelta(100.0, $this->line($r, 'General')[0], 0.0001);
    }

    public function test_expenses_count_lines(): void
    {
        $r = $this->pv(['mode' => 'expenses', 'rows' => ['etype'], 'cols' => [], 'vals' => [['m' => 'lines']]]);
        $this->assertEquals([2], $this->line($r, 'General'));
    }

    // ═══ 9 · Profitability ══════════════════════════════════════════

    public function test_profit_and_loss_by_year(): void
    {
        $r = $this->pv(['mode' => 'profit', 'rows' => [], 'cols' => ['y'], 'vals' => [['m' => 'sales'], ['m' => 'direct'], ['m' => 'gp'], ['m' => 'opex'], ['m' => 'op'], ['m' => 'cogsx']]]);
        $this->assertSame(['2024', '2025', 'Total'], $this->heads($r));
        $l = array_column($r['lines'][0]['cells'], 'v');
        // 2024: 100,000 sales · 75,000 direct · 25,000 gross · 20,000 expenses · 5,000 operating · no COGS-type
        $this->assertEquals([100000, 75000, 25000, 20000, 5000, 0], array_slice($l, 0, 6));
        // 2025: 120,000 · 95,000 · 25,000 · 60,000 (marketing 20 + general 30 + sales 10; COGS-type left out) · -35,000 · 100,000 info only
        $this->assertEquals([120000, 95000, 25000, 60000, -35000, 100000], array_slice($l, 6, 6));
    }

    public function test_profit_margins(): void
    {
        $r = $this->pv(['mode' => 'profit', 'rows' => [], 'cols' => ['y'], 'vals' => [['m' => 'gm'], ['m' => 'om']]]);
        $l = array_column($r['lines'][0]['cells'], 'v');
        $this->assertEqualsWithDelta(25.0, $l[0], 0.0001);                                    // 2024: 25,000 / 100,000
        $this->assertEqualsWithDelta(5.0, $l[1], 0.0001);
        $this->assertEqualsWithDelta(20.8333, $l[2], 0.0001);                                 // 2025
        $this->assertEqualsWithDelta(-29.1667, $l[3], 0.0001);                                // -35,000 / 120,000
    }

    public function test_profit_percent_of_total_works_on_money_measures_only(): void
    {
        $r = $this->pv(['mode' => 'profit', 'rows' => [], 'cols' => ['y'], 'vals' => [['m' => 'opex', 'as' => 'rt']]]);
        $this->assertEqualsWithDelta(25.0, array_column($r['lines'][0]['cells'], 'v')[0], 0.0001);   // 20,000 of 80,000
    }

    // ═══ 10 · Chart ═════════════════════════════════════════════════

    public function test_chart_with_a_time_column_is_a_line_chart_in_millions(): void
    {
        $c = $this->pv($this->sv())['chart'];
        $this->assertSame('lines', $c['kind']);
        $this->assertSame(['2024', '2025'], $c['labels']);
        $this->assertEquals([0.1, 0.1], $c['series'][0]['v']);
        $this->assertSame('Baladi', $c['series'][0]['name']);
        $this->assertEquals([null, 0.02], $c['series'][1]['v']);
        $this->assertSame('EGP m', $c['unit']);
        $this->assertSame('Sales (EGP) by Cattle type and Year', $c['title']);
    }

    public function test_chart_without_columns_is_a_bar_chart_of_the_rows(): void
    {
        $c = $this->pv($this->sv(['cols' => []]))['chart'];
        $this->assertSame('hbar', $c['kind']);
        $this->assertSame(['Baladi', 'Friesian'], $c['labels']);
        $this->assertEquals([0.2, 0.02], $c['series'][0]['v']);
    }

    public function test_chart_with_non_time_columns_is_stacked_unless_something_is_negative(): void
    {
        $this->assertSame('stack', $this->pv($this->sv(['rows' => ['type'], 'cols' => ['cust']]))['chart']['kind']);
        $this->assertSame('group', $this->pv($this->sv(['rows' => ['type'], 'cols' => ['cust'], 'vals' => [['m' => 'gp']]]))['chart']['kind']);   // Friesian lost money
    }

    public function test_chart_uses_the_first_value_and_shows_percent_as_such(): void
    {
        $c = $this->pv($this->sv(['vals' => [['m' => 'sales', 'as' => 'ct'], ['m' => 'head']]]))['chart'];
        $this->assertSame('% of column total', $c['unit']);
        $this->assertEqualsWithDelta(83.3333, $c['series'][0]['v'][1], 0.0001);
    }

    public function test_chart_can_be_switched_off(): void
    {
        $this->assertNull($this->pv($this->sv(['chart' => false]))['chart']);
    }

    public function test_chart_shows_at_most_seven_series_and_fourteen_bars(): void
    {
        foreach (range(1, 20) as $i) {
            $this->sale(['sale_date' => '2025-05-05', 'customer' => "K$i", 'cattle_type' => 'Baladi', 'sale_price' => 1000 + $i, 'sale_weight_kg' => 300, 'purchase_weight_kg' => 200, 'purchase_price' => 1, 'feed_cost' => 0]);
        }
        $this->assertCount(7, $this->pv($this->sv(['rows' => ['cust'], 'cols' => ['y']]))['chart']['series']);
        $this->assertCount(14, $this->pv($this->sv(['rows' => ['cust'], 'cols' => []]))['chart']['labels']);
    }

    // ═══ 11 · Drill-down ════════════════════════════════════════════

    public function test_drill_lists_the_lines_behind_a_cell(): void
    {
        $d = $this->svc->drill(1, $this->sv() + ['row' => ['Baladi'], 'col' => ['2025']]);
        $this->assertSame(2, $d['count']);
        $this->assertEquals(100000, $d['sum']);
        $this->assertSame(['2025-02-10', '2025-03-15'], array_column($d['rows'], 'date'));
        $this->assertEquals([60000, 40000], array_column($d['rows'], 'sp'));
        $this->assertSame('Sale date', $d['cols'][0]['l']);
    }

    public function test_drill_of_a_subtotal_and_of_the_grand_total_uses_a_shorter_key(): void
    {
        $sub = $this->svc->drill(1, $this->sv(['rows' => ['type', 'cust'], 'cols' => []]) + ['row' => ['Baladi'], 'col' => []]);
        $this->assertSame(4, $sub['count']);
        $all = $this->svc->drill(1, $this->sv() + ['row' => [], 'col' => []]);
        $this->assertSame(5, $all['count']);
        $this->assertEquals(220000, $all['sum']);
    }

    public function test_drill_respects_the_filters_of_the_table(): void
    {
        $d = $this->svc->drill(1, $this->sv(['filters' => ['cust' => ['A']]]) + ['row' => [], 'col' => []]);
        $this->assertSame(3, $d['count']);
    }

    public function test_drill_shows_at_most_200_lines_but_reports_the_true_count_and_sum(): void
    {
        foreach (range(1, 205) as $i) {
            $this->sale(['company_id' => 5, 'sale_date' => '2025-05-05', 'customer' => 'Z', 'cattle_type' => 'T', 'sale_price' => 100, 'sale_weight_kg' => 300, 'purchase_weight_kg' => 200, 'purchase_price' => 1, 'feed_cost' => 0]);
        }
        $d = $this->svc->drill(5, $this->sv() + ['row' => [], 'col' => []]);
        $this->assertSame(205, $d['count']);
        $this->assertSame(200, $d['shown']);
        $this->assertCount(200, $d['rows']);
        $this->assertEquals(20500, $d['sum']);
    }

    public function test_drill_for_purchases_expenses_and_profit(): void
    {
        $p = $this->svc->drill(1, ['mode' => 'purchases', 'rows' => ['supplier'], 'cols' => [], 'vals' => [['m' => 'spend']], 'row' => ['Supplier X'], 'col' => []]);
        $this->assertSame(2, $p['count']);
        $this->assertEquals(540000, $p['sum']);
        $e = $this->svc->drill(1, ['mode' => 'expenses', 'rows' => ['etype'], 'cols' => [], 'vals' => [['m' => 'amount']], 'row' => ['General'], 'col' => []]);
        $this->assertEquals(50000, $e['sum']);
        $this->assertSame(['Rent', 'Rent'], array_column($e['rows'], 'name'));
        $f = $this->svc->drill(1, ['mode' => 'profit', 'rows' => [], 'cols' => ['y'], 'vals' => [['m' => 'sales']], 'row' => [], 'col' => ['2025']]);
        $this->assertSame(3 + 4, $f['count']);                                                // 3 head sold + the 4 expense lines of 2025
        $this->assertNull($f['sum']);
    }

    // ═══ 12 · Company isolation, limits, bcmath ═════════════════════

    public function test_another_company_never_appears(): void
    {
        $this->sale(['company_id' => 2, 'sale_date' => '2025-02-10', 'customer' => 'Spy', 'cattle_type' => 'Baladi', 'sale_price' => 999999, 'sale_weight_kg' => 300, 'purchase_weight_kg' => 200, 'purchase_price' => 1, 'feed_cost' => 0]);
        $this->assertEquals(220000, $this->line($this->pv($this->sv(['rows' => []])), 'Grand total', 'total')[2]);
        $this->assertSame(['Spy'], array_column($this->svc->values(2, 'sales', 'cust', 'en'), 'v'));
        $this->assertSame(['A', 'B', 'C'], array_column($this->svc->values(1, 'sales', 'cust', 'en'), 'v'));
    }

    public function test_a_very_large_table_is_cut_but_the_totals_still_cover_everything(): void
    {
        $this->company(6);
        $rows = [];
        foreach (range(1, 1010) as $i) {
            $rows[] = ['company_id' => 6, 'purchase_date' => '2025-05-01', 'supplier' => 'S' . str_pad((string) $i, 5, '0', STR_PAD_LEFT), 'cattle_type' => 'T', 'head_count' => 1, 'total_weight_kg' => 100, 'total_price' => 10, 'created_at' => now(), 'updated_at' => now()];
        }
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('ap_purchases')->insert($chunk);
        }
        $r = $this->pv(['mode' => 'purchases', 'rows' => ['supplier'], 'cols' => [], 'vals' => [['m' => 'spend']]], 'en', 6);
        $this->assertTrue($r['truncated']);
        $this->assertCount(1001, $r['lines']);                                                // 1,000 rows + the grand total
        $this->assertEquals(10100, $this->line($r, 'Grand total', 'total')[0]);
        $this->assertSame(1010, $r['lineCount']);
    }

    public function test_money_is_added_exactly(): void
    {
        $this->expense('2025-01-01', 'General', 'X', 'a', '0.10', 7);
        $this->expense('2025-01-02', 'General', 'X', 'b', '0.20', 7);
        $r = $this->pv(['mode' => 'expenses', 'rows' => ['etype'], 'cols' => [], 'vals' => [['m' => 'amount']]], 'en', 7);
        $this->assertSame(0.3, $this->line($r, 'General')[0]);                               // float 0.1 + 0.2 would give 0.30000000000000004
    }

    public function test_repeating_decimals_do_not_drift(): void
    {
        foreach ([1, 1, 1] as $i) {
            $this->sale(['company_id' => 8, 'sale_date' => '2025-02-0' . $i, 'customer' => 'Z', 'cattle_type' => 'T', 'sale_price' => 100, 'sale_weight_kg' => 300, 'purchase_weight_kg' => 200, 'purchase_price' => 1, 'feed_cost' => 0]);
        }
        $r = $this->pv($this->sv(['cols' => [], 'vals' => [['m' => 'sales', 'as' => 'gt']]]), 'en', 8);
        $this->assertSame(100.0, $this->line($r, 'T')[0]);
    }

    // ═══ 13 · Catalogue, languages, export ══════════════════════════

    public function test_meta_lists_the_modes_with_their_lines_dimensions_measures_and_quick_views(): void
    {
        $m = $this->svc->meta('en', 1);
        $this->assertSame(['sales', 'purchases', 'expenses', 'profit'], array_column($m['modes'], 'id'));
        $this->assertSame([5, 3, 5, 5], array_column($m['modes'], 'lines'));
        $sales = $m['modes'][0];
        $this->assertSame(['y', 'h', 'q', 'ym', 'type', 'cust', 'dur', 'wb', 'py'], array_column($sales['dims'], 'k'));
        $this->assertCount(12, $sales['meas']);
        $this->assertSame('ratio', collect($sales['meas'])->firstWhere('k', 'gm')['kind']);
        $this->assertCount(6, $sales['presets']);
        $this->assertSame(['type'], $sales['presets'][0]['rows']);
        $this->assertSame(['y', 'h', 'q', 'ym'], array_column($m['modes'][3]['dims'], 'k'));
        $this->assertSame(0, $this->svc->meta('en', 99)['modes'][0]['lines']);
    }

    public function test_every_quick_view_runs_and_gives_a_table(): void
    {
        foreach ($this->svc->meta('en', 1)['modes'] as $mode) {
            foreach ($mode['presets'] as $p) {
                $r = $this->svc->run(1, ['mode' => $mode['id'], 'rows' => $p['rows'], 'cols' => $p['cols'], 'vals' => $p['vals']]);
                $this->assertNull($r['empty'], $mode['id'] . ': ' . $p['l']);
                $this->assertNotEmpty($r['lines']);
            }
        }
    }

    public function test_values_of_a_dimension_come_in_display_order(): void
    {
        $this->assertSame(['2024', '2025'], array_column($this->svc->values(1, 'sales', 'y', 'en'), 'v'));
        $this->assertSame(['Under 350 kg', '350 to 450 kg', '450 to 550 kg'], array_column($this->svc->values(1, 'sales', 'wb', 'en'), 'v'));
        $m = $this->svc->values(1, 'sales', 'ym', 'ar');
        $this->assertSame('2024-03', $m[0]['v']);
        $this->assertSame('مارس 24', $m[0]['l']);
    }

    public function test_an_unknown_dimension_is_404(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->svc->values(1, 'sales', 'bogus', 'en');
    }

    public function test_arabic_labels(): void
    {
        $r = $this->pv($this->sv(['rows' => ['type', 'cust'], 'cols' => []]), 'ar');
        $this->assertSame(['نوع الماشية', 'العميل'], $r['rowDims']);
        $this->assertSame('الإجمالي العام', end($r['lines'])['labels'][0]);
        $this->assertSame('sub:Baladi الإجمالي', $this->labels($r)[2]);
        $this->assertSame('المبيعات (جنيه)', $r['vals'][0]['l']);
        $this->assertSame('الإجمالي', $this->pv($this->sv(), 'ar')['colHeads'][2]['label']);
    }

    public function test_the_export_is_a_workbook_with_the_same_numbers(): void
    {
        $bin = $this->svc->export($this->pv($this->sv()));
        $this->assertSame('PK', substr($bin, 0, 2));
        $f = tempnam(sys_get_temp_dir(), 'pv') . '.xlsx';
        file_put_contents($f, $bin);
        $ws = IOFactory::load($f)->getActiveSheet();
        unlink($f);
        $rows = $ws->toArray();
        $this->assertSame('Sales — Pivot analysis', $rows[0][0]);
        $this->assertSame(['Cattle type', '2024', '2025', 'Total'], array_slice($rows[2], 0, 4));
        $this->assertSame('Baladi', $rows[3][0]);
        $this->assertEquals(100000, $rows[3][1]);
        $this->assertEquals(200000, $rows[3][3]);
        $this->assertSame('Grand total', $rows[5][0]);
        $this->assertEquals(220000, $rows[5][3]);
    }

    public function test_the_export_names_every_value_when_there_are_several(): void
    {
        $bin = $this->svc->export($this->pv($this->sv(['vals' => [['m' => 'sales'], ['m' => 'head']]])));
        $f = tempnam(sys_get_temp_dir(), 'pv') . '.xlsx';
        file_put_contents($f, $bin);
        $rows = IOFactory::load($f)->getActiveSheet()->toArray();
        unlink($f);
        $this->assertSame('2024 — Sales (EGP)', $rows[2][1]);
        $this->assertSame('2024 — Head sold', $rows[2][2]);
    }

    public function test_the_export_of_an_empty_table_says_so(): void
    {
        $bin = $this->svc->export($this->pv($this->sv(['filters' => ['type' => ['Goat']]])));
        $f = tempnam(sys_get_temp_dir(), 'pv') . '.xlsx';
        file_put_contents($f, $bin);
        $rows = IOFactory::load($f)->getActiveSheet()->toArray();
        unlink($f);
        $this->assertSame('No lines match these filters.', $rows[2][0]);
    }
}
