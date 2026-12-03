<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  SharedStudyControllerTest — what an investor or bank can and cannot do with a share link (phase F8)
//   • the page opens for a good link and counts the view; bad, expired, deleted and orphaned links all get the SAME answer (410)
//   • read-only by construction: only GET routes, no login group, no write method on the controller, nothing is saved by opening
//   • a part of the study the link does not include is refused even when the address is typed by hand (403)
//   • the figures are the live figures of the saved study, equal to what a signed-in viewer gets, and a document sent by the viewer is ignored
//   • the company's other data (history lists, company name) is never sent
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Http\Controllers\SharedStudyController;
use App\Http\Middleware\SharedViewHeaders;
use App\Models\Company;
use App\Models\FsStudyDoc;
use App\Services\FsShareService;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Mockery;
use Tests\Support\ApSqliteScaffold;
use Tests\Support\FsGolden;
use Tests\TestCase;

class SharedStudyControllerTest extends TestCase
{
    use ApSqliteScaffold;
    use FsGolden;

    private FsStudyService $studies;
    private FsShareService $shares;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        Carbon::setTestNow('2026-12-02 10:00:00');
        $this->withoutVite();   // the "gone" page is rendered to HTML; the test needs no built assets
        config(['fs.share_max_days' => 365]);
        $this->studies = new FsStudyService();
        $this->shares  = new FsShareService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();
        parent::tearDown();
    }

    private function shared(): SharedStudyController
    {
        return new SharedStudyController($this->shares, $this->studies);
    }

    /** The signed-in side, for the parity checks: a user who may edit, or only look. */
    private function owner(bool $edit): AnalysisStudyController
    {
        $access = Mockery::mock(ProductAccessService::class);
        $access->shouldReceive('companyFor')->andReturn((new Company())->forceFill(['id' => 1, 'name_en' => 'Delta', 'name_ar' => 'دلتا']));
        $access->shouldReceive('activeProducts')->andReturn(['cattle_ap']);

        return new AnalysisStudyController($access, $this->studies);
    }

    private function userReq(bool $edit, array $body = []): Request
    {
        $user = new class($edit) {
            public bool $is_super_admin = false;
            public int $id = 7;
            public function __construct(private bool $edit) {}
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return $p === 'view financial_studies' || ($this->edit && $p === 'edit financial_studies'); }
        };
        $r = Request::create('/x', 'POST', $body);
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function q(array $query = []): Request
    {
        return Request::create('/shared/x', 'GET', $query);
    }

    private function props($inertia): array
    {
        if ($inertia instanceof \Symfony\Component\HttpFoundation\Response) {   // an already rendered page: read the page data out of the HTML
            $this->assertMatchesRegularExpression('/data-page="([^"]*)"/', $inertia->getContent());
            preg_match('/data-page="([^"]*)"/', $inertia->getContent(), $m);

            return json_decode(html_entity_decode($m[1]), true)['props'];
        }
        $ref = new \ReflectionProperty($inertia, 'props');
        $ref->setAccessible(true);

        return $ref->getValue($inertia);
    }

    /** A study with its three documents saved (opened once by an editor), and a link. */
    private function studyWithLink(array $link = [], bool $sales = true): array
    {
        if ($sales) {
            $this->loadSampleSales(1);
        }
        $study = $this->studies->create(1, 7, ['name' => 'Plan A']);
        $c = $this->owner(true);
        $c->planOpen($this->userReq(true), $study->id);
        $c->finOpen($this->userReq(true), $study->id);
        $c->varOpen($this->userReq(true), $study->id);
        $made = $this->shares->create($study, 7, $link);

        return [$study, $made['token'], $made['link']['id']];
    }

    private function body($response): array
    {
        return $response->getData(true);
    }

    // ── The page ──────────────────────────────────────────────────

    public function test_a_good_link_opens_the_page_with_only_the_studys_own_facts_and_counts_the_view(): void
    {
        [$study, $token] = $this->studyWithLink(['sections' => ['fc', 'var'], 'allow_print' => true, 'expires_on' => '2026-12-20']);
        $p = $this->props($this->shared()->show($this->q(), $token));
        $this->assertFalse($p['gone']);
        $this->assertSame($token, $p['token']);
        $this->assertSame('Plan A', $p['study']['name']);
        $this->assertSame(['name', 'start_ym', 'end_ym', 'months', 'scenario'], array_keys($p['study']));
        $this->assertSame(['fc', 'var'], $p['sections']);
        $this->assertTrue($p['allowPrint']);
        $this->assertSame('2026-12-20', $p['expiresOn']);
        // nothing about the company, the owner, the label or the other links
        foreach (['company', 'label', 'created_by', 'user', 'links'] as $k) {
            $this->assertArrayNotHasKey($k, $p);
        }
        $this->assertSame(1, $this->shares->list($study)[0]['view_count']);
        $this->shared()->show($this->q(), $token);
        $this->assertSame(2, $this->shares->list($study)[0]['view_count']);
    }

    public function test_a_link_that_cannot_be_used_gets_the_same_answer_whatever_the_reason(): void
    {
        [$study, $good, $id] = $this->studyWithLink();
        $expired = $this->shares->create($study, 7, ['expires_on' => '2026-12-02'])['token'];
        $deleted = $this->shares->create($study, 7, [])['token'];
        $this->shares->revoke($study, $this->shares->list($study)[0]['id']);
        $orphanStudy = $this->studies->create(1, 7, ['name' => 'Gone soon']);
        $orphan = $this->shares->create($orphanStudy, 7, [])['token'];
        $this->studies->delete($orphanStudy);
        Carbon::setTestNow('2026-12-03 09:00:00');

        $answers = [];
        foreach (['never-existed', str_repeat('A', 48), $expired, $deleted, $orphan] as $t) {
            $r = $this->shared()->show($this->q(), $t);
            $p = $this->props($r);
            unset($p['errors']);   // shared by the framework on every page
            $answers[] = [$p, $r->getStatusCode()];
        }
        $this->assertSame([[['gone' => true], 410]], array_values(array_unique($answers, SORT_REGULAR)));
        // the one that is still good keeps working
        $this->assertFalse($this->props($this->shared()->show($this->q(), $good))['gone']);
    }

    public function test_a_page_that_cannot_be_shown_counts_nothing(): void
    {
        [$study, $token, $id] = $this->studyWithLink();
        $this->shares->revoke($study, $id);
        $this->shared()->show($this->q(), $token);
        $this->assertSame(0, (int) DB::table('fs_share_links')->value('view_count'));
    }

    public function test_the_figure_requests_of_a_bad_link_all_answer_410(): void
    {
        $c = $this->shared();
        foreach (['planOpen', 'planCalc', 'finOpen', 'finCalc', 'varOpen', 'varCalc'] as $m) {
            $r = $c->$m($this->q(), 'nope');
            $this->assertSame(410, $r->getStatusCode(), $m);
            $this->assertTrue($this->body($r)['gone']);
        }
    }

    // ── Read-only by construction ─────────────────────────────────

    public function test_every_shared_address_is_a_get_outside_the_login_group_with_limits_and_privacy_headers(): void
    {
        $routes = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => str_starts_with((string) $r->getName(), 'shared.'));
        $this->assertCount(7, $routes);
        foreach ($routes as $r) {
            $this->assertSame(['GET', 'HEAD'], $r->methods(), $r->getName());
            $mw = $r->gatherMiddleware();
            $this->assertContains(SharedViewHeaders::class, $mw, $r->getName());
            $this->assertNotEmpty(preg_grep('/^throttle:/', $mw), $r->getName() . ' must be rate-limited');
            foreach ($mw as $m) {
                $this->assertStringNotContainsString('auth', (string) $m, $r->getName() . ' must not need a login');
                $this->assertStringNotContainsString('product:', (string) $m);
            }
        }
    }

    public function test_the_shared_controller_has_only_the_seven_reading_actions(): void
    {
        $own = array_map(
            fn ($m) => $m->getName(),
            array_filter((new \ReflectionClass(SharedStudyController::class))->getMethods(\ReflectionMethod::IS_PUBLIC), fn ($m) => $m->getDeclaringClass()->getName() === SharedStudyController::class && ! $m->isConstructor())
        );
        sort($own);
        $this->assertSame(['finCalc', 'finOpen', 'planCalc', 'planOpen', 'show', 'varCalc', 'varOpen'], $own);
    }

    public function test_the_privacy_headers_are_set_on_every_answer(): void
    {
        $mw = new SharedViewHeaders();
        $res = $mw->handle($this->q(), fn () => new \Illuminate\Http\Response('x'));
        $this->assertStringContainsString('noindex', $res->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $res->headers->get('Referrer-Policy'));
    }

    public function test_the_public_page_receives_only_the_shared_addresses_and_its_shell_holds_no_user(): void
    {
        $routes = app(\Tighten\Ziggy\BladeRouteGenerator::class)->generate('shared');
        $this->assertStringContainsString('"shared.plan"', $routes);
        foreach (['ap.studies', 'ap.home', 'login', 'dashboard', 'logout', 'users'] as $private) {
            $this->assertStringNotContainsString('"' . $private, $routes, "{$private} must not reach an outsider");
        }
        $shell = file_get_contents(resource_path('views/shared.blade.php'));
        $this->assertStringNotContainsString('auth()', $shell);
        $this->assertStringNotContainsString('Auth::', $shell);
        $this->assertStringContainsString("@routes('shared')", $shell);
        $this->assertStringContainsString('noindex', $shell);
        $this->assertSame('shared', (new \App\Http\Middleware\HandleInertiaRequests())->rootView(Request::create('/shared/x')->setRouteResolver(fn () => app('router')->getRoutes()->getByName('shared.show'))));
    }

    public function test_opening_every_page_changes_nothing_in_the_study(): void
    {
        [$study, $token] = $this->studyWithLink(['sections' => ['fc', 'fp', 'var']]);
        $before = [FsStudyDoc::orderBy('id')->get(['doc', 'payload', 'version', 'updated_at'])->toArray(), $study->fresh()->toArray()];
        $c = $this->shared();
        $c->show($this->q(), $token);
        foreach (['planOpen', 'finOpen', 'varOpen'] as $m) {
            $c->$m($this->q(), $token);
        }
        $c->planCalc($this->q(['parts' => ['stock', 'feed', 'flow', 'sales']]), $token);
        $c->finCalc($this->q(['parts' => ['man', 'exp', 'cap', 'open', 'fund', 'stm', 'sum']]), $token);
        $c->varCalc($this->q(['parts' => ['an', 'is', 'act']]), $token);
        $after = [FsStudyDoc::orderBy('id')->get(['doc', 'payload', 'version', 'updated_at'])->toArray(), $study->fresh()->toArray()];
        $this->assertSame($before, $after);
    }

    public function test_a_study_never_opened_by_its_owner_shows_a_built_plan_but_saves_nothing(): void
    {
        $study = $this->studies->create(1, 7, ['name' => 'Fresh']);
        $token = $this->shares->create($study, 7, ['sections' => ['fc', 'fp', 'var']])['token'];
        $c = $this->shared();
        $plan = $this->body($c->planOpen($this->q(), $token));
        $this->assertSame(0, $plan['version']);
        $this->assertSame($study->start_ym, $plan['plan']['start']);
        $this->assertSame(0, $this->body($c->finOpen($this->q(), $token))['version']);
        $this->assertSame(0, $this->body($c->varOpen($this->q(), $token))['version']);
        $this->assertSame(0, FsStudyDoc::count());
    }

    // ── Sections ──────────────────────────────────────────────────

    public function test_each_part_needs_its_own_section_even_when_the_address_is_typed_by_hand(): void
    {
        $map = [
            'fc'  => ['planOpen', 'planCalc'],
            'fp'  => ['finOpen', 'finCalc'],
            'var' => ['varOpen', 'varCalc'],
        ];
        foreach ($map as $allowed => $_) {
            [$study, $token] = $this->studyWithLink(['sections' => [$allowed]], $allowed === 'fc');
            foreach ($map as $section => $methods) {
                foreach ($methods as $m) {
                    $r = $this->shared()->$m($this->q(), $token);
                    $this->assertSame($section === $allowed ? 200 : 403, $r->getStatusCode(), "link {$allowed} / {$m}");
                }
            }
            $this->studies->delete($study);
            DB::table('fs_study_docs')->delete();
        }
    }

    public function test_a_link_without_variance_is_the_default_and_refuses_the_variance_figures(): void
    {
        [, $token] = $this->studyWithLink();
        $this->assertSame(403, $this->shared()->varOpen($this->q(), $token)->getStatusCode());
        $this->assertSame(200, $this->shared()->planOpen($this->q(), $token)->getStatusCode());
        $this->assertSame(200, $this->shared()->finOpen($this->q(), $token)->getStatusCode());
    }

    // ── The figures ───────────────────────────────────────────────

    public function test_the_figures_equal_what_a_signed_in_viewer_gets(): void
    {
        [$study, $token] = $this->studyWithLink(['sections' => ['fc', 'fp', 'var']]);
        $s = $this->shared();
        $v = $this->owner(false);

        $a = $this->body($s->planOpen($this->q(), $token));
        $b = $this->body($v->planOpen($this->userReq(false), $study->id));
        $this->assertSame($b['plan'], $a['plan']);
        $this->assertSame($b['calc'], $a['calc']);
        $this->assertSame($b['version'], $a['version']);

        $a = $this->body($s->finOpen($this->q(), $token));
        $b = $this->body($v->finOpen($this->userReq(false), $study->id));
        $this->assertSame($b['fin'], $a['fin']);
        $this->assertSame($b['calc'], $a['calc']);

        $a = $this->body($s->varOpen($this->q(), $token));
        $b = $this->body($v->varOpen($this->userReq(false), $study->id));
        $this->assertSame($b['var'], $a['var']);
        $this->assertSame($b['calc'], $a['calc']);
        $this->assertSame($b['hasData'], $a['hasData']);

        $a = $this->body($s->planCalc($this->q(['parts' => ['stock', 'flow', 'sales']]), $token));
        $b = $this->body($v->planCalc($this->userReq(false, ['parts' => ['stock', 'flow', 'sales']]), $study->id));
        $this->assertSame($b, $a);
        $a = $this->body($s->finCalc($this->q(['parts' => ['man', 'stm', 'sum']]), $token));
        $b = $this->body($v->finCalc($this->userReq(false, ['parts' => ['man', 'stm', 'sum']]), $study->id));
        $this->assertSame($b, $a);
        $a = $this->body($s->varCalc($this->q(['parts' => ['an', 'is', 'act']]), $token));
        $b = $this->body($v->varCalc($this->userReq(false, ['parts' => ['an', 'is', 'act']]), $study->id));
        $this->assertSame($b, $a);
    }

    public function test_only_the_parts_asked_for_come_back_and_unknown_parts_are_ignored(): void
    {
        [, $token] = $this->studyWithLink(['sections' => ['fc', 'fp', 'var']]);
        $r = $this->body($this->shared()->planCalc($this->q(['parts' => ['stock', 'hack']]), $token));
        $this->assertArrayHasKey('stock', $r);
        $this->assertArrayNotHasKey('flow', $r);
        $this->assertArrayNotHasKey('hack', $r);
        $r = $this->body($this->shared()->varCalc($this->q(['parts' => ['an', 'zzz']]), $token));
        $this->assertArrayHasKey('an', $r);
        $this->assertArrayNotHasKey('is', $r);
        $this->assertArrayNotHasKey('zzz', $r);
        $this->assertArrayNotHasKey('hack', $this->body($this->shared()->finCalc($this->q(['parts' => ['hack', 'man']]), $token)));
    }

    public function test_a_document_sent_by_the_viewer_is_ignored_the_saved_study_decides(): void
    {
        [, $token] = $this->studyWithLink(['sections' => ['fc', 'fp', 'var']]);
        $plain = $this->body($this->shared()->planCalc($this->q(['parts' => ['stock']]), $token));
        $forged = $this->body($this->shared()->planCalc($this->q([
            'parts' => ['stock'],
            'plan'  => ['start' => '2030-01', 'n' => 3, 'types' => []],
        ]), $token));
        $this->assertSame($plain, $forged);

        $plain = $this->body($this->shared()->varCalc($this->q(['parts' => ['an']]), $token));
        $forged = $this->body($this->shared()->varCalc($this->q(['parts' => ['an'], 'var' => ['a2' => ['["h","x","bh"]' => ['2026-10' => 999999]]]]), $token));
        $this->assertSame($plain, $forged);
    }

    public function test_the_link_is_live_a_later_change_to_the_plan_shows_at_once(): void
    {
        [$study, $token] = $this->studyWithLink();
        $v1 = $this->body($this->shared()->planOpen($this->q(), $token));
        $plan = $v1['plan'];
        $plan['capacity'] = 4321;   // any input of the plan
        $this->studies->docSave($study->fresh(), 'plan', $plan, $v1['version'], 7);
        $v2 = $this->body($this->shared()->planOpen($this->q(), $token));
        $this->assertSame($v1['version'] + 1, $v2['version']);
        $this->assertSame(4321, $v2['plan']['capacity']);
    }

    public function test_a_deleted_link_stops_the_figures_at_once(): void
    {
        [$study, $token, $id] = $this->studyWithLink();
        $this->assertSame(200, $this->shared()->planOpen($this->q(), $token)->getStatusCode());
        $this->shares->revoke($study, $id);
        $this->assertSame(410, $this->shared()->planOpen($this->q(), $token)->getStatusCode());
    }

    public function test_the_company_s_history_lists_are_never_sent(): void
    {
        [, $token] = $this->studyWithLink(['sections' => ['fc', 'fp']]);
        $plan = $this->body($this->shared()->planOpen($this->q(), $token));
        $this->assertFalse($plan['hasHistory']);
        $this->assertSame([], $plan['knownTypes']);
        $this->assertFalse($plan['seeded']);
        $fin = $this->body($this->shared()->finOpen($this->q(), $token));
        $this->assertFalse($fin['hasExpenses']);
        $this->assertFalse($fin['hasStatements']);
    }

    public function test_a_link_shows_only_its_own_study_even_when_another_company_has_one(): void
    {
        [, $token] = $this->studyWithLink();
        $other = $this->studies->create(2, 7, ['name' => 'Other company']);
        $this->assertSame('Plan A', $this->props($this->shared()->show($this->q(), $token))['study']['name']);
        $this->assertNotSame('Other company', $this->props($this->shared()->show($this->q(), $token))['study']['name']);
        $this->assertSame(0, FsStudyDoc::where('study_id', $other->id)->count());
    }
}
