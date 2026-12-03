<?php

namespace Tests\Support;

// ══════════════════════════════════════════════════════════════════
//  ProductScenario
//
//  A light company for the Financial Studio platform tests:
//  a company + the products it subscribed to + users with chosen
//  permissions. It only ARRANGES — it never asserts.
//
//  Usage:
//      $s = ProductScenario::make(['cattle_ap']);                 // Analysis & Planning only
//      $s = ProductScenario::make(['cattle_erp', 'cattle_ap']);   // both
//      $s = ProductScenario::make(['cattle_erp'], ['cattle_erp' => ['ends_at' => '2020-01-01']]);
//
//  @layer Test Support
// ══════════════════════════════════════════════════════════════════

use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\User;
use App\Services\ProductAccessService;

class ProductScenario
{
    public Company $company;

    /**
     * @param string[]             $products  product keys the company has switched ON
     * @param array<string, array> $overrides per product: starts_at / ends_at / is_active
     */
    public static function make(array $products = [CompanyProduct::CATTLE_ERP], array $overrides = []): self
    {
        $s = new self();
        $s->company = Company::factory()->create();

        $input = [];
        foreach (CompanyProduct::ALL as $key) {
            $input[$key] = array_merge(
                ['enabled' => in_array($key, $products, true), 'starts_at' => null, 'ends_at' => null],
                $overrides[$key] ?? []
            );
            if (isset($overrides[$key]['is_active'])) {
                $input[$key]['enabled'] = $overrides[$key]['is_active'];
            }
        }

        app(ProductAccessService::class)->saveProducts($s->company, $input);
        $s->company->refresh();

        return $s;
    }

    /** A user of this company holding exactly the listed permissions. */
    public function user(array $permissions = []): User
    {
        $user = User::factory()->create([
            'company_id'     => $this->company->id,
            'is_active'      => true,
            'is_super_admin' => false,
        ]);
        $user->givePermissionTo($permissions);

        return $user;
    }

    public function superAdmin(): User
    {
        return User::factory()->create([
            'company_id'     => null,
            'is_active'      => true,
            'is_super_admin' => true,
        ]);
    }

    /** Every permission that exists — a company admin. */
    public function admin(): User
    {
        return $this->user(\Spatie\Permission\Models\Permission::pluck('name')->all());
    }
}
