<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Stage 1 — Financial Studio platform layer
//
//  A company can now subscribe to each product separately:
//      cattle_erp  = Vero Cattle ERP
//      cattle_ap   = Vero Cattle Analysis & Planning
//
//  One row per company per product, with its own start / end dates
//  and an on/off switch.
//
//  Existing companies are NOT affected: every existing company gets
//  one `cattle_erp` row carrying the subscription dates it already had.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_products', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->string('product', 30);               // cattle_erp | cattle_ap
            $table->date('starts_at')->nullable();       // null = no start limit
            $table->date('ends_at')->nullable();         // null = never expires
            $table->boolean('is_active')->default(true); // manual on/off switch
            $table->timestamps();

            $table->unique(['company_id', 'product']);
        });

        // Backfill: every existing company keeps its ERP access, with the dates it already has.
        $now = now();
        DB::table('companies')->orderBy('id')->each(function ($company) use ($now) {
            DB::table('company_products')->insert([
                'company_id' => $company->id,
                'product'    => 'cattle_erp',
                'starts_at'  => $company->subscription_starts_at,
                'ends_at'    => $company->subscription_ends_at,
                'is_active'  => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_products');
    }
};
