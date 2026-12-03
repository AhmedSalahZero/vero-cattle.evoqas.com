<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  FsShareLink — a read-only link to one Financial Study
//  (rules and lifecycle: docs/METHODOLOGY_69_StudyShareLinkLifecycle.md)
// ══════════════════════════════════════════════════════════════════

class FsShareLink extends Model
{
    /** What a link may open. fc = Forecast (steps 1–7), fp = Financial Planning (steps 8–13), var = Variance. */
    public const SECTIONS = ['fc', 'fp', 'var'];

    protected $table = 'fs_share_links';

    protected $fillable = [
        'study_id', 'token_hash', 'token_enc', 'label', 'mode', 'version_id', 'sections', 'allow_print',
        'expires_at', 'revoked_at', 'created_by', 'last_viewed_at', 'view_count',
    ];

    protected $hidden = ['token_hash', 'token_enc'];

    protected $casts = [
        'allow_print'    => 'boolean',
        'expires_at'     => 'datetime',
        'revoked_at'     => 'datetime',
        'last_viewed_at' => 'datetime',
        'view_count'     => 'integer',
    ];

    public function study()
    {
        return $this->belongsTo(FsStudy::class, 'study_id');
    }

    /** The sections as a list (stored as JSON). */
    public function sectionList(): array
    {
        $s = json_decode((string) $this->sections, true);

        return is_array($s) ? array_values(array_intersect(self::SECTIONS, $s)) : [];
    }
}
