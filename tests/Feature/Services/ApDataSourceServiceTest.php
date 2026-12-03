<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ApDataSourceServiceTest — Methodology #55 ApDataSourceSwitch
//
//  Where does Analysis & Planning get its numbers from?
//    Excel  — the default
//    ERP    — from a chosen date, only while the company has an ERP subscription
//
//  Groups
//   1  Default is Excel
//   2  Switching to ERP needs an ERP subscription
//   3  Switching to ERP needs a start date
//   4  The cut-over day: before = Excel, from the date = ERP
//   5  ERP subscription ends → falls back to Excel (nothing is deleted)
//   6  Switching back to Excel
//   7  Unknown source is refused
//   8  Who changed it is recorded · companies are independent
// ══════════════════════════════════════════════════════════════════

use App\Models\ApSetting;
use App\Services\ApDataSourceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\ProductScenario;
use Tests\TestCase;

class ApDataSourceServiceTest extends TestCase
{
    use RefreshDatabase;

    private ApDataSourceService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->svc = app(ApDataSourceService::class);
    }

    private function both(): ProductScenario
    {
        return ProductScenario::make(['cattle_erp', 'cattle_ap']);
    }

    // ── GROUP 1 ───────────────────────────────────────────────────

    public function test_a_company_that_never_chose_uses_excel(): void
    {
        $s = ProductScenario::make(['cattle_ap']);

        $this->assertSame('excel', $this->svc->effectiveSource($s->company));
        $this->assertSame('excel', $this->svc->sourceForDate($s->company, '2026-06-15'));
        $this->assertDatabaseCount('ap_settings', 0); // reading the default does not write anything
    }

    // ── GROUP 2 ───────────────────────────────────────────────────

    public function test_a_company_without_an_erp_subscription_cannot_choose_the_erp(): void
    {
        $s = ProductScenario::make(['cattle_ap']);

        try {
            $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data_source', $e->errors());
        }

        $this->assertDatabaseCount('ap_settings', 0);
    }

    public function test_a_company_whose_erp_subscription_has_ended_cannot_choose_the_erp(): void
    {
        $s = ProductScenario::make(['cattle_erp', 'cattle_ap'], ['cattle_erp' => ['ends_at' => now()->subDay()->toDateString()]]);

        $this->expectException(ValidationException::class);
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');
    }

    // ── GROUP 3 ───────────────────────────────────────────────────

    public function test_choosing_the_erp_needs_a_start_date(): void
    {
        $s = $this->both();

        try {
            $this->svc->update($s->company, $s->admin(), 'erp', null);
            $this->fail('Expected a validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('erp_start_date', $e->errors());
        }
    }

    // ── GROUP 4 ───────────────────────────────────────────────────

    public function test_the_day_before_the_switch_is_excel_and_the_switch_day_is_erp(): void
    {
        $s = $this->both();
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');

        $this->assertSame('excel', $this->svc->sourceForDate($s->company, '2026-06-30'));
        $this->assertSame('erp',   $this->svc->sourceForDate($s->company, '2026-07-01'));
        $this->assertSame('erp',   $this->svc->sourceForDate($s->company, '2027-01-01'));
        $this->assertSame('excel', $this->svc->sourceForDate($s->company, '2025-01-01'));
    }

    public function test_the_effective_source_is_erp_when_everything_is_in_place(): void
    {
        $s = $this->both();
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');

        $this->assertSame('erp', $this->svc->effectiveSource($s->company));
    }

    // ── GROUP 5 ───────────────────────────────────────────────────

    public function test_when_the_erp_subscription_ends_the_source_falls_back_to_excel_without_losing_the_setting(): void
    {
        $s = $this->both();
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');

        // The ERP subscription lapses
        $s->company->products()->where('product', 'cattle_erp')->update(['ends_at' => now()->subDay()->toDateString()]);
        $s->company->refresh()->unsetRelation('products');

        $this->assertSame('excel', $this->svc->effectiveSource($s->company));
        $this->assertSame('excel', $this->svc->sourceForDate($s->company, '2026-09-01'));

        // The saved choice is still there — it comes back when the ERP is renewed.
        $saved = ApSetting::where('company_id', $s->company->id)->first();
        $this->assertSame('erp', $saved->data_source);
        $this->assertSame('2026-07-01', $saved->erp_start_date->toDateString());
    }

    // ── GROUP 6 ───────────────────────────────────────────────────

    public function test_switching_back_to_excel_clears_the_start_date(): void
    {
        $s = $this->both();
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');

        $this->svc->update($s->company, $s->admin(), 'excel', '2026-07-01');

        $saved = ApSetting::where('company_id', $s->company->id)->first();
        $this->assertSame('excel', $saved->data_source);
        $this->assertNull($saved->erp_start_date);
        $this->assertSame('excel', $this->svc->effectiveSource($s->company));
    }

    public function test_saving_never_creates_a_second_row_for_the_company(): void
    {
        $s = $this->both();

        $this->svc->update($s->company, $s->admin(), 'erp', '2026-07-01');
        $this->svc->update($s->company, $s->admin(), 'erp', '2026-08-01');
        $this->svc->update($s->company, $s->admin(), 'excel', null);

        $this->assertSame(1, ApSetting::where('company_id', $s->company->id)->count());
    }

    // ── GROUP 7 ───────────────────────────────────────────────────

    public function test_an_unknown_source_is_refused(): void
    {
        $s = $this->both();

        $this->expectException(ValidationException::class);
        $this->svc->update($s->company, $s->admin(), 'google_sheets', null);
    }

    // ── GROUP 8 ───────────────────────────────────────────────────

    public function test_who_made_the_change_is_recorded(): void
    {
        $s     = $this->both();
        $admin = $s->admin();

        $this->svc->update($s->company, $admin, 'erp', '2026-07-01');

        $this->assertSame($admin->id, ApSetting::where('company_id', $s->company->id)->value('updated_by'));
    }

    public function test_settings_of_one_company_do_not_affect_another(): void
    {
        $a = $this->both();
        $b = $this->both();

        $this->svc->update($a->company, $a->admin(), 'erp', '2026-07-01');

        $this->assertSame('erp',   $this->svc->effectiveSource($a->company));
        $this->assertSame('excel', $this->svc->effectiveSource($b->company));
    }
}
