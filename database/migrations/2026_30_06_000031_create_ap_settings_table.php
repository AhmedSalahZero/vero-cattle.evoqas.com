<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Stage 1 — Analysis & Planning settings (one row per company)
//
//  data_source     excel = numbers come from Excel uploads (default)
//                  erp   = numbers come straight from the Cattle ERP
//  erp_start_date  the day Analysis & Planning starts reading the ERP.
//                  Before it  → Excel data.   From it → ERP data.
//
//  Nothing is ever deleted when the setting changes: data uploaded
//  through Excel stays, and data read from the ERP stays.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ap_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained('companies')->cascadeOnDelete();
            $table->string('data_source', 10)->default('excel');   // excel | erp
            $table->date('erp_start_date')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ap_settings');
    }
};
