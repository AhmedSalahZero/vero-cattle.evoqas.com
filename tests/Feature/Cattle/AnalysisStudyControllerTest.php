<?php

namespace Tests\Feature\Cattle;

// ══════════════════════════════════════════════════════════════════
//  AnalysisStudyControllerTest — Financial Studies endpoints (phase F0)
//   • who may do what (view / create / edit / delete financial_studies; admins always)
//   • the company comes from the server only; another company's study is never found
//   • the list, the open page, create, rename/status, plan bar, copy, delete
//   • documents: read, save with a version, refuse a stale save (409), refuse nonsense (422)
// ══════════════════════════════════════════════════════════════════

use App\Http\Controllers\AnalysisStudyController;
use App\Models\Company;
use App\Models\FsStudy;
use App\Services\FsStudyService;
use App\Services\ProductAccessService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class AnalysisStudyControllerTest extends TestCase
{
    use ApSqliteScaffold;

    private FsStudyService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsStudyService();
    }

    protected function tearDown(): void
    {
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

    /** @param string[] $perms e.g. ['view', 'edit'] */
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

    private function req(object $user, array $body = [], string $method = 'POST', array $query = []): Request
    {
        $r = Request::create('/analysis/studies', $method, $method === 'GET' ? $query + $body : $body);
        $r->query->add($query);
        $r->setUserResolver(fn () => $user);

        return $r;
    }

    private function props($inertia): array
    {
        $ref = new \ReflectionProperty($inertia, 'props');
        $ref->setAccessible(true);

        return $ref->getValue($inertia);
    }

    private function study(int $co = 1, string $name = 'Plan A'): FsStudy
    {
        return $this->svc->create($co, 7, ['name' => $name]);
    }

    private function code(callable $f): int
    {
        try {
            $f();
        } catch (HttpException $e) {
            return $e->getStatusCode();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return 404;     // the framework answers this exception with a 404 page
        }

        return 200;
    }

    // ── Permissions ──
    public function test_each_action_needs_its_own_permission(): void
    {
        $s = $this->study();
        $viewer = $this->user(['view']);
        $calls = [
            'store'     => fn () => $this->controller()->store($this->req($viewer, ['name' => 'X'])),
            'update'    => fn () => $this->controller()->update($this->req($viewer, ['status' => 'active'], 'PUT'), $s->id),
            'planBar'   => fn () => $this->controller()->planBar($this->req($viewer, ['scenario' => 'low'], 'PUT'), $s->id),
            'duplicate' => fn () => $this->controller()->duplicate($this->req($viewer), $s->id),
            'destroy'   => fn () => $this->controller()->destroy($this->req($viewer, [], 'DELETE'), $s->id),
            'docSave'   => fn () => $this->controller()->docSave($this->req($viewer, ['payload' => ['a' => 1]], 'PUT'), $s->id, 'plan'),
        ];
        foreach ($calls as $name => $call) {
            $this->assertSame(403, $this->code($call), $name);
        }
        $this->assertSame(1, FsStudy::count());
        $this->assertSame('draft', $s->fresh()->status);
    }

    public function test_a_user_with_no_permission_cannot_even_look(): void
    {
        $none = $this->user([]);
        $s = $this->study();
        $this->assertSame(403, $this->code(fn () => $this->controller()->index($this->req($none, [], 'GET'))));
        $this->assertSame(403, $this->code(fn () => $this->controller()->show($this->req($none, [], 'GET'), $s->id)));
        $this->assertSame(403, $this->code(fn () => $this->controller()->docShow($this->req($none, [], 'GET'), $s->id, 'plan')));
    }

    public function test_a_viewer_can_look_but_the_page_is_told_he_cannot_change(): void
    {
        $this->study();
        $p = $this->props($this->controller()->index($this->req($this->user(['view']), [], 'GET')));
        $this->assertSame(['create' => false, 'edit' => false, 'delete' => false], $p['can']);
    }

    public function test_create_without_edit_is_a_real_split_each_permission_opens_only_its_action(): void
    {
        $s = $this->study();
        $creator = $this->user(['view', 'create']);
        $this->controller()->duplicate($this->req($creator), $s->id);
        $this->assertSame(2, FsStudy::count());
        $this->assertSame(403, $this->code(fn () => $this->controller()->update($this->req($creator, ['status' => 'active'], 'PUT'), $s->id)));
        $this->assertSame(403, $this->code(fn () => $this->controller()->destroy($this->req($creator, [], 'DELETE'), $s->id)));
    }

    public function test_edit_does_not_include_delete(): void
    {
        $s = $this->study();
        $editor = $this->user(['view', 'edit']);
        $this->assertSame(403, $this->code(fn () => $this->controller()->destroy($this->req($editor, [], 'DELETE'), $s->id)));
        $this->assertSame(1, FsStudy::count());
        $deleter = $this->user(['view', 'delete']);
        $this->controller()->destroy($this->req($deleter, [], 'DELETE'), $s->id);
        $this->assertSame(0, FsStudy::count());
    }

    public function test_the_company_admin_and_the_super_admin_need_no_ticks(): void
    {
        foreach ([$this->user([], false, true), $this->user([], true, false)] as $u) {
            $this->assertSame(200, $this->code(fn () => $this->controller()->index($this->req($u, [], 'GET'))));
        }
        $this->controller()->store($this->req($this->user([], false, true), ['name' => 'By admin']));
        $this->assertSame(1, FsStudy::count());
    }

    public function test_the_module_name_is_financial_studies_not_analysis(): void
    {
        $analysisOnly = new class {
            public bool $is_super_admin = false;
            public function hasRole($r): bool { return false; }
            public function can($p): bool { return str_ends_with($p, ' analysis'); }
        };
        $this->assertSame(403, $this->code(fn () => $this->controller()->index($this->req($analysisOnly, [], 'GET'))));
    }

    // ── List and open ──
    public function test_the_list_holds_only_the_servers_company(): void
    {
        $this->study(1, 'Mine');
        $this->study(2, 'Theirs');
        $p = $this->props($this->controller(1)->index($this->req($this->user(), [], 'GET')));
        $this->assertSame(['Mine'], array_column($p['studies'], 'name'));
        $this->assertSame('Delta', $p['company']['name_en']);
        $this->assertSame([12, 18, 24, 36, 48, 60], $p['lengths']);
    }

    public function test_opening_a_study_gives_its_data_and_the_asked_step(): void
    {
        $s = $this->study();
        $p = $this->props($this->controller()->show($this->req($this->user(), [], 'GET', ['step' => 'exp']), $s->id));
        $this->assertSame('Plan A', $p['study']['name']);
        $this->assertSame('exp', $p['step']);
        $this->assertNotNull($s->fresh()->last_opened_at);
    }

    public function test_every_step_and_the_two_extra_pages_may_be_asked_for(): void
    {
        $s = $this->study();
        foreach (array_merge(AnalysisStudyController::STEPS, AnalysisStudyController::EXTRA) as $k) {
            $p = $this->props($this->controller()->show($this->req($this->user(), [], 'GET', ['step' => $k]), $s->id));
            $this->assertSame($k, $p['step']);
        }
        $this->assertCount(13, AnalysisStudyController::STEPS);
    }

    public function test_an_unknown_step_opens_the_first_one(): void
    {
        $s = $this->study();
        $p = $this->props($this->controller()->show($this->req($this->user(), [], 'GET', ['step' => 'nonsense']), $s->id));
        $this->assertSame('assump', $p['step']);
    }

    public function test_the_steps_are_in_the_order_the_business_asked_for(): void
    {
        $this->assertSame(['assump', 'buy', 'stock', 'feed', 'flow', 'price', 'sales', 'man', 'exp', 'cap', 'open', 'stm', 'sum'], AnalysisStudyController::STEPS);
    }

    public function test_another_companys_study_is_never_found(): void
    {
        $theirs = $this->study(2, 'Theirs');
        $u = $this->user();
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->show($this->req($u, [], 'GET'), $theirs->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->update($this->req($u, ['name' => 'Hacked'], 'PUT'), $theirs->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->planBar($this->req($u, ['scenario' => 'low'], 'PUT'), $theirs->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->duplicate($this->req($u), $theirs->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->destroy($this->req($u, [], 'DELETE'), $theirs->id)));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->docShow($this->req($u, [], 'GET'), $theirs->id, 'plan')));
        $this->assertSame(404, $this->code(fn () => $this->controller(1)->docSave($this->req($u, ['payload' => ['a' => 1]], 'PUT'), $theirs->id, 'plan')));
        $f = $theirs->fresh();
        $this->assertSame(['Theirs', 'base'], [$f->name, $f->scenario]);
        $this->assertSame(1, FsStudy::where('company_id', 2)->count());
    }

    // ── Create ──
    public function test_a_study_is_created_for_the_servers_company_whatever_the_request_says(): void
    {
        $r = $this->controller(1)->store($this->req($this->user(), ['name' => 'New', 'company_id' => 2, 'created_by' => 99, 'status' => 'archived']));
        $s = FsStudy::first();
        $this->assertSame([1, 7, 'draft'], [(int) $s->company_id, (int) $s->created_by, $s->status]);
        $this->assertStringContainsString('/analysis/studies/' . $s->id, $r->getTargetUrl());
    }

    public function test_create_takes_the_plan_bar_values(): void
    {
        $this->controller()->store($this->req($this->user(), ['name' => 'Long', 'start_ym' => '2027-04', 'months' => 48, 'scenario' => 'low', 'notes' => 'n']));
        $s = FsStudy::first();
        $this->assertSame(['2027-04', 48, 'low', 'n'], [$s->start_ym, $s->months, $s->scenario, $s->notes]);
    }

    public function test_create_with_an_empty_name_or_a_taken_name_is_refused(): void
    {
        $this->study(1, 'Taken');
        foreach (['', 'taken'] as $name) {
            try {
                $this->controller()->store($this->req($this->user(), ['name' => $name]));
                $this->fail('refused');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('name', $e->errors());
            }
        }
        $this->assertSame(1, FsStudy::count());
    }

    // ── Change, plan bar, copy, delete ──
    public function test_update_changes_name_notes_and_status_only(): void
    {
        $s = $this->study();
        $this->controller()->update($this->req($this->user(), ['name' => 'Renamed', 'notes' => 'x', 'status' => 'active', 'scenario' => 'high', 'company_id' => 2], 'PUT'), $s->id);
        $f = $s->fresh();
        $this->assertSame(['Renamed', 'x', 'active', 'base', 1], [$f->name, $f->notes, $f->status, $f->scenario, (int) $f->company_id]);
    }

    public function test_the_plan_bar_changes_the_study_and_its_stored_plan(): void
    {
        $s = $this->study();
        $this->svc->docSave($s, 'plan', ['scen' => 'base', 'start' => '2026-01', 'n' => 24], null);
        $this->controller()->planBar($this->req($this->user(), ['scenario' => 'high', 'start_ym' => '2026-09', 'months' => 36], 'PUT'), $s->id);
        $this->assertSame(['high', '2026-09', 36], [$s->fresh()->scenario, $s->fresh()->start_ym, $s->fresh()->months]);
        $this->assertSame('high', $this->svc->docGet($s, 'plan')['payload']['scen']);
    }

    public function test_a_wrong_plan_bar_is_refused(): void
    {
        $s = $this->study();
        $this->expectException(ValidationException::class);
        $this->controller()->planBar($this->req($this->user(), ['scenario' => 'high', 'months' => 5], 'PUT'), $s->id);
    }

    public function test_duplicate_makes_a_copy_in_the_same_company(): void
    {
        $s = $this->study();
        $this->svc->docSave($s, 'fin', ['infl' => 5], null);
        $this->controller()->duplicate($this->req($this->user()), $s->id);
        $copy = FsStudy::where('name', 'Plan A (copy)')->first();
        $this->assertSame(1, (int) $copy->company_id);
        $this->assertSame(['infl' => 5], $this->svc->docGet($copy, 'fin')['payload']);
    }

    public function test_destroy_deletes_the_study_and_its_documents(): void
    {
        $s = $this->study();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->controller()->destroy($this->req($this->user(), [], 'DELETE'), $s->id);
        $this->assertSame(0, FsStudy::count());
        $this->assertSame(0, \App\Models\FsStudyDoc::count());
    }

    // ── Documents ──
    public function test_a_document_that_was_never_saved_reads_as_version_zero(): void
    {
        $s = $this->study();
        $d = $this->controller()->docShow($this->req($this->user(['view']), [], 'GET'), $s->id, 'plan')->getData(true);
        $this->assertSame(['version' => 0, 'payload' => null], $d);
    }

    public function test_save_then_read_returns_the_same_document_with_its_version(): void
    {
        $s = $this->study();
        $payload = ['types' => [['name' => 'هولشتاين', 'w0' => 300.5]]];
        $saved = $this->controller()->docSave($this->req($this->user(), ['payload' => $payload, 'version' => 0], 'PUT'), $s->id, 'plan')->getData(true);
        $this->assertSame(['version' => 1], $saved);
        $read = $this->controller()->docShow($this->req($this->user(['view']), [], 'GET'), $s->id, 'plan')->getData(true);
        $this->assertSame(['version' => 1, 'payload' => $payload], $read);
    }

    public function test_a_stale_save_answers_409_with_the_current_version_and_keeps_the_data(): void
    {
        $s = $this->study();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->svc->docSave($s, 'plan', ['a' => 2], 1);
        $r = $this->controller()->docSave($this->req($this->user(), ['payload' => ['a' => 'old'], 'version' => 1], 'PUT'), $s->id, 'plan');
        $this->assertSame(409, $r->getStatusCode());
        $this->assertSame(2, $r->getData(true)['version']);
        $this->assertSame(['a' => 2], $this->svc->docGet($s, 'plan')['payload']);
    }

    public function test_a_missing_or_non_list_payload_answers_422(): void
    {
        $s = $this->study();
        foreach ([[], ['payload' => 'text'], ['payload' => null]] as $body) {
            $r = $this->controller()->docSave($this->req($this->user(), $body + ['version' => 0], 'PUT'), $s->id, 'plan');
            $this->assertSame(422, $r->getStatusCode());
        }
        $this->assertNull($this->svc->docGet($s, 'plan'));
    }

    public function test_an_unknown_document_is_not_found(): void
    {
        $s = $this->study();
        $this->assertSame(404, $this->code(fn () => $this->controller()->docShow($this->req($this->user(), [], 'GET'), $s->id, 'secrets')));
    }
}
