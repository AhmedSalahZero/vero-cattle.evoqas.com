<?php

namespace Tests\Feature\Platform;

// ══════════════════════════════════════════════════════════════════
//  ProductAccessFlowTest — Stage 1 of Financial Studio
//
//  What a real person experiences: log in, land on the right page,
//  see the right cards, and be kept out of a product the company did
//  not subscribe to.
//
//  Groups
//   A  Landing after login and from "/"
//   B  The intro page (launcher)
//   C  Keeping a company out of products it did not buy
//   D  Cattle Analysis & Planning pages and permissions
//   E  Data-source setting through the screen
//   F  Super Admin: entering a company, managing its products
// ══════════════════════════════════════════════════════════════════

use App\Models\ApSetting;
use App\Models\Company;
use App\Models\CompanyProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\CattleScenario;
use Tests\Support\ProductScenario;
use Tests\TestCase;

class ProductAccessFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        CattleScenario::seedPermissions();
    }

    private function login($user)
    {
        return $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    }

    private function erpOnly(): ProductScenario { return ProductScenario::make(['cattle_erp']); }
    private function apOnly(): ProductScenario  { return ProductScenario::make(['cattle_ap']); }
    private function both(): ProductScenario    { return ProductScenario::make(['cattle_erp', 'cattle_ap']); }

    // ══ A. Landing ════════════════════════════════════════════════

    public function test_an_erp_only_company_lands_on_the_dashboard(): void
    {
        $this->login($this->erpOnly()->user(['view animals']))->assertRedirect(route('dashboard'));
    }

    public function test_an_analysis_only_company_lands_on_analysis_and_planning(): void
    {
        $this->login($this->apOnly()->user(['view analysis']))->assertRedirect(route('ap.home'));
    }

    public function test_a_company_with_both_products_lands_on_the_launcher(): void
    {
        $this->login($this->both()->user(['view analysis']))->assertRedirect(route('launcher'));
    }

    public function test_the_root_address_sends_each_company_to_the_same_place(): void
    {
        $this->actingAs($this->both()->user())->get('/')->assertRedirect(route('launcher'));
        $this->actingAs($this->apOnly()->user())->get('/')->assertRedirect(route('ap.home'));
        $this->actingAs($this->erpOnly()->user())->get('/')->assertRedirect(route('dashboard'));
    }

    public function test_an_old_company_with_no_product_rows_still_lands_on_the_dashboard(): void
    {
        $company = Company::factory()->create();
        $user    = \App\Models\User::factory()->create(['company_id' => $company->id, 'is_active' => true]);

        $this->login($user)->assertRedirect(route('dashboard'));
    }

    public function test_login_from_the_page_app_asks_for_a_full_page_load_into_analysis_and_planning(): void
    {
        // Analysis & Planning is a different page shell — an in-page visit would draw it inside the ERP.
        $user = $this->apOnly()->user();

        $response = $this->withHeaders(['X-Inertia' => 'true'])
            ->post('/login', ['email' => $user->email, 'password' => 'password']);

        $response->assertStatus(409);
        $response->assertHeader('X-Inertia-Location', route('ap.home'));
    }

    public function test_when_the_erp_has_ended_but_analysis_is_valid_the_user_lands_in_analysis(): void
    {
        $s = ProductScenario::make(['cattle_erp', 'cattle_ap'], [
            'cattle_erp' => ['ends_at' => now()->subDays(2)->toDateString()],
        ]);

        $this->login($s->user())->assertRedirect(route('ap.home'));
    }

    public function test_when_every_product_has_ended_the_company_cannot_log_in(): void
    {
        $past = now()->subDays(2)->toDateString();
        $s    = ProductScenario::make(['cattle_erp', 'cattle_ap'], [
            'cattle_erp' => ['ends_at' => $past],
            'cattle_ap'  => ['ends_at' => $past],
        ]);

        $this->login($s->user())->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ══ B. The launcher ═══════════════════════════════════════════

    public function test_the_launcher_shows_one_card_per_subscribed_product(): void
    {
        $this->actingAs($this->both()->user())
            ->get(route('launcher'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Launcher/Index')
                ->has('products', 2)
                ->where('products.0.key', 'cattle_erp')
                ->where('products.1.key', 'cattle_ap')
                ->where('products.0.href', route('dashboard'))
                ->where('products.1.href', route('ap.home'))
            );
    }

    public function test_the_launcher_shows_the_end_date_and_days_left_of_each_card(): void
    {
        $end = now()->addDays(20)->toDateString();
        $s   = ProductScenario::make(['cattle_erp', 'cattle_ap'], ['cattle_ap' => ['ends_at' => $end]]);

        $this->actingAs($s->user())->get(route('launcher'))
            ->assertInertia(fn ($page) => $page
                ->where('products.0.ends_at', null)
                ->where('products.1.ends_at', $end)
                ->where('products.1.days_left', 20)
            );
    }

    public function test_a_company_with_one_valid_product_never_sees_the_launcher(): void
    {
        $this->actingAs($this->erpOnly()->user())->get(route('launcher'))->assertRedirect(route('dashboard'));
        $this->actingAs($this->apOnly()->user())->get(route('launcher'))->assertRedirect(route('ap.home'));
    }

    public function test_the_launcher_can_be_forced_to_show_even_for_one_product(): void
    {
        $this->actingAs($this->apOnly()->user())
            ->get(route('launcher', ['stay' => 1]))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('products', 1)->where('products.0.key', 'cattle_ap'));
    }

    public function test_a_company_whose_products_have_not_started_sees_an_empty_launcher(): void
    {
        $s = ProductScenario::make(['cattle_erp'], ['cattle_erp' => ['starts_at' => now()->addDays(5)->toDateString()]]);

        $this->actingAs($s->user())->get(route('launcher'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Launcher/Index')->has('products', 0));
    }

    public function test_a_guest_cannot_open_the_launcher(): void
    {
        $this->get(route('launcher'))->assertRedirect(route('login'));
    }

    public function test_the_page_layouts_are_told_which_products_the_company_has(): void
    {
        $this->actingAs($this->both()->user(['view analysis']))->get(route('ap.home'))
            ->assertInertia(fn ($page) => $page->where('products', ['cattle_erp', 'cattle_ap']));

        $this->actingAs($this->erpOnly()->user(['view farms']))->get(route('dashboard'))
            ->assertInertia(fn ($page) => $page->where('products', ['cattle_erp']));
    }

    // ══ C. Keeping a company out of products it did not buy ═══════

    public function test_an_erp_only_company_cannot_open_analysis_and_planning(): void
    {
        $this->actingAs($this->erpOnly()->admin())->get(route('ap.home'))->assertRedirect(route('launcher'));
        $this->actingAs($this->erpOnly()->admin())->get(route('ap.settings'))->assertRedirect(route('launcher'));
    }

    public function test_an_erp_only_company_cannot_save_analysis_settings(): void
    {
        $this->actingAs($this->erpOnly()->admin())
            ->put(route('ap.settings.update'), ['data_source' => 'excel'])
            ->assertForbidden();

        $this->assertDatabaseCount('ap_settings', 0);
    }

    public function test_an_analysis_only_company_cannot_open_erp_pages(): void
    {
        $user = $this->apOnly()->admin();

        $this->actingAs($user)->get(route('farms.index'))->assertRedirect(route('launcher'));
        $this->actingAs($user)->get(route('animals.index'))->assertRedirect(route('launcher'));
        $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('launcher'));
    }

    public function test_an_analysis_only_company_cannot_save_or_delete_in_the_erp(): void
    {
        $user = $this->apOnly()->admin();

        $this->actingAs($user)->post(route('farms.store'), ['name_en' => 'X'])->assertForbidden();
        $this->actingAs($user)->delete(route('farms.destroy', 1))->assertForbidden();
    }

    public function test_every_erp_page_is_closed_to_an_analysis_only_company(): void
    {
        // Fail-closed check: walks EVERY plain GET page of the ERP. A page added in the future is covered automatically.
        $platform = ['launcher', 'ap.*', 'profile.*', 'theme.toggle', 'language.toggle', 'companies.*', 'users.*'];

        $erpPages = collect(Route::getRoutes()->getRoutes())
            ->filter(fn ($r) => in_array('GET', $r->methods(), true)
                && $r->getName()
                && ! str_contains($r->uri(), '{')
                && in_array('erp.access', $r->gatherMiddleware(), true)
                && ! \Illuminate\Support\Str::is($platform, $r->getName()));

        $this->assertGreaterThan(20, $erpPages->count(), 'The sweep found too few pages — the check is not working.');

        $user = $this->apOnly()->admin();
        foreach ($erpPages as $route) {
            $response = $this->actingAs($user)->get('/' . ltrim($route->uri(), '/'));
            $this->assertTrue(
                $response->isRedirect(route('launcher')),
                "ERP page [{$route->getName()}] was not closed to an Analysis-only company (status {$response->getStatusCode()})."
            );
        }
    }

    public function test_shared_pages_stay_open_to_an_analysis_only_company(): void
    {
        $user = $this->apOnly()->admin();

        $this->actingAs($user)->get(route('profile.edit'))->assertOk();
        $this->actingAs($user)->get(route('users.index'))->assertOk();
        $this->actingAs($user)->post(route('language.toggle'), ['language' => 'ar'])->assertRedirect();
        $this->actingAs($user)->post(route('theme.toggle'), ['theme' => 'light'])->assertRedirect();
    }

    public function test_an_erp_company_still_reaches_its_pages_as_before(): void
    {
        $user = $this->erpOnly()->user(['view farms']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
    }

    public function test_a_company_with_both_products_reaches_both(): void
    {
        $user = $this->both()->user(['view analysis']);

        $this->actingAs($user)->get(route('dashboard'))->assertOk();
        $this->actingAs($user)->get(route('ap.home'))->assertOk();
    }

    // ══ D. Analysis & Planning pages ══════════════════════════════

    public function test_a_user_without_the_view_permission_cannot_open_analysis_and_planning(): void
    {
        $this->actingAs($this->apOnly()->user([]))->get(route('ap.home'))->assertForbidden();
        $this->actingAs($this->apOnly()->user([]))->get(route('ap.settings'))->assertForbidden();
    }

    public function test_the_home_page_opens_with_its_own_page_shell(): void
    {
        $this->actingAs($this->apOnly()->user(['view analysis']))
            ->get(route('ap.home'))
            ->assertOk()
            ->assertViewIs('analysis')              // own look, not the ERP shell
            ->assertInertia(fn ($page) => $page
                ->component('Analysis/Home')
                ->where('source.effective', 'excel')
                ->where('source.erp_available', false)
                ->where('canEdit', false)
                ->where('multiple', false)
            );
    }

    public function test_erp_pages_keep_the_erp_page_shell(): void
    {
        $this->actingAs($this->erpOnly()->user(['view farms']))
            ->get(route('dashboard'))
            ->assertViewIs('app');
    }

    public function test_the_page_knows_when_the_company_also_has_the_erp(): void
    {
        $this->actingAs($this->both()->user(['view analysis', 'edit analysis']))
            ->get(route('ap.settings'))
            ->assertInertia(fn ($page) => $page
                ->component('Analysis/Settings')
                ->where('source.erp_available', true)
                ->where('canEdit', true)
                ->where('multiple', true)
                ->where('erpUrl', route('dashboard'))
            );
    }

    public function test_the_page_shows_the_company_of_the_user_only(): void
    {
        $a = $this->apOnly();
        $b = $this->apOnly();

        $this->actingAs($a->user(['view analysis']))->get(route('ap.home'))
            ->assertInertia(fn ($page) => $page->where('company.id', $a->company->id));
    }

    // ══ E. Data-source setting ════════════════════════════════════

    public function test_a_viewer_cannot_change_the_data_source(): void
    {
        $this->actingAs($this->both()->user(['view analysis']))
            ->put(route('ap.settings.update'), ['data_source' => 'excel'])
            ->assertForbidden();

        $this->assertDatabaseCount('ap_settings', 0);
    }

    public function test_an_analysis_only_company_cannot_choose_the_erp(): void
    {
        $s = $this->apOnly();

        $this->actingAs($s->user(['view analysis', 'edit analysis']))
            ->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => '2026-07-01'])
            ->assertSessionHasErrors('data_source');

        $this->assertDatabaseCount('ap_settings', 0);
    }

    public function test_a_company_with_both_products_can_switch_to_the_erp_from_a_date(): void
    {
        $s = $this->both();

        $this->actingAs($s->user(['view analysis', 'edit analysis']))
            ->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => '2026-07-01'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $saved = ApSetting::where('company_id', $s->company->id)->firstOrFail();
        $this->assertSame('erp', $saved->data_source);
        $this->assertSame('2026-07-01', $saved->erp_start_date->toDateString());
    }

    public function test_the_page_shows_the_saved_choice_afterwards(): void
    {
        $s    = $this->both();
        $user = $s->user(['view analysis', 'edit analysis']);
        $this->actingAs($user)->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => '2026-07-01']);

        $this->actingAs($user)->get(route('ap.settings'))
            ->assertInertia(fn ($page) => $page
                ->where('source.data_source', 'erp')
                ->where('source.erp_start_date', '2026-07-01')
                ->where('source.effective', 'erp')
            );
    }

    public function test_choosing_the_erp_without_a_date_is_refused(): void
    {
        $this->actingAs($this->both()->user(['view analysis', 'edit analysis']))
            ->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => ''])
            ->assertSessionHasErrors('erp_start_date');
    }

    public function test_an_invalid_date_or_source_is_refused(): void
    {
        $user = $this->both()->user(['view analysis', 'edit analysis']);

        $this->actingAs($user)->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => 'next week'])
            ->assertSessionHasErrors('erp_start_date');
        $this->actingAs($user)->put(route('ap.settings.update'), ['data_source' => 'sheets'])
            ->assertSessionHasErrors('data_source');
        $this->actingAs($user)->put(route('ap.settings.update'), [])
            ->assertSessionHasErrors('data_source');
    }

    public function test_one_company_cannot_change_another_companys_setting(): void
    {
        $a = $this->both();
        $b = $this->both();

        $this->actingAs($a->user(['view analysis', 'edit analysis']))
            ->put(route('ap.settings.update'), ['data_source' => 'erp', 'erp_start_date' => '2026-07-01']);

        $this->assertSame(1, ApSetting::where('company_id', $a->company->id)->count());
        $this->assertSame(0, ApSetting::where('company_id', $b->company->id)->count());
    }

    // ══ F. Super Admin ════════════════════════════════════════════

    public function test_a_super_admin_entering_an_analysis_only_company_lands_in_analysis(): void
    {
        $s  = $this->apOnly();
        $sa = $s->superAdmin();

        $this->actingAs($sa)->post(route('companies.enter', $s->company))->assertRedirect(route('ap.home'));
    }

    public function test_a_super_admin_entering_a_company_with_both_products_lands_on_the_launcher(): void
    {
        $s = $this->both();

        $this->actingAs($s->superAdmin())->post(route('companies.enter', $s->company))->assertRedirect(route('launcher'));
    }

    public function test_a_super_admin_inside_an_analysis_only_company_is_kept_out_of_its_erp_pages(): void
    {
        $s  = $this->apOnly();
        $sa = $s->superAdmin();

        $this->actingAs($sa)->withSession(['selected_company_id' => $s->company->id])
            ->get(route('farms.index'))->assertRedirect(route('launcher'));
    }

    public function test_a_super_admin_can_use_analysis_and_planning_inside_a_company_that_has_it(): void
    {
        $s  = $this->apOnly();
        $sa = $s->superAdmin();

        $this->actingAs($sa)->withSession(['selected_company_id' => $s->company->id])
            ->get(route('ap.home'))->assertOk()
            ->assertInertia(fn ($page) => $page->where('company.id', $s->company->id)->where('canEdit', true));
    }

    public function test_a_super_admin_who_has_not_entered_a_company_cannot_open_analysis_and_planning(): void
    {
        $sa = $this->apOnly()->superAdmin();

        $this->actingAs($sa)->get(route('ap.home'))->assertRedirect(route('companies.index'));
        $this->actingAs($sa)->put(route('ap.settings.update'), ['data_source' => 'excel'])->assertForbidden();
    }

    public function test_a_super_admin_with_no_company_entered_lands_on_the_companies_list(): void
    {
        $sa = $this->apOnly()->superAdmin();

        $this->login($sa)->assertRedirect(route('companies.index'));
    }

    public function test_a_super_admin_creates_a_company_with_analysis_and_planning_only(): void
    {
        $sa = $this->apOnly()->superAdmin();

        $this->actingAs($sa)->post(route('companies.store'), [
            'name_en'  => 'New Co',
            'name_ar'  => 'شركة جديدة',
            'currency' => 'EGP',
            'is_active' => 1,
            'products' => [
                'cattle_erp' => ['enabled' => 0],
                'cattle_ap'  => ['enabled' => 1, 'starts_at' => '2026-01-01', 'ends_at' => '2026-12-31'],
            ],
        ])->assertSessionHasNoErrors();

        $company = Company::where('name_en', 'New Co')->firstOrFail();
        $erp = CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_erp')->first();
        $ap  = CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_ap')->first();

        $this->assertFalse($erp->is_active);
        $this->assertTrue($ap->is_active);
        $this->assertSame('2026-12-31', $ap->ends_at->toDateString());
        $this->assertSame('2026-12-31', $company->subscription_ends_at->toDateString());
    }

    public function test_a_company_created_without_choosing_products_gets_the_erp_as_before(): void
    {
        $sa = $this->apOnly()->superAdmin();

        $this->actingAs($sa)->post(route('companies.store'), [
            'name_en' => 'Plain Co', 'name_ar' => 'شركة', 'currency' => 'EGP', 'is_active' => 1,
        ])->assertSessionHasNoErrors();

        $company = Company::where('name_en', 'Plain Co')->firstOrFail();
        $this->assertTrue(CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_erp')->value('is_active'));
        $this->assertFalse(CompanyProduct::where('company_id', $company->id)->where('product', 'cattle_ap')->value('is_active'));
    }

    public function test_a_super_admin_adds_analysis_and_planning_to_an_erp_company_later(): void
    {
        $s  = $this->erpOnly();
        $sa = $s->superAdmin();

        $this->actingAs($sa)->put(route('companies.update', $s->company), [
            'name_en' => $s->company->name_en, 'name_ar' => $s->company->name_ar,
            'products' => [
                'cattle_erp' => ['enabled' => 1],
                'cattle_ap'  => ['enabled' => 1, 'ends_at' => now()->addYear()->toDateString()],
            ],
        ])->assertSessionHasNoErrors();

        $this->assertEqualsCanonicalizing(
            ['cattle_erp', 'cattle_ap'],
            app(\App\Services\ProductAccessService::class)->activeProducts($s->company->refresh())
        );
    }

    public function test_a_company_admin_cannot_change_its_own_products(): void
    {
        $s     = $this->erpOnly();
        $admin = $s->admin();

        $this->actingAs($admin)->put(route('companies.update', $s->company), [
            'name_en' => $s->company->name_en, 'name_ar' => $s->company->name_ar,
            'products' => ['cattle_erp' => ['enabled' => 1], 'cattle_ap' => ['enabled' => 1]],
        ]);

        $this->assertFalse(
            app(\App\Services\ProductAccessService::class)->hasProduct($s->company->refresh(), 'cattle_ap')
        );
    }

    public function test_the_old_subscription_date_fields_are_still_understood_as_the_erp_dates(): void
    {
        $s  = $this->erpOnly();
        $sa = $s->superAdmin();
        $end = now()->addDays(40)->toDateString();

        $this->actingAs($sa)->put(route('companies.update', $s->company), [
            'name_en' => $s->company->name_en, 'name_ar' => $s->company->name_ar,
            'subscription_ends_at' => $end,
        ])->assertSessionHasNoErrors();

        $this->assertSame($end, CompanyProduct::where('company_id', $s->company->id)->where('product', 'cattle_erp')->first()->ends_at->toDateString());
        $this->assertSame($end, $s->company->refresh()->subscription_ends_at->toDateString());
    }

    public function test_a_product_cannot_end_before_it_starts(): void
    {
        $s  = $this->erpOnly();
        $sa = $s->superAdmin();

        $this->actingAs($sa)->put(route('companies.update', $s->company), [
            'name_en' => $s->company->name_en, 'name_ar' => $s->company->name_ar,
            'products' => ['cattle_ap' => ['enabled' => 1, 'starts_at' => '2026-06-01', 'ends_at' => '2026-05-01']],
        ])->assertSessionHasErrors('products.cattle_ap.ends_at');
    }

    public function test_the_company_edit_page_receives_the_products(): void
    {
        $s = $this->both();

        $this->actingAs($s->superAdmin())->get(route('companies.edit', $s->company))
            ->assertInertia(fn ($page) => $page
                ->component('Companies/CreateEdit')
                ->where('company.products.cattle_erp.enabled', true)
                ->where('company.products.cattle_ap.enabled', true)
                ->where('company.active_products', ['cattle_erp', 'cattle_ap'])
            );
    }

    public function test_the_permission_for_analysis_and_planning_exists(): void
    {
        foreach (['view analysis', 'create analysis', 'edit analysis', 'delete analysis'] as $name) {
            $this->assertDatabaseHas('permissions', ['name' => $name]);
        }
    }

    // ── Group G: the Company Admin role needs no extra ticking ────

    private function companyAdminByRoleOnly(ProductScenario $s)
    {
        $user = $s->user([]);   // no permission ticked at all
        $user->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Company Admin', 'guard_name' => 'web']));

        return $user;
    }

    public function test_a_company_admin_opens_analysis_without_the_permission_ticked(): void
    {
        $s = ProductScenario::make([CompanyProduct::CATTLE_AP]);

        $this->actingAs($this->companyAdminByRoleOnly($s))
            ->get('/analysis')
            ->assertOk();

        $this->actingAs($this->companyAdminByRoleOnly($s))
            ->get('/analysis/settings')
            ->assertOk();
    }

    public function test_a_company_admin_can_change_the_data_source_without_the_permission_ticked(): void
    {
        $s = ProductScenario::make([CompanyProduct::CATTLE_ERP, CompanyProduct::CATTLE_AP]);

        $this->actingAs($this->companyAdminByRoleOnly($s))
            ->put('/analysis/settings', ['data_source' => 'erp', 'erp_start_date' => '2026-01-01'])
            ->assertSessionHasNoErrors();

        $this->assertSame('erp', ApSetting::where('company_id', $s->company->id)->value('data_source'));
    }

    public function test_an_ordinary_user_without_the_permission_is_still_refused(): void
    {
        $s = ProductScenario::make([CompanyProduct::CATTLE_AP]);

        $this->actingAs($s->user([]))->get('/analysis')->assertForbidden();
    }

    // ── Group H: signing out from Analysis & Planning ─────────────

    public function test_signing_out_from_the_page_app_asks_for_a_full_page_load(): void
    {
        $s    = ProductScenario::make([CompanyProduct::CATTLE_AP]);
        $user = $s->user(['view analysis']);

        $this->actingAs($user)
            ->withHeaders(['X-Inertia' => 'true'])
            ->post('/logout')
            ->assertStatus(409)
            ->assertHeader('X-Inertia-Location');

        $this->assertGuest();
    }

    public function test_a_plain_sign_out_still_redirects_to_the_start(): void
    {
        $s = ProductScenario::make([CompanyProduct::CATTLE_ERP]);

        $this->actingAs($s->user([]))->post('/logout')->assertRedirect('/');

        $this->assertGuest();
    }

    public function test_the_page_receives_the_user_name_and_email_for_the_menu(): void
    {
        $s    = ProductScenario::make([CompanyProduct::CATTLE_AP]);
        $user = $s->user(['view analysis']);

        $this->actingAs($user)->get('/analysis')
            ->assertInertia(fn ($page) => $page
                ->where('auth.user.name', $user->name)
                ->where('auth.user.email', $user->email)
            );
    }
}
