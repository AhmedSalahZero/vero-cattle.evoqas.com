<?php

namespace App\Services;

use App\Models\ApSetting;
use App\Models\Company;
use App\Models\CompanyProduct;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  📌 METHODOLOGY REFERENCE: ApDataSourceSwitch  (#55)
//
//  Where does Analysis & Planning get its numbers from?
//
//    Excel  → the user uploads Excel files (the only choice for a
//             company that has Analysis & Planning but no ERP)
//    ERP    → read directly from the Cattle ERP, starting on a date
//             chosen by the company admin
//
//  For any date D:
//      source(D) = ERP    when the setting is ERP, the company still has an
//                         active ERP subscription, and D ≥ erp_start_date
//      source(D) = Excel  in every other case
//
//  Nothing is deleted when the setting changes: Excel data before the
//  switch date stays, ERP data after it stays.
// ══════════════════════════════════════════════════════════════════

class ApDataSourceService
{
    public function __construct(private ProductAccessService $access) {}

    /** The company's setting (an unsaved default "excel" one if none exists yet). */
    public function settingFor(Company $company): ApSetting
    {
        return ApSetting::firstOrNew(
            ['company_id' => $company->id],
            ['data_source' => ApSetting::SOURCE_EXCEL]
        );
    }

    /** Can this company choose "ERP" right now? (needs an active ERP subscription) */
    public function erpAvailable(Company $company): bool
    {
        return $this->access->hasProduct($company, CompanyProduct::CATTLE_ERP);
    }

    /**
     * What is really in force today.
     * 'erp' only when the setting says ERP, a start date exists AND the ERP subscription is still active.
     */
    public function effectiveSource(Company $company): string
    {
        $s = $this->settingFor($company);

        if ($s->data_source === ApSetting::SOURCE_ERP
            && $s->erp_start_date
            && $this->erpAvailable($company)) {
            return ApSetting::SOURCE_ERP;
        }

        return ApSetting::SOURCE_EXCEL;
    }

    /** Which source supplies the data for one calendar date. */
    public function sourceForDate(Company $company, Carbon|string $date): string
    {
        if ($this->effectiveSource($company) !== ApSetting::SOURCE_ERP) {
            return ApSetting::SOURCE_EXCEL;
        }

        $day   = Carbon::parse($date)->startOfDay();
        $start = $this->settingFor($company)->erp_start_date->copy()->startOfDay();

        return $day->gte($start) ? ApSetting::SOURCE_ERP : ApSetting::SOURCE_EXCEL;
    }

    /**
     * Save the company's choice.
     *
     * @throws ValidationException  when ERP is chosen without an ERP subscription or without a start date
     */
    public function update(Company $company, User $by, string $source, ?string $erpStartDate): ApSetting
    {
        if (! in_array($source, [ApSetting::SOURCE_EXCEL, ApSetting::SOURCE_ERP], true)) {
            throw ValidationException::withMessages([
                'data_source' => 'Unknown data source. / مصدر بيانات غير معروف.',
            ]);
        }

        if ($source === ApSetting::SOURCE_ERP) {
            if (! $this->erpAvailable($company)) {
                throw ValidationException::withMessages([
                    'data_source' => 'This company has no active Cattle ERP subscription. / لا يوجد اشتراك فعّال في نظام إدارة المواشي.',
                ]);
            }
            if (! $erpStartDate) {
                throw ValidationException::withMessages([
                    'erp_start_date' => 'Choose the date Analysis & Planning starts reading the ERP. / اختر التاريخ الذي يبدأ منه التحليل بالقراءة من النظام.',
                ]);
            }
        }

        $setting = $this->settingFor($company);
        $setting->fill([
            'data_source'    => $source,
            // Excel mode keeps no start date; ERP mode keeps the chosen one.
            'erp_start_date' => $source === ApSetting::SOURCE_ERP ? $erpStartDate : null,
            'updated_by'     => $by->id,
        ])->save();

        return $setting;
    }
}
