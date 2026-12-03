<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ApDataStoreTest — Methodology #56 ApExcelUploadValidation (saving side)
//
//  Runs on its own in-memory SQLite database that holds only the tables
//  this feature needs (built with the real migration). It never touches
//  the MySQL test database.
//
//  Groups
//   1  A confirmed upload replaces the data set; Mortality adds
//   2  Companies never see or change each other's rows
//   3  Nothing to save → refused
//   4  Cards: counts, period, last upload
//   5  The 11 data checks on the sales file
//   6  Herd reconciliation: purchased − sold − died = on hand
//   7  Statements: one row per line and month, export keeps the order
//   8  Mortality entered on screen
//   9  View the data: search and paging
//  10  Round trip: file → check → save → export → file → same rows
// ══════════════════════════════════════════════════════════════════

use App\Services\ApDatasets;
use App\Services\ApDataStore;
use App\Services\ApWorkbookReader;
use App\Services\ApWorkbookWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class ApDataStoreTest extends TestCase
{
    use ApSqliteScaffold;

    private ApDataStore $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bootApTables();

        $this->store = new ApDataStore();
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function sale(array $o = []): array
    {
        return array_merge([
            'row' => 2, 'cust' => 'Ahmed', 'sd' => '2025-06-15', 'pd' => '2025-03-01', 'type' => 'Baladi cows', 'head' => '1001',
            'pw' => 200.0, 'sw' => 500.0, 'sp' => 60000.0, 'pp' => 30000.0, 'med' => 0, 'feed' => 0, 'days' => 106, 'range' => '4 Mth/s', 'profit' => null,
        ], $o);
    }

    private function save(int $company, string $dataset, array $rows, array $extra = []): array
    {
        return $this->store->save($company, 7, $dataset, array_merge(['rows' => $rows, 'read' => count($rows), 'issues' => [], 'layout' => 'template'], $extra), 'file.xlsx');
    }

    private function checks(): array
    {
        return collect($this->store->salesChecks(1))->keyBy('key')->all();
    }

    // ── 1 ────────────────────────────────────────────────────────────

    public function test_a_confirmed_upload_replaces_the_data_set(): void
    {
        $this->save(1, 'sales', [$this->sale(), $this->sale(['row' => 3]), $this->sale(['row' => 4])]);
        $this->assertSame(3, DB::table('ap_sales')->count());

        $done = $this->save(1, 'sales', [$this->sale(['cust' => 'Sara'])]);
        $this->assertSame(['loaded' => 1, 'mode' => 'replace'], $done);
        $this->assertSame(['Sara'], DB::table('ap_sales')->pluck('customer')->all());
    }

    public function test_mortality_uploads_are_added_not_replaced(): void
    {
        $this->save(1, 'mortality', [['ym' => '2025-03', 'type' => 'Baladi cows', 'count' => 2, 'note' => '']]);
        $done = $this->save(1, 'mortality', [['ym' => '2025-04', 'type' => 'Baladi cows', 'count' => 1, 'note' => 'Bloat']]);
        $this->assertSame('append', $done['mode']);
        $this->assertSame(2, DB::table('ap_mortality')->count());
        $this->assertSame([null, 'Bloat'], DB::table('ap_mortality')->orderBy('id')->pluck('note')->all());
    }

    public function test_money_and_weights_are_stored_with_two_decimals(): void
    {
        $this->save(1, 'sales', [$this->sale(['sp' => 58277.456, 'med' => 2119.364, 'pw' => 437.5])]);
        $row = DB::table('ap_sales')->first();
        $this->assertSame('58277.46', number_format((float) $row->sale_price, 2, '.', ''));
        $this->assertEquals(2119.36, $row->medicine_cost);
        $this->assertEquals(437.5, $row->purchase_weight_kg);
    }

    // ── 2 ────────────────────────────────────────────────────────────

    public function test_companies_never_touch_each_others_rows(): void
    {
        $this->save(1, 'sales', [$this->sale(), $this->sale(['row' => 3])]);
        $this->save(2, 'sales', [$this->sale(['cust' => 'Other company'])]);

        $this->save(1, 'sales', [$this->sale(['cust' => 'Replaced'])]);          // replace in company 1
        $this->assertSame(1, DB::table('ap_sales')->where('company_id', 2)->count());
        $this->assertSame('Other company', DB::table('ap_sales')->where('company_id', 2)->value('customer'));

        $this->store->clear(1, 'sales');                                           // clear in company 1
        $this->assertSame(0, DB::table('ap_sales')->where('company_id', 1)->count());
        $this->assertSame(1, DB::table('ap_sales')->where('company_id', 2)->count());

        $this->assertSame(0, $this->store->summary(1)['sales']['count']);
        $this->assertSame(1, $this->store->summary(2)['sales']['count']);
    }

    public function test_known_types_are_per_company_and_include_the_standard_list(): void
    {
        $this->save(1, 'purchases', [['date' => '2025-01-01', 'supplier' => 'S', 'type' => 'Zebu calves', 'head' => 5, 'weight' => 1000, 'price' => 90000, 'note' => '']]);
        $this->assertContains('Zebu calves', $this->store->knownTypes(1));
        $this->assertNotContains('Zebu calves', $this->store->knownTypes(2));
        $this->assertContains('Baladi cows', $this->store->knownTypes(2));
    }

    // ── 3 ────────────────────────────────────────────────────────────

    public function test_saving_nothing_is_refused_and_keeps_the_old_data(): void
    {
        $this->save(1, 'sales', [$this->sale()]);
        try {
            $this->save(1, 'sales', []);
            $this->fail('Expected a validation error');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
        $this->assertSame(1, DB::table('ap_sales')->count());
    }

    public function test_a_failure_part_way_leaves_the_old_data_untouched(): void
    {
        $this->save(1, 'sales', [$this->sale()]);
        $bad = $this->sale(['sd' => null]);        // sale_date is NOT NULL → the insert fails after the old rows were deleted
        try {
            $this->save(1, 'sales', [$bad]);
            $this->fail('Expected a database error');
        } catch (\Throwable) {
        }
        $this->assertSame(1, DB::table('ap_sales')->count());                       // rolled back, old row still there
        $this->assertSame(1, DB::table('ap_uploads')->where('dataset', 'sales')->count());   // only the first upload is logged
    }

    // ── 4 ────────────────────────────────────────────────────────────

    public function test_cards_show_counts_period_and_last_upload(): void
    {
        $this->save(1, 'sales', [$this->sale(['sd' => '2025-02-01', 'pd' => '2025-01-01']), $this->sale(['sd' => '2025-09-30'])],
            ['layout' => 'original', 'issues' => [['row' => 5, 'lvl' => 'error', 'msg' => 'x'], ['row' => 5, 'lvl' => 'error', 'msg' => 'y'], ['row' => 6, 'lvl' => 'warn', 'msg' => 'z']], 'read' => 3]);

        $s = $this->store->summary(1);
        $this->assertSame(2, $s['sales']['count']);
        $this->assertSame('2025-02-01', $s['sales']['from']);
        $this->assertSame('2025-09-30', $s['sales']['to']);
        $this->assertSame('file.xlsx', $s['sales']['last']['file']);
        $this->assertSame('original', $s['sales']['last']['layout']);
        $this->assertSame(3, $s['sales']['last']['read']);
        $this->assertSame(2, $s['sales']['last']['loaded']);
        $this->assertSame(1, $s['sales']['last']['rejected']);     // two messages, one rejected row
        $this->assertSame(1, $s['sales']['last']['warnings']);

        $this->assertSame(0, $s['purchases']['count']);
        $this->assertNull($s['purchases']['from']);
        $this->assertNull($s['purchases']['last']);
    }

    // ── 5 ────────────────────────────────────────────────────────────

    public function test_each_of_the_eleven_checks_finds_exactly_its_own_rows(): void
    {
        $this->save(1, 'sales', [
            $this->sale(['row' => 10, 'head' => 'OK1']),                                        // clean: 150 kg gained over 106 days
            $this->sale(['row' => 11, 'head' => 'A', 'cust' => '']),                            // no customer
            $this->sale(['row' => 12, 'head' => 'B', 'sd' => '2025-02-01', 'days' => -28]),     // sold before bought
            $this->sale(['row' => 13, 'head' => 'C', 'days' => 120]),                           // days fed 120 vs 106 by the dates
            $this->sale(['row' => 14, 'head' => 'D', 'pw' => null]),                            // no purchase weight
            $this->sale(['row' => 15, 'head' => 'E', 'pw' => 300.0, 'sw' => 280.0, 'pp' => 30000.0]),   // sold lighter
            $this->sale(['row' => 16, 'head' => 'F', 'pw' => 200.0, 'sw' => 700.0]),                    // 4.7 kg a day
            $this->sale(['row' => 17, 'head' => 'G', 'sp' => 0.0]),                             // zero price
            $this->sale(['row' => 18, 'head' => 'H', 'sp' => 5000.0]),                          // 10 EGP per kg
            $this->sale(['row' => 19, 'head' => 'I', 'pp' => 1000.0]),                          // 5 EGP per kg bought
            $this->sale(['row' => 20, 'head' => 'J', 'profit' => 999.0]),                       // profit in file is wrong
            $this->sale(['row' => 21, 'head' => 'DUP']),                                        // same head, same purchase date …
            $this->sale(['row' => 22, 'head' => 'DUP']),                                        // … twice
        ]);

        $c = $this->checks();
        $this->assertSame(11, count($c));
        $expected = [
            'customer' => [11], 'dates' => [12], 'days' => [13], 'pweight' => [14], 'lighter' => [15], 'gain' => [16],
            'price' => [17], 'sppk' => [18], 'pppk' => [19], 'profit' => [20], 'dup' => [21, 22],
        ];
        foreach ($expected as $key => $rows) {
            $this->assertSame($rows, $c[$key]['rows'], "check {$key} found the wrong rows");
            $this->assertSame(count($rows), $c[$key]['n'], "check {$key} count");
        }
        $this->assertSame('err', $c['dates']['sev']);
        $this->assertSame('err', $c['price']['sev']);
        $this->assertSame('warn', $c['gain']['sev']);
    }

    public function test_check_boundaries(): void
    {
        $this->save(1, 'sales', [
            $this->sale(['row' => 2, 'head' => 'a', 'days' => 106 + 3]),                        // exactly 3 days apart → fine
            $this->sale(['row' => 3, 'head' => 'b', 'days' => 106 + 4]),                        // 4 days apart → flagged
            $this->sale(['row' => 4, 'head' => 'c', 'pd' => '2025-03-07', 'pw' => 100.0, 'sw' => 450.0, 'days' => 100]),   // 100 days, exactly 3.5 kg a day → fine
            $this->sale(['row' => 5, 'head' => 'd', 'pd' => '2025-03-07', 'pw' => 100.0, 'sw' => 451.0, 'days' => 100]),   // 3.51 → flagged
            $this->sale(['row' => 6, 'head' => 'e', 'sw' => 500.0, 'sp' => 15000.0]),           // exactly 30 per kg → fine
            $this->sale(['row' => 7, 'head' => 'f', 'sw' => 500.0, 'sp' => 150000.0]),          // exactly 300 per kg → fine
            $this->sale(['row' => 8, 'head' => 'g', 'profit' => 30000.0 - 5.0]),                // profit 5 away → fine
            $this->sale(['row' => 9, 'head' => 'h', 'profit' => 30000.0 - 5.01]),               // 5.01 away → flagged
        ]);
        $c = $this->checks();
        $this->assertSame([3], $c['days']['rows']);
        $this->assertSame([5], $c['gain']['rows']);
        $this->assertSame([], $c['sppk']['rows']);
        $this->assertSame([9], $c['profit']['rows']);
    }

    public function test_only_the_first_eight_rows_are_listed_but_the_count_is_complete(): void
    {
        $this->save(1, 'sales', array_map(fn ($i) => $this->sale(['row' => $i + 2, 'head' => "H{$i}", 'cust' => '']), range(1, 12)));
        $c = $this->checks()['customer'];
        $this->assertSame(12, $c['n']);
        $this->assertCount(8, $c['rows']);
    }

    // ── 6 ────────────────────────────────────────────────────────────

    public function test_herd_reconciliation_is_purchased_minus_sold_minus_died(): void
    {
        $this->assertNull($this->store->herdRows(1));                              // no purchases yet

        $this->save(1, 'purchases', [
            ['date' => '2025-01-10', 'supplier' => 'S', 'type' => 'Baladi cows', 'head' => 100, 'weight' => 20000, 'price' => 2000000, 'note' => ''],
            ['date' => '2025-02-10', 'supplier' => 'S', 'type' => 'Baladi cows', 'head' => 50,  'weight' => 10000, 'price' => 1000000, 'note' => ''],
            ['date' => '2025-02-10', 'supplier' => 'S', 'type' => 'Holstein cows', 'head' => 10, 'weight' => 6000, 'price' => 900000, 'note' => ''],
        ]);
        $this->save(1, 'sales', array_map(fn ($i) => $this->sale(['row' => $i + 2, 'head' => "B{$i}", 'type' => 'Baladi cows']), range(1, 120)));
        $this->save(1, 'sales', array_merge(
            array_map(fn ($i) => $this->sale(['row' => $i + 2, 'head' => "B{$i}", 'type' => 'Baladi cows']), range(1, 120)),
            array_map(fn ($i) => $this->sale(['row' => $i + 200, 'head' => "X{$i}", 'type' => 'Simmental cows']), range(1, 3)),   // sold but never purchased
        ));
        $this->save(1, 'mortality', [['ym' => '2025-03', 'type' => 'Baladi cows', 'count' => 4, 'note' => '']]);

        $rows = collect($this->store->herdRows(1))->keyBy('type');
        $this->assertSame(['bought' => 150, 'sold' => 120, 'died' => 4, 'on' => 26], collect($rows['Baladi cows'])->except('type')->all());
        $this->assertSame(10, $rows['Holstein cows']['on']);
        $this->assertSame(-3, $rows['Simmental cows']['on']);                      // older purchases missing → negative
        $this->assertSame('Baladi cows', $this->store->herdRows(1)[0]['type']);    // biggest purchase first
        $this->assertNull($this->store->herdRows(2));                              // other company has nothing
    }

    // ── 7 ────────────────────────────────────────────────────────────

    public function test_statements_are_stored_per_line_and_month_and_exported_in_file_order(): void
    {
        $rows = [
            ['row' => 2, 'stmt' => 'Income Statement', 'section' => 'Revenue', 'line' => 'Cattle sales', 'vals' => ['2025-01' => 4200000.0, '2025-02' => 3900000.0]],
            ['row' => 3, 'stmt' => 'Balance Sheet', 'section' => 'Current assets', 'line' => 'Cash and banks', 'vals' => ['2025-02' => 800000.0]],
        ];
        $this->save(1, 'statements', $rows, ['months' => ['2025-01', '2025-02']]);

        $this->assertSame(3, DB::table('ap_statement_lines')->count());            // 2 + 1 amounts
        $s = $this->store->summary(1)['statements'];
        $this->assertSame(2, $s['count']);                                          // 2 lines, not 3 amounts
        $this->assertSame(2, $s['months']);
        $this->assertSame('2025-01', $s['from']);
        $this->assertSame('2025-02', $s['to']);

        $aoa = $this->store->exportAoa(1, 'statements');
        $this->assertSame(['Statement', 'Section', 'Line item', '2025-01', '2025-02'], $aoa[0]);
        $this->assertSame(['Income Statement', 'Revenue', 'Cattle sales', 4200000.0, 3900000.0], $aoa[1]);
        $this->assertSame(['Balance Sheet', 'Current assets', 'Cash and banks', null, 800000.0], $aoa[2]);
    }

    // ── 8 ────────────────────────────────────────────────────────────

    public function test_mortality_entered_on_screen_is_added_logged_and_deletable_by_its_own_company_only(): void
    {
        $this->store->addMortality(1, 7, '2025-03', 'baladi cows', 2, ' Bloat ');
        $this->store->addMortality(1, 7, '2025-05', 'Baladi cows', 1, '');
        $this->store->addMortality(2, 7, '2025-03', 'Baladi cows', 9, null);

        $list = $this->store->mortality(1);
        $this->assertSame(['2025-05', '2025-03'], array_column($list, 'month'));    // newest month first
        $this->assertSame('Baladi cows', $list[1]['type']);                          // type name tidied
        $this->assertSame('Bloat', $list[1]['note']);
        $this->assertNull($list[0]['note']);
        $this->assertSame('form', DB::table('ap_uploads')->where('company_id', 1)->first()->layout);

        $this->store->deleteMortality(2, $list[0]['id']);                            // another company cannot delete it
        $this->assertCount(2, $this->store->mortality(1));
        $this->store->deleteMortality(1, $list[0]['id']);
        $this->assertCount(1, $this->store->mortality(1));
        $this->assertCount(1, $this->store->mortality(2));
    }

    // ── 9 ────────────────────────────────────────────────────────────

    public function test_view_the_data_searches_every_column_and_pages(): void
    {
        $this->save(1, 'sales', array_map(fn ($i) => $this->sale(['row' => $i + 1, 'head' => "H{$i}", 'cust' => $i === 20 ? 'Zeinab' : 'Ahmed']), range(1, 40)));

        $p1 = $this->store->page(1, 'sales', '', 1);
        $this->assertSame(40, $p1['total']);
        $this->assertSame(3, $p1['pages']);
        $this->assertCount(15, $p1['rows']);
        $this->assertSame('Customer', $p1['columns'][1]['l']);

        $this->assertCount(10, $this->store->page(1, 'sales', '', 3)['rows']);
        $this->assertSame(3, $this->store->page(1, 'sales', '', 99)['page']);       // beyond the end → last page
        $this->assertSame(1, $this->store->page(1, 'sales', '', -4)['page']);

        $found = $this->store->page(1, 'sales', 'zein', 1);
        $this->assertSame(1, $found['total']);
        $this->assertSame('Zeinab', $found['rows'][0]['customer']);
        $this->assertSame(1, $this->store->page(1, 'sales', 'H17', 1)['total']);       // search also looks at head numbers
        $this->assertSame(0, $this->store->page(1, 'sales', '%', 1)['total']);
        $this->assertSame(0, $this->store->page(2, 'sales', '', 1)['total']);       // other company
    }

    // ── 10 ───────────────────────────────────────────────────────────

    public function test_a_file_survives_the_round_trip_check_save_export_check(): void
    {
        $writer = new ApWorkbookWriter();
        $reader = new ApWorkbookReader();

        // start from the real downloadable template + filled example rows
        $template = $this->tmp($writer->template('sales'));
        $first = $reader->read($template, 'sales');
        $this->assertSame([], $first['missing']);

        $filled = $this->tmp($writer->data('sales', [
            array_column(ApDatasets::schema('sales')['cols'], 'l'),
            ['Ahmed', '2025-06-15', '2025-03-01', 'بقر بلدى', '1001', 200, 500, 60000.5, 30000, 900, 15200],
            ['Sara',  '2025-06-20', '2025-06-10', 'Holstein cows', null, 310, 560, 67200, 36000, null, null],
        ]));
        $read = $reader->read($filled, 'sales');
        $this->assertCount(2, $read['rows']);

        $this->store->save(1, 7, 'sales', $read, 'filled.xlsx');
        $exported = $this->tmp($writer->data('sales', $this->store->exportAoa(1, 'sales')));
        $again = $reader->read($exported, 'sales');

        $this->assertSame([], $again['issues']);
        $this->assertCount(2, $again['rows']);
        foreach (['cust', 'sd', 'pd', 'type', 'pw', 'sw', 'sp', 'pp', 'med', 'feed'] as $k) {
            $this->assertEquals(array_column($read['rows'], $k), array_column($again['rows'], $k), "column {$k} changed on the round trip");
        }
        $this->assertSame('Baladi cows', $again['rows'][0]['type']);
    }

    public function test_the_template_of_every_data_set_reads_back_without_missing_columns(): void
    {
        $writer = new ApWorkbookWriter();
        $reader = new ApWorkbookReader();
        foreach (ApDatasets::ORDER as $id) {
            $r = $reader->read($this->tmp($writer->template($id)), $id);
            $this->assertSame([], $r['missing'], "{$id} template is missing columns");
        }
        // the example sheet rows are not in the Data sheet; the statements template ships its preset lines but no amounts
        $this->assertSame(0, count($reader->read($this->tmp($writer->template('statements')), 'statements')['rows']));
    }

    private function tmp(string $bytes): string
    {
        $p = tempnam(sys_get_temp_dir(), 'apt') . '.xlsx';
        file_put_contents($p, $bytes);
        register_shutdown_function(fn () => @unlink($p));
        return $p;
    }
}
