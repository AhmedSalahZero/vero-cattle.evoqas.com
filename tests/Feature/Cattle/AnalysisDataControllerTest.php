<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisDataControllerTest — the Data tab, end to end at controller level
//
//  Real Excel files go in; the controller reads, stages, confirms and
//  saves them. The company lookup is replaced by a stand-in; the data
//  lives in a private in-memory SQLite database (see ApSqliteScaffold).
//
//  Groups
//   1  Upload only checks — nothing is saved until the user confirms
//   2  Confirm saves; a token cannot be reused, swapped to another data set or user
//   3  Who may do what (view / edit)
//   4  Bad files and unknown data sets
//   5  Downloads: template and loaded data
//   6  Mortality entry and "view the data"
//   7  The page itself: cards, checks, herd, mortality, types
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisDataController;
use App\Models\Company;
use App\Services\ApDataStore;
use App\Services\ApWorkbookReader;
use App\Services\ApWorkbookWriter;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisDataControllerTest extends TestCase
{
    use ApSqliteScaffold;

    private array $files = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach ($this->files as $f) {
            @unlink($f);
        }
        Mockery::close();
        parent::tearDown();
    }

    // ── helpers ──────────────────────────────────────────────────────

    private function controller(int $companyId = 1): AnalysisDataController
    {
        $company = (new Company())->forceFill(['id' => $companyId, 'name_en' => 'Beef Capital', 'name_ar' => 'بيف كابيتال']);
        $access  = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn($company);
        $access->shouldReceive('activeProducts')->andReturn(['cattle_erp', 'cattle_ap']);

        return new AnalysisDataController($access, new ApDataStore(), new ApWorkbookReader(), new ApWorkbookWriter());
    }

    private function user(bool $view = true, bool $edit = true, bool $super = false, int $id = 7): object
    {
        return new class ($view, $edit, $super, $id) {
            public bool $is_super_admin;
            public function __construct(private bool $view, private bool $edit, bool $super, public int $id)
            {
                $this->is_super_admin = $super;
            }
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return $p === 'view analysis' ? $this->view : ($p === 'edit analysis' ? $this->edit : false); }
        };
    }

    private function request(object $user, array $data = [], ?UploadedFile $file = null, string $method = 'POST'): Request
    {
        $r = Request::create('/analysis/data', $method, $data, [], $file ? ['file' => $file] : []);
        $r->setUserResolver(fn () => $user);
        return $r;
    }

    private function xlsx(array $rows, string $sheet = 'Data'): UploadedFile
    {
        $book = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $ws = $book->getActiveSheet()->setTitle($sheet);
        foreach ($rows as $r => $cells) {
            foreach ($cells as $c => $v) {
                if ($v !== null) {
                    $ws->setCellValue([$c + 1, $r + 1], $v);
                }
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'apc') . '.xlsx';
        (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($book))->save($path);
        $this->files[] = $path;
        return new UploadedFile($path, 'sales.xlsx', null, null, true);
    }

    private const HEAD = ['Customer', 'Sale date', 'Purchase date', 'Cattle type', 'Head number', 'Purchase weight (kg)', 'Sale weight (kg)', 'Sale price (EGP)', 'Purchase price (EGP)', 'Medicine cost (EGP)', 'Feed cost (EGP)'];

    private function goodSales(int $n = 2, array $bad = []): UploadedFile
    {
        $rows = [self::HEAD];
        for ($i = 1; $i <= $n; $i++) {
            $rows[] = ['Cust ' . $i, '2025-06-15', '2025-03-01', 'Baladi cows', "H{$i}", 200, 500, 60000, 30000, 0, 0];
        }
        foreach ($bad as $b) {
            $rows[] = $b;
        }
        return $this->xlsx($rows);
    }

    private function upload(AnalysisDataController $c, object $user, UploadedFile $file, string $dataset = 'sales'): array
    {
        return $c->upload($this->request($user, [], $file), $dataset)->getData(true);
    }

    // ── 1 ────────────────────────────────────────────────────────────

    public function test_upload_only_checks_and_saves_nothing(): void
    {
        $c = $this->controller();
        $res = $this->upload($c, $this->user(), $this->goodSales(2, [['Bad', '2025-01-01', '2025-03-01', 'Baladi cows', 'Z', 200, 500, 60000, 30000, 0, 0]]));

        $this->assertSame(0, DB::table('ap_sales')->count());
        $this->assertSame(0, DB::table('ap_uploads')->count());
        $this->assertSame(3, $res['read']);
        $this->assertSame(2, $res['loaded']);
        $this->assertSame(1, $res['rejected']);
        $this->assertSame('template', $res['layout']);
        $this->assertSame('sales.xlsx', $res['file']);
        $this->assertSame('Sale date is before the purchase date', $res['issues'][0]['msg']);
        $this->assertSame(4, $res['issues'][0]['row']);
        $this->assertNotEmpty($res['token']);
        $this->assertFalse($res['append']);
        $this->assertSame(0, $res['existing']);
    }

    public function test_the_check_tells_how_many_rows_a_confirm_would_replace(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $first = $this->upload($c, $u, $this->goodSales(3));
        $c->commit($this->request($u, ['token' => $first['token']]), 'sales');

        $second = $this->upload($c, $u, $this->goodSales(1));
        $this->assertSame(3, $second['existing']);
    }

    public function test_a_long_list_of_issues_is_cut_but_the_total_is_reported(): void
    {
        $bad = array_fill(0, 350, ['X', '2025-01-01', '2025-03-01', 'Baladi cows', null, 200, 500, 60000, 30000, 0, 0]);
        $res = $this->upload($this->controller(), $this->user(), $this->goodSales(1, $bad));
        $this->assertCount(300, $res['issues']);
        $this->assertSame(350, $res['issues_total']);
        $this->assertSame(350, $res['rejected']);
    }

    // ── 2 ────────────────────────────────────────────────────────────

    public function test_confirming_saves_the_checked_rows_and_a_token_works_once(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $res = $this->upload($c, $u, $this->goodSales(2));

        $back = $c->commit($this->request($u, ['token' => $res['token']]), 'sales');
        $this->assertSame(2, DB::table('ap_sales')->where('company_id', 1)->count());
        $this->assertStringContainsString('2 rows loaded into Sales and herd data', session('success'));
        $this->assertSame(302, $back->getStatusCode());

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $c->commit($this->request($u, ['token' => $res['token']]), 'sales');             // already used
    }

    public function test_a_token_cannot_be_used_for_another_data_set(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $res = $this->upload($c, $u, $this->goodSales(2));
        try {
            $c->commit($this->request($u, ['token' => $res['token']]), 'expenses');
            $this->fail('Expected the check to be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        $this->assertSame(0, DB::table('ap_expenses')->count());
        $this->assertSame(0, DB::table('ap_sales')->count());
    }

    public function test_a_token_cannot_be_used_by_another_user_or_company(): void
    {
        $res = $this->upload($this->controller(1), $this->user(id: 7), $this->goodSales(2));

        foreach ([[1, 8], [2, 7]] as [$company, $uid]) {
            try {
                $this->controller($company)->commit($this->request($this->user(id: $uid), ['token' => $res['token']]), 'sales');
                $this->fail("company {$company} / user {$uid} should not reach this upload");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException) {
            }
        }
        $this->assertSame(0, DB::table('ap_sales')->count());
    }

    public function test_confirming_a_check_with_no_good_rows_is_refused(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $res = $this->upload($c, $u, $this->xlsx([self::HEAD, ['A', '2025-01-01', '2025-03-01', 'Baladi cows', 'a', 200, 500, 60000, 30000, 0, 0]]));
        $this->assertSame(0, $res['loaded']);
        $this->expectException(ValidationException::class);
        $c->commit($this->request($u, ['token' => $res['token']]), 'sales');
    }

    public function test_a_missing_token_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->controller()->commit($this->request($this->user(), []), 'sales');
    }

    public function test_clear_removes_only_this_companys_data_set(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $c->commit($this->request($u, ['token' => $this->upload($c, $u, $this->goodSales(2))['token']]), 'sales');
        DB::table('ap_sales')->insert(['company_id' => 2, 'sale_date' => '2025-01-01', 'purchase_date' => '2024-12-01', 'cattle_type' => 'x', 'sale_price' => 1, 'purchase_price' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $c->clear($this->request($u, [], null, 'DELETE'), 'sales');
        $this->assertSame(0, DB::table('ap_sales')->where('company_id', 1)->count());
        $this->assertSame(1, DB::table('ap_sales')->where('company_id', 2)->count());
    }

    // ── 3 ────────────────────────────────────────────────────────────

    public function test_viewing_needs_view_permission_and_changing_needs_edit_permission(): void
    {
        $c = $this->controller();
        $viewer = $this->user(view: true, edit: false);
        $nobody = $this->user(view: false, edit: false);

        $this->assertSame(200, $c->template($this->request($viewer, [], null, 'GET'), 'sales')->getStatusCode());
        $this->assertSame(200, $c->rows($this->request($viewer, [], null, 'GET'), 'sales')->getStatusCode());

        foreach ([
            fn () => $c->upload($this->request($viewer, [], $this->goodSales()), 'sales'),
            fn () => $c->commit($this->request($viewer, ['token' => 'x']), 'sales'),
            fn () => $c->clear($this->request($viewer), 'sales'),
            fn () => $c->mortalityStore($this->request($viewer, ['month' => '2025-03', 'type' => 'Baladi cows', 'count' => 1])),
            fn () => $c->mortalityDestroy($this->request($viewer), 1),
            fn () => $c->template($this->request($nobody, [], null, 'GET'), 'sales'),
            fn () => $c->export($this->request($nobody, [], null, 'GET'), 'sales'),
            fn () => $c->rows($this->request($nobody, [], null, 'GET'), 'sales'),
            fn () => $c->data($this->request($nobody, [], null, 'GET')),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("call {$i} should have been refused");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), "call {$i}");
            }
        }
        $this->assertSame(0, DB::table('ap_uploads')->count());
    }

    public function test_a_super_admin_may_do_everything(): void
    {
        $res = $this->upload($this->controller(), $this->user(view: false, edit: false, super: true), $this->goodSales(1));
        $this->assertSame(1, $res['loaded']);
    }

    // ── 4 ────────────────────────────────────────────────────────────

    public function test_an_unknown_data_set_is_not_found(): void
    {
        $c = $this->controller();
        $u = $this->user();
        foreach ([
            fn () => $c->upload($this->request($u, [], $this->goodSales()), 'cattle'),
            fn () => $c->commit($this->request($u, ['token' => 'x']), 'cattle'),
            fn () => $c->clear($this->request($u), 'cattle'),
            fn () => $c->template($this->request($u, [], null, 'GET'), 'cattle'),
            fn () => $c->export($this->request($u, [], null, 'GET'), 'cattle'),
            fn () => $c->rows($this->request($u, [], null, 'GET'), 'cattle'),
        ] as $i => $call) {
            try {
                $call();
                $this->fail("call {$i} should be not found");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(404, $e->getStatusCode(), "call {$i}");
            }
        }
    }

    public function test_a_file_of_the_wrong_kind_or_none_is_refused(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $pdf = tempnam(sys_get_temp_dir(), 'apc') . '.pdf';
        file_put_contents($pdf, '%PDF-1.4 not a sheet');
        $this->files[] = $pdf;

        foreach ([new UploadedFile($pdf, 'x.pdf', 'application/pdf', null, true), null] as $file) {
            try {
                $c->upload($this->request($u, [], $file), 'sales');
                $this->fail('Expected a validation error');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('file', $e->errors());
            }
        }
    }

    public function test_a_file_with_the_wrong_columns_reports_what_is_missing(): void
    {
        $res = $this->upload($this->controller(), $this->user(), $this->xlsx([['Name', 'Value'], ['a', 1]]));
        $this->assertSame(0, $res['loaded']);
        $this->assertContains('Sale price (EGP)', $res['missing']);
    }

    // ── 5 ────────────────────────────────────────────────────────────

    public function test_the_template_and_the_loaded_data_download_as_excel_files(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $t = $c->template($this->request($u, [], null, 'GET'), 'purchases');
        $this->assertStringContainsString('Vero_Template_Purchases.xlsx', $t->headers->get('Content-Disposition'));
        $this->assertStringContainsString('spreadsheetml', $t->headers->get('Content-Type'));
        $this->assertStringStartsWith('PK', $t->getContent());                       // an xlsx is a zip file

        $c->commit($this->request($u, ['token' => $this->upload($c, $u, $this->goodSales(2))['token']]), 'sales');
        $e = $c->export($this->request($u, [], null, 'GET'), 'sales');
        $this->assertStringContainsString('Vero_Sales_data.xlsx', $e->headers->get('Content-Disposition'));

        $tmp = tempnam(sys_get_temp_dir(), 'apc') . '.xlsx';
        file_put_contents($tmp, $e->getContent());
        $this->files[] = $tmp;
        $again = (new ApWorkbookReader())->read($tmp, 'sales');
        $this->assertCount(2, $again['rows']);
    }

    // ── 6 ────────────────────────────────────────────────────────────

    public function test_mortality_is_validated_added_and_deleted(): void
    {
        $c = $this->controller();
        $u = $this->user();

        foreach ([
            ['month' => '2025-13', 'type' => 'Baladi cows', 'count' => 1],
            ['month' => '2025-03', 'type' => '', 'count' => 1],
            ['month' => '2025-03', 'type' => 'Baladi cows', 'count' => 0],
            ['month' => '2025-03', 'type' => 'Baladi cows', 'count' => 1.5],
            ['month' => 'March', 'type' => 'Baladi cows', 'count' => 1],
        ] as $i => $bad) {
            try {
                $c->mortalityStore($this->request($u, $bad));
                $this->fail("entry {$i} should be refused");
            } catch (ValidationException) {
            }
        }
        $this->assertSame(0, DB::table('ap_mortality')->count());

        $c->mortalityStore($this->request($u, ['month' => '2025-03', 'type' => 'Baladi cows', 'count' => 2, 'note' => '']));
        $row = DB::table('ap_mortality')->first();
        $this->assertSame([1, 2, null], [$row->company_id, $row->head_died, $row->note]);

        $c->mortalityDestroy($this->request($u), $row->id);
        $this->assertSame(0, DB::table('ap_mortality')->count());
    }

    public function test_view_the_data_returns_json_pages(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $c->commit($this->request($u, ['token' => $this->upload($c, $u, $this->goodSales(20))['token']]), 'sales');

        $r = $c->rows($this->request($u, ['page' => 2, 'q' => 'Cust'], null, 'GET'), 'sales')->getData(true);
        $this->assertSame(20, $r['total']);
        $this->assertSame(2, $r['page']);
        $this->assertCount(5, $r['rows']);
    }

    // ── 7 ────────────────────────────────────────────────────────────

    public function test_the_page_carries_cards_checks_herd_mortality_and_types(): void
    {
        $c = $this->controller();
        $u = $this->user();
        $c->commit($this->request($u, ['token' => $this->upload($c, $u, $this->goodSales(3))['token']]), 'sales');
        $c->mortalityStore($this->request($u, ['month' => '2025-03', 'type' => 'Baladi cows', 'count' => 2]));

        $req = $this->request($u, [], null, 'GET');
        $req->headers->set('X-Inertia', 'true');
        $page = $c->data($req)->toResponse($req)->getData(true);
        $props = $page['props'];

        $this->assertSame('Analysis/Data', $page['component']);
        $this->assertSame(['sales', 'purchases', 'mortality', 'expenses', 'statements'], array_column($props['datasets'], 'id'));
        $sales = $props['datasets'][0];
        $this->assertSame(3, $sales['count']);
        $this->assertSame('2025-06-15', $sales['from']);
        $this->assertSame('Sales and herd data', $sales['title']);
        $this->assertCount(11, $sales['cols']);
        $this->assertTrue($props['datasets'][2]['append']);                           // mortality adds
        $this->assertCount(11, $props['checks']);
        $this->assertNull($props['herd']);                                           // no purchases yet
        $this->assertSame(2, $props['mortality'][0]['count']);
        $this->assertContains('Baladi cows', $props['types']);
        $this->assertTrue($props['canEdit']);
        $this->assertTrue($props['multiple']);

        $viewer = $this->user(view: true, edit: false);
        $req2 = $this->request($viewer, [], null, 'GET');
        $req2->headers->set('X-Inertia', 'true');
        $this->assertFalse($c->data($req2)->toResponse($req2)->getData(true)['props']['canEdit']);
    }

    public function test_the_checks_list_stays_empty_until_sales_are_loaded(): void
    {
        $u = $this->user();
        $req = $this->request($u, [], null, 'GET');
        $req->headers->set('X-Inertia', 'true');
        $this->assertSame([], $this->controller()->data($req)->toResponse($req)->getData(true)['props']['checks']);
    }
}
