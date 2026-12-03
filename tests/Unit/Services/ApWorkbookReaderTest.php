<?php

namespace Tests\Unit\Services;

// ══════════════════════════════════════════════════════════════════
//  ApWorkbookReaderTest — Methodology #56 ApExcelUploadValidation
//
//  Real .xlsx files are built in the test and read back, exactly as a
//  user upload. No database is used.
//
//  Groups
//   1  Sales template: good rows load, days and feeding months are worked out
//   2  Sales rules: each error rejects only its own row
//   3  Headings: aliases, other order, heading not on the first row, missing columns
//   4  Dates and numbers: day-first, Excel serial dates, Arabic digits
//   5  Original Farm House sales file (Arabic headings, fixed columns)
//   6  Purchases and mortality rules
//   7  Expenses: type names and amounts
//   8  Statements: months, blank lines, names, balance check
//   9  Bad files: empty, unreadable, unknown data set
//  10  Cattle type names: Arabic → English, new type warning
// ══════════════════════════════════════════════════════════════════

use App\Services\ApWorkbookReader;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class ApWorkbookReaderTest extends TestCase
{
    private ApWorkbookReader $reader;
    /** @var string[] */
    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->reader = new ApWorkbookReader();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    /** Build an .xlsx with the given sheets (name => rows) and return its path. */
    private function xlsx(array $sheets): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as $name => $rows) {
            $ws = $book->createSheet();
            $ws->setTitle($name);
            foreach ($rows as $r => $cells) {
                foreach ($cells as $c => $v) {
                    if ($v !== null) {
                        $ws->setCellValue([$c + 1, $r + 1], $v);
                    }
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'apx') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->files[] = $path;
        return $path;
    }

    private const SALES_HEAD = ['Customer', 'Sale date', 'Purchase date', 'Cattle type', 'Head number', 'Purchase weight (kg)', 'Sale weight (kg)', 'Sale price (EGP)', 'Purchase price (EGP)', 'Medicine cost (EGP)', 'Feed cost (EGP)'];

    private function sales(array $rows, array $head = self::SALES_HEAD): array
    {
        return $this->reader->read($this->xlsx(['Data' => array_merge([$head], $rows)]), 'sales');
    }

    private function msgs(array $res, string $lvl): array
    {
        return array_values(array_map(fn ($i) => $i['msg'], array_filter($res['issues'], fn ($i) => $i['lvl'] === $lvl)));
    }

    // ── 1 ────────────────────────────────────────────────────────────

    public function test_sales_good_rows_are_loaded_with_days_and_feeding_months(): void
    {
        $r = $this->sales([
            ['Ahmed', '2025-06-15', '2025-03-01', 'Holstein bull calves', '1001', 220, 520, 62400, 28500, 900, 15200],
            ['Sara',  '2025-06-20', '2025-06-10', 'Baladi cows',          '1002', 310, 560, 67200, 36000, null, null],
        ]);
        $this->assertSame([], $r['missing']);
        $this->assertSame(2, $r['read']);
        $this->assertCount(2, $r['rows']);
        $this->assertSame(106, $r['rows'][0]['days']);            // 1 Mar → 15 Jun 2025
        $this->assertSame('4 Mth/s', $r['rows'][0]['range']);     // ceil(106 / 30)
        $this->assertSame(10, $r['rows'][1]['days']);
        $this->assertSame('1 Mth/s', $r['rows'][1]['range']);
        $this->assertSame(0, $r['rows'][1]['med']);               // blank means zero
        $this->assertSame(0, $r['rows'][1]['feed']);
        $this->assertSame(2, $r['rows'][0]['row']);               // Excel row number of the first data row
        $this->assertSame(3, $r['rows'][1]['row']);
    }

    // ── 2 ────────────────────────────────────────────────────────────

    public function test_each_error_rejects_only_its_own_row(): void
    {
        $r = $this->sales([
            ['A', '2025-06-15', '2025-03-01', 'Baladi cows', '1', 200, 500, 60000, 30000, 0, 0],   // good
            ['B', '2025-01-01', '2025-03-01', 'Baladi cows', '2', 200, 500, 60000, 30000, 0, 0],   // sold before bought
            ['C', '2025-06-15', '2025-03-01', 'Baladi cows', '3', 0,   500, 60000, 30000, 0, 0],   // purchase weight 0
            ['D', '2025-06-15', '2025-03-01', 'Baladi cows', '4', 200, 500, 0,     30000, 0, 0],   // sale price 0
            ['E', '2025-06-15', '2025-03-01', 'Baladi cows', '5', 200, 500, 60000, 30000, -5, 0],  // negative medicine
            [null, '2025-06-15', '2025-03-01', 'Baladi cows', '6', 200, 500, 60000, 30000, 0, 0],  // customer missing
        ]);
        $this->assertSame(6, $r['read']);
        $this->assertCount(1, $r['rows']);
        $this->assertSame('A', $r['rows'][0]['cust']);
        $errors = $this->msgs($r, 'error');
        $this->assertContains('Sale date is before the purchase date', $errors);
        $this->assertContains('Purchase weight must be above zero', $errors);
        $this->assertContains('Sale price must be above zero', $errors);
        $this->assertContains('Medicine and feed costs cannot be negative', $errors);
        $this->assertContains('Customer is missing', $errors);
        // every issue names the Excel row it belongs to
        $this->assertSame([3, 4, 5, 6, 7], array_values(array_unique(array_column($r['issues'], 'row'))));
    }

    public function test_a_head_sold_on_the_day_it_was_bought_is_allowed(): void
    {
        $r = $this->sales([['A', '2025-06-15', '2025-06-15', 'Baladi cows', '1', 200, 500, 60000, 30000, 0, 0]]);
        $this->assertCount(1, $r['rows']);
        $this->assertSame(0, $r['rows'][0]['days']);
        $this->assertSame('1 Mth/s', $r['rows'][0]['range']);      // never less than one month
    }

    // ── 3 ────────────────────────────────────────────────────────────

    public function test_headings_may_use_aliases_any_order_and_start_below_row_one(): void
    {
        $head = ['Buyer', 'Date of sale', 'Date of purchase', 'Beef type', 'Purchase weight', 'Sale weight', 'Selling price', 'Buying price'];
        $rows = [
            ['Company report', null],                       // a title row above the real headings
            [null],
            $head,
            ['Ahmed', '2025-06-15', '2025-03-01', 'Baladi cows', 200, 500, 60000, 30000],
        ];
        $r = $this->reader->read($this->xlsx(['Data' => $rows]), 'sales');
        $this->assertSame([], $r['missing']);
        $this->assertCount(1, $r['rows']);
        $this->assertSame(4, $r['rows'][0]['row']);          // the data sits on Excel row 4
        $this->assertSame(500.0, (float) $r['rows'][0]['sw']);
    }

    public function test_missing_required_columns_stop_the_read_and_are_listed(): void
    {
        $r = $this->reader->read($this->xlsx(['Data' => [['Customer', 'Sale date'], ['A', '2025-06-15']]]), 'sales');
        $this->assertSame([], $r['rows']);
        $this->assertContains('Purchase date', $r['missing']);
        $this->assertContains('Sale price (EGP)', $r['missing']);
        $this->assertNotContains('Customer', $r['missing']);
    }

    public function test_the_sheet_named_data_is_used_otherwise_the_first(): void
    {
        $good = array_merge([self::SALES_HEAD], [['A', '2025-06-15', '2025-03-01', 'Baladi cows', '1', 200, 500, 60000, 30000, 0, 0]]);
        $r = $this->reader->read($this->xlsx(['Example' => [['nothing']], 'data' => $good]), 'sales');
        $this->assertSame('data', $r['sheet']);
        $this->assertCount(1, $r['rows']);
        $r2 = $this->reader->read($this->xlsx(['Sheet A' => $good, 'Other' => [['x']]]), 'sales');
        $this->assertSame('Sheet A', $r2['sheet']);
    }

    // ── 4 ────────────────────────────────────────────────────────────

    public function test_dates_and_numbers_are_read_in_every_supported_form(): void
    {
        $p = $this->reader;
        $this->assertSame('2025-06-15', $p->parseDate('2025-06-15'));
        $this->assertSame('2025-06-15', $p->parseDate('2025/6/15'));
        $this->assertSame('2025-06-15', $p->parseDate('15/06/2025'));      // day first
        $this->assertSame('2025-06-15', $p->parseDate(45823));             // Excel serial of 15 Jun 2025
        $this->assertSame('2025-06-15', $p->parseDate(XlDate::PHPToExcel(new \DateTime('2025-06-15'))));
        $this->assertNull($p->parseDate('2025-02-30'));                    // no 30 February
        $this->assertNull($p->parseDate('31/04/2025'));
        $this->assertNull($p->parseDate('hello'));
        $this->assertNull($p->parseDate(''));
        $this->assertNull($p->parseDate(12));                              // too small to be a date serial

        $this->assertSame(1234.5, $p->parseNum('1,234.5'));
        $this->assertSame(1234.5, $p->parseNum('1 234.5 EGP'));
        $this->assertSame(1234.0, $p->parseNum('١٢٣٤'));                   // Arabic-Indic digits
        $this->assertSame(1234.5, $p->parseNum('۱۲۳۴٫۵'));                 // Persian digits, Arabic decimal mark
        $this->assertSame(-5.0, $p->parseNum('-5'));
        $this->assertNull($p->parseNum('12abc'));
        $this->assertNull($p->parseNum(''));

        $this->assertSame('2025-03', $p->parseYM('2025-03'));
        $this->assertSame('2025-03', $p->parseYM('3/2025'));
        $this->assertSame('2025-03', $p->parseYM('Mar 2025'));
        $this->assertSame('2025-03', $p->parseYM('March-25'));
        $this->assertNull($p->parseYM('2025-13'));
        $this->assertNull($p->parseYM('soon'));
    }

    public function test_real_excel_dates_in_cells_are_read(): void
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle('Data');
        foreach (self::SALES_HEAD as $c => $h) {
            $ws->setCellValue([$c + 1, 1], $h);
        }
        $vals = ['Ahmed', XlDate::PHPToExcel(new \DateTime('2025-06-15')), XlDate::PHPToExcel(new \DateTime('2025-03-01')), 'Baladi cows', '1', 200, 500, 60000, 30000, 0, 0];
        foreach ($vals as $c => $v) {
            $ws->setCellValue([$c + 1, 2], $v);
        }
        $ws->getStyle('B2:C2')->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $path = tempnam(sys_get_temp_dir(), 'apx') . '.xlsx';
        (new Xlsx($book))->save($path);
        $this->files[] = $path;

        $r = $this->reader->read($path, 'sales');
        $this->assertCount(1, $r['rows']);
        $this->assertSame('2025-06-15', $r['rows'][0]['sd']);
        $this->assertSame('2025-03-01', $r['rows'][0]['pd']);
    }

    public function test_text_where_a_number_or_date_is_expected_is_an_error(): void
    {
        $r = $this->sales([['A', 'tomorrow', '2025-03-01', 'Baladi cows', '1', 'heavy', 500, 60000, 30000, 0, 0]]);
        $this->assertCount(0, $r['rows']);
        $e = $this->msgs($r, 'error');
        $this->assertContains('Sale date is not a valid date (found "tomorrow")', $e);
        $this->assertContains('Purchase weight (kg) must be a number (found "heavy")', $e);
    }

    // ── 5 ────────────────────────────────────────────────────────────

    public function test_the_original_farm_house_file_is_recognised_by_its_arabic_headings(): void
    {
        $head = ['م', 'اسم العميل', null, null, 'تاريخ البيع', 'تاريخ الشراء', null, null, 'النوع', 'رقم الرأس', 'وزن الشراء', 'وزن البيع', null, null, null, 'ايام', 'مدة', 'سعر البيع', 'سعر الشراء', 'ادوية', 'علف', 'ربح'];
        $row1 = [1, 'احمد', null, null, '2022-04-23', '2022-04-21', null, null, 'عجول بقرى خليط', '817', 437, 577, null, null, null, 2, '1 Mth/s', 58277, 34552, 2119.36, 11281.22, 10324.42];
        $bad  = [2, 'كريم',  null, null, null,         '2022-04-21', null, null, 'عجول سمنتال',   '27624', 346, 612, null, null, null, 14, '1 Mth/s', 51408, 29092, 2119.36, 11801.52, 8395.12];
        $r = $this->reader->read($this->xlsx(['Assumption_Sheet' => [['Farm House'], $head, $row1, $bad, ['total']]]), 'sales');
        $this->assertSame('original', $r['layout']);
        $this->assertSame(2, $r['read']);                       // the "total" line has no row number and is ignored
        $this->assertCount(1, $r['rows']);
        $this->assertSame('Mixed-breed bull calves', $r['rows'][0]['type']);   // Arabic name → English
        $this->assertSame(10324.42, $r['rows'][0]['profit']);
        $this->assertEquals(2, $r['rows'][0]['days']);                         // days come from the file, not recomputed
        $this->assertContains('Sale date is missing or not a date', $this->msgs($r, 'error'));
    }

    // ── 6 ────────────────────────────────────────────────────────────

    public function test_purchases_rules_and_new_type_warning(): void
    {
        $head = ['Date', 'Supplier', 'Cattle type', 'Head count', 'Total weight (kg)', 'Total price (EGP)', 'Notes'];
        $r = $this->reader->read($this->xlsx(['Data' => [
            $head,
            ['2025-01-10', 'Supplier A', 'Holstein bull calves', 100, 22000, 2850000, null],
            ['2025-01-11', 'Supplier A', 'Zebu calves',          10,  2000,  200000,  null],   // unknown type → warning, kept
            ['2025-01-12', 'Supplier A', 'Baladi cows',          2.5, 2000,  200000,  null],   // fraction of a head
            ['2025-01-13', 'Supplier A', 'Baladi cows',          10,  0,     200000,  null],   // zero weight
        ]]), 'purchases');
        $this->assertCount(2, $r['rows']);
        $this->assertContains('New cattle type "Zebu calves" will be added to the list', $this->msgs($r, 'warn'));
        $this->assertContains('Head count must be a whole number of 1 or more', $this->msgs($r, 'error'));
        $this->assertContains('Total weight must be above zero', $this->msgs($r, 'error'));
    }

    public function test_a_type_the_company_already_uses_is_not_a_new_type(): void
    {
        $head = ['Date', 'Supplier', 'Cattle type', 'Head count', 'Total weight (kg)', 'Total price (EGP)'];
        $path = $this->xlsx(['Data' => [$head, ['2025-01-11', 'S', 'Zebu calves', 10, 2000, 200000]]]);
        $r = $this->reader->read($path, 'purchases', ['Zebu calves']);
        $this->assertSame([], $this->msgs($r, 'warn'));
    }

    public function test_mortality_needs_whole_head_and_a_month(): void
    {
        $r = $this->reader->read($this->xlsx(['Data' => [
            ['Month', 'Cattle type', 'Head died', 'Notes'],
            ['2025-03', 'Holstein bull calves', 2, 'Bloat'],
            ['2025-04', 'Baladi cows', 0, null],
            ['2025-05', 'Baladi cows', 1.5, null],
            ['last spring', 'Baladi cows', 1, null],
        ]]), 'mortality');
        $this->assertCount(1, $r['rows']);
        $this->assertSame('2025-03', $r['rows'][0]['ym']);
        $this->assertSame(2, count(array_filter($this->msgs($r, 'error'), fn ($m) => str_starts_with($m, 'Head died must'))));
        $this->assertContains('Month must be a month like 2025-03 (found "last spring")', $this->msgs($r, 'error'));
    }

    // ── 7 ────────────────────────────────────────────────────────────

    public function test_expense_types_are_normalised_and_amounts_checked(): void
    {
        $r = $this->reader->read($this->xlsx(['Data' => [
            ['Date', 'Expense type', 'Expense category', 'Expense name', 'Amount (EGP)', 'Notes'],
            ['2025-03-31', 'cost of sales', 'Feed', 'Concentrate', 185000, null],
            ['2025-03-31', 'G&A', 'Utilities', 'Electricity', 12400, null],
            ['2025-03-15', 'Sales', 'Commission', 'Broker', -500, null],            // credit → warning
            ['2025-03-10', 'Travel', 'Trips', 'Taxi', 100, null],                   // unknown type
            ['2025-03-10', 'Marketing', 'Ads', 'Facebook', 0, null],                // zero
        ]]), 'expenses');
        $this->assertSame(['COGS', 'General', 'Sales'], array_column($r['rows'], 'etype'));
        $this->assertContains('Negative amount, treated as a credit', $this->msgs($r, 'warn'));
        $this->assertContains('Expense type must be COGS, Marketing, Sales or General (found "Travel")', $this->msgs($r, 'error'));
        $this->assertContains('Amount cannot be zero', $this->msgs($r, 'error'));
    }

    // ── 8 ────────────────────────────────────────────────────────────

    private function stmt(array $rows): array
    {
        $head = ['Statement', 'Section', 'Line item', '2025-01', '2025-02'];
        return $this->reader->read($this->xlsx(['Data' => array_merge([$head], $rows)]), 'statements');
    }

    public function test_statements_are_read_by_month_and_names_are_normalised(): void
    {
        $r = $this->stmt([
            ['IS', 'Revenue', 'Cattle sales', 4200000, 3900000],
            ['Balance Sheet', 'Current assets', 'Cash and banks', 800000, null],
            ['Cash Flow', 'Operating', 'Cash received from customers', 4000000, 4100000],
            ['Income Statement', 'Revenue', 'Other revenue', null, null],      // no amounts → skipped, not an error
        ]);
        $this->assertSame(['2025-01', '2025-02'], $r['months']);
        $this->assertCount(3, $r['rows']);
        $this->assertSame('Income Statement', $r['rows'][0]['stmt']);
        $this->assertSame(['2025-01' => 4200000.0, '2025-02' => 3900000.0], $r['rows'][0]['vals']);
        $this->assertSame(1, $r['blank']);
        $this->assertSame(3, $r['read']);
    }

    public function test_statement_rows_with_bad_names_or_amounts_are_rejected(): void
    {
        $r = $this->stmt([
            ['Profit', 'Revenue', 'Sales', 100, 100],
            ['Income Statement', null, 'Sales', 100, 100],
            ['Income Statement', 'Revenue', 'Sales', 'lots', 100],
        ]);
        $this->assertCount(0, $r['rows']);
        $e = $this->msgs($r, 'error');
        $this->assertContains('Statement must be Income Statement, Balance Sheet or Cash Flow (found "Profit")', $e);
        $this->assertContains('Section is missing', $e);
        $this->assertContains('Jan 2025: amount must be a number (found "lots")', $e);
    }

    public function test_an_unbalanced_balance_sheet_is_a_warning_for_that_month_only(): void
    {
        $r = $this->stmt([
            ['Balance Sheet', 'Current assets', 'Cash and banks', 1000000, 1000000],
            ['Balance Sheet', 'Equity', 'Paid-in capital', 1000000, 900000],     // Feb is 100,000 short
        ]);
        $warn = $this->msgs($r, 'warn');
        $this->assertCount(1, $warn);
        $this->assertStringContainsString('Feb 2025', $warn[0]);
        $this->assertCount(2, $r['rows']);                                       // warning keeps the rows
    }

    public function test_a_difference_of_one_pound_or_less_is_not_flagged(): void
    {
        $r = $this->stmt([
            ['Balance Sheet', 'Current assets', 'Cash', 1000000.50, 1000000],
            ['Balance Sheet', 'Equity', 'Capital', 1000000, 1000000],
        ]);
        $this->assertSame([], $this->msgs($r, 'warn'));
    }

    public function test_a_difference_of_exactly_one_pound_is_not_flagged_but_a_little_more_is(): void
    {
        $same = $this->stmt([
            ['Balance Sheet', 'Current assets', 'Cash', 1000001, 1000001],
            ['Balance Sheet', 'Equity', 'Capital', 1000000, 1000000],
        ]);
        $this->assertSame([], $this->msgs($same, 'warn'));
        $more = $this->stmt([
            ['Balance Sheet', 'Current assets', 'Cash', 1000001.01, 1000001],
            ['Balance Sheet', 'Equity', 'Capital', 1000000, 1000000],
        ]);
        $this->assertCount(1, $this->msgs($more, 'warn'));
    }

    public function test_statements_need_the_three_heading_columns_and_a_month(): void
    {
        $r = $this->reader->read($this->xlsx(['Data' => [['Name', 'Value'], ['x', 1]]]), 'statements');
        $this->assertSame(['Statement', 'Section', 'Line item'], $r['missing']);
        $r2 = $this->reader->read($this->xlsx(['Data' => [['Statement', 'Section', 'Line item', 'Total'], ['IS', 'Revenue', 'Sales', 5]]]), 'statements');
        $this->assertContains('No month columns found. Use month headers such as 2025-01', $this->msgs($r2, 'error'));
    }

    // ── 9 ────────────────────────────────────────────────────────────

    public function test_an_unreadable_file_gives_a_clear_message(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'apx') . '.xlsx';
        file_put_contents($path, 'this is not a spreadsheet');
        $this->files[] = $path;
        $r = $this->reader->read($path, 'sales');
        // a text file is read as a one-cell sheet, so the user is told which columns are missing
        $this->assertSame([], $r['rows']);
        $this->assertNotEmpty($r['missing'] ?: $r['issues']);
    }

    public function test_a_file_with_headings_but_no_rows_reads_nothing(): void
    {
        $r = $this->reader->read($this->xlsx(['Data' => [self::SALES_HEAD]]), 'sales');
        $this->assertSame([], $r['missing']);
        $this->assertSame(0, $r['read']);
        $this->assertSame([], $r['rows']);
    }

    public function test_an_unknown_dataset_is_refused(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->reader->read($this->xlsx(['Data' => [['x']]]), 'cattle');
    }

    public function test_csv_files_are_read_too(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'apx') . '.csv';
        file_put_contents($path, "Date,Supplier,Cattle type,Head count,Total weight (kg),Total price (EGP)\n15/06/2025,Supplier A,Baladi cows,10,2000,\"200,000\"\n");
        $this->files[] = $path;
        $r = $this->reader->read($path, 'purchases');
        $this->assertCount(1, $r['rows']);
        $this->assertSame('2025-06-15', $r['rows'][0]['date']);
        $this->assertSame(200000.0, $r['rows'][0]['price']);
    }

    // ── 10 ───────────────────────────────────────────────────────────

    public function test_cattle_type_names_in_either_language_become_the_english_name(): void
    {
        $r = $this->sales([
            ['A', '2025-06-15', '2025-03-01', 'بقر بلدى',            '1', 200, 500, 60000, 30000, 0, 0],
            ['B', '2025-06-15', '2025-03-01', 'holstein COWS',       '2', 200, 500, 60000, 30000, 0, 0],
            ['C', '2025-06-15', '2025-03-01', '  Mystery   calves ', '3', 200, 500, 60000, 30000, 0, 0],
        ]);
        $this->assertSame(['Baladi cows', 'Holstein cows', 'Mystery calves'], array_column($r['rows'], 'type'));
    }
}
