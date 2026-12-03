<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  FsStudy — one Financial Study of a company
// ══════════════════════════════════════════════════════════════════

class FsStudy extends Model
{
    public const STATUSES  = ['draft', 'active', 'archived'];
    public const SCENARIOS = ['low', 'base', 'high'];
    public const LENGTHS   = [12, 18, 24, 36, 48, 60];

    protected $table = 'fs_studies';

    protected $fillable = [
        'company_id', 'name', 'notes', 'start_ym', 'months', 'scenario', 'status', 'created_by', 'last_opened_at',
    ];

    protected $casts = [
        'months'         => 'integer',
        'last_opened_at' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function docs()
    {
        return $this->hasMany(FsStudyDoc::class, 'study_id');
    }
}
