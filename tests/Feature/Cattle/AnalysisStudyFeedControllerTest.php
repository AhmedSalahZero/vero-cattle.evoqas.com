<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyFeedControllerTest — the planCalc "parts" of phase F2
//   • without parts the answer is exactly what phase F1 gave
//   • asking for stock / feed adds the Feed Stock and Feeding figures, and only those asked for
//   • the figures follow a plan that is not saved yet, and asking saves nothing
//   • a viewer can ask; unknown parts are ignored
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Services\FsPlanEngine;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class AnalysisStudyFeedControllerTest extends TestCase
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

    private function controller(): AnalysisStudyController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => 1, 'name_en' => 'Delta', 'name_ar' => 'دلتا']));
        $access->shouldReceive('activeProducts')->andReturn(['cattle_ap']);

        return new AnalysisStudyController($access, $this->svc);
    }

    private function viewer(): object
    {
        return new class {
            public bool $is_super_admin = false;
            public int $id = 7;
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return $p === 'view financial_studies' || $p === 'edit financial_studies' || $p === 'create financial_studies'; }
        };
    }

    private function req(array $body = []): Request
    {
        $r = Request::create('/x', 'POST', $body);
        $r->setUserResolver(fn () => $this->viewer());

        return $r;
    }

    private function open(): array
    {
        $this->loadSampleSales(1);
        $s = $this->svc->create(1, 7, ['name' => 'P']);
        $o = $this->controller()->planOpen($this->req(), $s->id)->getData(true);

        return [$s, $o['plan']];
    }

    public function test_without_parts_the_answer_is_the_f1_answer(): void
    {
        [$s, $plan] = $this->open();
        $r = $this->controller()->planCalc($this->req(['plan' => $plan]), $s->id)->getData(true);
        $this->assertSame(['calc'], array_keys($r));
    }

    public function test_asking_for_stock_and_feed_adds_only_those(): void
    {
        [$s, $plan] = $this->open();
        $c = $this->controller();
        $a = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['stock']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'stock'], array_keys($a));
        $b = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['feed']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'feed'], array_keys($b));
        $both = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['feed', 'stock', 'hack']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'stock', 'feed'], array_keys($both));
        $this->assertSame($a['stock'], $both['stock']);
    }

    public function test_the_stock_figures_equal_the_engine_for_the_same_plan(): void
    {
        [$s, $plan] = $this->open();
        $r = $this->controller()->planCalc($this->req(['plan' => $plan, 'parts' => ['stock']]), $s->id)->getData(true)['stock'];
        $R = (new FsPlanEngine())->run($plan);
        $this->assertCount(24, $r['rows']);
        $this->assertEqualsWithDelta(array_sum($R['feedPurch']), $r['tiles']['purchased'], 0.011);
        $this->assertEqualsWithDelta(array_sum($R['feed']), $r['tiles']['eaten'], 0.011);
        $this->assertEqualsWithDelta($R['feedStock'][23], $r['tiles']['endStock'], 0.011);
        $this->assertEqualsWithDelta($R['feedOpenStock'], $r['tiles']['openStock'], 0.011);
        $this->assertEqualsWithDelta($r['tiles']['purchased'] - $r['tiles']['eaten'], $r['tiles']['paidMinusEaten'], 0.011);
        $this->assertCount(count($plan['feed']['items']), $r['items']);
    }

    public function test_the_feeding_figures_have_a_row_for_every_type_and_phase(): void
    {
        [$s, $plan] = $this->open();
        $r = $this->controller()->planCalc($this->req(['plan' => $plan, 'parts' => ['feed']]), $s->id)->getData(true)['feed'];
        $this->assertCount(count($plan['types']), $r['types']);
        foreach ($plan['types'] as $i => $t) {
            $this->assertCount(count($t['phases']), $r['types'][$i]['phases']);
            $gain = 0;
            foreach ($t['phases'] as $j => $p) {
                $gain += $r['types'][$i]['phases'][$j]['gain'];
            }
            $this->assertEqualsWithDelta($gain, $r['types'][$i]['gain'], 1e-9);
        }
        $this->assertFalse($r['noActive']);
    }

    public function test_the_figures_follow_a_plan_that_is_not_saved_and_nothing_is_saved(): void
    {
        [$s, $plan] = $this->open();
        $before = $this->svc->docGet($s, 'plan')['version'];
        $plan['feed']['items'] = [];
        $plan['feed']['cleared'] = true;
        $r = $this->controller()->planCalc($this->req(['plan' => $plan, 'parts' => ['stock', 'feed']]), $s->id)->getData(true);
        $this->assertTrue($r['stock']['notes']['noItems']);
        $this->assertSame([], $r['stock']['items']);
        $this->assertEquals(0, $r['stock']['tiles']['eaten']);
        $this->assertTrue($r['feed']['noItems']);
        $this->assertSame($before, $this->svc->docGet($s, 'plan')['version']);
    }

    // ── phase F3: the parts of steps 5 and 7 ──
    public function test_asking_for_flow_and_sales_adds_only_those(): void
    {
        [$s, $plan] = $this->open();
        $c = $this->controller();
        $a = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['flow']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'flow'], array_keys($a));
        $b = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['sales']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'sales'], array_keys($b));
        $all = $c->planCalc($this->req(['plan' => $plan, 'parts' => ['sales', 'feed', 'flow', 'stock']]), $s->id)->getData(true);
        $this->assertSame(['calc', 'stock', 'feed', 'flow', 'sales'], array_keys($all));
        $this->assertSame($a['flow'], $all['flow']);
        $this->assertSame($b['sales'], $all['sales']);
    }

    public function test_the_flow_and_sales_figures_follow_a_plan_that_is_not_saved(): void
    {
        [$s, $plan] = $this->open();
        $before = $this->svc->docGet($s, 'plan')['version'];
        $r1 = $this->controller()->planCalc($this->req(['plan' => $plan, 'parts' => ['flow', 'sales']]), $s->id)->getData(true);
        $plan['capacity'] = 1;
        $r2 = $this->controller()->planCalc($this->req(['plan' => $plan, 'parts' => ['flow', 'sales']]), $s->id)->getData(true);
        $this->assertSame(24, $r2['flow']['tiles']['over']);
        $this->assertNotSame($r1['flow']['tiles']['over'], $r2['flow']['tiles']['over']);
        $this->assertSame($r1['sales'], $r2['sales']);                                         // capacity does not change the money
        $this->assertSame($before, $this->svc->docGet($s, 'plan')['version']);
        $this->assertCount(3, $r1['sales']['scenarios']);
    }
}
