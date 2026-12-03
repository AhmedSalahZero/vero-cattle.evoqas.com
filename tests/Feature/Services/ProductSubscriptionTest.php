<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  ProductSubscriptionTest — Methodology #54 ProductAccessAndLanding
//
//  Saving which products a company subscribed to, and keeping the
//  company's overall validity (used by the login gate) in step.
//
//  Groups
//   1  Saving writes both product rows
//   2  Switching a product off keeps its dates
//   3  Overall validity: no product on → login blocked
//   4  Overall validity: open-ended product → never expires
//   5  Overall validity: latest end / earliest start
//   6  currentAsInput() — old companies and configured companies
//   7  Saving twice never creates duplicate rows
//   8  Deleting a company removes its product rows
// ══════════════════════════════════════════════════════════════════

use App\Models\Company;
use App\Models\CompanyProduct;
use App\Services\CompanySubscriptionService;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private ProductAccessService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->svc = app(ProductAccessService::class);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function off(): array { return ['enabled' => false, 'starts_at' => null, 'ends_at' => null]; }
    private function on(?string $start = null, ?string $end = null): array
    {
        return ['enabled' => true, 'starts_at' => $start, 'ends_at' => $end];
    }

    // ── GROUP 1 ───────────────────────────────────────────────────

    public function test_saving_writes_a_row_for_each_product(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, ['cattle_ap' => $this->on('2026-01-01', '2026-12-31')]);

        $this->assertSame(2, CompanyProduct::where('company_id', $company->id)->count());
        $ap  = CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_ap')->first();
        $erp = CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_erp')->first();

        $this->assertTrue($ap->is_active);
        $this->assertSame('2026-12-31', $ap->ends_at->toDateString());
        $this->assertFalse($erp->is_active, 'A product that was not mentioned is saved as switched off.');
    }

    // ── GROUP 2 ───────────────────────────────────────────────────

    public function test_switching_a_product_off_keeps_its_dates(): void
    {
        $company = Company::factory()->create();
        $this->svc->saveProducts($company, ['cattle_erp' => $this->on('2026-01-01', '2026-12-31')]);

        $this->svc->saveProducts($company, ['cattle_erp' => ['enabled' => false, 'starts_at' => '2026-01-01', 'ends_at' => '2026-12-31']]);

        $erp = CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_erp')->first();
        $this->assertFalse($erp->is_active);
        $this->assertSame('2026-12-31', $erp->ends_at->toDateString());
    }

    // ── GROUP 3 ───────────────────────────────────────────────────

    public function test_with_no_product_switched_on_the_company_validity_ends_yesterday(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, ['cattle_erp' => $this->off(), 'cattle_ap' => $this->off()]);

        $company->refresh();
        $this->assertSame('2026-06-14', $company->subscription_ends_at->toDateString());
        $this->assertTrue(app(CompanySubscriptionService::class)->isExpired($company), 'Login must be blocked.');
    }

    // ── GROUP 4 ───────────────────────────────────────────────────

    public function test_a_product_without_an_end_date_means_the_company_never_expires(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, [
            'cattle_erp' => $this->on('2026-01-01', '2026-03-31'),
            'cattle_ap'  => $this->on('2026-02-01', null),
        ]);

        $company->refresh();
        $this->assertNull($company->subscription_ends_at);
        $this->assertFalse(app(CompanySubscriptionService::class)->isExpired($company));
    }

    // ── GROUP 5 ───────────────────────────────────────────────────

    public function test_company_validity_runs_from_the_earliest_start_to_the_latest_end(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, [
            'cattle_erp' => $this->on('2026-03-01', '2026-09-30'),
            'cattle_ap'  => $this->on('2026-01-15', '2027-01-31'),
        ]);

        $company->refresh();
        $this->assertSame('2026-01-15', $company->subscription_starts_at->toDateString());
        $this->assertSame('2027-01-31', $company->subscription_ends_at->toDateString());
    }

    public function test_a_switched_off_product_does_not_stretch_the_company_validity(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, [
            'cattle_erp' => $this->on('2026-03-01', '2026-09-30'),
            'cattle_ap'  => ['enabled' => false, 'starts_at' => '2020-01-01', 'ends_at' => '2099-12-31'],
        ]);

        $company->refresh();
        $this->assertSame('2026-09-30', $company->subscription_ends_at->toDateString());
        $this->assertSame('2026-03-01', $company->subscription_starts_at->toDateString());
    }

    public function test_an_ended_product_still_lets_the_other_product_log_in(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, [
            'cattle_erp' => $this->on('2025-01-01', '2025-12-31'),   // finished
            'cattle_ap'  => $this->on('2026-01-01', '2026-12-31'),   // still running
        ]);

        $this->assertFalse(app(CompanySubscriptionService::class)->isExpired($company->refresh()));
        $this->assertSame(['cattle_ap'], $this->svc->activeProducts($company));
    }

    // ── GROUP 6 ───────────────────────────────────────────────────

    public function test_an_old_company_without_rows_is_described_as_erp_on_with_its_old_dates(): void
    {
        $company = Company::factory()->create([
            'subscription_starts_at' => '2026-01-01',
            'subscription_ends_at'   => '2026-12-31',
        ]);

        $input = $this->svc->currentAsInput($company);

        $this->assertTrue($input['cattle_erp']['enabled']);
        $this->assertSame('2026-12-31', $input['cattle_erp']['ends_at']);
        $this->assertFalse($input['cattle_ap']['enabled']);
    }

    public function test_a_configured_company_is_described_by_its_rows(): void
    {
        $company = Company::factory()->create();
        $this->svc->saveProducts($company, [
            'cattle_erp' => $this->off(),
            'cattle_ap'  => $this->on('2026-02-01', '2026-08-31'),
        ]);

        $input = $this->svc->currentAsInput($company->refresh());

        $this->assertFalse($input['cattle_erp']['enabled']);
        $this->assertTrue($input['cattle_ap']['enabled']);
        $this->assertSame('2026-02-01', $input['cattle_ap']['starts_at']);
    }

    // ── GROUP 7 ───────────────────────────────────────────────────

    public function test_saving_twice_never_creates_duplicate_rows(): void
    {
        $company = Company::factory()->create();

        $this->svc->saveProducts($company, ['cattle_erp' => $this->on()]);
        $this->svc->saveProducts($company, ['cattle_erp' => $this->on(), 'cattle_ap' => $this->on()]);

        $this->assertSame(2, CompanyProduct::where('company_id', $company->id)->count());
    }

    // ── GROUP 8 ───────────────────────────────────────────────────

    public function test_deleting_a_company_removes_its_product_rows(): void
    {
        $company = Company::factory()->create();
        $this->svc->saveProducts($company, ['cattle_erp' => $this->on(), 'cattle_ap' => $this->on()]);

        $company->forceDelete();

        $this->assertSame(0, CompanyProduct::where('company_id', $company->id)->count());
    }
}
