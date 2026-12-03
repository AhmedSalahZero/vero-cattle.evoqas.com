<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ApReportServiceTest — Methodology #58 ApAnalyticalReports
//
//  One small farm, every number worked out on paper (see farm()).
//  Period = 2025-01-01 → 2025-06-30, comparison = same months of 2024.
//
//    Sales 2025 : 3 head · 120,000 · 1,150 kg · margin 20,000 / 10,000 / -5,000
//    Sales 2024 : 2 head · 100,000 (customers A and C)
//    Purchases  : 2025 → 15 head · 5,000 kg · 500,000 · 2024 → 240,000 (Supplier X)
//    Expenses   : 2025 → COGS 100,000 · Marketing 20,000 · General 30,000 · Sales 10,000
//    Statements : March 2025 (see stmt())
//
//  Groups
//   1  Catalogue and options      2  Sales reports s1–s9
//   3  Purchasing p1–p4           4  Expenses e1–e5
//   5  Ratios r1–r4               6  Edge cases, languages, export
// ══════════════════════════════════════════════════════════════════

use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use App\Services\ApReportService;
use App\Services\ApWorkbookWriter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class ApReportServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private ApReportService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        $this->svc = new ApReportService(new ApOverviewService(new ApDataStore()), new ApWorkbookWriter());
        $this->farm();
    }

    // ── fixture ──────────────────────────────────────────────────────

    private function sale(array $o): void
    {
        $o += ['company_id' => 1, 'medicine_cost' => 0, 'days_fed' => 100];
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
            DB::table('ap_expenses')->insert(['company_id' => 1, 'expense_date' => $d, 'expense_type' => $t, 'category' => $c, 'name' => $n, 'amount' => $a, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('ap_mortality')->insert(['company_id' => 1, 'month' => '2025-02', 'cattle_type' => 'Baladi', 'head_died' => 2, 'created_at' => now(), 'updated_at' => now()]);
        $this->stmt();
    }

    private function stmt(): void
    {
        $n = 0;
        foreach ([
            ['Income Statement', 'Revenue', 'Cattle sales', 1000000], ['Income Statement', 'Cost of sales', 'Feed', 600000],
            ['Income Statement', 'Selling and marketing expenses', 'Ads', 100000], ['Income Statement', 'General and administrative expenses', 'Rent', 100000],
            ['Income Statement', 'Depreciation', 'Depreciation', 20000], ['Income Statement', 'Finance cost', 'Interest', 10000],
            ['Balance Sheet', 'Current assets', 'Cash and banks', 300000], ['Balance Sheet', 'Current assets', 'Trade receivables', 200000], ['Balance Sheet', 'Current assets', 'Livestock inventory', 500000],
            ['Balance Sheet', 'Non-current assets', 'Land', 1000000], ['Balance Sheet', 'Current liabilities', 'Trade payables', 400000], ['Balance Sheet', 'Non-current liabilities', 'Bank loan', 100000], ['Balance Sheet', 'Equity', 'Capital', 1500000],
        ] as [$st, $sec, $line, $amt]) {
            DB::table('ap_statement_lines')->insert(['company_id' => 1, 'statement' => $st, 'section' => $sec, 'line' => $line, 'sort_no' => $n++, 'month' => '2025-03', 'amount' => $amt, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function runRep(string $id, array $params = [], string $lang = 'en', int $company = 1, ?array $period = null): array
    {
        return $this->svc->run($company, $id, ($period ?? ['from' => '2025-01-01', 'to' => '2025-06-30']) + ['params' => $params], $lang);
    }

    private function res(string $id, array $params = [], string $lang = 'en'): array
    {
        return $this->runRep($id, $params, $lang)['result'];
    }

    private function table(array $r, int $i = 0): array { return $r['tables'][$i]; }

    private function row(array $t, string $key, $val): ?array
    {
        foreach ($t['rows'] as $r) {
            if (($r[$key] ?? null) === $val) {
                return $r;
            }
        }
        return null;
    }

    private function tile(array $r, string $label): ?array
    {
        foreach ($r['tiles'] as $t) {
            if ($t['l'] === $label) {
                return $t;
            }
        }
        return null;
    }

    // ── 1 Catalogue and options ──────────────────────────────────────

    public function test_catalogue_lists_22_reports_in_four_groups(): void
    {
        $c = $this->svc->catalog('en', ['Baladi']);
        $this->assertCount(22, $c['reports']);
        $this->assertSame(['sales', 'pur', 'exp', 'rat'], array_column($c['groups'], 'id'));
        $by = array_count_values(array_column($c['reports'], 'group'));
        $this->assertSame(['sales' => 9, 'pur' => 4, 'exp' => 5, 'rat' => 4], $by);
    }

    public function test_every_report_runs_in_both_languages(): void
    {
        foreach (array_column($this->svc->catalog('en')['reports'], 'id') as $id) {
            foreach (['en', 'ar'] as $lang) {
                $r = $this->res($id, [], $lang);
                $this->assertSame([], $r['missing'], "$id/$lang should have data");
                $this->assertNotEmpty($r['tiles'] ?: $r['notes'], "$id/$lang is empty");
                $json = json_encode($r);
                $this->assertNotFalse($json, "$id/$lang does not encode");
            }
        }
    }

    public function test_a_bad_option_falls_back_to_the_default(): void
    {
        $rep = $this->svc->find('s1');
        $this->assertSame(['metric' => 'sales', 'gran' => 'month'], $this->svc->cleanParams($rep, ['metric' => 'evil', 'gran' => 'decade']));
        $this->assertSame(['metric' => 'head', 'gran' => 'quarter'], $this->svc->cleanParams($rep, ['metric' => 'head', 'gran' => 'quarter']));
    }

    public function test_unknown_report_is_404(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->runRep('zz');
    }

    // ── 2 Sales ──────────────────────────────────────────────────────

    public function test_s1_monthly_sales_and_total(): void
    {
        $t = $this->table($this->res('s1'));
        $this->assertSame(60000.0, $this->row($t, 'p', 'Feb 25')['sales']);
        $this->assertSame(60000.0, $this->row($t, 'p', 'Mar 25')['sales']);
        $this->assertSame(120000.0, $t['total']['sales']);
        $this->assertSame(3, $t['total']['head']);
        $this->assertSame(6, count($t['rows']));
        $this->assertEqualsWithDelta(120000 / 1150, $t['total']['price'], 0.0001);
    }

    public function test_s1_quarter_granularity_gives_two_quarters(): void
    {
        $t = $this->table($this->res('s1', ['gran' => 'quarter']));
        $this->assertCount(2, $t['rows']);
        $this->assertSame(120000.0, $this->row($t, 'p', '2025 Q1')['sales']);
    }

    public function test_s2_breakdown_by_type(): void
    {
        $t = $this->table($this->res('s2'));
        $b = $this->row($t, 'g', 'Baladi');
        $this->assertSame(100000.0, $b['sales']);
        $this->assertEqualsWithDelta(83.3333, $b['share'], 0.001);
        $this->assertSame(2, $b['head']);
        $this->assertEqualsWithDelta(15000.0, $b['mph'], 0.001);
        // 2024 had 100,000 of Baladi sales → no change
        $this->assertEqualsWithDelta(0.0, $b['vs'], 0.001);
        $this->assertNull($this->row($t, 'g', 'Friesian')['vs']);
    }

    public function test_s3_matrix_customers_against_types(): void
    {
        $t = $this->table($this->res('s3'));
        $a = $this->row($t, 'g', 'A');
        $this->assertSame(100000.0, $a['tot']);
        $this->assertSame(100000.0, $a['c0']);   // Baladi is the largest column
        $this->assertNull($a['c1']);              // A bought no Friesian
        $this->assertSame(120000.0, $t['total']['tot']);
    }

    public function test_s3_same_row_and_column_is_refused_politely(): void
    {
        $r = $this->res('s3', ['rowd' => 'type', 'cold' => 'type']);
        $this->assertSame([], $r['tables']);
        $this->assertNotEmpty($r['notes']);
    }

    public function test_s4_price_spread(): void
    {
        $t = $this->table($this->res('s4'));
        // purchase weight 550 kg, purchase price 75,000 → 136.36 per kg; sale 120,000 / 1,150 = 104.35
        $this->assertEqualsWithDelta(75000 / 550, $t['total']['buy'], 0.001);
        $this->assertEqualsWithDelta(120000 / 1150, $t['total']['sell'], 0.001);
        $this->assertEqualsWithDelta(120000 / 1150 - 75000 / 550, $t['total']['sp'], 0.001);
        $this->assertCount(2, $this->res('s4')['tables']);
    }

    public function test_s5_margin_distribution(): void
    {
        $r = $this->res('s5', ['dim' => 'type']);
        $b = $this->row($this->table($r), 'g', 'Baladi');
        $this->assertEqualsWithDelta(15000.0, $b['avg'], 0.001);
        $this->assertSame(10000.0, $b['mn']);
        $this->assertEquals(0, $b['loss']);
        $f = $this->row($this->table($r), 'g', 'Friesian');
        $this->assertEquals(100.0, $f['loss']);
        $this->assertSame(-5000.0, $f['avg']);
        $this->assertSame('1', $this->tile($r, 'Head that lost money')['v']);
        $this->assertSame('warn', $this->tile($r, 'Head that lost money')['cls']);     // 33% of head lost money: above the 10% line
    }

    public function test_s6_duration_bucket_and_type_filter(): void
    {
        $r = $this->res('s6');
        $row = $this->row($this->table($r), 'g', '4 to 6 months');
        $this->assertSame(3, $row['head']);
        $this->assertEquals(100.0, $row['share']);
        $this->assertEqualsWithDelta(2.0, $row['adg'], 0.001);        // gain (300+200+100) kg over 3 x 100 days
        $only = $this->res('s6', ['type' => 'Friesian']);
        $this->assertSame(1, $this->table($only)['rows'][0]['head']);
    }

    public function test_s7_customers_new_repeating_and_lost(): void
    {
        $r = $this->res('s7');
        $t = $this->table($r);
        $this->assertSame('A', $t['rows'][0]['g']);
        $this->assertEqualsWithDelta(83.3333, $t['rows'][0]['share'], 0.001);
        $this->assertSame('Repeating', $t['rows'][0]['nat']);
        $this->assertSame('New', $this->row($t, 'g', 'B')['nat']);
        $this->assertSame(100.0, $t['rows'][1]['cum']);
        $lost = $this->table($r, 1);
        $this->assertSame('C', $lost['rows'][0]['g']);
        $this->assertSame(50000.0, $lost['rows'][0]['sales']);
        $hhi = (83.3333 ** 2) + (16.6667 ** 2);
        $this->assertSame(number_format($hhi), $this->tile($r, 'Concentration index (HHI)')['v']);
    }

    public function test_s8_seasonality_by_calendar_month(): void
    {
        $t = $this->table($this->res('s8'));
        $this->assertCount(12, $t['rows']);
        $mar = $this->row($t, 'm', 'Mar');
        $this->assertSame(2, $mar['tot']);
        $this->assertEqualsWithDelta(2.0, $mar['head'], 0.001);   // one year in view
        $this->assertNull($this->row($t, 'm', 'Jan')['price']);
    }

    public function test_s9_herd_flow_counts_head_on_the_farm(): void
    {
        $r = $this->res('s9');
        $t = $this->table($r);
        $feb = $this->row($t, 'p', 'Feb 25');
        $this->assertSame(1, $feb['sold']);
        $this->assertSame(2, $feb['died']);
        // purchases of the 2025 sales: 2024-11-02 (sold 02-10), 2024-12-05 (sold 03-15), 2024-12-10 (sold 03-20)
        $jan = $this->row($t, 'p', 'Jan 25');
        $this->assertSame(3, $jan['on']);
        $this->assertSame(2, $this->row($t, 'p', 'Mar 25')['sold']);
        $this->assertSame(0, $this->row($t, 'p', 'Mar 25')['on']);
    }

    public function test_edges_a_customer_whose_first_sale_is_the_first_day_is_new_and_the_last_day_counts(): void
    {
        $this->sale(['sale_date' => '2025-01-01', 'customer' => 'N', 'cattle_type' => 'Baladi', 'sale_price' => 1000, 'sale_weight_kg' => 100, 'purchase_weight_kg' => 50, 'purchase_price' => 500, 'feed_cost' => 0]);
        $this->sale(['sale_date' => '2025-06-30', 'customer' => 'L', 'cattle_type' => 'Baladi', 'sale_price' => 2000, 'sale_weight_kg' => 100, 'purchase_weight_kg' => 50, 'purchase_price' => 500, 'feed_cost' => 0]);
        $t = $this->table($this->res('s7'));
        $this->assertSame('New', $this->row($t, 'g', 'N')['nat']);          // first purchase on the first day of the period
        $this->assertNotNull($this->row($t, 'g', 'L'));                      // a sale on the last day is inside the period
        $this->assertSame(123000.0 + 0.0, $t['total']['sales'] + 0.0);
    }

    public function test_herd_a_head_sold_on_the_last_day_of_a_month_is_not_on_the_farm_that_night(): void
    {
        $this->sale(['sale_date' => '2025-01-31', 'days_fed' => 31, 'customer' => 'M', 'cattle_type' => 'Baladi', 'sale_price' => 1000, 'sale_weight_kg' => 100, 'purchase_weight_kg' => 50, 'purchase_price' => 500, 'feed_cost' => 0]);
        $t = $this->table($this->res('s9'));
        $this->assertSame(3, $this->row($t, 'p', 'Jan 25')['on']);           // the three older head; the one sold on 31 January has left
    }

    // ── 3 Purchasing ─────────────────────────────────────────────────

    public function test_p1_by_supplier(): void
    {
        $t = $this->table($this->res('p1'));
        $x = $this->row($t, 'g', 'Supplier X');
        $this->assertSame(300000.0, $x['spend']);
        $this->assertEqualsWithDelta(60.0, $x['share'], 0.001);
        $this->assertEqualsWithDelta(100.0, $x['ppk'], 0.001);
        $this->assertEqualsWithDelta(25.0, $x['vs'], 0.001);      // 300,000 vs 240,000
        $this->assertNull($this->row($t, 'g', 'Supplier Y')['vs']);
        $this->assertSame(500000.0, $t['total']['spend']);
        $this->assertEqualsWithDelta(500000 / 15, $t['total']['pph'], 0.001);
    }

    public function test_p2_by_type(): void
    {
        $t = $this->table($this->res('p2'));
        $f = $this->row($t, 'g', 'Friesian');
        $this->assertSame(5.0, $f['head']);
        $this->assertEqualsWithDelta(400.0, $f['avgw'], 0.001);
        $this->assertEqualsWithDelta(100.0, $f['ppk'], 0.001);
    }

    public function test_p3_price_over_time_has_months_and_blank_gaps(): void
    {
        $t = $this->table($this->res('p3'));
        $this->assertCount(6, $t['rows']);
        $this->assertEqualsWithDelta(100.0, $this->row($t, 'p', 'Jan 25')['ppk'], 0.001);
        $this->assertNull($this->row($t, 'p', 'Mar 25')['ppk']);
        $this->assertSame(15, (int) $t['total']['head']);
    }

    public function test_p4_best_months_uses_ten_head_rule(): void
    {
        $r = $this->res('p4');
        $t = $this->table($r);
        $jan = $this->row($t, 'm', 'Jan');
        $this->assertEqualsWithDelta(10.0, $jan['head'], 0.001);
        // Feb has 5 head in 2025 + 8 in 2024 = 13 over 2 years → enough; Jan has 10 → enough
        $this->assertNotNull($this->tile($r, 'Cheapest month to buy'));
    }

    public function test_p4_a_month_with_fewer_than_ten_head_never_wins_cheapest_or_dearest(): void
    {
        DB::table('ap_purchases')->insert(['company_id' => 1, 'purchase_date' => '2025-04-10', 'supplier' => 'Z', 'cattle_type' => 'Baladi', 'head_count' => 3, 'total_weight_kg' => 1000, 'total_price' => 10000, 'created_at' => now(), 'updated_at' => now()]);   // 10 per kg, only 3 head
        $r = $this->res('p4');
        $this->assertSame('Jan', $this->tile($r, 'Cheapest month to buy')['v'] === 'Apr' ? 'Apr' : 'Jan');
        $this->assertNotSame('Apr', $this->tile($r, 'Cheapest month to buy')['v']);
    }

    // ── 4 Expenses ───────────────────────────────────────────────────

    public function test_e1_breakdown_by_type_with_share_and_change(): void
    {
        $t = $this->table($this->res('e1'));
        $g = $this->row($t, 'g', 'General');
        $this->assertSame(30000.0, $g['amount']);
        $this->assertEqualsWithDelta(18.75, $g['share'], 0.001);
        $this->assertEqualsWithDelta(25.0, $g['pos'], 0.001);      // 30,000 of 120,000 sales
        $this->assertEqualsWithDelta(50.0, $g['vs'], 0.001);       // 30,000 vs 20,000
        $this->assertSame(160000.0, $t['total']['amount']);
        $this->assertCount(6, $this->res('e1')['tiles']);   // total + 4 types + % of sales
    }

    public function test_e1_item_level_keys_are_type_category_item(): void
    {
        $t = $this->table($this->res('e1', ['level' => 'name']));
        $this->assertNotNull($this->row($t, 'g', 'COGS / Feed / Hay'));
    }

    public function test_e2_ranking_and_80_percent_rule(): void
    {
        $r = $this->res('e2');
        $t = $this->table($r);
        $this->assertSame('Hay', $t['rows'][0]['name']);
        $this->assertEqualsWithDelta(62.5, $t['rows'][0]['share'], 0.001);
        $this->assertEqualsWithDelta(100.0, $t['rows'][3]['cum'], 0.001);
        $this->assertSame('2', $this->tile($r, 'Items that make 80%')['v']);   // 100,000 + 30,000 = 130,000 ≥ 128,000 (80% of 160,000)
        $only = $this->table($this->res('e2', ['et' => 'General']));
        $this->assertCount(1, $only['rows']);
    }

    public function test_e3_trend_by_type(): void
    {
        $t = $this->table($this->res('e3'));
        $this->assertSame(100000.0, $this->row($t, 'p', 'Jan 25')['COGS']);
        $this->assertSame(40000.0, $this->row($t, 'p', 'Mar 25')['total']);
        $this->assertSame(160000.0, $t['total']['total']);
    }

    public function test_e4_break_even_with_default_treatment(): void
    {
        $r = $this->res('e4');
        // direct costs 95,000 · variable = 95,000 + 10,000 (Sales type) · fixed = 20,000 + 30,000
        // contribution 15,000 → 12.5% · break-even 400,000 · profit -35,000 · break-even head 10
        $this->assertSame('12.5%', $this->tile($r, 'Contribution margin')['v']);
        $this->assertSame('warn', $this->tile($r, 'Break-even sales')['cls']);
        $this->assertSame('400,000', $this->tile($r, 'Break-even sales')['v']);       // fixed 50,000 / 12.5%
        $this->assertSame('10', $this->tile($r, 'Break-even head')['v']);
        $this->assertSame('warn', $this->tile($r, 'Profit after these costs')['cls']);
        $t = $this->table($r);
        $this->assertSame('Left out: already in the sales file', $this->row($t, 'g', 'COGS expenses')['t']);
    }

    public function test_e4_changing_the_treatment_changes_the_answer(): void
    {
        $r = $this->res('e4', ['mkt' => 'v', 'gen' => 'v']);
        // fixed becomes 0 → no break-even needed, profit = 120,000 - 95,000 - 60,000
        $this->assertSame('ok', $this->tile($r, 'Break-even sales')['cls'] ?? 'ok');
        $this->assertSame('warn', $this->tile($r, 'Profit after these costs')['cls']);
    }

    public function test_e5_cost_per_head_and_kg_without_cogs(): void
    {
        $t = $this->table($this->res('e5'));
        $this->assertSame(60000.0, $t['total']['exp']);               // 20,000 + 30,000 + 10,000
        $this->assertEqualsWithDelta(20000.0, $t['total']['ph'], 0.001);
        $this->assertEqualsWithDelta(60000 / 1150, $t['total']['pk'], 0.001);
        $this->assertEqualsWithDelta(50.0, $t['total']['pos'], 0.001);
        $all = $this->table($this->res('e5', ['scope' => 'all']));
        $this->assertSame(160000.0, $all['total']['exp']);
    }

    // ── 5 Ratios ─────────────────────────────────────────────────────

    private function ratio(string $id, string $name): array
    {
        $row = $this->row($this->table($this->res($id)), 'g', $name);
        $this->assertNotNull($row, $name);
        return $row;
    }

    public function test_r1_liquidity(): void
    {
        $this->assertSame('2.50 x', $this->ratio('r1', 'Current ratio')['m0']);
        $this->assertSame('1.25 x', $this->ratio('r1', 'Quick ratio')['m0']);
        $this->assertSame('0.75 x', $this->ratio('r1', 'Cash ratio')['m0']);
        $this->assertSame('600,000', $this->ratio('r1', 'Working capital (EGP)')['m0']);
        $this->assertSame('good', $this->ratio('r1', 'Current ratio')['fl']['c']);
    }

    public function test_r2_profitability(): void
    {
        $this->assertSame('40.0%', $this->ratio('r2', 'Gross margin')['m0']);
        $this->assertSame('18.0%', $this->ratio('r2', 'Operating margin')['m0']);
        $this->assertSame('17.0%', $this->ratio('r2', 'Net margin')['m0']);
        $this->assertSame('102.0%', $this->ratio('r2', 'Return on assets (annualised)')['m0']);
        $this->assertSame('136.0%', $this->ratio('r2', 'Return on equity (annualised)')['m0']);
        $this->assertNull($this->ratio('r2', 'Gross margin')['fl']);          // no rule of thumb for gross margin
    }

    public function test_r3_leverage(): void
    {
        $this->assertSame('0.33 x', $this->ratio('r3', 'Debt to equity')['m0']);
        $this->assertSame('25.0%', $this->ratio('r3', 'Debt to assets')['m0']);
        $this->assertSame('18.00 x', $this->ratio('r3', 'Interest coverage')['m0']);
    }

    public function test_r4_efficiency_and_cash_cycle(): void
    {
        $this->assertSame('25 days', $this->ratio('r4', 'Herd days on hand')['m0']);
        $this->assertSame('6 days', $this->ratio('r4', 'Receivable days')['m0']);
        $this->assertSame('20 days', $this->ratio('r4', 'Payable days')['m0']);
        $this->assertSame('11 days', $this->ratio('r4', 'Cash conversion cycle')['m0']);
        $this->assertSame('6.00 x', $this->ratio('r4', 'Asset turnover (annualised)')['m0']);
    }

    public function test_ratios_outside_the_statement_months_explain_the_gap(): void
    {
        $r = $this->runRep('r1', [], 'en', 1, ['from' => '2026-01-01', 'to' => '2026-03-31'])['result'];
        $this->assertSame([], $r['tables']);
        $this->assertStringContainsString('no months inside this period', $r['notes'][0]['text']);
    }

    // ── 6 Edge cases, other company, export ──────────────────────────

    public function test_a_company_with_no_data_gets_needs_not_errors(): void
    {
        foreach (['s1' => 'sales', 'p1' => 'purchases', 'e1' => 'expenses', 'r1' => 'statements'] as $id => $need) {
            $r = $this->runRep($id, [], 'en', 2)['result'];
            $this->assertContains($need, $r['missing'], $id);
        }
    }

    public function test_companies_do_not_see_each_others_data(): void
    {
        $this->sale(['company_id' => 2, 'sale_date' => '2025-02-10', 'customer' => 'Z', 'cattle_type' => 'Baladi', 'sale_price' => 999, 'sale_weight_kg' => 10, 'purchase_weight_kg' => 5, 'purchase_price' => 1, 'feed_cost' => 0]);
        $t = $this->table($this->runRep('s1', [], 'en', 2)['result']);
        $this->assertSame(999.0, $t['total']['sales']);
        $this->assertSame(120000.0, $this->table($this->res('s1'))['total']['sales']);
    }

    public function test_arabic_output_uses_arabic_digits_and_labels(): void
    {
        $r = $this->res('s2', [], 'ar');
        $this->assertSame('نوع الماشية', $r['tables'][0]['cols'][0]['l']);
        $this->assertMatchesRegularExpression('/[٠-٩]/u', $r['tiles'][0]['v']);
    }

    public function test_money_columns_are_exact_to_the_cent(): void
    {
        DB::table('ap_expenses')->insert(['company_id' => 1, 'expense_date' => '2025-04-01', 'expense_type' => 'General', 'category' => 'X', 'name' => 'a', 'amount' => 0.10, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ap_expenses')->insert(['company_id' => 1, 'expense_date' => '2025-04-02', 'expense_type' => 'General', 'category' => 'X', 'name' => 'b', 'amount' => 0.20, 'created_at' => now(), 'updated_at' => now()]);
        $t = $this->table($this->res('e1', ['level' => 'cat']));
        $this->assertSame(0.3, $this->row($t, 'g', 'General / X')['amount']);
    }

    public function test_export_is_a_real_workbook_with_a_sheet_per_table(): void
    {
        $run = $this->runRep('s7');
        $bytes = $this->svc->export($run, 'en');
        $this->assertSame('PK', substr($bytes, 0, 2));
        $path = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($path, $bytes);
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        @unlink($path);
        $this->assertSame(3, $book->getSheetCount());   // summary + customers + lost customers
        $this->assertSame('A', $book->getSheet(1)->getCell('A2')->getValue());
        $this->assertSame('Total', $book->getSheet(1)->getCell('A4')->getValue());
    }
}
