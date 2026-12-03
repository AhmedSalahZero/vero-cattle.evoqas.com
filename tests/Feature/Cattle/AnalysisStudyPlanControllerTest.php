<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyPlanControllerTest — Financial Studies endpoints of phase F1
//   • the plan opens: built from the company's history the first time, then kept
//   • a viewer sees the plan but never saves anything
//   • the live figures can be asked for a plan that is not saved yet
//   • rebuild from the data keeps the plan bar; one type and one cycle can be asked for
//   • every call needs the right permission and only ever touches the server's company
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Models\FsStudy;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class AnalysisStudyPlanControllerTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private FsStudyService $svc;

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

    private function user(array $perms = ['view', 'create', 'edit', 'delete']): object
    {
        return new class ($perms) {
            public bool $is_super_admin = false;
            public int $id = 7;
            public function __construct(private array $perms) {}
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return in_array(explode(' ', $p)[0], $this->perms, true) && str_ends_with($p, ' financial_studies'); }
        };
    }

    private function req(object $user, array $body = []): Request
    {
        $r = Request::create('/analysis/studies', 'POST', $body);
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function study(int $co = 1, string $name = 'Plan A', array $more = []): FsStudy
    {
        return $this->svc->create($co, 7, ['name' => $name] + $more);
    }

    private function data($response, int $expected = 200): array
    {
        $this->assertSame($expected, $response->getStatusCode());

        return $response->getData(true);
    }

    private function code(callable $f): int
    {
        try {
            $f();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return 404;
        }

        return 200;
    }

    // ── Permissions ──
    public function test_each_call_needs_its_own_permission(): void
    {
        $s      = $this->study();
        $none   = $this->user([]);
        $viewer = $this->user(['view']);
        $c      = $this->controller();
        $this->assertSame(403, $this->code(fn () => $c->planOpen($this->req($none), $s->id)));
        $this->assertSame(403, $this->code(fn () => $c->planCalc($this->req($none, ['plan' => ['start' => '2027-01', 'n' => 12]]), $s->id)));
        foreach (['planReseed', 'planType', 'planCycle'] as $m) {
            $this->assertSame(403, $this->code(fn () => $c->$m($this->req($viewer, ['name' => 'A', 'cycle' => 5, 'phases' => []]), $s->id)), $m);
        }
        $this->assertNull($this->svc->docGet($s, 'plan'));                                  // nothing was saved by any of them
    }

    public function test_a_study_of_another_company_is_never_found(): void
    {
        $theirs = $this->study(2, 'Theirs');
        $c      = $this->controller(1);
        foreach (['planOpen', 'planCalc', 'planReseed', 'planType', 'planCycle'] as $m) {
            $this->assertSame(404, $this->code(fn () => $c->$m($this->req($this->user(), ['plan' => ['start' => '2027-01', 'n' => 12], 'name' => 'A', 'cycle' => 5, 'phases' => []]), $theirs->id)), $m);
        }
        $this->assertNull($this->svc->docGet($theirs, 'plan'));
    }

    // ── Opening the plan ──
    public function test_the_first_opening_builds_the_plan_from_the_history_and_saves_it(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study(1, 'Plan A', ['start_ym' => '2026-01']);
        $r = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertTrue($r['seeded']);
        $this->assertTrue($r['hasHistory']);
        $this->assertSame(1, $r['version']);
        $this->assertCount(6, $r['plan']['types']);
        $this->assertSame(1, $this->svc->docGet($s, 'plan')['version']);                    // saved
        $this->assertNear($this->golden()['sample']['plan'], $r['plan'], '$', ['basis', '_pm', 'dirty']);
        $this->assertCount(24, $r['calc']['months']);
        $this->assertNear($this->golden()['sample']['run']['purch'], $r['calc']['purch'], 'purch', [], 5e-3);
    }

    public function test_the_known_types_come_only_from_the_companys_own_data(): void
    {
        $s = $this->study();
        $empty = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertSame([], $empty['knownTypes']);                                       // no data uploaded: nothing is suggested
        $this->loadSampleSales(1);
        \Illuminate\Support\Facades\DB::table('ap_mortality')->insert(['company_id' => 1, 'month' => '2022-04', 'cattle_type' => 'Zebu cross', 'head_died' => 1]);
        $r = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertContains('Mixed-breed bull calves', $r['knownTypes']);
        $this->assertContains('Zebu cross', $r['knownTypes']);
        $own = \Illuminate\Support\Facades\DB::table('ap_sales')->where('company_id', 1)->distinct()->pluck('cattle_type')->all();
        foreach (\App\Services\ApDatasets::TYPE_LIST as $standard) {
            if (! in_array($standard, $own, true) && $standard !== 'Zebu cross') {
                $this->assertNotContains($standard, $r['knownTypes']);                     // a standard name nobody uploaded is not offered
            }
        }
        $this->assertEqualsCanonicalizing(array_values(array_unique(array_merge($own, ['Zebu cross']))), $r['knownTypes']);
        $this->assertSame(count($r['knownTypes']), count(array_unique($r['knownTypes'])));
        $other = $this->study(3, 'Other');
        $r3 = $this->data($this->controller(3)->planOpen($this->req($this->user()), $other->id));
        $this->assertSame([], $r3['knownTypes']);                                          // another company's types never leak
    }

    public function test_the_second_opening_changes_nothing(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study();
        $first  = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $second = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertFalse($second['seeded']);
        $this->assertSame(1, $second['version']);
        $this->assertSame($first['plan'], $second['plan']);
    }

    public function test_the_plan_takes_the_studys_plan_bar(): void
    {
        $s = $this->study(1, 'Bar', ['start_ym' => '2027-03', 'months' => 12, 'scenario' => 'high']);
        $r = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertSame(['2027-03', 12, 'high'], [$r['plan']['start'], $r['plan']['n'], $r['plan']['scen']]);
    }

    public function test_a_company_without_history_opens_a_blank_plan(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study(3, 'Blank');
        $r = $this->data($this->controller(3)->planOpen($this->req($this->user()), $s->id));
        $this->assertFalse($r['hasHistory']);
        $this->assertSame([], $r['plan']['types']);
        $this->assertEquals(0, $r['calc']['totals']['bought']);
    }

    public function test_a_viewer_gets_the_plan_without_saving_it(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study();
        $r = $this->data($this->controller()->planOpen($this->req($this->user(['view'])), $s->id));
        $this->assertTrue($r['seeded']);
        $this->assertSame(0, $r['version']);
        $this->assertCount(6, $r['plan']['types']);
        $this->assertNull($this->svc->docGet($s, 'plan'));
    }

    public function test_after_the_plan_bar_grows_the_plan_the_new_months_are_there(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study(1, 'Grow', ['months' => 12]);
        $this->controller()->planOpen($this->req($this->user()), $s->id);
        $this->svc->updatePlanBar($s->fresh(), ['months' => 24], 7);
        $r = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $this->assertSame(24, $r['plan']['n']);
        $this->assertCount(24, $r['plan']['types'][0]['buys']['head']);
        $this->assertCount(24, $r['calc']['months']);
    }

    public function test_an_incomplete_plan_is_completed_and_saved_for_an_editor_only(): void
    {
        $s = $this->study(3, 'Old', ['start_ym' => '2027-01', 'months' => 12]);
        $this->svc->docSave($s, 'plan', ['start' => '2027-01', 'n' => 12, 'scen' => 'base', 'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0], 'types' => [['name' => 'A', 'active' => true, 'w0' => 200, 'phases' => [['m' => 3, 'adg' => 1, 'ration' => []]]]]], null);
        $viewerView = $this->data($this->controller(3)->planOpen($this->req($this->user(['view'])), $s->id));
        $this->assertCount(12, $viewerView['plan']['types'][0]['buys']['head']);
        $this->assertSame(1, $this->svc->docGet($s, 'plan')['version']);                    // the viewer saved nothing
        $editorView = $this->data($this->controller(3)->planOpen($this->req($this->user()), $s->id));
        $this->assertSame(2, $editorView['version']);
        $this->assertCount(12, $this->svc->docGet($s, 'plan')['payload']['types'][0]['buys']['head']);
    }

    // ── Live figures ──
    public function test_the_live_figures_follow_a_plan_that_is_not_saved_yet(): void
    {
        $this->loadSampleSales(1);
        $s    = $this->study();
        $open = $this->data($this->controller()->planOpen($this->req($this->user(['view', 'edit'])), $s->id));
        $plan = $open['plan'];
        $ym   = array_key_first($plan['types'][0]['buys']['head']);
        $plan['types'][0]['buys']['head'][$ym] = 1000;
        $plan['types'][0]['buys']['ppk'][$ym]  = 100;
        $r = $this->data($this->controller()->planCalc($this->req($this->user(['view']), ['plan' => $plan]), $s->id));
        $w0       = $plan['types'][0]['w0'];
        $oldHead  = $open['plan']['types'][0]['buys']['head'][$ym];
        $oldPrice = $open['calc']['types'][0]['buyEff'][0];
        $this->assertEqualsWithDelta(1000 - $oldHead, $r['calc']['bought'][0] - $open['calc']['bought'][0], 1e-9);
        $this->assertEqualsWithDelta(1000 * $w0 * 100 - $oldHead * $w0 * $oldPrice, $r['calc']['purch'][0] - $open['calc']['purch'][0], 0.02);
        $this->assertSame($open['calc']['purch'][1], $r['calc']['purch'][1]);               // other months are untouched
        $this->assertSame(1, $this->svc->docGet($s, 'plan')['version']);                    // asking for figures saves nothing
    }

    public function test_the_live_figures_use_the_saved_plan_when_none_is_sent(): void
    {
        $this->loadSampleSales(1);
        $s    = $this->study();
        $open = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $r    = $this->data($this->controller()->planCalc($this->req($this->user(['view'])), $s->id));
        $this->assertSame($open['calc'], $r['calc']);
    }

    public function test_no_plan_to_calculate_is_refused(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $this->data($c->planCalc($this->req($this->user()), $s->id), 422);                  // nothing saved, nothing sent
        $this->data($c->planCalc($this->req($this->user(), ['plan' => ['start' => 'soon', 'n' => 12]]), $s->id), 422);
        $this->data($c->planCalc($this->req($this->user(), ['plan' => ['start' => '2027-01', 'n' => 0]]), $s->id), 422);
        $this->data($c->planCalc($this->req($this->user(), ['plan' => ['start' => '2027-01', 'n' => 500]]), $s->id), 422);
        $this->data($c->planCalc($this->req($this->user(), ['plan' => 'x']), $s->id), 422);
    }

    // ── Rebuild ──
    public function test_rebuild_replaces_typed_figures_and_keeps_the_plan_bar(): void
    {
        $this->loadSampleSales(1);
        $s    = $this->study(1, 'R', ['start_ym' => '2027-02', 'months' => 18, 'scenario' => 'low']);
        $open = $this->data($this->controller()->planOpen($this->req($this->user()), $s->id));
        $plan = $open['plan'];
        $plan['capacity'] = 99999;
        $plan['types'][0]['w0'] = 1;
        $ver = $this->svc->docSave($s, 'plan', $plan, $open['version'], 7);
        $r   = $this->data($this->controller()->planReseed($this->req($this->user()), $s->id));
        $this->assertSame($ver + 1, $r['version']);
        $this->assertSame(['2027-02', 18, 'low'], [$r['plan']['start'], $r['plan']['n'], $r['plan']['scen']]);
        $this->assertNotSame(99999, $r['plan']['capacity']);
        $this->assertSame(166, $r['plan']['types'][0]['w0']);
        $this->assertSame($r['version'], $this->svc->docGet($s, 'plan')['version']);
        $this->assertSame('2027-02', $s->fresh()->start_ym);
    }

    public function test_rebuild_on_a_study_with_no_saved_plan_makes_version_one(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study();
        $r = $this->data($this->controller()->planReseed($this->req($this->user()), $s->id));
        $this->assertSame(1, $r['version']);
    }

    // ── One type, one cycle ──
    public function test_a_cattle_type_can_be_asked_for_with_its_own_figures(): void
    {
        $this->loadSampleSales(1);
        $s = $this->study();
        $r = $this->data($this->controller()->planType($this->req($this->user(), ['name' => '  Holstein   bull calves ']), $s->id));
        $this->assertSame('Holstein bull calves', $r['type']['name']);
        $this->assertSame(134, $r['type']['w0']);
        $this->assertEquals(266, $r['type']['buyPpk']);
        $none = $this->data($this->controller()->planType($this->req($this->user(), ['name' => 'Wagyu']), $s->id));
        $this->assertSame(300, $none['type']['w0']);
    }

    public function test_a_type_name_must_be_there_and_not_too_long(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $this->data($c->planType($this->req($this->user(), ['name' => '   ']), $s->id), 422);
        $this->data($c->planType($this->req($this->user(), []), $s->id), 422);
        $this->data($c->planType($this->req($this->user(), ['name' => str_repeat('a', 151)]), $s->id), 422);
        $this->data($c->planType($this->req($this->user(), ['name' => str_repeat('a', 150)]), $s->id), 200);
    }

    public function test_a_typed_cycle_refits_the_phases(): void
    {
        $s = $this->study();
        $phases = [['m' => 3, 'adg' => 1.3, 'ration' => ['f1' => 7.5]], ['m' => 3, 'adg' => 1, 'ration' => ['f1' => 10]]];
        $r = $this->data($this->controller()->planCycle($this->req($this->user(), ['cycle' => '7', 'phases' => $phases, 'pbase' => $phases]), $s->id));
        $this->assertSame([4, 3], array_column($r['phases'], 'm'));
        $this->assertSame([3, 3], array_column($r['pbase'], 'm'));
        $again = $this->data($this->controller()->planCycle($this->req($this->user(), ['cycle' => 5, 'phases' => $r['phases']]), $s->id));
        $this->assertSame(5, array_sum(array_column($again['phases'], 'm')));               // no base sent: the phases are the base
    }

    public function test_a_wrong_cycle_is_refused(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $ph = [['m' => 3, 'adg' => 1, 'ration' => []]];
        $this->data($c->planCycle($this->req($this->user(), ['cycle' => 0, 'phases' => $ph]), $s->id), 422);
        $this->data($c->planCycle($this->req($this->user(), ['cycle' => 'x', 'phases' => $ph]), $s->id), 422);
        $this->data($c->planCycle($this->req($this->user(), ['phases' => $ph]), $s->id), 422);
        $this->data($c->planCycle($this->req($this->user(), ['cycle' => 5]), $s->id), 422);
        $this->data($c->planCycle($this->req($this->user(), ['cycle' => 5, 'phases' => $ph, 'pbase' => 'x']), $s->id), 422);
    }
}
