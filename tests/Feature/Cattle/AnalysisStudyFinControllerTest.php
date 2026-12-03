<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyFinControllerTest — the finance document of phase F4 (steps 8, 9, 10)
//   • the first open builds the plan and the finance document from the company's data and saves them (version 1); the second does not rebuild
//   • a user who may only view gets the same document without anything being saved (version 0)
//   • the live figures follow a document that is not saved, ask only for the parts wanted and save nothing
//   • rebuild replaces what was typed; a stale rebuild is refused
//   • a study of another company is never found
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Services\FsFinanceEngine;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class AnalysisStudyFinControllerTest extends TestCase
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

    private function study(): int
    {
        $this->loadSampleSales(1);
        DB::table('ap_expenses')->insert([
            ['company_id' => 1, 'expense_date' => '2026-10-10', 'expense_type' => 'General', 'category' => 'Rent', 'name' => 'Office rent', 'amount' => 6000],
            ['company_id' => 1, 'expense_date' => '2026-11-10', 'expense_type' => 'General', 'category' => 'Rent', 'name' => 'Office rent', 'amount' => 6000],
        ]);

        return $this->svc->create(1, 7, ['name' => 'P'])->id;
    }

    private function row(int $id)
    {
        return $this->svc->find(1, $id);
    }

    public function test_the_first_open_builds_and_saves_the_plan_and_the_finance_document(): void
    {
        $id = $this->study();
        $r = $this->controller()->finOpen($this->req(), $id)->getData(true);
        $this->assertTrue($r['seeded']);
        $this->assertSame(1, $r['version']);
        $this->assertTrue($r['hasExpenses']);
        $this->assertSame(1, $this->svc->docGet($this->row($id), 'plan')['version']);
        $this->assertSame(1, $this->svc->docGet($this->row($id), 'fin')['version']);
        $this->assertSame('Office rent', $r['fin']['exp'][0]['name']);
        $this->assertEqualsWithDelta(6000.0, $r["fin"]["exp"][0]["amt"], 0.0001);                    // the monthly average of the two rent entries
        $this->assertCount(24, $r['calc']['meta']['months']);
        $this->assertSame(['meta'], array_keys($r['calc']));
    }

    public function test_the_second_open_does_not_rebuild_what_was_saved(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $doc = $this->svc->docGet($this->row($id), 'fin');
        $doc['payload']['exp'][0]['amt'] = 999;
        $this->svc->docSave($this->row($id), 'fin', $doc['payload'], 1, 7);
        $r = $c->finOpen($this->req(), $id)->getData(true);
        $this->assertFalse($r['seeded']);
        $this->assertSame(2, $r['version']);
        $this->assertEquals(999, $r['fin']['exp'][0]['amt']);
    }

    public function test_an_older_document_is_completed_and_saved(): void
    {
        $id = $this->study();
        $this->controller()->planOpen($this->req(), $id);
        $this->svc->docSave($this->row($id), 'fin', ['v' => 2, 'man' => [['cc' => 'Odd', 'head' => 3]]], null, 7);
        $r = $this->controller()->finOpen($this->req(), $id)->getData(true);
        $this->assertSame('Operations', $r['fin']['man'][0]['cc']);
        $this->assertSame(2, $r['version']);                                                  // completed and saved again
        $this->assertSame([], $r['fin']['exp']);
    }

    public function test_a_viewer_gets_the_document_and_nothing_is_saved(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $r = $this->controller()->finOpen($this->req(), $id)->getData(true);
        $this->assertTrue($r['seeded']);
        $this->assertSame(0, $r['version']);
        $this->assertNull($this->svc->docGet($this->row($id), 'fin'));
        $this->assertNull($this->svc->docGet($this->row($id), 'plan'));
        $this->assertSame('Office rent', $r['fin']['exp'][0]['name']);
    }

    public function test_the_live_figures_follow_a_document_that_is_not_saved_and_save_nothing(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $o = $c->finOpen($this->req(), $id)->getData(true);
        $fin = $o['fin'];
        $fin['man'] = [['cc' => 'Operations', 'title' => 'W', 'head' => 2, 'sal' => 1000, 'hire' => []]];
        $fin['sal'] = ['oncost' => 0, 'raise' => 0, 'raiseMonth' => 1];
        $r = $c->finCalc($this->req(['fin' => $fin, 'parts' => ['man']]), $id)->getData(true);
        $this->assertSame(['meta', 'man'], array_keys($r));
        $this->assertEquals(2000.0, $r['man']['rows'][0]['o']);
        $this->assertEquals(48000.0, $r['man']['totals']['t']);
        $this->assertEquals(2.0, $r['man']['tiles']['last']);
        $this->assertEquals(0.0, $r['man']['tiles']['delta']);
        $this->assertSame(1, $this->svc->docGet($this->row($id), 'fin')['version']);
        $saved = $this->svc->docGet($this->row($id), 'fin')['payload'];
        $this->assertNotEquals(2, $saved['man'][0]['head'] ?? null);
    }

    public function test_the_parts_asked_for_are_the_parts_returned_and_unknown_ones_are_ignored(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $this->assertSame(['meta'], array_keys($c->finCalc($this->req(), $id)->getData(true)));
        $this->assertSame(['meta', 'exp'], array_keys($c->finCalc($this->req(['parts' => ['exp']]), $id)->getData(true)));
        $this->assertSame(['meta', 'man', 'exp', 'cap'], array_keys($c->finCalc($this->req(['parts' => ['cap', 'hack', 'exp', 'man']]), $id)->getData(true)));
    }

    public function test_the_figures_equal_the_engine_for_the_same_documents(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $o = $c->finOpen($this->req(), $id)->getData(true);
        $plan = $this->svc->docGet($this->row($id), 'plan')['payload'];
        $r = $c->finCalc($this->req(['parts' => ['exp']]), $id)->getData(true)['exp'];
        $X = (new FsFinanceEngine())->run($plan, $o['fin']);
        $this->assertEquals($X["exAll"], array_column($r["rows"], "t"));
        $this->assertEqualsWithDelta(array_sum($X['exAll']), $r['tiles']['total'], 0.011);
    }

    public function test_the_statement_parts_are_returned_and_the_balance_sheet_balances(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $r = $c->finCalc($this->req(['parts' => ['open', 'fund', 'stm']]), $id)->getData(true);
        $this->assertSame(['meta', 'open', 'fund', 'stm'], array_keys($r));
        $this->assertTrue($r['stm']['kpi']['balanced']);
        // the opening page gets the auto monthly depreciation and book value of each asset you already own
        $this->assertIsArray($r['open']['fa']);
        foreach ($r['open']['fa'] as $fa) {
            $this->assertArrayHasKey('monthly', $fa);
            $this->assertArrayHasKey('nbv', $fa);
        }
        $this->assertCount(count($r['meta']['months']), $r['stm']['check']);
        foreach (['IS', 'BS', 'CF'] as $st) {
            $this->assertNotEmpty($r['stm'][$st]);
            foreach ($r['stm'][$st] as $row) {
                $this->assertCount(count($r['stm']['years']), $row['y'], "{$st}.{$row['id']} yearly");
                $this->assertCount(count($r['meta']['months']), $row['m']);
            }
        }
    }

    public function test_the_summary_part_runs_the_three_scenarios_and_only_when_asked(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $this->assertArrayNotHasKey('sum', $c->finCalc($this->req(['parts' => ['stm']]), $id)->getData(true));
        $r = $c->finCalc($this->req(['parts' => ['sum', 'hack']]), $id)->getData(true);
        $this->assertSame(['meta', 'sum'], array_keys($r));
        $this->assertSame(['low', 'base', 'high'], array_keys(array_diff_key($r['sum']['scenarios'][0], ['id' => 1])));
        $this->assertCount(8, $r['sum']['scenarios']);
        $this->assertCount(5, $r['sum']['drivers']);
        $this->assertCount(count($r['meta']['months']), $r['sum']['charts']['rev']);
        $this->assertSame($r['meta']['scen'], $r['sum']['scen']);
    }

    public function test_year_figures_add_flows_and_take_the_last_month_of_balances(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $stm = $c->finCalc($this->req(['parts' => ['stm']]), $id)->getData(true)['stm'];
        $ms = $stm['ms'];
        $firstYear = substr($ms[0], 0, 4);
        $idx = array_keys(array_filter($ms, fn ($m) => substr($m, 0, 4) === $firstYear));
        $rev = collect($stm['IS'])->firstWhere('id', 'rev');
        $this->assertEqualsWithDelta(array_sum(array_map(fn ($i) => $rev['m'][$i], $idx)), $rev['y'][0], 0.011);
        $this->assertEqualsWithDelta(array_sum($rev['m']), $rev['t'], 0.011);
        $cash = collect($stm['BS'])->firstWhere('id', 'cash');
        $this->assertEqualsWithDelta($cash['m'][end($idx)], $cash['y'][0], 0.011);
        $this->assertNull($cash['t']);
        $cl = collect($stm['CF'])->firstWhere('id', 'close');
        $this->assertEqualsWithDelta($cash['m'][count($ms) - 1], $cl['y'][count($stm['years']) - 1], 0.011);
    }

    public function test_filling_the_opening_balance_from_statements(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $this->assertSame(422, $c->finObFill($this->req(), $id)->getStatusCode());
        foreach ([['Balance Sheet', 'Current assets', 'Cash and banks', 500000], ['Balance Sheet', 'Equity', 'Paid-in capital', 300000]] as $i => [$st, $sec, $ln, $v]) {
            DB::table('ap_statement_lines')->insert(['company_id' => 1, 'statement' => $st, 'section' => $sec, 'line' => $ln, 'sort_no' => $i, 'month' => '2026-11', 'amount' => $v]);
        }
        $v0 = $this->svc->docGet($this->row($id), 'fin')['version'];
        $r = $c->finObFill($this->req(), $id)->getData(true);
        $this->assertEquals(500000, $r['fin']['ob']['cash']);
        $this->assertSame($v0 + 1, $r['version']);
        $o = $c->finOpen($this->req(), $id)->getData(true);
        $this->assertTrue($o['hasStatements']);
        $this->assertEquals(500000, $o['fin']['ob']['cash']);
    }

    public function test_a_viewer_cannot_fill_from_statements(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $this->expectException(HttpException::class);
        $this->controller()->finObFill($this->req(), $id);
    }

    public function test_without_a_document_the_live_figures_are_refused(): void
    {
        $id = $this->study();
        $this->assertSame(422, $this->controller()->finCalc($this->req(), $id)->getStatusCode());
    }

    public function test_a_rebuild_replaces_what_was_typed_and_keeps_the_plan(): void
    {
        $id = $this->study();
        $c = $this->controller();
        $c->finOpen($this->req(), $id);
        $doc = $this->svc->docGet($this->row($id), 'fin');
        $doc['payload']['exp'] = [];
        $doc['payload']['infl'] = 12;
        $this->svc->docSave($this->row($id), 'fin', $doc['payload'], 1, 7);
        $planV = $this->svc->docGet($this->row($id), 'plan')['version'];
        $r = $c->finReseed($this->req(), $id)->getData(true);
        $this->assertSame(3, $r['version']);
        $this->assertSame('Office rent', $r['fin']['exp'][0]['name']);
        $this->assertEquals(0, $r['fin']['infl']);
        $this->assertSame($planV, $this->svc->docGet($this->row($id), 'plan')['version']);
    }

    public function test_a_viewer_cannot_rebuild(): void
    {
        $id = $this->study();
        $this->canEdit = false;
        $this->expectException(HttpException::class);
        $this->controller()->finReseed($this->req(), $id);
    }

    public function test_a_study_of_another_company_is_never_found(): void
    {
        $id = $this->study();
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->controller(2)->finOpen($this->req(), $id);
    }
}
