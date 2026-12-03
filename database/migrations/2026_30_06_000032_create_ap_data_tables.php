<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Stage 2a — Analysis & Planning data (uploaded from Excel)
//
//  One table per template. Every table belongs to a company; deleting
//  the company deletes its rows (same cascade rule as the ERP tables).
//
//  Methodology #56 ApExcelUploadValidation
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        // One row per head sold
        Schema::create('ap_sales', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->unsignedInteger('row_no')->nullable();            // row number in the uploaded file
            $t->string('customer')->nullable();
            $t->date('sale_date');
            $t->date('purchase_date');
            $t->string('cattle_type');
            $t->string('head_no', 40)->nullable();
            $t->decimal('purchase_weight_kg', 10, 2)->nullable();
            $t->decimal('sale_weight_kg', 10, 2)->nullable();
            $t->integer('days_fed')->nullable();
            $t->string('feed_range', 20)->nullable();
            $t->decimal('sale_price', 14, 2);
            $t->decimal('purchase_price', 14, 2);
            $t->decimal('medicine_cost', 14, 2)->default(0);
            $t->decimal('feed_cost', 14, 2)->default(0);
            $t->decimal('profit_in_file', 14, 2)->nullable();     // only when the original layout supplies it
            $t->timestamps();
            $t->index(['company_id', 'sale_date']);
            $t->index(['company_id', 'cattle_type']);
        });

        // One row per purchase batch
        Schema::create('ap_purchases', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->date('purchase_date');
            $t->string('supplier');
            $t->string('cattle_type');
            $t->unsignedInteger('head_count');
            $t->decimal('total_weight_kg', 12, 2);
            $t->decimal('total_price', 14, 2);
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'purchase_date']);
        });

        // Head that died, by month and cattle type (counts, never rates)
        Schema::create('ap_mortality', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->char('month', 7);                                 // 2025-03
            $t->string('cattle_type');
            $t->unsignedInteger('head_died');
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'month']);
        });

        // One row per expense
        Schema::create('ap_expenses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->date('expense_date');
            $t->string('expense_type', 20);                       // COGS | Marketing | Sales | General
            $t->string('category');
            $t->string('name');
            $t->decimal('amount', 14, 2);
            $t->string('note')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'expense_date']);
        });

        // One row per statement line and month
        Schema::create('ap_statement_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('statement', 20);                          // Income Statement | Balance Sheet | Cash Flow
            $t->string('section');
            $t->string('line');
            $t->unsignedSmallInteger('sort_no')->default(0);      // keeps the order of the file
            $t->char('month', 7);
            $t->decimal('amount', 16, 2);
            $t->timestamps();
            $t->index(['company_id', 'statement', 'month']);
        });

        // What was uploaded, by whom, and what happened (counts only; the rows live in the tables above)
        Schema::create('ap_uploads', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('dataset', 20);
            $t->string('file_name')->nullable();
            $t->string('layout', 20)->nullable();                 // template | original | form
            $t->string('mode', 10)->default('replace');          // replace | append
            $t->unsignedInteger('rows_read')->default(0);
            $t->unsignedInteger('rows_loaded')->default(0);
            $t->unsignedInteger('rows_rejected')->default(0);
            $t->unsignedInteger('warnings')->default(0);
            $t->timestamps();
            $t->index(['company_id', 'dataset']);
        });
    }

    public function down(): void
    {
        foreach (['ap_uploads', 'ap_statement_lines', 'ap_expenses', 'ap_mortality', 'ap_purchases', 'ap_sales'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
