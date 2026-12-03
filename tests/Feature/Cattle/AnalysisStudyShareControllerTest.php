<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyShareControllerTest — the owner's side of share links (phase F8)
//   • who may create, list and delete links: 'edit financial_studies', Company Admin, Super Admin — nobody else
//   • create returns the clear address once; list returns it again only for links that still work
//   • a study or a link of another company / another study is never found
//   • wrong choices (past day, beyond the maximum, no section, long label) are refused as validation errors
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Models\FsShareLink;
use App\Services\FsShareService;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisStudyShareControllerTest extends TestCase
{
    use ApSqliteScaffold;

    private FsStudyService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        Carbon::setTestNow('2026-12-02 10:00:00');
        config(['fs.share_max_days' => 365]);
        $this->svc = new FsStudyService();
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

    private function user(array $perms = ['view', 'create', 'edit', 'delete'], bool $super = false, bool $admin = false): object
    {
        return new class ($perms, $super, $admin) {
            public bool $is_super_admin;
            public int $id = 7;
            public function __construct(private array $perms, bool $super, private bool $admin) { $this->is_super_admin = $super; }
            public function hasRole($r): bool { return $this->admin && $r === 'Company Admin'; }
            public function can($p): bool { return in_array(explode(' ', $p)[0], $this->perms, true) && str_ends_with($p, ' financial_studies'); }
        };
    }

    private function req(object $user, array $body = [], string $method = 'POST'): Request
    {
        $r = Request::create('/analysis/studies', $method, $body);
        $r->setUserResolver(fn () => $user);

        return $r;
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

    private function study(int $co = 1, string $name = 'Plan A')
    {
        return $this->svc->create($co, 7, ['name' => $name]);
    }

    // ── Permissions ──
    public function test_only_users_who_may_edit_can_create_list_or_delete_links(): void
    {
        $s = $this->study();
        $link = (new FsShareService())->create($s, 7, [])['link']['id'];
        foreach ([['view'], ['view', 'create'], ['view', 'delete'], []] as $perms) {
            $u = $this->user($perms);
            $this->assertSame(403, $this->code(fn () => $this->controller()->shareList($this->req($u, [], 'GET'), $s->id)), json_encode($perms) . ' list');
            $this->assertSame(403, $this->code(fn () => $this->controller()->shareStore($this->req($u, []), $s->id)), json_encode($perms) . ' store');
            $this->assertSame(403, $this->code(fn () => $this->controller()->shareDestroy($this->req($u, [], 'DELETE'), $s->id, $link)), json_encode($perms) . ' destroy');
        }
        $this->assertSame(1, FsShareLink::count());
        $this->assertNull(FsShareLink::first()->revoked_at);
    }

    public function test_edit_company_admin_and_super_admin_may(): void
    {
        $s = $this->study();
        foreach ([$this->user(['view', 'edit']), $this->user([], false, true), $this->user([], true)] as $u) {
            $this->assertSame(201, $this->controller()->shareStore($this->req($u, []), $s->id)->getStatusCode());
            $this->assertSame(200, $this->controller()->shareList($this->req($u, [], 'GET'), $s->id)->getStatusCode());
        }
        $this->assertSame(3, FsShareLink::count());
    }

    // ── Create, list, delete ──
    public function test_create_returns_the_clear_address_and_the_choices_made(): void
    {
        $s = $this->study();
        $r = $this->controller()->shareStore($this->req($this->user(), [
            'label' => 'Bank Misr', 'expires_on' => '2026-12-20', 'sections' => ['fc', 'fp', 'var'], 'allow_print' => true,
        ]), $s->id);
        $d = $r->getData(true);
        $this->assertSame(201, $r->getStatusCode());
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $d['token']);
        $this->assertSame(route('shared.show', $d['token']), $d['link']['url']);
        $this->assertSame('Bank Misr', $d['link']['label']);
        $this->assertSame('2026-12-20', $d['link']['expires_on']);
        $this->assertSame(['fc', 'fp', 'var'], $d['link']['sections']);
        $this->assertTrue($d['link']['allow_print']);
        $this->assertSame(7, FsShareLink::first()->created_by);
    }

    public function test_an_empty_form_gives_the_safe_defaults(): void
    {
        $s = $this->study();
        $d = $this->controller()->shareStore($this->req($this->user(), ['label' => '', 'expires_on' => '']), $s->id)->getData(true);
        $this->assertSame('2027-01-01', $d['link']['expires_on']);
        $this->assertSame(['fc', 'fp'], $d['link']['sections']);
        $this->assertFalse($d['link']['allow_print']);
        $this->assertNull($d['link']['label']);
    }

    public function test_the_list_carries_the_links_and_the_limits_the_dialog_needs(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $c->shareStore($this->req($this->user(), ['label' => 'A']), $s->id);
        $c->shareStore($this->req($this->user(), ['label' => 'B']), $s->id);
        $d = $c->shareList($this->req($this->user(), [], 'GET'), $s->id)->getData(true);
        $this->assertSame(['B', 'A'], array_column($d['links'], 'label'));
        $this->assertSame(['days' => 30, 'max_days' => 365], $d['defaults']);
        $this->assertNotNull($d['links'][0]['url']);
    }

    public function test_delete_stops_the_link_keeps_it_listed_as_deleted_and_hides_its_address(): void
    {
        $s = $this->study();
        $c = $this->controller();
        $id = $c->shareStore($this->req($this->user(), []), $s->id)->getData(true)['link']['id'];
        $d = $c->shareDestroy($this->req($this->user(), [], 'DELETE'), $s->id, $id)->getData(true);
        $this->assertSame('deleted', $d['links'][0]['status']);
        $this->assertNull($d['links'][0]['url']);
    }

    // ── Isolation ──
    public function test_another_companys_study_is_never_found(): void
    {
        $other = $this->study(2, 'Not mine');
        $u = $this->user();
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->shareList($this->req($u, [], 'GET'), $other->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->shareStore($this->req($u, []), $other->id)));
        $this->assertSame(0, FsShareLink::count());
    }

    public function test_a_link_of_another_study_or_company_cannot_be_deleted_through_my_study(): void
    {
        $mine = $this->study(1, 'Mine');
        $mine2 = $this->study(1, 'Mine too');
        $theirs = $this->study(2, 'Theirs');
        $svc = new FsShareService();
        $a = $svc->create($mine2, 7, [])['link']['id'];
        $b = $svc->create($theirs, 7, [])['link']['id'];
        $u = $this->user();
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->shareDestroy($this->req($u, [], 'DELETE'), $mine->id, $a)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->shareDestroy($this->req($u, [], 'DELETE'), $mine->id, $b)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->shareDestroy($this->req($u, [], 'DELETE'), $theirs->id, $b)));
        $this->assertSame(0, FsShareLink::whereNotNull('revoked_at')->count());
    }

    // ── Wrong choices ──
    public function test_wrong_choices_are_refused_with_the_field_named_and_nothing_is_created(): void
    {
        $s = $this->study();
        $cases = [
            'expires_on' => ['expires_on' => '2026-12-01'],
            'sections'   => ['sections' => ['bogus']],
            'label'      => ['label' => str_repeat('x', 101)],
        ];
        foreach ($cases as $field => $body) {
            try {
                $this->controller()->shareStore($this->req($this->user(), $body), $s->id);
                $this->fail("{$field} must be refused");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field, $e->errors());
            }
        }
        $this->assertSame(0, FsShareLink::count());
    }

    public function test_the_company_and_the_creator_come_from_the_server_not_the_request(): void
    {
        $mine = $this->study(1);
        $this->controller(1)->shareStore($this->req($this->user(), ['company_id' => 2, 'created_by' => 8, 'study_id' => 999, 'mode' => 'frozen', 'token' => 'chosen']), $mine->id);
        $row = FsShareLink::first();
        $this->assertSame($mine->id, $row->study_id);
        $this->assertSame(7, $row->created_by);
        $this->assertSame('live', $row->mode);
        $this->assertNotSame('chosen', $row->token_hash);
    }
}
