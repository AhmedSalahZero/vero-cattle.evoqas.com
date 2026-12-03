<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsStudyServiceTest — Financial Studies, phase F0 (storage of studies)
//
//  One-line business questions:
//   1  Does a company see only its own studies, and never another company's?
//   2  Are names kept clean and unique, in any language, upper or lower case?
//   3  Is a study created with sane defaults, and refused with a wrong scenario / month / length?
//   4  Does changing the plan bar change the stored plan document too, so they never differ?
//   5  Does a copy carry every input, get a free name, and stay independent of the original?
//   6  Is an input document stored exactly as sent (Arabic, decimals, nested lists)?
//   7  Is a save based on an old version refused, leaving what is stored untouched?
//   8  Does the plan document keep the study's own columns in step?
//   9  Does deleting a study delete its documents and nothing else?
// ══════════════════════════════════════════════════════════════════

use App\Exceptions\FsStaleVersionException;
use App\Models\FsStudy;
use App\Models\FsStudyDoc;
use App\Services\FsStudyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class FsStudyServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private FsStudyService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsStudyService();
    }

    private function make(int $co = 1, string $name = 'Plan A', array $more = []): FsStudy
    {
        return $this->svc->create($co, 7, ['name' => $name] + $more);
    }

    private function errorsOf(callable $f): array
    {
        try {
            $f();
        } catch (ValidationException $e) {
            return $e->errors();
        }
        $this->fail('Expected a validation error.');
    }

    // ── 1. Company scoping ──
    public function test_a_company_sees_only_its_own_studies(): void
    {
        $this->make(1, 'One');
        $this->make(2, 'Two');
        $this->assertSame(['One'], array_column($this->svc->list(1), 'name'));
        $this->assertSame(['Two'], array_column($this->svc->list(2), 'name'));
        $this->assertSame([], $this->svc->list(3));
    }

    public function test_a_study_of_another_company_is_not_found(): void
    {
        $other = $this->make(2, 'Theirs');
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->svc->find(1, $other->id);
    }

    public function test_the_own_study_is_found(): void
    {
        $s = $this->make(1);
        $this->assertSame($s->id, $this->svc->find(1, $s->id)->id);
    }

    public function test_the_list_marks_which_input_documents_exist(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['v' => 1], null);
        $row = $this->svc->list(1)[0];
        $this->assertSame(['plan' => true, 'fin' => false, 'var' => false], $row['docs']);
    }

    public function test_the_newest_change_is_listed_first(): void
    {
        $a = $this->make(1, 'Old');
        $b = $this->make(1, 'New');
        DB::table('fs_studies')->where('id', $a->id)->update(['updated_at' => '2026-01-01 00:00:00']);
        DB::table('fs_studies')->where('id', $b->id)->update(['updated_at' => '2026-02-01 00:00:00']);
        $this->assertSame(['New', 'Old'], array_column($this->svc->list(1), 'name'));
    }

    // ── 2. Names ──
    public function test_a_name_is_trimmed_and_inner_spaces_collapse(): void
    {
        $this->assertSame('Beef plan 2026', $this->make(1, "  Beef \t plan   2026 ")->name);
    }

    public function test_an_empty_name_is_refused(): void
    {
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->make(1, '   ')));
    }

    public function test_a_name_over_150_characters_is_refused_and_150_is_allowed(): void
    {
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->make(1, str_repeat('x', 151))));
        $this->assertSame(150, mb_strlen($this->make(1, str_repeat('y', 150))->name));
    }

    public function test_a_name_is_unique_inside_the_company_ignoring_case(): void
    {
        $this->make(1, 'Plan A');
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->make(1, 'plan a')));
    }

    public function test_the_name_check_ignores_case_in_both_directions(): void
    {
        $this->make(1, 'plan a');
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->make(1, 'PLAN A')));
    }

    public function test_the_same_name_is_allowed_in_another_company(): void
    {
        $this->make(1, 'Plan A');
        $this->assertSame('Plan A', $this->make(2, 'Plan A')->name);
    }

    public function test_arabic_names_work_and_are_unique_too(): void
    {
        $this->make(1, 'دراسة التسمين ٢٠٢٦');
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->make(1, 'دراسة التسمين ٢٠٢٦')));
        $this->assertSame('دراسة التسمين ٢٠٢٦', $this->svc->list(1)[0]['name']);
    }

    public function test_renaming_to_its_own_name_is_fine_and_to_another_study_is_not(): void
    {
        $a = $this->make(1, 'A');
        $this->make(1, 'B');
        $this->assertSame('A', $this->svc->updateMeta($a, ['name' => 'A'])->name);
        $this->assertArrayHasKey('name', $this->errorsOf(fn () => $this->svc->updateMeta($a, ['name' => 'b'])));
    }

    // ── 3. Create defaults and refusals ──
    public function test_a_new_study_is_a_draft_with_24_months_base_scenario_starting_next_month(): void
    {
        \Carbon\Carbon::setTestNow('2026-12-15');
        $s = $this->make();
        $this->assertSame(['draft', 24, 'base', '2027-01', 7], [$s->status, $s->months, $s->scenario, $s->start_ym, $s->created_by]);
        \Carbon\Carbon::setTestNow();
    }

    public function test_the_end_month_is_the_start_plus_length_minus_one(): void
    {
        $this->assertSame('2027-12', $this->svc->format($this->make(1, 'A', ['start_ym' => '2026-01', 'months' => 24]))['end_ym']);
        $this->assertSame('2026-12', $this->svc->format($this->make(1, 'B', ['start_ym' => '2026-01', 'months' => 12]))['end_ym']);
        $this->assertSame('2031-01', $this->svc->format($this->make(1, 'C', ['start_ym' => '2026-02', 'months' => 60]))['end_ym']);
    }

    public function test_a_wrong_scenario_month_or_length_is_refused(): void
    {
        $this->assertArrayHasKey('scenario', $this->errorsOf(fn () => $this->make(1, 'X', ['scenario' => 'huge'])));
        $this->assertArrayHasKey('start_ym', $this->errorsOf(fn () => $this->make(1, 'X', ['start_ym' => '2026-13'])));
        $this->assertArrayHasKey('start_ym', $this->errorsOf(fn () => $this->make(1, 'X', ['start_ym' => '2026-1'])));
        $this->assertArrayHasKey('months', $this->errorsOf(fn () => $this->make(1, 'X', ['months' => 30])));
        $this->assertSame([], FsStudy::all()->all());
    }

    public function test_every_allowed_length_is_accepted(): void
    {
        foreach ([12, 18, 24, 36, 48, 60] as $n) {
            $this->assertSame($n, $this->make(1, "L$n", ['months' => $n])->months);
        }
    }

    public function test_notes_are_optional_blank_means_none_and_2000_is_the_limit(): void
    {
        $this->assertNull($this->make(1, 'N1', ['notes' => '  '])->notes);
        $this->assertSame('hello', $this->make(1, 'N2', ['notes' => ' hello '])->notes);
        $this->assertArrayHasKey('notes', $this->errorsOf(fn () => $this->make(1, 'N3', ['notes' => str_repeat('n', 2001)])));
    }

    public function test_status_changes_to_a_known_value_only(): void
    {
        $s = $this->make();
        $this->assertSame('archived', $this->svc->updateMeta($s, ['status' => 'archived'])->status);
        $this->assertArrayHasKey('status', $this->errorsOf(fn () => $this->svc->updateMeta($s, ['status' => 'gone'])));
        $this->assertSame('archived', $s->fresh()->status);
    }

    public function test_updating_only_the_status_leaves_name_and_notes_alone(): void
    {
        $s = $this->make(1, 'Keep', ['notes' => 'n']);
        $this->svc->updateMeta($s, ['status' => 'active']);
        $f = $s->fresh();
        $this->assertSame(['Keep', 'n', 'active'], [$f->name, $f->notes, $f->status]);
    }

    // ── 4. Plan bar ──
    public function test_the_plan_bar_changes_the_columns(): void
    {
        $s = $this->make();
        $this->svc->updatePlanBar($s, ['scenario' => 'high', 'start_ym' => '2027-03', 'months' => 36]);
        $f = $s->fresh();
        $this->assertSame(['high', '2027-03', 36], [$f->scenario, $f->start_ym, $f->months]);
    }

    public function test_the_plan_bar_changes_one_setting_and_keeps_the_others(): void
    {
        $s = $this->make(1, 'A', ['start_ym' => '2026-05', 'months' => 18, 'scenario' => 'low']);
        $this->svc->updatePlanBar($s, ['scenario' => 'base']);
        $f = $s->fresh();
        $this->assertSame(['base', '2026-05', 18], [$f->scenario, $f->start_ym, $f->months]);
    }

    public function test_the_plan_bar_also_patches_the_stored_plan_and_raises_its_version(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['v' => 1, 'scen' => 'base', 'start' => '2026-01', 'n' => 24, 'capacity' => 500, 'types' => [['name' => 'Baladi']]], null);
        $this->svc->updatePlanBar($s, ['scenario' => 'low', 'start_ym' => '2026-06', 'months' => 12], 7);
        $doc = $this->svc->docGet($s, 'plan');
        $this->assertSame(2, $doc['version']);
        $this->assertSame(['low', '2026-06', 12], [$doc['payload']['scen'], $doc['payload']['start'], $doc['payload']['n']]);
        $this->assertSame(500, $doc['payload']['capacity']);                       // everything else is untouched
        $this->assertSame('Baladi', $doc['payload']['types'][0]['name']);
        // F1: the new months get their head cells (the plan stays complete for its months)
        $this->assertSame(['2026-06', '2027-05'], [array_key_first($doc['payload']['types'][0]['buys']['head']), array_key_last($doc['payload']['types'][0]['buys']['head'])]);
    }

    public function test_a_wrong_plan_bar_changes_nothing(): void
    {
        $s = $this->make(1, 'A', ['scenario' => 'low']);
        $this->svc->docSave($s, 'plan', ['scen' => 'low'], null);
        $this->errorsOf(fn () => $this->svc->updatePlanBar($s, ['scenario' => 'high', 'months' => 7]));
        $this->assertSame('low', $s->fresh()->scenario);
        $this->assertSame('low', $this->svc->docGet($s, 'plan')['payload']['scen']);
        $this->assertSame(1, $this->svc->docGet($s, 'plan')['version']);
    }

    public function test_the_plan_bar_without_a_stored_plan_still_works(): void
    {
        $s = $this->make();
        $this->svc->updatePlanBar($s, ['scenario' => 'high']);
        $this->assertNull($this->svc->docGet($s, 'plan'));
        $this->assertSame('high', $s->fresh()->scenario);
    }

    // ── 5. Copy ──
    public function test_a_copy_has_the_same_inputs_a_free_name_and_is_a_draft(): void
    {
        $s = $this->make(1, 'Base plan', ['months' => 36, 'scenario' => 'high', 'notes' => 'for the bank']);
        $this->svc->updateMeta($s, ['status' => 'active']);
        $this->svc->docSave($s, 'plan', ['capacity' => 800], null);
        $this->svc->docSave($s, 'fin', ['v' => 2, 'infl' => 7.5], null);

        $c = $this->svc->duplicate($s, 8);
        $this->assertSame('Base plan (copy)', $c->name);
        $this->assertSame(['draft', 36, 'high', 'for the bank', 8], [$c->status, $c->months, $c->scenario, $c->notes, $c->created_by]);
        $this->assertSame(['capacity' => 800], $this->svc->docGet($c, 'plan')['payload']);
        $this->assertSame(7.5, $this->svc->docGet($c, 'fin')['payload']['infl']);
        $this->assertSame(1, $this->svc->docGet($c, 'plan')['version']);
        $this->assertNull($this->svc->docGet($c, 'var'));
    }

    public function test_a_copy_starts_at_version_1_whatever_the_original_reached(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->svc->docSave($s, 'plan', ['a' => 2], 1);
        $this->svc->docSave($s, 'plan', ['a' => 3], 2);
        $c = $this->svc->duplicate($s, 7);
        $this->assertSame(1, $this->svc->docGet($c, 'plan')['version']);
        $this->assertSame(3, $this->svc->docGet($s, 'plan')['version']);
    }

    public function test_copy_names_count_up(): void
    {
        $s = $this->make(1, 'P');
        $this->assertSame('P (copy)', $this->svc->duplicate($s, 7)->name);
        $this->assertSame('P (copy 2)', $this->svc->duplicate($s, 7)->name);
        $this->assertSame('P (copy 3)', $this->svc->duplicate($s, 7)->name);
    }

    public function test_a_copy_of_a_long_name_still_fits_150_characters(): void
    {
        $s = $this->make(1, str_repeat('z', 150));
        $this->assertLessThanOrEqual(150, mb_strlen($this->svc->duplicate($s, 7)->name));
    }

    public function test_changing_a_copy_never_changes_the_original(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['capacity' => 100], null);
        $c = $this->svc->duplicate($s, 7);
        $this->svc->docSave($c, 'plan', ['capacity' => 999], 1);
        $this->assertSame(['capacity' => 100], $this->svc->docGet($s, 'plan')['payload']);
    }

    // ── 6. Documents stored exactly ──
    public function test_a_document_comes_back_exactly_as_sent(): void
    {
        $payload = [
            'v' => 1, 'start' => '2026-01', 'n' => 24, 'capacity' => 0, 'custDays' => 30,
            'growth' => ['sell' => 0.0, 'buy' => 4.5, 'feed' => -1.25],
            'types' => [['name' => 'هولشتاين', 'active' => true, 'w0' => 300, 'phases' => [['m' => 3, 'adg' => 1.3, 'ration' => ['f1' => 7.5]]], 'buys' => ['head' => ['2026-01' => 10], 'w' => []]]],
            'feed' => ['nid' => 2, 'items' => [['id' => 'f1', 'name' => 'Mixed feed', 'prices' => ['2026-01' => 8000]]]],
            'basis' => ['100 head in the history.', 'Mortality 2.5% — default.'],
        ];
        $s = $this->make();
        $this->svc->docSave($s, 'plan', $payload, null);
        $this->assertSame($payload, $this->svc->docGet($s, 'plan')['payload']);
    }

    public function test_arabic_text_is_stored_readable_not_escaped(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'var', ['notes' => ['2026-01' => 'اجتماع الإدارة']], null);
        $this->assertStringContainsString('اجتماع الإدارة', DB::table('fs_study_docs')->value('payload'));
    }

    public function test_a_decimal_without_fraction_keeps_its_decimal_point(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'fin', ['tax' => ['rate' => 22.0]], null);
        $this->assertStringContainsString('22.0', DB::table('fs_study_docs')->value('payload'));
    }

    public function test_the_three_documents_are_kept_apart(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->svc->docSave($s, 'fin', ['b' => 2], null);
        $this->svc->docSave($s, 'var', ['c' => 3], null);
        $this->assertSame(['a' => 1], $this->svc->docGet($s, 'plan')['payload']);
        $this->assertSame(['b' => 2], $this->svc->docGet($s, 'fin')['payload']);
        $this->assertSame(['c' => 3], $this->svc->docGet($s, 'var')['payload']);
    }

    public function test_two_studies_never_share_a_document(): void
    {
        $a = $this->make(1, 'A');
        $b = $this->make(1, 'B');
        $this->svc->docSave($a, 'plan', ['x' => 'a'], null);
        $this->svc->docSave($b, 'plan', ['x' => 'b'], null);
        $this->assertSame('a', $this->svc->docGet($a, 'plan')['payload']['x']);
        $this->assertSame('b', $this->svc->docGet($b, 'plan')['payload']['x']);
    }

    public function test_an_unknown_document_name_is_not_found(): void
    {
        $s = $this->make();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        $this->svc->docSave($s, 'other', ['a' => 1], null);
    }

    public function test_a_document_over_the_size_limit_is_refused(): void
    {
        $s = $this->make();
        $err = $this->errorsOf(fn () => $this->svc->docSave($s, 'plan', ['x' => str_repeat('a', FsStudyService::MAX_DOC_BYTES)], null));
        $this->assertArrayHasKey('payload', $err);
        $this->assertNull($this->svc->docGet($s, 'plan'));
    }

    // ── 7. Version check ──
    public function test_the_first_save_makes_version_1_and_each_save_adds_one(): void
    {
        $s = $this->make();
        $this->assertSame(1, $this->svc->docSave($s, 'plan', ['a' => 1], null));
        $this->assertSame(2, $this->svc->docSave($s, 'plan', ['a' => 2], 1));
        $this->assertSame(3, $this->svc->docSave($s, 'plan', ['a' => 3], 2));
        $this->assertSame(['a' => 3], $this->svc->docGet($s, 'plan')['payload']);
    }

    public function test_a_page_that_knows_nothing_may_send_zero_or_null_for_a_new_document(): void
    {
        $s = $this->make();
        $this->assertSame(1, $this->svc->docSave($s, 'fin', ['a' => 1], 0));
        $this->assertSame(1, $this->svc->docSave($s, 'var', ['a' => 1], null));
    }

    public function test_a_stale_save_is_refused_and_the_newer_data_survives(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->svc->docSave($s, 'plan', ['a' => 'other tab'], 1);        // version 2 saved elsewhere
        try {
            $this->svc->docSave($s, 'plan', ['a' => 'old page'], 1);
            $this->fail('A stale save must be refused.');
        } catch (FsStaleVersionException $e) {
            $this->assertSame(2, $e->currentVersion);
        }
        $this->assertSame(['a' => 'other tab'], $this->svc->docGet($s, 'plan')['payload']);
        $this->assertSame(2, $this->svc->docGet($s, 'plan')['version']);
    }

    public function test_saving_without_a_version_over_an_existing_document_is_refused(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->expectException(FsStaleVersionException::class);
        $this->svc->docSave($s, 'plan', ['a' => 2], null);
    }

    public function test_claiming_a_version_for_a_document_that_does_not_exist_is_refused(): void
    {
        $s = $this->make();
        $this->expectException(FsStaleVersionException::class);
        $this->svc->docSave($s, 'plan', ['a' => 1], 3);
    }

    public function test_a_save_from_the_future_is_refused_too(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['a' => 1], null);
        $this->expectException(FsStaleVersionException::class);
        $this->svc->docSave($s, 'plan', ['a' => 2], 5);
    }

    // ── 8. Plan document keeps the columns in step ──
    public function test_saving_the_plan_document_moves_the_study_columns(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['scen' => 'high', 'start' => '2027-02', 'n' => 48], null);
        $f = $s->fresh();
        $this->assertSame(['high', '2027-02', 48], [$f->scenario, $f->start_ym, $f->months]);
    }

    public function test_an_older_plan_with_an_odd_length_is_kept_as_it_is_and_the_column_follows(): void
    {
        $s = $this->make();
        $this->svc->docSave($s, 'plan', ['n' => 30], null);
        $this->assertSame(30, $s->fresh()->months);
    }

    public function test_nonsense_in_the_plan_bar_fields_never_reaches_the_columns(): void
    {
        $s = $this->make(1, 'A', ['scenario' => 'low', 'start_ym' => '2026-03', 'months' => 18]);
        $this->svc->docSave($s, 'plan', ['scen' => 'wild', 'start' => '03/2026', 'n' => 0], null);
        $f = $s->fresh();
        $this->assertSame(['low', '2026-03', 18], [$f->scenario, $f->start_ym, $f->months]);
        $this->assertSame('wild', $this->svc->docGet($s, 'plan')['payload']['scen']);     // the document itself is kept as sent
    }

    public function test_saving_the_fin_or_var_document_does_not_touch_the_columns(): void
    {
        $s = $this->make(1, 'A', ['scenario' => 'low']);
        $this->svc->docSave($s, 'fin', ['scen' => 'high', 'n' => 60], null);
        $this->assertSame(['low', 24], [$s->fresh()->scenario, $s->fresh()->months]);
    }

    public function test_a_save_marks_the_study_as_changed(): void
    {
        $s = $this->make();
        DB::table('fs_studies')->where('id', $s->id)->update(['updated_at' => '2020-01-01 00:00:00']);
        $this->svc->docSave($s, 'var', ['a' => 1], null);
        $this->assertGreaterThan('2021-01-01', (string) DB::table('fs_studies')->value('updated_at'));
    }

    // ── 9. Delete ──
    public function test_deleting_a_study_removes_its_documents_only(): void
    {
        $a = $this->make(1, 'A');
        $b = $this->make(1, 'B');
        $this->svc->docSave($a, 'plan', ['a' => 1], null);
        $this->svc->docSave($b, 'plan', ['b' => 1], null);
        $this->svc->delete($a);
        $this->assertSame(1, FsStudy::count());
        $this->assertSame(1, FsStudyDoc::count());
        $this->assertSame(['b' => 1], $this->svc->docGet($b, 'plan')['payload']);
    }

    public function test_deleting_a_company_deletes_its_studies_and_documents(): void
    {
        $a = $this->make(3, 'A');
        $this->svc->docSave($a, 'plan', ['a' => 1], null);
        $this->make(1, 'Kept');
        DB::table('companies')->where('id', 3)->delete();
        $this->assertSame(['Kept'], FsStudy::pluck('name')->all());
        $this->assertSame(0, FsStudyDoc::count());
    }

    public function test_opening_a_study_records_the_time(): void
    {
        $s = $this->make();
        $this->assertNull($s->fresh()->last_opened_at);
        $this->svc->touchOpened($s);
        $this->assertNotNull($s->fresh()->last_opened_at);
    }
}
