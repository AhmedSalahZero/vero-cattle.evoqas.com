<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisPivotControllerTest — "More Analysis" endpoints (Methodology #59)
//   • who may use them · the company comes from the server only
//   • the request is cleaned: unknown fields never break it
//   • language reaches the engine · run, drill-down, filter values, export
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisPivotController;
use App\Models\Company;
use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use App\Services\ApPivotService;
use App\Services\ApReportService;
use App\Services\ApWorkbookWriter;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisPivotControllerTest extends TestCase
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

    private function controller(): AnalysisPivotController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => 1]));
        $overview = new ApOverviewService(new ApDataStore());
        $writer = new ApWorkbookWriter();
        return new AnalysisPivotController($access, new ApPivotService($overview, new ApReportService($overview, $writer), $writer));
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

    private function req(object $user, array $q = [], array $body = [], string $method = 'GET'): Request
    {
        $r = Request::create('/analysis/pivot', $method, $method === 'GET' ? $q + $body : $body);
        if ($method !== 'GET') {
            $r->query->add($q);
        }
        $r->setUserResolver(fn () => $user);
        return $r;
    }

    private const STATE = ['mode' => 'sales', 'rows' => ['cust'], 'cols' => [], 'vals' => [['m' => 'sales', 'as' => 'n']]];

    public function test_meta_lists_the_four_modes_with_the_lines_of_this_company(): void
    {
        $m = $this->controller()->meta($this->req($this->user()))->getData(true);
        $this->assertSame(['sales', 'purchases', 'expenses', 'profit'], array_column($m['modes'], 'id'));
        $this->assertSame(2, $m['modes'][0]['lines']);                       // company 2's sale is not counted
        $ar = $this->controller()->meta($this->req($this->user(), ['lang' => 'ar']))->getData(true);
        $this->assertSame('المبيعات', $ar['modes'][0]['label']);
    }

    public function test_run_builds_the_table_for_the_own_company_only(): void
    {
        $r = $this->controller()->run($this->req($this->user(), [], self::STATE + ['company_id' => 2], 'POST'))->getData(true);
        $this->assertSame(['Ann', 'Bob', 'Grand total'], array_map(fn ($l) => $l['labels'][0], $r['lines']));
        $this->assertEquals(80000, $r['lines'][2]['cells'][0]['v']);
    }

    public function test_unknown_fields_and_values_never_break_a_run(): void
    {
        $r = $this->controller()->run($this->req($this->user(), [], ['mode' => 'zzz', 'rows' => ['nope', 'cust'], 'vals' => [['m' => 'sales'], ['m' => 'nope']], 'evil' => 'x'], 'POST'))->getData(true);
        $this->assertSame('sales', $r['state']['mode']);
        $this->assertSame(['cust'], $r['state']['rows']);
        $this->assertCount(1, $r['vals']);
    }

    public function test_language_reaches_the_engine(): void
    {
        $r = $this->controller()->run($this->req($this->user(), ['lang' => 'ar'], self::STATE, 'POST'))->getData(true);
        $this->assertSame('الإجمالي العام', end($r['lines'])['labels'][0]);
        $r = $this->controller()->run($this->req($this->user(), ['lang' => 'fr'], self::STATE, 'POST'))->getData(true);   // anything else → English
        $this->assertSame('Grand total', end($r['lines'])['labels'][0]);
    }

    public function test_drill_returns_the_lines_behind_a_number(): void
    {
        $d = $this->controller()->drill($this->req($this->user(), [], self::STATE + ['row' => ['Ann'], 'col' => []], 'POST'))->getData(true);
        $this->assertSame(1, $d['count']);
        $this->assertEquals(50000, $d['sum']);
        $this->assertSame('Ann', $d['rows'][0]['cust']);
    }

    public function test_filter_values_are_listed_for_the_own_company(): void
    {
        $v = $this->controller()->values($this->req($this->user()), 'sales', 'cust')->getData(true);
        $this->assertSame(['Ann', 'Bob'], array_column($v, 'v'));
    }

    public function test_someone_without_permission_is_refused_and_a_super_admin_is_not(): void
    {
        $calls = [
            'meta'   => fn ($c, $u) => $c->meta($this->req($u)),
            'values' => fn ($c, $u) => $c->values($this->req($u), 'sales', 'cust'),
            'run'    => fn ($c, $u) => $c->run($this->req($u, [], self::STATE, 'POST')),
            'drill'  => fn ($c, $u) => $c->drill($this->req($u, [], self::STATE, 'POST')),
            'export' => fn ($c, $u) => $c->export($this->req($u, ['state' => json_encode(self::STATE)])),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call($this->controller(), $this->user(false));
                $this->fail("$name should be refused");
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $this->assertSame(403, $e->getStatusCode(), $name);
            }
            $this->assertSame(200, $call($this->controller(), $this->user(false, true))->getStatusCode(), $name);
        }
    }

    public function test_the_export_is_an_xlsx_download_of_the_requested_table(): void
    {
        $res = $this->controller()->export($this->req($this->user(), ['state' => json_encode(self::STATE)]));
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $res->headers->get('Content-Type'));
        $this->assertStringContainsString('Vero_Pivot_sales.xlsx', $res->headers->get('Content-Disposition'));
        $this->assertSame('PK', substr($res->getContent(), 0, 2));
    }

    public function test_a_broken_export_state_still_gives_a_file(): void
    {
        $res = $this->controller()->export($this->req($this->user(), ['state' => '{not json']));
        $this->assertSame(200, $res->getStatusCode());
        $this->assertStringContainsString('Vero_Pivot_sales.xlsx', $res->headers->get('Content-Disposition'));
    }
}
