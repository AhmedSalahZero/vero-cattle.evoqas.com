<?php

namespace Tests\Unit\Services;

// ══════════════════════════════════════════════════════════════════
//  ProductAccessServiceTest — Methodology #54 ProductAccessAndLanding
//
//  Business questions answered here:
//   • Which products may a company use TODAY?
//   • Where should a user land after login?
//
//  No database is touched: companies are built in memory.
//
//  Groups
//   1  Switched on / off
//   2  Start and end dates (boundary days)
//   3  Old companies with no product rows keep the ERP
//   4  Several products at once
//   5  hasProduct() guards
//   6  Where to land after login
//   7  Helper names
// ══════════════════════════════════════════════════════════════════

use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\User;
use App\Services\ProductAccessService;
use Carbon\Carbon;
use Tests\TestCase;

class ProductAccessServiceTest extends TestCase
{
    private ProductAccessService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-06-15 10:00:00');
        $this->svc = new ProductAccessService();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** A company in memory carrying the given product rows. */
    private function company(array $rows): Company
    {
        $company = new Company();
        $company->id = 1;
        $company->setRelation('products', collect(array_map(
            fn (array $r) => new CompanyProduct(array_merge(['is_active' => true, 'starts_at' => null, 'ends_at' => null], $r)),
            $rows
        )));
        return $company;
    }

    private function erp(array $o = []): array { return array_merge(['product' => CompanyProduct::CATTLE_ERP], $o); }
    private function ap(array $o = []): array  { return array_merge(['product' => CompanyProduct::CATTLE_AP], $o); }

    // ── GROUP 1 — switched on / off ───────────────────────────────

    public function test_a_switched_on_product_without_dates_is_active(): void
    {
        $this->assertSame(['cattle_ap'], $this->svc->activeProducts($this->company([$this->ap()])));
    }

    public function test_a_switched_off_product_is_not_active_even_with_valid_dates(): void
    {
        $c = $this->company([$this->erp(['is_active' => false, 'ends_at' => '2030-01-01'])]);

        $this->assertSame([], $this->svc->activeProducts($c));
    }

    // ── GROUP 2 — dates ───────────────────────────────────────────

    public function test_a_product_that_has_not_started_yet_is_not_active(): void
    {
        $c = $this->company([$this->ap(['starts_at' => '2026-06-16'])]);

        $this->assertFalse($this->svc->hasProduct($c, 'cattle_ap'));
    }

    public function test_a_product_is_active_on_its_first_day(): void
    {
        $c = $this->company([$this->ap(['starts_at' => '2026-06-15'])]);

        $this->assertTrue($this->svc->hasProduct($c, 'cattle_ap'));
    }

    public function test_a_product_is_still_active_on_its_last_day(): void
    {
        $c = $this->company([$this->ap(['ends_at' => '2026-06-15'])]);

        $this->assertTrue($this->svc->hasProduct($c, 'cattle_ap'));
    }

    public function test_a_product_is_not_active_the_day_after_it_ends(): void
    {
        $c = $this->company([$this->ap(['ends_at' => '2026-06-14'])]);

        $this->assertFalse($this->svc->hasProduct($c, 'cattle_ap'));
    }

    public function test_activity_can_be_checked_for_another_day(): void
    {
        $c = $this->company([$this->ap(['starts_at' => '2026-07-01', 'ends_at' => '2026-07-31'])]);

        $this->assertFalse($this->svc->hasProduct($c, 'cattle_ap', Carbon::parse('2026-06-30')));
        $this->assertTrue($this->svc->hasProduct($c, 'cattle_ap', Carbon::parse('2026-07-15')));
        $this->assertFalse($this->svc->hasProduct($c, 'cattle_ap', Carbon::parse('2026-08-01')));
    }

    // ── GROUP 3 — old companies keep the ERP ──────────────────────

    public function test_a_company_with_no_product_rows_keeps_the_erp_only(): void
    {
        $this->assertSame(['cattle_erp'], $this->svc->activeProducts($this->company([])));
    }

