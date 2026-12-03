<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ══════════════════════════════════════════════════════════════════
//  Financial Studies — phase F8: share links
//
//  fs_share_links  one row per link a study owner creates for an investor, a bank or another stakeholder.
//    token_hash   SHA-256 of the token. The viewer's address carries the token; the database never
//                 holds it in the clear, and a lookup is always by hash.
//    token_enc    the token encrypted with the application key, so the owner can copy the link again later.
//    sections     JSON list of what the viewer may open: fc (Forecast, steps 1–7), fp (Financial Planning,
//                 steps 8–13), var (Variance).
//    allow_print  the viewer may print the pages.
//    mode         'live' = the viewer always sees the study as it is now. ('frozen' arrives with named versions in F9.)
//    expires_at   end of the last valid day.
//    revoked_at   set when the owner deletes the link. The row stays, so views and dates remain traceable.
//    view_count / last_viewed_at   every open of the viewer page is counted.
//
//  Deleting a study deletes its links.
// ══════════════════════════════════════════════════════════════════

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fs_share_links', function (Blueprint $t) {
            $t->id();
            $t->foreignId('study_id')->constrained('fs_studies')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();
            $t->text('token_enc');
            $t->string('label', 100)->nullable();
            $t->string('mode', 10)->default('live');
            $t->unsignedBigInteger('version_id')->nullable();      // F9: the named version a frozen link shows
            $t->text('sections');                                   // JSON ["fc","fp","var"]
            $t->boolean('allow_print')->default(false);
            $t->timestamp('expires_at');
            $t->timestamp('revoked_at')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('last_viewed_at')->nullable();
            $t->unsignedInteger('view_count')->default(0);
            $t->timestamps();
            $t->index(['study_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fs_share_links');
    }
};
