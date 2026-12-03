<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisOverviewControllerTest — the Overview JSON endpoint
//   • who may read it · the company comes from the server only
//   • period choices reach the service · bad dates give a clear refusal
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisOverviewController;
use App\Models\Company;
use App\Services\ApDataStore;
use App\Services\ApOverviewService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisOverviewControllerTest extends TestCase
{
    use ApSqliteScaffold;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootApTables();
        foreach ([[1, 'Ann', '2025-02-10', 50000], [2, 'Bob', '2025-02-10', 777]] as [$co, $cust, $d, $sp]) {
            DB::table('ap_sales')->insert([
                'company_id' => $co, 'customer' => $cust, 'sale_date' => $d, 'purchase_date' => '2024-11-02', 'cattle_type' => 'Baladi',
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

    private function controller(): AnalysisOverviewController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => 1]));
        return new AnalysisOverviewController($access, new ApOverviewService(new ApDataStore()));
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

    private function ask(object $user, array $q)
    {
        $r = Request::create('/analysis/overview', 'GET', $q);
        $r->setUserResolver(fn () => $user);
        return $this->controller()->data($r);
    }

    public function test_a_viewer_gets_the_overview_of_their_own_company_only(): void
    {
        $res = $this->ask($this->user(), ['from' => '2025-01-01', 'to' => '2025-06-30'])->getData(true);
        $this->assertTrue($res['has_sales']);
        $this->assertEquals(50000, $res['tiles']['sales']['value']);
        $this->assertSame('Ann', $res['tiles']['top_customer']['name']);
        $this->assertSame('2025-02-10', $res['period']['as_of']);
    }

    public function test_a_company_in_the_request_is_ignored(): void
    {
        $res = $this->ask($this->user(), ['from' => '2025-01-01', 'to' => '2025-06-30', 'company_id' => 2])->getData(true);
        $this->assertEquals(50000, $res['tiles']['sales']['value']);
    }

    public function test_the_choices_reach_the_service(): void
    {
        $res = $this->ask($this->user(), ['preset' => 'l12', 'cmp_mode' => 'prev'])->getData(true);
        $this->assertSame(['l12', 'prev', '2024-03-01', '2025-02-28'], [$res['period']['preset'], $res['period']['cmp_mode'], $res['period']['from'], $res['period']['to']]);
    }

    public function test_someone_without_permission_is_refused_and_a_super_admin_is_not(): void
    {
        try {
            $this->ask($this->user(false), []);
            $this->fail('should be refused');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $this->assertTrue($this->ask($this->user(false, true), [])->getData(true)['has_sales']);
    }

    public function test_a_start_date_after_the_end_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->ask($this->user(), ['from' => '2025-03-01', 'to' => '2025-02-01']);
    }
}
