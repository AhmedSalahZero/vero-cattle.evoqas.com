<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Adds the four permissions of the Financial Studies module to databases that already exist
// (the seeder adds them to new ones). Safe to run twice. Company Admin and Super Admin
// never need them ticked; everybody else does.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        foreach (['view', 'create', 'edit', 'delete'] as $action) {
            $name = "{$action} financial_studies";
            if (! DB::table('permissions')->where('name', $name)->where('guard_name', 'web')->exists()) {
                DB::table('permissions')->insert(['name' => $name, 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        if (class_exists(\Spatie\Permission\PermissionRegistrar::class)) {
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('name', ['view financial_studies', 'create financial_studies', 'edit financial_studies', 'delete financial_studies'])->delete();
        }
    }
};
