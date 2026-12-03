<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// asset_code was globally unique across ALL companies, so a second company
// could never use FA-001. It must be unique within one company only.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropUnique('fixed_assets_asset_code_unique');
            $table->unique(['company_id', 'asset_code'], 'fixed_assets_company_asset_code_unique');
        });
    }

    public function down(): void
    {
        Schema::table('fixed_assets', function (Blueprint $table) {
            $table->dropUnique('fixed_assets_company_asset_code_unique');
            $table->unique('asset_code', 'fixed_assets_asset_code_unique');
        });
    }
};