    public function test_a_missing_company_is_treated_as_erp_only(): void
    {
        $this->assertSame(['cattle_erp'], $this->svc->activeProducts(null));
    }

    // ── GROUP 4 — several products ────────────────────────────────

    public function test_a_company_with_both_products_gets_both(): void
    {
        $c = $this->company([$this->erp(), $this->ap()]);

        $this->assertEqualsCanonicalizing(['cattle_erp', 'cattle_ap'], $this->svc->activeProducts($c));
    }

    public function test_only_the_valid_one_of_two_is_active(): void
    {
        $c = $this->company([$this->erp(['ends_at' => '2025-12-31']), $this->ap()]);

        $this->assertSame(['cattle_ap'], $this->svc->activeProducts($c));
    }

    // ── GROUP 5 — hasProduct() guards ─────────────────────────────

    public function test_an_unknown_product_is_never_granted(): void
    {
        $this->assertFalse($this->svc->hasProduct($this->company([$this->erp()]), 'trading_ap'));
        $this->assertFalse($this->svc->hasProduct(null, 'trading_ap'));
    }

    public function test_without_a_company_only_the_erp_rule_applies(): void
    {
        $this->assertTrue($this->svc->hasProduct(null, 'cattle_erp'));
        $this->assertFalse($this->svc->hasProduct(null, 'cattle_ap'));
    }

    public function test_an_erp_only_company_does_not_have_analysis_and_planning(): void
    {
        $this->assertFalse($this->svc->hasProduct($this->company([$this->erp()]), 'cattle_ap'));
    }

    // ── GROUP 6 — where to land after login ───────────────────────

    public function test_one_product_lands_straight_in_the_erp(): void
    {
        $this->assertSame('dashboard', $this->svc->landingRoute(new User(), $this->company([$this->erp()])));
    }

    public function test_one_product_lands_straight_in_analysis_and_planning(): void
    {
        $this->assertSame('ap.home', $this->svc->landingRoute(new User(), $this->company([$this->erp(['is_active' => false]), $this->ap()])));
    }

    public function test_two_products_land_on_the_launcher(): void
    {
        $this->assertSame('launcher', $this->svc->landingRoute(new User(), $this->company([$this->erp(), $this->ap()])));
    }

    public function test_no_valid_product_lands_on_the_launcher(): void
    {
        $c = $this->company([$this->erp(['is_active' => false]), $this->ap(['is_active' => false])]);

        $this->assertSame('launcher', $this->svc->landingRoute(new User(), $c));
    }

    public function test_a_super_admin_without_a_company_lands_on_the_companies_list(): void
    {
        $sa = new User();
        $sa->is_super_admin = true;

        $this->assertSame('companies.index', $this->svc->landingRoute($sa, null));
    }

    public function test_a_super_admin_inside_a_company_lands_by_that_companys_products(): void
    {
        $sa = new User();
        $sa->is_super_admin = true;

        $this->assertSame('launcher', $this->svc->landingRoute($sa, $this->company([$this->erp(), $this->ap()])));
    }

    // ── GROUP 7 — helper names ────────────────────────────────────

    public function test_each_product_has_its_home_route(): void
    {
        $this->assertSame('dashboard', $this->svc->homeRoute('cattle_erp'));
        $this->assertSame('ap.home', $this->svc->homeRoute('cattle_ap'));
        $this->assertSame('launcher', $this->svc->homeRoute('something_else'));
    }

    public function test_only_ap_routes_belong_to_the_analysis_shell(): void
    {
        $this->assertTrue($this->svc->isAnalysisRoute('ap.home'));
        $this->assertTrue($this->svc->isAnalysisRoute('ap.settings.update'));
        $this->assertFalse($this->svc->isAnalysisRoute('dashboard'));
        $this->assertFalse($this->svc->isAnalysisRoute('launcher'));
        $this->assertFalse($this->svc->isAnalysisRoute('analytics.index')); // the ERP's own "Analytics" report page
    }
}
