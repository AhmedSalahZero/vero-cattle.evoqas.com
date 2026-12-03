<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisReportControllerTest — catalogue, one report, Excel export
//   • who may read them · the company comes from the server only
//   • language and options reach the service · bad options fall back
//   • bad dates give a clear refusal · the export is an .xlsx download
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisReportController;
use App\Models\Company;
use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use App\Services\ApReportService;
use App\Services\ApWorkbookWriter;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisReportControllerTest extends TestCase
{
    use ApSqliteScaffold;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        foreach ([[1, 'Ann', 50000, 'Baladi'], [1, 'Bob', 30000, 'Friesian'], [2, 'Zed', 777, 'Baladi']] as [$co, $cust, $sp, $type]) {
            DB::table('ap_sales')->insert([
                'company_id' => $co, 'customer' => $cust, 'sale_date' => '2025-02-10', 'purchase_date' => '2024-11-02', 'cattle_type' => $type,
                'purchase_weight_kg' => 200, 'sale_weight_kg' => 500, 'days_fed' => 100, 'sale_price' => $sp, 'purchase_price' => 30000,
                'medicine_cost' => 0, 'feed_cost' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    private function controller(): AnalysisReportController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => 1]));
        $svc = new ApReportService(new ApOverviewService(new ApDataStore()), new ApWorkbookWriter());
        return new AnalysisReportController($access, $svc);
    }

    private function user(bool $view = true, bool $super = false): object
    {
        return new class ($view, $super) {
            public bool $is_super_admin;
            public int $id = 7;
            public function __construct(private bool $view, bool $super) { $this->is_super_admin = $super; }
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return $p === 'view analysis' && $this->view; }
        };
    }

    private function req(object $user, array $q = []): Request
    {
        $r = Request::create('/analysis/reports', 'GET', $q);
        $r->setUserResolver(fn () => $user);
        return $r;
    }

    private const P = ['from' => '2025-01-01', 'to' => '2025-06-30'];

    public function test_the_catalogue_lists_reports_and_the_types_of_this_company_only(): void
    {
        $c = $this->controller()->catalog($this->req($this->user()))->getData(true);
        $this->assertCount(22, $c['reports']);
        $s6 = collect($c['reports'])->firstWhere('id', 's6');
        $this->assertSame(['all', 'Baladi', 'Friesian'], array_column($s6['params'][0]['opts'], 0));
    }

    public function test_the_catalogue_speaks_arabic_when_asked(): void
    {
        $c = $this->controller()->catalog($this->req($this->user(), ['lang' => 'ar']))->getData(true);
        $this->assertSame('المبيعات', $c['groups'][0]['label']);
        $c = $this->controller()->catalog($this->req($this->user(), ['lang' => 'fr']))->getData(true);   // anything else → English
        $this->assertSame('Sales', $c['groups'][0]['label']);
    }

    public function test_a_report_runs_for_the_own_company_only(): void
    {
        $r = $this->controller()->run($this->req($this->user(), self::P + ['company_id' => 2]), 's1')->getData(true);
        $this->assertEquals(80000, $r['result']['tables'][0]['total']['sales']);
        $this->assertSame('2025-01-01', $r['period']['from']);
    }

    public function test_options_reach_the_report_and_a_bad_option_becomes_the_default(): void
    {
        $r = $this->controller()->run($this->req($this->user(), self::P + ['params' => ['gran' => 'quarter', 'metric' => 'nonsense']]), 's1')->getData(true);
        $this->assertSame(['metric' => 'sales', 'gran' => 'quarter'], $r['params']);
        $this->assertCount(2, $r['result']['tables'][0]['rows']);
    }

    public function test_an_unknown_report_is_404(): void
    {
        try {
            $this->controller()->run($this->req($this->user(), self::P), 'z9');
            $this->fail('should be 404');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_someone_without_permission_is_refused_and_a_super_admin_is_not(): void
    {
        foreach (['catalog' => [], 'run' => ['s1'], 'export' => ['s1']] as $m => $args) {
            try {
                $this->controller()->$m($this->req($this->user(false), self::P), ...$args);
                $this->fail("$m should be refused");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $m);
            }
        }
        $this->assertSame(200, $this->controller()->run($this->req($this->user(false, true), self::P), 's1')->getStatusCode());
    }

    public function test_a_start_date_after_the_end_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->controller()->run($this->req($this->user(), ['from' => '2025-03-01', 'to' => '2025-02-01']), 's1');
    }

    public function test_the_export_is_an_xlsx_download(): void
    {
        $res = $this->controller()->export($this->req($this->user(), self::P), 's2');
        $this->assertSame(200, $res->getStatusCode());
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Vero_Report_s2.xlsx', $res->headers->get('Content-Disposition'));
        $this->assertSame('PK', substr($res->getContent(), 0, 2));
    }
}
