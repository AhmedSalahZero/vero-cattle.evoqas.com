<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyVarControllerTest — the variance page of phase F7
//   • the first open builds the plan and finance documents and returns an empty variance document (version 0)
//   • a viewer gets the same and nothing is saved
//   • the live figures follow the document on the screen, return only the parts asked for, and save nothing
//   • sample actuals need edit rights; the back-test moves the plan start to the first sale month, refused when there are no sales
//   • a study of another company is never found
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class AnalysisStudyVarControllerTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private FsStudyService $svc;
    private bool $canEdit = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsStudyService();
        Carbon::setTestNow('2026-12-02');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function controller(int $company = 1): AnalysisStudyController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => $company, 'name_en' => 'Delta', 'name_ar' => 'دلتا']));
        $access->shouldReceive('activeProducts')->andReturn(['cattle_ap']);

        return new AnalysisStudyController($access, $this->svc);
    }

    private function user(): object
    {
        $edit = $this->canEdit;

        return new class($edit) {
            public bool $is_super_admin = false;
            public int $id = 7;
            public function __construct(private bool $edit) {}
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return $p === 'view financial_studies' || ($this->edit && in_array($p, ['edit financial_studies', 'create financial_studies'], true)); }
        };
    }

    private function req(array $body = []): Request
    {
        $r = Request::create('/x', 'POST', $body);
        $r->setUserResolver(fn () => $this->user());

        return $r;
    }

    private function study(bool $sales = true): int
    {
        if ($sales) {
            $this->loadSampleSales(1);
        }

        return $this->svc->create(1, 7, ['name' => 'P'])->id;
    }

    private function row(int $id)
    {
        return $this->svc->find(1, $id);
    }

    public function test_the_first_open_builds_the_documents_and_returns_an_empty_variance_document(): void
    {
        $id = $this->study();
        $r = $this->controller()->varOpen($this->req(), $id)->getData(true);
        $this->assertSame(0, $r['version']);
        $this->assertTrue($r['hasData']);
        $this->assertSame([], $r['var']['over']);
        $this->assertSame('month', $r['var']['view']);
        $this->assertSame(1, $this->svc->docGet($this->row($id), 'plan')['version']);
        $this->assertSame(1, $this->svc->docGet($this->row($id), 'fin')['version']);
        $this->assertNull($this->svc->docGet($this->row($id), 'var'));
        $this->assertArrayHasKey('ms', $r['calc']);
    }

    public function test_a_viewer_gets_the_document_and_nothing_is_saved(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $r = $this->controller()->varOpen($this->req(), $id)->getData(true);
        $this->assertSame(0, $r['version']);
        $this->assertNull($this->svc->docGet($this->row($id), 'plan'));
        $this->assertNull($this->svc->docGet($this->row($id), 'fin'));
    }

    public function test_the_saved_variance_document_is_returned_cleaned(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->varOpen($this->req(), $id);
        $this->svc->docSave($this->row($id), 'var', ['notes' => ['2026-10' => '  late  '], 'view' => 'year'], null, 7);
        $r = $c->varOpen($this->req(), $id)->getData(true);
        $this->assertSame(1, $r['version']);
        $this->assertSame('late', $r['var']['notes']['2026-10']);
        $this->assertSame('year', $r['var']['view']);
    }

    public function test_the_parts_asked_for_are_returned_and_unknown_ones_ignored(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->varOpen($this->req(), $id);
        $r = $c->varCalc($this->req(['parts' => ['an', 'hack']]), $id)->getData(true);
        $this->assertArrayHasKey('an', $r);
        $this->assertArrayNotHasKey('is', $r);
        $this->assertArrayNotHasKey('hack', $r);
        $r = $c->varCalc($this->req(['parts' => ['an', 'is', 'act']]), $id)->getData(true);
        $this->assertArrayHasKey('is', $r);
        $this->assertArrayHasKey('act', $r);
    }

    public function test_the_live_figures_follow_the_document_on_the_screen_and_save_nothing(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $o = $c->varOpen($this->req(), $id)->getData(true);
        $sample = $c->varSample($this->req(), $id)->getData(true);
        $var = $o['var'];
        $var['over'] = $sample['over'];
        $var['month'] = $sample['month'];
        $r = $c->varCalc($this->req(['var' => $var, 'parts' => ['an']]), $id)->getData(true);
        $this->assertContains(true, $r["any"]);
        $this->assertNull($this->svc->docGet($this->row($id), 'var'));
        $plain = $c->varCalc($this->req(['parts' => ['an']]), $id)->getData(true);
        $this->assertNotContains(true, $plain["any"]);
    }

    public function test_sample_actuals_need_edit_rights(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $this->expectException(HttpException::class);
        $this->controller()->varSample($this->req(), $id);
    }

    public function test_the_back_test_moves_the_plan_start_to_the_first_sale_month(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->varOpen($this->req(), $id);
        $first = (new \App\Services\FsVarianceService())->firstSaleMonth(1);
        $c->varBacktest($this->req(), $id);
        $this->assertSame($first, substr((string) $this->row($id)->start_ym, 0, 7));
        $this->assertSame($first, $this->svc->docGet($this->row($id), 'plan')['payload']['start']);
    }

    public function test_the_back_test_is_refused_without_sales(): void
    {
        $id = $this->study(false);
        $r = $this->controller()->varBacktest($this->req(), $id);
        $this->assertSame(422, $r->getStatusCode());
        $this->assertSame('noSales', $r->getData(true)['code']);
    }

    public function test_a_viewer_cannot_back_test(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $this->expectException(HttpException::class);
        $this->controller()->varBacktest($this->req(), $id);
    }

    public function test_a_study_of_another_company_is_never_found(): void
    {
        $id = $this->study();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->controller(2)->varOpen($this->req(), $id);
    }
}
