<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsExportServiceTest — Financial Studies F9: Excel and Board pack
//
//  Business questions:
//   1  Does the Actual figures template have one row for every figure that can be typed, one column for every month of the plan,
//      with the months written as text and the figures already typed filled in?
//   2  Does a filled template come back figure by figure: found by Section + Item + Field, by month, with rows and months the study does
//      not know counted and left out, and values that are not numbers counted and left out?
//   3  Is a file that is not the template, not a spreadsheet, or too big refused with a plain code?
//   4  Do the Board pack and the Excel workbook show the same tables, and do those tables agree with the statements and the summary?
//   5  Do all seven sections exist, can they be chosen, and do English and Arabic both work (Arabic sheets read right to left)?
//   6  Can a name typed by the user (a cattle type that starts with "=") ever run as a formula in Excel?
//   7  Does the variance section show typed actuals and the meeting notes, and say so plainly when there are none?
//   8  Does a company see only its own cattle types and figures?
//
//  📌 METHODOLOGY REFERENCE: ActualsTemplateRoundTrip (#87), StudyExportTables (#88)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsExportService;
use App\Services\FsFinancePlanService;
use App\Services\FsFinSeedService;
use App\Services\FsLabels;
use App\Services\FsPlanSeedService;
use App\Services\FsStudyService;
use App\Services\FsVarianceService;
use App\Services\FsVarModel;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class FsExportServiceTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private static ?array $docs = null;
    private static ?array $all = null;
    private FsExportService $x;
    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        Carbon::setTestNow('2026-12-02');
        $this->loadSampleSales(1);
        $this->x = new FsExportService();
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** plan and finance documents of company 1 (worked out once) */
    private function docs(): array
    {
        if (self::$docs === null) {
            $s = (new FsStudyService())->create(1, 7, ['name' => 'P']);
            $P = (new FsPlanSeedService())->seed(1, ['start' => $s->start_ym, 'n' => (int) $s->months, 'scen' => $s->scenario]);
            self::$docs = [$P, (new FsFinSeedService())->seed(1, $P)];
        }

        return self::$docs;
    }

    private function study(): array
    {
        return ['name' => 'Bank study'];
    }

    private function tmp(string $bytes = ''): string
    {
        $f = tempnam(sys_get_temp_dir(), 'fst') . '.xlsx';
        file_put_contents($f, $bytes);
        $this->tmp[] = $f;

        return $f;
    }

    private function open(string $bytes): Spreadsheet
    {
        return IOFactory::load($this->tmp($bytes));
    }

    private function template(array $var = []): string
    {
        [$P, $F] = $this->docs();

        return $this->x->actualsTemplate(1, $P, $F, $var);
    }

    /** the template with some cells changed: [[Section, Item, Field, 'YYYY-MM', value], …]; returns the path of the file */
    private function filled(array $edits, ?callable $more = null, array $var = []): string
    {
        $book = $this->open($this->template($var));
        $ws = $book->getSheetByName('Data');
        $head = $ws->toArray(null, true, false, false)[0];
        foreach ($edits as [$sec, $item, $field, $ym, $v]) {
            $col = array_search($ym, $head, true);
            foreach ($ws->toArray(null, true, false, false) as $i => $r) {
                if ($i > 0 && $r[0] === $sec && $r[1] === $item && $r[2] === $field) {
                    $ws->setCellValue([$col + 1, $i + 1], $v);
                }
            }
        }
        if ($more) {
            $more($ws);
        }
        $f = $this->tmp();
        (new Xlsx($book))->save($f);

        return $f;
    }

    private function read(string $path, array $var = []): array
    {
        [$P, $F] = $this->docs();

        return $this->x->readActuals($path, 1, $P, $F, $var);
    }

    private function firstType(): string
    {
        [$P] = $this->docs();

        return (string) $P['types'][0]['name'];
    }

    private function all(): array
    {
        if (self::$all === null) {
            [$P, $F] = $this->docs();
            self::$all = $this->x->sections(1, $this->study(), $P, $F, [], 'en', [], true);
        }

        return self::$all;
    }

    private function table(string $sec, int $i = 0): array
    {
        foreach ($this->all() as $s) {
            if ($s['key'] === $sec) {
                return $s['tables'][$i];
            }
        }
        $this->fail("section $sec missing");
    }

    // ═══ 1 · the template ═════════════════════════════════════════

    public function test_the_template_has_one_row_per_typed_figure_and_one_column_per_month_written_as_text(): void
    {
        [$P, $F] = $this->docs();
        $def = (new FsVarianceService())->cells(1, $P, $F, FsVarModel::fill([]));
        $book = $this->open($this->template());
        $this->assertSame(['Data', 'Instructions'], $book->getSheetNames());
        $ws = $book->getSheetByName('Data');
        $rows = $ws->toArray(null, true, false, false);
        $this->assertSame(['Section', 'Item', 'Field', 'Unit'], array_slice($rows[0], 0, 4));
        $this->assertSame(count($def['cells']) + 1, count($rows));
        $this->assertSame($def['ms'], array_slice($rows[0], 4));
        $this->assertSame(DataType::TYPE_STRING, $ws->getCell([5, 1])->getDataType(), 'a month such as 2026-03 must stay text, not become a date');
        $this->assertSame(['Herd', $this->firstType(), 'Head bought', 'head'], array_slice($rows[1], 0, 4));
    }

    public function test_the_rows_follow_the_page_order_and_include_every_group(): void
    {
        [$P, $F] = $this->docs();
        $F['exp'][] = ['etype' => 'General', 'cat' => 'Rent', 'name' => 'Office', 'amt' => 1];   // the sample company has no expense lines of its own
        $cells = (new FsVarianceService())->cells(1, $P, $F, [])['cells'];
        $secs = array_values(array_unique(array_column($cells, 'sec')));
        $this->assertSame(['Herd', 'Feed purchased', 'Cost of sales', 'Salaries', 'Expenses', 'Below EBITDA'], $secs);
        $this->assertSame('General|Rent|Office', array_values(array_filter($cells, fn ($c) => $c['sec'] === 'Expenses'))[0]['path'][1]);
        $salaries = array_values(array_filter($cells, fn ($c) => $c['sec'] === 'Salaries'));
        $this->assertSame(['Operations', 'Sales & Marketing', 'General'], array_column($salaries, 'item'));
        $this->assertSame(4, count(array_filter($cells, fn ($c) => $c['sec'] === 'Cost of sales')));
        $this->assertSame(['Depreciation', 'Other income / (expense)', 'Finance cost (interest)', 'Income tax'], array_column(array_filter($cells, fn ($c) => $c['sec'] === 'Below EBITDA'), 'item'));
    }

    public function test_figures_already_typed_are_filled_in_and_the_rest_stay_blank(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $t = $this->firstType();
        $var = ['a2' => [json_encode(['h', $t, 'sh'], JSON_UNESCAPED_UNICODE) => [$ms[0] => 8, $ms[2] => 5.5], json_encode(['t', 'oth']) => [$ms[1] => -1200]]];
        $rows = $this->open($this->template($var))->getSheetByName('Data')->toArray(null, true, false, false);
        $find = fn ($sec, $item, $field) => array_values(array_filter($rows, fn ($r) => $r[0] === $sec && $r[1] === $item && $r[2] === $field))[0];
        $sold = $find('Herd', $t, 'Head sold');
        $this->assertEquals(8, $sold[4]);
        $this->assertNull($sold[5]);
        $this->assertEquals(5.5, $sold[6]);
        $this->assertEquals(-1200, $find('Below EBITDA', 'Other income / (expense)', 'Amount')[5]);
        $this->assertNull($find('Herd', $t, 'Head died')[4]);
    }

    public function test_the_instructions_are_in_both_languages(): void
    {
        $in = $this->open($this->template())->getSheetByName('Instructions')->toArray(null, true, false, false);
        $text = implode("\n", array_map(fn ($r) => (string) $r[0], $in));
        $this->assertStringContainsString('Section, Item and Field', $text);
        $this->assertStringContainsString('أبقِ أسماء', $text);
    }

    // ═══ 2 · a filled template comes back ═════════════════════════

    public function test_a_filled_template_comes_back_figure_by_figure(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $t = $this->firstType();
        $r = $this->read($this->filled([['Herd', $t, 'Head sold', $ms[0], 8], ['Herd', $t, 'Total weight sold', $ms[0], 3200], ['Below EBITDA', 'Income tax', 'Amount', $ms[2], 15000.5]]));
        $this->assertTrue($r['ok']);
        $this->assertSame(3, $r['applied']);
        $this->assertSame([0, 0, 0], [$r['left'], $r['outside'], $r['bad']]);
        $byPath = [];
        foreach ($r['cells'] as $c) {
            $byPath[json_encode($c['path'], JSON_UNESCAPED_UNICODE) . '|' . $c['ym']] = $c['value'];
        }
        $this->assertSame('8', $byPath[json_encode(['h', $t, 'sh'], JSON_UNESCAPED_UNICODE) . '|' . $ms[0]]);
        $this->assertSame('3200', $byPath[json_encode(['h', $t, 'skg'], JSON_UNESCAPED_UNICODE) . '|' . $ms[0]]);
        $this->assertSame('15000.5', $byPath[json_encode(['t', 'tax']) . '|' . $ms[2]]);
    }

    public function test_figures_typed_before_come_back_unchanged_when_the_template_is_uploaded_as_it_is(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $var = ['a2' => [json_encode(['c', 'med']) => [$ms[0] => 700, $ms[1] => 650.25]]];
        $r = $this->read($this->filled([], null, $var), $var);
        $this->assertSame(2, $r['applied']);
        $this->assertEquals([['path' => ['c', 'med'], 'ym' => $ms[0], 'value' => '700'], ['path' => ['c', 'med'], 'ym' => $ms[1], 'value' => '650.25']], $r['cells']);
    }

    public function test_rows_are_found_without_regard_to_capitals_or_extra_spaces(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $f = $this->filled([['Below EBITDA', 'Depreciation', 'Amount', $ms[0], 10]], function ($ws) {
            $ws->setCellValue('A2', '  herd ');
        });
        // the first data row was changed too: it is still the Herd row of the first cattle type, written differently
        $r = $this->read($f);
        $this->assertTrue($r['ok']);
        $this->assertSame(1, $r['applied']);
        $ws = $this->open($this->template())->getSheetByName('Data');
        $ws->setCellValue('A2', 'HERD');
        $ws->setCellValue('B2', ' ' . $this->firstType() . ' ');
        $ws->setCellValue('C2', 'head BOUGHT');
        $ws->setCellValue([5, 2], 4);
        $p = $this->tmp();
        (new Xlsx($ws->getParent()))->save($p);
        $r = $this->read($p);
        $this->assertSame([['path' => ['h', $this->firstType(), 'bh'], 'ym' => $ms[0], 'value' => '4']], $r['cells']);
    }

    public function test_rows_the_study_does_not_know_months_outside_the_plan_and_text_values_are_counted_and_left_out(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $f = $this->filled([['Cost of sales', 'Mortality loss', 'Amount', $ms[0], 'n/a'], ['Cost of sales', 'Medicine and vaccination', 'Amount', $ms[1], '1,250.50']], function ($ws) use ($ms) {
            $last = $ws->getHighestRow() + 1;
            $ws->setCellValue("A$last", 'Herd');
            $ws->setCellValue("B$last", 'A type nobody has');
            $ws->setCellValue("C$last", 'Head sold');
            $ws->setCellValue([5, $last], 3);
            $col = $ws->getHighestColumn();
            $ws->setCellValueExplicit([count($ms) + 5, 1], '2019-01', DataType::TYPE_STRING);
            $ws->setCellValue([count($ms) + 5, 2], 9);
            $ws->setCellValue([count($ms) + 5, 3], 9);
            $ws->setCellValue([count($ms) + 5, 4], 9);
        });
        $r = $this->read($f);
        $this->assertTrue($r['ok']);
        $this->assertSame(1, $r['bad'], 'the word n/a is not a number');
        $this->assertSame(1, $r['left'], 'a type the study does not know');
        $this->assertGreaterThanOrEqual(3, $r['outside'], 'a month that is not in the plan');
        $this->assertSame('1250.5', array_values(array_filter($r['cells'], fn ($c) => $c['path'] === ['c', 'med']))[0]['value'], 'a comma in 1,250.50 is a thousands mark');
    }

    public function test_blank_cells_change_nothing_and_negative_figures_are_kept(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $r = $this->read($this->filled([['Below EBITDA', 'Other income / (expense)', 'Amount', $ms[0], -2500], ['Below EBITDA', 'Depreciation', 'Amount', $ms[0], '']]));
        $this->assertSame([['path' => ['t', 'oth'], 'ym' => $ms[0], 'value' => '-2500']], $r['cells']);
    }

    public function test_a_real_excel_date_in_the_header_is_taken_as_that_month(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $book = $this->open($this->template());
        $ws = $book->getSheetByName('Data');
        $serial = \PhpOffice\PhpSpreadsheet\Shared\Date::PHPToExcel(strtotime($ms[0] . '-01 UTC'));
        $ws->setCellValue([5, 1], $serial);
        $row = null;
        foreach ($ws->toArray(null, true, false, false) as $i => $rw) {
            if ($rw[2] === 'Income tax' || $rw[1] === 'Income tax') {
                $row = $i + 1;
            }
        }
        $ws->setCellValue([5, $row], 77);
        $p = $this->tmp();
        (new Xlsx($book))->save($p);
        $r = $this->read($p);
        $this->assertSame([['path' => ['t', 'tax'], 'ym' => $ms[0], 'value' => '77']], $r['cells']);
    }

    public function test_expense_rows_with_brackets_and_arabic_names_are_found_again(): void
    {
        [$P, $F] = $this->docs();
        $F['exp'][] = ['etype' => 'General', 'cat' => 'إيجار', 'name' => 'مكتب [القاهرة]', 'amt' => 1];
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $x = $this->x;
        $tpl = $x->actualsTemplate(1, $P, $F, []);
        $book = $this->open($tpl);
        $ws = $book->getSheetByName('Data');
        $row = null;
        foreach ($ws->toArray(null, true, false, false) as $i => $rw) {
            if ($rw[0] === 'Expenses' && str_contains((string) $rw[1], 'إيجار')) {
                $row = $i + 1;
                $this->assertSame('إيجار - مكتب [القاهرة] [General]', $rw[1]);
            }
        }
        $this->assertNotNull($row);
        $ws->setCellValue([5, $row], 1800);
        $p = $this->tmp();
        (new Xlsx($book))->save($p);
        $r = $x->readActuals($p, 1, $P, $F, []);
        $this->assertSame(1, $r['applied']);
        $this->assertSame(['x', 'General|إيجار|مكتب [القاهرة]'], $r['cells'][0]['path']);
    }

    public function test_numbers_are_returned_as_plain_text_with_no_exponent(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $r = $this->read($this->filled([['Below EBITDA', 'Income tax', 'Amount', $ms[0], 1234567.123456], ['Below EBITDA', 'Depreciation', 'Amount', $ms[0], 0.0000001], ['Below EBITDA', 'Finance cost (interest)', 'Amount', $ms[0], 1.5e3]]));
        $v = [];
        foreach ($r['cells'] as $c) {
            $v[$c['path'][1]] = $c['value'];
        }
        $this->assertSame('1234567.123456', $v['tax']);
        $this->assertSame('0', $v['dep']);
        $this->assertSame('1500', $v['fin']);
    }

    // ═══ 3 · files that cannot be used ════════════════════════════

    public function test_a_spreadsheet_that_is_not_the_template_is_refused(): void
    {
        $book = new Spreadsheet();
        $book->getActiveSheet()->setCellValue('A1', 'Name');
        $book->getActiveSheet()->setCellValue('B1', 'Amount');
        $p = $this->tmp();
        (new Xlsx($book))->save($p);
        $r = $this->read($p);
        $this->assertFalse($r['ok']);
        $this->assertSame('notTemplate', $r['code']);
        $this->assertSame([], $r['cells']);
    }

    public function test_a_file_that_is_not_a_spreadsheet_is_refused(): void
    {
        $r = $this->read($this->tmp("%PDF-1.4 not a sheet \x00\x01\x02"));
        $this->assertFalse($r['ok']);
        $this->assertContains($r['code'], ['unreadable', 'notTemplate']);
        $this->assertSame([], $r['cells']);
    }

    public function test_a_file_over_two_megabytes_or_a_missing_one_is_refused_before_it_is_read(): void
    {
        $this->assertSame('tooBig', $this->read($this->tmp(str_repeat('x', FsExportService::MAX_UPLOAD_BYTES + 1)))['code']);
        $this->assertSame('tooBig', $this->read('/no/such/file.xlsx')['code']);
    }

    public function test_the_header_may_be_found_below_a_few_title_rows_but_not_far_down(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $book = $this->open($this->template());
        $ws = $book->getSheetByName('Data');
        $ws->insertNewRowBefore(1, 3);
        $ws->setCellValue('A1', 'My company — March close');
        $ws->setCellValue([5, 4 + array_search('Income tax', array_column($ws->toArray(null, true, false, false), 1)) ], 5);
        $row = null;
        foreach ($ws->toArray(null, true, false, false) as $i => $rw) {
            if (($rw[1] ?? null) === 'Income tax') {
                $row = $i + 1;
            }
        }
        $ws->setCellValue([5, $row], 5);
        $p = $this->tmp();
        (new Xlsx($book))->save($p);
        $this->assertSame(1, $this->read($p)['applied']);

        $book2 = $this->open($this->template());
        $w2 = $book2->getSheetByName('Data');
        $w2->insertNewRowBefore(1, 30);
        $p2 = $this->tmp();
        (new Xlsx($book2))->save($p2);
        $this->assertSame('notTemplate', $this->read($p2)['code']);
    }

    // ═══ 4 · the tables agree with the pages ══════════════════════

    public function test_all_seven_sections_exist_in_order_and_every_row_fits_its_heading(): void
    {
        $this->assertSame(['key', 'herd', 'feed', 'stm', 'scen', 'var', 'basis'], array_column($this->all(), 'key'));
        foreach ($this->all() as $s) {
            $this->assertNotSame('', $s['title']);
            $this->assertNotEmpty($s['tables'], $s['key']);
            foreach ($s['tables'] as $t) {
                $n = count($t['head']);
                $this->assertCount($n, $t['fmt'], $s['key'] . ': ' . $t['title']);
                foreach ($t['rows'] as $r) {
                    if ($r['k'] === 'head') {
                        $this->assertCount(1, $r['c']);
                        continue;
                    }
                    $this->assertCount($n, $r['c'], $s['key'] . ' / ' . $t['title'] . ' / ' . json_encode($r['c'], JSON_UNESCAPED_UNICODE));
                    foreach ($r['c'] as $v) {
                        $this->assertTrue($v === null || is_string($v) || (is_float($v) || is_int($v)) && is_finite((float) $v), 'only text, numbers or blanks');
                    }
                }
            }
        }
    }

    public function test_the_statements_total_agrees_with_the_summary_and_with_the_pages(): void
    {
        [$P, $F] = $this->docs();
        $S = (new FsFinancePlanService())->calc($P, $F, ['stm', 'sum']);
        $is = $this->table('stm', 0);
        $line = fn (array $t, string $label) => array_values(array_filter($t['rows'], fn ($r) => $r['k'] !== 'head' && $r['c'][0] === $label));
        $rev = $line($is, FsLabels::stm('rev', 'en'))[0]['c'];
        $this->assertEqualsWithDelta($S['sum']['tiles']['rev'], end($rev), 1.0, 'revenue in the statements equals revenue in the summary');
        $ni = $line($is, FsLabels::stm('ni', 'en'))[0]['c'];
        $this->assertEqualsWithDelta($S['sum']['tiles']['ni'], end($ni), 1.0);
        $key = $this->table('key', 1)['rows'];
        $this->assertEqualsWithDelta($S['sum']['tiles']['rev'], array_values(array_filter($key, fn ($r) => str_starts_with($r['c'][0], 'Revenue')))[0]['c'][1], 0.01);
        $bs = $this->table('stm', 2);
        $chk = $line($bs, FsLabels::stm('check', 'en'))[0]['c'];
        foreach (array_slice($chk, 1) as $v) {
            $this->assertLessThan(1.0, abs((float) $v), 'the balance sheet balances in the pack as on the page');
        }
    }

    public function test_by_year_columns_are_the_years_of_the_plan_and_by_month_columns_its_months(): void
    {
        [$P] = $this->docs();
        $years = $this->table('stm', 0)['head'];
        $this->assertSame(['Line', substr($P['start'], 0, 4)], array_slice($years, 0, 2));
        $this->assertSame('Total', end($years));
        $months = $this->table('stm', 1)['head'];
        $this->assertCount((int) $P['n'] + 2, $months, 'line + one column per month + total');
        $this->assertStringContainsString(substr($P['start'], 0, 4), $months[1]);
        $this->assertCount(6, array_values(array_filter($this->all(), fn ($s) => $s['key'] === 'stm'))[0]['tables'], 'income, balance and cash flow, each by year and by month');
    }

    public function test_the_board_pack_leaves_out_the_monthly_statements_and_the_workbook_keeps_them(): void
    {
        [$P, $F] = $this->docs();
        $pack = $this->x->sections(1, $this->study(), $P, $F, [], 'en', ['stm'], false);
        $this->assertCount(3, $pack[0]['tables']);
        $this->assertSame(['Income Statement', 'Balance Sheet', 'Cash Flow'], array_map(fn ($t) => explode(' — ', $t['title'])[0], $pack[0]['tables']));
        $this->assertCount(6, array_values(array_filter($this->all(), fn ($s) => $s['key'] === 'stm'))[0]['tables']);
    }

    public function test_the_workbook_shows_the_same_numbers_as_the_tables(): void
    {
        [$P, $F] = $this->docs();
        $book = $this->open($this->x->workbook(1, $this->study(), $P, $F, [], 'en'));
        $ws = $book->getSheetByName('Financial statements');
        $t = $this->table('stm', 0);
        $rows = $ws->toArray(null, true, false, false);
        $start = null;
        foreach ($rows as $i => $r) {
            if ($r[0] === $t['title']) {
                $start = $i;
            }
        }
        $this->assertNotNull($start);
        $this->assertSame($t['head'], array_slice($rows[$start + 1], 0, count($t['head'])));
        $at = $start + 2;
        foreach ($t['rows'] as $r) {
            foreach ($r['c'] as $j => $v) {
                if (is_float($v) || is_int($v)) {
                    $this->assertEqualsWithDelta($v, (float) $rows[$at][$j], 1e-6, $r['c'][0] . " col $j");
                } elseif (is_string($v)) {
                    $this->assertSame($v, (string) $rows[$at][$j]);
                }
            }
            $at++;
        }
    }

    // ═══ 5 · sections, languages, sheet names ═════════════════════

    public function test_sections_can_be_chosen_and_unknown_ones_are_ignored(): void
    {
        [$P, $F] = $this->docs();
        $r = $this->x->sections(1, $this->study(), $P, $F, [], 'en', ['scen', 'nonsense', 'key']);
        $this->assertSame(['key', 'scen'], array_column($r, 'key'), 'in the order of the pack, not the order asked');
        $this->assertSame(['key'], array_column($this->x->sections(1, $this->study(), $P, $F, [], 'en', ['key']), 'key'));
        $this->assertCount(7, $this->x->sections(1, $this->study(), $P, $F, [], 'en', ['nonsense']), 'only unknown names = everything, as when none is chosen');
    }

    public function test_arabic_labels_come_from_the_same_names_as_the_pages(): void
    {
        [$P, $F] = $this->docs();
        $ar = $this->x->sections(1, $this->study(), $P, $F, [], 'ar', ['stm', 'key']);
        $this->assertSame(['key', 'stm'], array_column($ar, 'key'));
        $this->assertSame('الأرقام الرئيسية والسيناريو', $ar[0]['title']);
        $is = $ar[1]['tables'][0];
        $this->assertStringContainsString('قائمة الدخل', $is['title']);
        $labels = array_map(fn ($r) => $r['c'][0], $is['rows']);
        $this->assertContains(FsLabels::STM['rev'][1], $labels);
        $this->assertContains(FsLabels::STM['ni'][1], $labels);
        $this->assertSame(array_keys(FsLabels::STM), array_keys(array_filter(FsLabels::STM, fn ($p) => is_array($p) && count($p) === 2 && $p[0] !== '' && $p[1] !== '')), 'every name has both languages');
        $en = $this->x->sections(1, $this->study(), $P, $F, [], 'en', ['key']);
        $this->assertNotSame($en[0]['tables'][1]['rows'][0]['c'][0], $ar[0]['tables'][1]['rows'][0]['c'][0]);
    }

    public function test_an_unknown_language_means_english(): void
    {
        [$P, $F] = $this->docs();
        $r = $this->x->sections(1, $this->study(), $P, $F, [], 'fr', ['key']);
        $this->assertSame('Key figures and scenario', $r[0]['title']);
    }

    public function test_the_workbook_has_one_sheet_for_each_section_and_arabic_sheets_read_right_to_left(): void
    {
        [$P, $F] = $this->docs();
        $en = $this->open($this->x->workbook(1, $this->study(), $P, $F, [], 'en'));
        $this->assertCount(7, $en->getSheetNames());
        $this->assertCount(7, array_unique($en->getSheetNames()));
        foreach ($en->getAllSheets() as $ws) {
            $this->assertLessThanOrEqual(31, mb_strlen($ws->getTitle()));
            $this->assertFalse($ws->getRightToLeft());
        }
        $ar = $this->open($this->x->workbook(1, $this->study(), $P, $F, [], 'ar', ['key', 'var']));
        $this->assertCount(2, $ar->getSheetNames());
        foreach ($ar->getAllSheets() as $ws) {
            $this->assertTrue($ws->getRightToLeft());
        }
        $this->assertSame('الأرقام الرئيسية والسيناريو', $ar->getSheet(0)->getTitle());
    }

    public function test_sheet_names_never_hold_the_characters_excel_forbids_and_never_exceed_31(): void
    {
        $this->assertSame('a b c d e f g', FsExportService::sheetName('a/b\\c?d*e[f]g'));
        $this->assertSame('a b', FsExportService::sheetName('a:b'));
        $this->assertSame(31, mb_strlen(FsExportService::sheetName(str_repeat('ب', 80))));
        $this->assertSame('Sheet', FsExportService::sheetName('   '));
    }

    // ═══ 6 · a typed name can never run as a formula ══════════════

    public function test_a_cattle_type_that_starts_with_an_equals_sign_stays_text_in_every_file(): void
    {
        [$P, $F] = $this->docs();
        $evil = '=HYPERLINK("http://example.invalid","click")';
        $P['types'][0]['name'] = $evil;
        $wb = $this->open($this->x->workbook(1, ['name' => '=1+1'], $P, $F, [], 'en'));
        $found = 0;
        foreach ($wb->getAllSheets() as $ws) {
            foreach ($ws->getRowIterator() as $row) {
                foreach ($row->getCellIterator() as $cell) {
                    if (in_array((string) $cell->getValue(), [$evil, '=1+1 — Basis of the study'], true) || str_starts_with((string) $cell->getValue(), '=')) {
                        $found++;
                        $this->assertSame(DataType::TYPE_STRING, $cell->getDataType(), 'a name that starts with = must be stored as text');
                    }
                }
            }
        }
        $this->assertGreaterThan(0, $found, 'the evil name is in the workbook, as text');
        $tp = $this->open($this->x->actualsTemplate(1, $P, $F, []))->getSheetByName('Data');
        $this->assertSame(DataType::TYPE_STRING, $tp->getCell([2, 2])->getDataType());
        $this->assertSame($evil, $tp->getCell([2, 2])->getValue());
    }

    // ═══ 7 · variance ═════════════════════════════════════════════

    public function test_without_actual_figures_the_variance_section_says_so(): void
    {
        $t = $this->table('var', 0);
        $this->assertCount(1, $t['rows']);
        $this->assertStringContainsString('No actual figures', $t['rows'][0]['c'][0]);
    }

    public function test_with_actual_figures_the_variance_section_shows_the_lines_and_the_notes_of_the_meeting(): void
    {
        [$P, $F] = $this->docs();
        $ms = (new FsVarianceService())->cells(1, $P, $F, [])['ms'];
        $t = $this->firstType();
        $var = ['a2' => [
            json_encode(['h', $t, 'sh'], JSON_UNESCAPED_UNICODE) => [$ms[0] => 8], json_encode(['h', $t, 'skg'], JSON_UNESCAPED_UNICODE) => [$ms[0] => 3200], json_encode(['h', $t, 'se'], JSON_UNESCAPED_UNICODE) => [$ms[0] => 400000],
            json_encode(['c', 'cPur']) => [$ms[0] => 250000], json_encode(['s', 'General']) => [$ms[0] => 30000],
        ], 'notes' => [$ms[0] => 'Prices were higher than planned'], 'ln' => ['rev|' . $t . '|' . $ms[0] => 'One big customer']];
        $secs = $this->x->sections(1, $this->study(), $P, $F, $var, 'en', ['var']);
        $tables = $secs[0]['tables'];
        $this->assertCount(2, $tables);
        $labels = array_map(fn ($r) => $r['c'][0], $tables[0]['rows']);
        $this->assertContains('Revenue: cattle sales', array_map('trim', $labels));
        $this->assertContains('Income statement', $labels);
        $this->assertSame(['Month', 'Line', 'Note'], $tables[1]['head']);
        $notes = array_map(fn ($r) => $r['c'][2], $tables[1]['rows']);
        sort($notes);
        $this->assertSame(['One big customer', 'Prices were higher than planned'], $notes);
        $line = array_values(array_filter($tables[1]['rows'], fn ($r) => $r['c'][2] === 'One big customer'))[0]['c'];
        $this->assertSame($t, $line[1], 'a line note names its line');
        $rev = array_values(array_filter($tables[0]['rows'], fn ($r) => trim($r['c'][0]) === 'Revenue: cattle sales'))[0]['c'];
        $this->assertSame(400000.0, (float) $rev[2], 'actual revenue of the year');
        $this->assertEqualsWithDelta((float) $rev[2] - (float) $rev[1], (float) $rev[3], 0.01, 'variance is actual minus plan');
    }

    public function test_the_variance_workbook_is_the_variance_sheet_alone(): void
    {
        [$P, $F] = $this->docs();
        $b = $this->open($this->x->varianceWorkbook(1, $this->study(), $P, $F, [], 'en'));
        $this->assertSame(['Variance and meeting notes'], $b->getSheetNames());
    }

    // ═══ 8 · company isolation ════════════════════════════════════

    public function test_another_company_never_sees_this_companys_cattle_types(): void
    {
        $types = DB::table('ap_sales')->where('company_id', 1)->distinct()->pluck('cattle_type')->all();
        $this->assertNotEmpty($types);
        $s2 = (new FsStudyService())->create(2, 8, ['name' => 'Other']);
        $P2 = (new FsPlanSeedService())->seed(2, ['start' => $s2->start_ym, 'n' => (int) $s2->months, 'scen' => $s2->scenario]);
        $F2 = (new FsFinSeedService())->seed(2, $P2);
        $cells = (new FsVarianceService())->cells(2, $P2, $F2, [])['cells'];
        $items = array_column(array_filter($cells, fn ($c) => $c['sec'] === 'Herd'), 'item');
        foreach ($types as $t) {
            if (! in_array($t, array_column($P2['types'], 'name'), true)) {
                $this->assertNotContains($t, $items, "type $t belongs to company 1 only");
            }
        }
        $own = (new FsVarianceService())->cells(1, $this->docs()[0], $this->docs()[1], [])['cells'];
        $this->assertNotEmpty(array_filter($own, fn ($c) => $c['sec'] === 'Herd' && in_array($c['item'], $types, true)));
    }
}
