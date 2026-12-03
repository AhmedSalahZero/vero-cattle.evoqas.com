<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  FsStudyDoc — one input document of a study: plan, fin or var
// ══════════════════════════════════════════════════════════════════

class FsStudyDoc extends Model
{
    public const DOCS = ['plan', 'fin', 'var'];

    protected $table = 'fs_study_docs';

    protected $fillable = ['study_id', 'doc', 'payload', 'version', 'updated_by'];

    protected $casts = ['version' => 'integer'];

    public function study()
    {
        return $this->belongsTo(FsStudy::class, 'study_id');
    }
}
