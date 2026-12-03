<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Financial Studies — phase F0
//
//  fs_studies     one row per study (a company can have many)
//  fs_study_docs  the inputs of a study, kept exactly as the V8 prototype keeps them:
//                   plan  the Forecast inputs        (V8 "vero_fs_plan")
//                   fin   the Financial Planning     (V8 "vero_fs_fin")
//                   var   actual figures, notes      (V8 "vero_fs_var")
//                 Only inputs are stored. Results are always recalculated.
//
//  Deleting a company deletes its studies (same cascade rule as the rest of the app).
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fs_studies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $t->string('name', 150);
            $t->text('notes')->nullable();
            $t->char('start_ym', 7);                              // first month of the plan, "2026-01"
            $t->unsignedSmallInteger('months')->default(24);      // plan length: 12, 18, 24, 36, 48 or 60
            $t->string('scenario', 4)->default('base');          // low | base | high
            $t->string('status', 10)->default('draft');          // draft | active | archived
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_opened_at')->nullable();
            $t->timestamps();
            $t->index(['company_id', 'status']);
        });

        Schema::create('fs_study_docs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_id')->constrained('fs_studies')->cascadeOnDelete();
            $t->string('doc', 10);                                // plan | fin | var
            $t->longText('payload');                              // JSON
            $t->unsignedInteger('version')->default(1);          // +1 on every save: a stale save is refused
            $t->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['study_id', 'doc']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fs_study_docs');
        Schema::dropIfExists('fs_studies');
    }
};
