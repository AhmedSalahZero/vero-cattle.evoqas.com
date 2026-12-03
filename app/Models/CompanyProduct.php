<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

// ══════════════════════════════════════════════════════════════════
//  CompanyProduct — one product a company has subscribed to
//
//  A row means "this company bought this product".
//  It is ACTIVE today only when:
//      • the on/off switch is on, and
//      • today is not before starts_at (when a start date is set), and
//      • today is not after ends_at   (when an end date is set).
// ══════════════════════════════════════════════════════════════════

class CompanyProduct extends Model
{
    public const CATTLE_ERP = 'cattle_erp';   // Vero Cattle ERP
    public const CATTLE_AP  = 'cattle_ap';    // Vero Cattle Analysis & Planning

    public const ALL = [self::CATTLE_ERP, self::CATTLE_AP];

    protected $fillable = [
        'company_id',
        'product',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    protected $casts = [
        'starts_at' => 'date',
        'ends_at'   => 'date',
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /** True when the company may use this product today. */
    public function isActiveOn(?Carbon $day = null): bool
    {
        $day = ($day ?? Carbon::today())->copy()->startOfDay();

        if (! $this->is_active) {
            return false;
        }
        if ($this->starts_at && $day->lt($this->starts_at->copy()->startOfDay())) {
            return false;
        }
        if ($this->ends_at && $day->gt($this->ends_at->copy()->startOfDay())) {
            return false;
        }
        return true;
    }
}
