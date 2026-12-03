<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsShareServiceTest — the life of a share link (phase F8, methodology #69)
//   • create: a long random token, only its hash is stored, the owner can read it back, default 30 days, sections default
//   • the expiry day: today is allowed, the past is not, nothing beyond the maximum, impossible dates refused
//   • status: active until the end of the last day, then expired; deleted by the owner
//   • resolve: ONE answer (null) for unknown, expired, deleted and orphaned tokens
//   • views are counted, the 50-link limit counts only active links, deleting a study deletes its links
// ══════════════════════════════════════════════════════════════════

use App\Models\FsShareLink;
use App\Models\FsStudy;
use App\Services\FsShareService;
use App\Services\FsStudyService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class FsShareServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private FsShareService $svc;
    private FsStudyService $studies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        Carbon::setTestNow('2026-12-02 10:00:00');
        config(['fs.share_max_days' => 365]);
        $this->svc     = new FsShareService();
        $this->studies = new FsStudyService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function study(string $name = 'Plan A', int $company = 1): FsStudy
    {
        return $this->studies->create($company, 7, ['name' => $name]);
    }

    private function make(FsStudy $s, array $in = []): array
    {
        return $this->svc->create($s, 7, $in);
    }

    // ── Creating ──────────────────────────────────────────────────

    public function test_the_token_is_long_random_and_never_the_same_twice(): void
    {
        $s = $this->study();
        $tokens = [];
        for ($i = 0; $i < 20; $i++) {
            $t = $this->make($s)['token'];
            $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{48}$/', $t);
            $tokens[] = $t;
        }
        $this->assertCount(20, array_unique($tokens));
    }

    public function test_only_the_hash_is_stored_and_the_owner_can_read_the_token_back(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        $row = FsShareLink::first();
        $this->assertSame(hash('sha256', $made['token']), $row->token_hash);
        $this->assertStringNotContainsString($made['token'], json_encode(DB::table('fs_share_links')->first()));
        $this->assertSame($made['token'], Crypt::decryptString($row->token_enc));
        // listing again later still gives the address
        $this->assertSame($made['link']['url'], $this->svc->list($s)[0]['url']);
        $this->assertStringContainsString($made['token'], $made['link']['url']);
    }

    public function test_the_hash_and_the_encrypted_copy_never_leave_through_the_model(): void
    {
        $this->make($this->study());
        $arr = FsShareLink::first()->toArray();
        $this->assertArrayNotHasKey('token_hash', $arr);
        $this->assertArrayNotHasKey('token_enc', $arr);
    }

    public function test_a_link_with_no_choices_lasts_30_days_shows_forecast_and_planning_and_cannot_print(): void
    {
        $made = $this->make($this->study());
        $l = $made['link'];
        $this->assertSame('2027-01-01', $l['expires_on']);   // 2 Dec + 30 days
        $this->assertSame(['fc', 'fp'], $l['sections']);
        $this->assertFalse($l['allow_print']);
        $this->assertSame('live', $l['mode']);
        $this->assertSame('active', $l['status']);
        $this->assertSame(0, $l['view_count']);
        $this->assertSame('2027-01-01 23:59:59', FsShareLink::first()->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_the_label_is_tidied_and_limited(): void
    {
        $s = $this->study();
        $this->assertSame('Bank Misr', $this->make($s, ['label' => "  Bank   Misr \n"])['link']['label']);
        $this->assertNull($this->make($s, ['label' => '   '])['link']['label']);
        $this->assertSame(100, mb_strlen($this->make($s, ['label' => str_repeat('م', 100)])['link']['label']));
        $this->expectException(ValidationException::class);
        $this->make($s, ['label' => str_repeat('x', 101)]);
    }

    public function test_variance_and_print_are_off_unless_the_owner_ticks_them(): void
    {
        $s = $this->study();
        $l = $this->make($s, ['sections' => ['fc', 'fp', 'var'], 'allow_print' => true])['link'];
        $this->assertSame(['fc', 'fp', 'var'], $l['sections']);
        $this->assertTrue($l['allow_print']);
        $this->assertFalse($this->make($s, ['allow_print' => 'false'])['link']['allow_print']);
        $this->assertTrue($this->make($s, ['allow_print' => '1'])['link']['allow_print']);
    }

    public function test_sections_are_cleaned_ordered_and_at_least_one_is_needed(): void
    {
        $s = $this->study();
        $this->assertSame(['fc', 'var'], $this->make($s, ['sections' => ['var', 'bogus', 'fc', 'fc']])['link']['sections']);
        $this->assertSame(['fp'], $this->make($s, ['sections' => 'fp'])['link']['sections']);
        foreach ([[], ['bogus'], ['']] as $bad) {
            try {
                $this->make($s, ['sections' => $bad]);
                $this->fail('no section must be refused');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('sections', $e->errors());
            }
        }
    }

    // ── The expiry day ────────────────────────────────────────────

    public function test_today_is_allowed_and_lasts_to_the_end_of_today(): void
    {
        $l = $this->make($this->study(), ['expires_on' => '2026-12-02'])['link'];
        $this->assertSame('active', $l['status']);
        $this->assertSame('2026-12-02 23:59:59', FsShareLink::first()->expires_at->format('Y-m-d H:i:s'));
    }

    public function test_a_day_in_the_past_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        $this->make($this->study(), ['expires_on' => '2026-12-01']);
    }

    public function test_the_maximum_is_inclusive_and_one_day_more_is_refused(): void
    {
        config(['fs.share_max_days' => 10]);
        $s = $this->study();
        $this->assertSame('2026-12-12', $this->make($s, ['expires_on' => '2026-12-12'])['link']['expires_on']);
        try {
            $this->make($s, ['expires_on' => '2026-12-13']);
            $this->fail('beyond the maximum must be refused');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('10 days', $e->errors()['expires_on'][0]);
        }
    }

    public function test_the_maximum_comes_from_the_setting(): void
    {
        $this->assertSame(365, $this->svc->maxDays());
        config(['fs.share_max_days' => 90]);
        $this->assertSame(90, $this->svc->maxDays());
        config(['fs.share_max_days' => 0]);
        $this->assertSame(1, $this->svc->maxDays());   // never zero or negative
    }

    public function test_not_a_real_date_is_refused(): void
    {
        $s = $this->study();
        foreach (['2026-02-30', '2027-13-01', '12/02/2027', 'tomorrow', '2027-1-5', ['2027-01-01']] as $bad) {
            try {
                $this->make($s, ['expires_on' => $bad]);
                $this->fail('refused: ' . json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('expires_on', $e->errors());
            }
        }
    }

    // ── Status ────────────────────────────────────────────────────

    public function test_a_link_is_active_to_the_last_second_of_its_day_then_expired(): void
    {
        $s = $this->study();
        $this->make($s, ['expires_on' => '2026-12-05']);
        Carbon::setTestNow('2026-12-05 23:59:59');
        $this->assertSame('active', $this->svc->list($s)[0]['status']);
        Carbon::setTestNow('2026-12-06 00:00:00');
        $this->assertSame('expired', $this->svc->list($s)[0]['status']);
    }

    public function test_an_expired_or_deleted_link_no_longer_hands_out_its_address(): void
    {
        $s = $this->study();
        $a = $this->make($s, ['expires_on' => '2026-12-03']);
        $b = $this->make($s);
        $this->svc->revoke($s, $b['link']['id']);
        Carbon::setTestNow('2026-12-10');
        $rows = collect($this->svc->list($s))->keyBy('id');
        $this->assertSame('expired', $rows[$a['link']['id']]['status']);
        $this->assertNull($rows[$a['link']['id']]['url']);
        $this->assertSame('deleted', $rows[$b['link']['id']]['status']);
        $this->assertNull($rows[$b['link']['id']]['url']);
    }

    public function test_the_list_is_newest_first_and_only_this_studys(): void
    {
        $s1 = $this->study('One');
        $s2 = $this->study('Two');
        $a = $this->make($s1)['link']['id'];
        $this->make($s2);
        $b = $this->make($s1)['link']['id'];
        $this->assertSame([$b, $a], array_column($this->svc->list($s1), 'id'));
        $this->assertCount(1, $this->svc->list($s2));
    }

    public function test_a_changed_application_key_leaves_the_link_without_an_address_but_does_not_crash(): void
    {
        $s = $this->study();
        $this->make($s);
        FsShareLink::query()->update(['token_enc' => 'not-a-valid-payload']);
        $this->assertNull($this->svc->list($s)[0]['url']);
    }

    // ── Deleting ──────────────────────────────────────────────────

    public function test_deleting_a_link_stops_it_at_once_and_keeps_its_record(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        $this->assertNotNull($this->svc->resolve($made['token']));
        $this->svc->revoke($s, $made['link']['id']);
        $this->assertNull($this->svc->resolve($made['token']));
        $row = FsShareLink::first();
        $this->assertNotNull($row->revoked_at);
        $this->assertSame('deleted', $this->svc->status($row));
    }

    public function test_deleting_twice_changes_nothing_the_second_time(): void
    {
        $s = $this->study();
        $id = $this->make($s)['link']['id'];
        $this->svc->revoke($s, $id);
        $first = FsShareLink::first()->revoked_at->toDateTimeString();
        Carbon::setTestNow('2026-12-03 09:00:00');
        $this->svc->revoke($s, $id);
        $this->assertSame($first, FsShareLink::first()->revoked_at->toDateTimeString());
    }

    public function test_a_link_of_another_study_cannot_be_deleted_through_this_one(): void
    {
        $s1 = $this->study('One');
        $s2 = $this->study('Two');
        $other = $this->make($s2);
        try {
            $this->svc->revoke($s1, $other['link']['id']);
            $this->fail('another study\'s link must not be found');
        } catch (ModelNotFoundException $e) {
            $this->assertNotNull($this->svc->resolve($other['token']));
        }
    }

    // ── Resolving: one answer for every failure ───────────────────

    public function test_a_good_token_opens_its_link_and_study(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        $link = $this->svc->resolve($made['token']);
        $this->assertSame($made['link']['id'], $link->id);
        $this->assertSame($s->id, $link->study->id);
    }

    public function test_unknown_expired_deleted_empty_and_oversized_tokens_all_give_null(): void
    {
        $s = $this->study();
        $good = $this->make($s);
        $gone = $this->make($s);
        $this->svc->revoke($s, $gone['link']['id']);
        $old = $this->make($s, ['expires_on' => '2026-12-02']);
        Carbon::setTestNow('2026-12-03 00:00:01');

        $this->assertNotNull($this->svc->resolve($good['token']));
        foreach ([$gone['token'], $old['token'], str_repeat('a', 48), 'x', '', null, str_repeat('a', 201), $good['token'] . 'x', strtolower($good['token']) === $good['token'] ? strtoupper($good['token']) : strtolower($good['token'])] as $bad) {
            $this->assertNull($this->svc->resolve($bad), 'must be null: ' . json_encode($bad));
        }
    }

    public function test_a_link_whose_study_was_deleted_gives_null_and_the_row_is_gone(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        $this->studies->delete($s);
        $this->assertNull($this->svc->resolve($made['token']));
        $this->assertSame(0, FsShareLink::count());
    }

    public function test_an_orphan_row_without_its_study_still_gives_null(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        DB::statement('PRAGMA foreign_keys = OFF');
        DB::table('fs_studies')->where('id', $s->id)->delete();
        DB::statement('PRAGMA foreign_keys = ON');
        $this->assertSame(1, FsShareLink::count());
        $this->assertNull($this->svc->resolve($made['token']));
    }

    // ── Views, the limit, access ──────────────────────────────────

    public function test_every_open_is_counted_with_its_time(): void
    {
        $s = $this->study();
        $made = $this->make($s);
        $link = $this->svc->resolve($made['token']);
        $this->svc->recordView($link);
        Carbon::setTestNow('2026-12-03 08:30:00');
        $this->svc->recordView($this->svc->resolve($made['token']));
        $row = FsShareLink::first();
        $this->assertSame(2, $row->view_count);
        $this->assertSame('2026-12-03 08:30:00', $row->last_viewed_at->format('Y-m-d H:i:s'));
        $this->assertSame(2, $this->svc->list($s)[0]['view_count']);
    }

    public function test_a_link_that_was_never_opened_has_no_views_and_no_last_time(): void
    {
        $s = $this->study();
        $this->make($s);
        $l = $this->svc->list($s)[0];
        $this->assertSame(0, $l['view_count']);
        $this->assertNull($l['last_viewed_at']);
    }

    public function test_a_study_holds_at_most_fifty_active_links_and_expired_or_deleted_ones_do_not_count(): void
    {
        $s = $this->study();
        for ($i = 0; $i < 49; $i++) {
            $this->make($s);
        }
        $x = $this->make($s);        // the 50th
        try {
            $this->make($s);
            $this->fail('the 51st active link must be refused');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('label', $e->errors());
        }
        $this->svc->revoke($s, $x['link']['id']);
        $this->make($s);             // a deleted one frees a place
        $this->assertSame(50, FsShareLink::whereNull('revoked_at')->count());

        $other = $this->study('Other');
        $this->make($other);         // the limit is per study
        $this->assertSame(1, FsShareLink::where('study_id', $other->id)->count());
    }

    public function test_expired_links_free_their_place_too(): void
    {
        $s = $this->study();
        for ($i = 0; $i < 50; $i++) {
            $this->make($s, ['expires_on' => '2026-12-03']);
        }
        Carbon::setTestNow('2026-12-04 08:00:00');
        $this->assertSame('active', $this->make($s)['link']['status']);   // the 50 old ones have run out: room again
    }

    public function test_the_mode_cannot_be_chosen_by_the_caller_every_link_is_live(): void
    {
        $l = $this->make($this->study(), ['mode' => 'frozen', 'version_id' => 5])['link'];
        $this->assertSame('live', $l['mode']);
        $this->assertNull(FsShareLink::first()->version_id);
    }

    public function test_the_section_check_follows_the_links_sections(): void
    {
        $s = $this->study();
        $link = $this->svc->resolve($this->make($s, ['sections' => ['fc', 'var']])['token']);
        $this->assertTrue($this->svc->allows($link, 'fc'));
        $this->assertFalse($this->svc->allows($link, 'fp'));
        $this->assertTrue($this->svc->allows($link, 'var'));
        $this->assertFalse($this->svc->allows($link, 'anything'));
    }

    public function test_deleting_a_study_deletes_all_its_links_and_only_its_own(): void
    {
        $s1 = $this->study('One');
        $s2 = $this->study('Two');
        $this->make($s1);
        $this->make($s1);
        $keep = $this->make($s2);
        $this->studies->delete($s1);
        $this->assertSame(1, FsShareLink::count());
        $this->assertNotNull($this->svc->resolve($keep['token']));
    }
}
