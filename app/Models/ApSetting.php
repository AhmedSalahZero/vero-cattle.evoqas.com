<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  ApSetting — Analysis & Planning settings for one company
//
//  data_source     'excel' (default) or 'erp'
//  erp_start_date  first day Analysis & Planning reads the ERP
// ══════════════════════════════════════════════════════════════════

class ApSetting extends Model
{
    public const SOURCE_EXCEL = 'excel';
    public const SOURCE_ERP   = 'erp';

    protected $table = 'ap_settings';

    protected $fillable = [
        'company_id',
        'data_source',
        'erp_start_date',
        'updated_by',
    ];

    protected $casts = [
        'erp_start_date' => 'date',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function updatedBy()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
