<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FsFinSeedService — the starting finance document, from the company's expenses (V8 finSeed)
//
//  Uses the last 12 months of the expenses file: pay lines (one per cost centre) from the salary-like rows, the other
//  rows as expense lines (commission as % of sales, delivery per head sold, the rest fixed), and the yearly cost
//  increase from the last 12 months against the 12 before. Feed, medicine and vaccination rows are left out because
//  the herd already carries them. With no expenses file everything starts empty.
//  F5 adds the opening balance sheet, taken from the last month of the uploaded financial statements (V8 obFromStatements).
//
//  📌 METHODOLOGY REFERENCE: FinanceSeedFromExpenses (#78), OpeningBalanceFromStatements (#83)
// ══════════════════════════════════════════════════════════════════

class FsFinSeedService
{
    /** @param array $plan the plan of the study (its first month is the month of one-time and bought lines) */
    public function seed(int $companyId, array $plan): array
    {
        $F  = FsFinModel::newFinBase();
        $ms = FsPlanModel::months((string) ($plan['start'] ?? FsPlanModel::newPlanBase()['start']), max(1, (int) ($plan['n'] ?? 24)));
        $E  = $this->expenseRows($companyId);

        if ($E) {
            $this->fromExpenses($F, $E, $ms, $companyId);
        } else {
            foreach (FsFinModel::CCS as $cc) {
                $F['man'][] = ['cc' => $cc, 'title' => $cc === 'Operations' ? 'Farm workers' : ($cc === 'General' ? 'Administration' : 'Sales team'), 'head' => 0, 'sal' => 0, 'hire' => []];
            }
            $F['basis'][] = ['en' => 'No expenses file is loaded, so pay and overheads start empty. Type them in the Manpower and Expenses steps.',
                'ar' => 'لا يوجد ملف مصروفات، لذلك تبدأ الرواتب والمصروفات فارغة. اكتبها في خطوتي القوى العاملة والمصروفات.'];
        }
        if (! $this->obFromStatements($companyId, $plan, $F)) {
            $F['basis'][] = ['en' => 'No financial statements are loaded, so the opening balance sheet starts empty. Type it in the Opening balance and funding step.',
                'ar' => 'لا توجد قوائم مالية محمّلة، لذلك تبدأ الميزانية الافتتاحية فارغة. اكتبها في خطوة الميزانية الافتتاحية والتمويل.'];
        }
        $F['basis'][] = ['en' => 'Corporate tax is 22.5% (a common Egyptian rate: confirm it), calculated on the profit of the year so far and paid in the month you choose of the following year.',
            'ar' => 'ضريبة الأرباح 22.5% (نسبة شائعة في مصر: تأكد منها)، تُحسب على أرباح السنة حتى تاريخه وتُسدد في الشهر الذي تختاره من السنة التالية.'];

        return FsFinModel::fill($F);
    }

    public function hasExpenses(int $companyId): bool
    {
        return DB::table('ap_expenses')->where('company_id', $companyId)->exists();
    }

    public function hasStatements(int $companyId): bool
    {
        return $this->lastStatementMonth($companyId) !== null;
    }

    private function fromExpenses(array &$F, array $E, array $ms, int $companyId): void
    {
        $last   = max(array_column($E, 'date'));
        $from   = FsPlanModel::addMonthsIso($last, -12);
        $win    = array_values(array_filter($E, fn ($e) => $e['date'] > $from));
        $months = max(1, count(array_unique(array_column($win, 'ym'))));
        $prior  = array_values(array_filter($E, fn ($e) => $e['date'] > FsPlanModel::addMonthsIso($last, -24) && $e['date'] <= $from));
        $isPay  = fn ($e) => (bool) preg_match('/salar|labor|labour|wage|staff|payroll/i', $e['cat'] . ' ' . $e['name']);
        $isHerd = fn ($e) => (bool) preg_match('/feed|medic|vaccin|vet|fodder/i', $e['cat'] . ' ' . $e['name']);
        $sumOf  = function (array $rows): string {
            $t = '0';
            foreach ($rows as $r) {
                $t = bcadd($t, number_format($r['amount'], 2, '.', ''), 2);
            }

            return $t;
        };
        $pay = fn (string $et): float => (float) bcdiv($sumOf(array_filter($win, fn ($e) => $e['etype'] === $et && $isPay($e))), (string) $months, 6);

        if ($pay('COGS') > 0) {
            $F['man'][] = ['cc' => 'Operations', 'title' => 'Farm labor (from your expenses)', 'head' => 1, 'sal' => FsPlanModel::round($pay('COGS') / 1.2), 'hire' => []];
        }
        if ($pay('General') > 0) {
            $F['man'][] = ['cc' => 'General', 'title' => 'Administration (from your expenses)', 'head' => 1, 'sal' => FsPlanModel::round($pay('General') / 1.2), 'hire' => []];
        }
        if ($pay('Marketing') + $pay('Sales') > 0) {
            $F['man'][] = ['cc' => 'Sales & Marketing', 'title' => 'Sales team (from your expenses)', 'head' => 1, 'sal' => FsPlanModel::round(($pay('Marketing') + $pay('Sales')) / 1.2), 'hire' => []];
        }

        $sales  = DB::table('ap_sales')->where('company_id', $companyId)->where('sale_date', '>', $from)->get(['sale_price']);
        $sales12 = (float) $sales->sum(fn ($r) => (float) $r->sale_price);
        $head12 = $sales->count();

        $groups = [];
        foreach ($win as $e) {
            if (! $isPay($e) && ! $isHerd($e)) {
                $groups[$e['etype'] . '|' . $e['cat'] . '|' . $e['name']][] = $e;
            }
        }
        $lines = [];
        foreach ($groups as $k => $rs) {
            [$et, $cat, $name] = explode('|', $k, 3);
            $tot    = (float) $sumOf($rs);
            $method = 'fixed';
            $amt    = FsPlanModel::round($tot / $months);
            if ($et === 'Sales' && preg_match('/commission/i', $cat . $name) && $sales12 > 0) {
                $method = 'pctSales';
                $amt    = FsPlanModel::toFixed($tot / $sales12 * 100, 2);
            } elseif ($et === 'Sales' && preg_match('/transport|deliver/i', $cat . $name) && $head12 > 0) {
                $method = 'perHead';
                $amt    = FsPlanModel::round($tot / $head12);
            }
            $lines[] = ['etype' => $et, 'cat' => $cat, 'name' => $name, 'method' => $method, 'amt' => $amt, 'ym' => $ms[0], 'n' => 1, 'terms' => 'monthly', 'custom' => [['p' => 1, 'd' => 30]]];
        }
        // by expense type, then category (the order of first appearance is kept for equal categories)
        foreach ($lines as $i => &$l) {
            $l['_i'] = $i;
        }
        unset($l);
        usort($lines, fn ($a, $b) => array_search($a['etype'], FsFinModel::ETYPES, true) <=> array_search($b['etype'], FsFinModel::ETYPES, true) ?: strcmp($a['cat'], $b['cat']) ?: $a['_i'] <=> $b['_i']);
        $F['exp'] = array_map(function ($l) { unset($l['_i']); return $l; }, $lines);

        $oh = fn (array $rs): float => (float) $sumOf(array_filter($rs, fn ($e) => ! $isPay($e) && ! $isHerd($e) && $e['etype'] !== 'Sales'));
        $a = $oh($win);
        $b = $oh($prior);
        if ($a > 0 && $b > 0) {
            $F['infl'] = FsPlanModel::clamp(FsPlanModel::toFixed(($a / $b - 1) * 100, 1), 0, 40);
        }
        $F['basis'][] = ['en' => 'Overheads and pay come from the last 12 months of the expenses file (monthly average). Feed, medicine and vaccination are left out because the herd already carries them. Pay lines are one position per cost centre that you should replace with your payroll; the monthly pay shown is the expenses divided by 1.20 (the on-cost).',
            'ar' => 'المصروفات والرواتب مأخوذة من آخر 12 شهراً في ملف المصروفات (متوسط شهري). العلف والدواء والتحصين مستبعدة لأن القطيع يحملها بالفعل. بنود الرواتب وظيفة واحدة لكل مركز تكلفة ويجب استبدالها بكشف الرواتب الفعلي؛ الراتب الشهري المعروض هو المصروف مقسوماً على 1.20 (التكاليف الإضافية).'];
    }

    /** The last month that has statement lines, or null. */
    public function lastStatementMonth(int $companyId): ?string
    {
        $m = DB::table('ap_statement_lines')->where('company_id', $companyId)->max('month');

        return $m ? (string) $m : null;
    }

    /**
     * 📌 OpeningBalanceFromStatements (#83): starts the opening balance from the last month of the uploaded statements.
     * Returns false (and changes nothing) when there are no statements. Everything typed in the opening balance is replaced.
     * Differences from the prototype: the feed and medicine inventory stays in the opening balance (it is not moved into the
     * feed stock step), and the herd stock comes from the opening herd of the plan, not from the statements.
     */
    public function obFromStatements(int $companyId, array $plan, array &$F): bool
    {
        $ym = $this->lastStatementMonth($companyId);
        if ($ym === null) {
            return false;
        }
        $plan = FsPlanModel::fill($plan);
        $ms   = FsPlanModel::months($plan['start'], $plan['n']);
        $rows = DB::table('ap_statement_lines')->where('company_id', $companyId)->where('month', $ym)->get(['statement', 'section', 'line', 'amount'])->all();
        $line = function (string $st, string $secRe, string $re) use ($rows): float {
            $t = '0';
            foreach ($rows as $r) {
                if ($r->statement === $st && preg_match($secRe, (string) $r->section) && preg_match($re, (string) $r->line)) {
                    $t = bcadd($t, number_format((float) $r->amount, 2, '.', ''), 2);
                }
            }

            return (float) $t;
        };
        $B   = fn (string $sec, string $re): float => $line('Balance Sheet', $sec, $re);
        $CA  = '/^current assets/i';
        $NCA = '/^non-current assets/i';
        $CL  = '/^current liabilities/i';
        $NCL = '/^non-current liabilities/i';
        $EQ  = '/^equity/i';

        $F['ob'] = FsFinModel::obState(['nextId' => $F['ob']['nextId'] ?? 100]);
        $ob      = &$F['ob'];
        $id      = function () use (&$ob): int { return $ob['nextId'] = ($ob['nextId'] ?? 100) + 1; };
        $ob['cash'] = $B($CA, '/cash|bank/i');
        $ob['inv']  = $B($CA, '/feed|medicine/i');
        $ob['items']['recv']['amt']    = $B($CA, '/receivable/i');
        $ob['items']['prepaid']['amt'] = $B($CA, '/prepay/i');
        $tax = $B($CL, '/income tax|tax payable/i');
        $ob['items']['supPay']['amt'] = $B($CL, '/payable/i') - $tax;
        $ob['items']['expPay']['amt'] = $B($CL, '/accrued/i');
        $ob['items']['citPay']['amt'] = $tax;

        $acc   = abs($B($NCA, '/accumulated/i'));
        $land  = $B($NCA, '/land/i');
        $build = $B($NCA, '/build|pen/i');
        $mach  = $B($NCA, '/machin|vehicle/i');
        $dep   = FsPlanModel::round($line('Income Statement', '/depreciation/i', '/./'));
        $gross = $build + $mach;
        $ob['fa'] = [];
        if ($land) {
            $ob['fa'][] = ['id' => $id(), 'name' => 'Land', 'cat' => 'land', 'gross' => $land, 'acc' => 0, 'rem' => 0, 'dep' => null];
        }
        if ($build) {
            $ob['fa'][] = ['id' => $id(), 'name' => 'Buildings and pens', 'cat' => 'building', 'gross' => $build, 'acc' => FsPlanModel::round($acc * $build / max(1, $gross)), 'rem' => 120, 'dep' => null];
        }
        if ($mach) {
            $a   = FsPlanModel::round($acc * $mach / max(1, $gross));
            $nbv = $mach - $a;
            $ob['fa'][] = ['id' => $id(), 'name' => 'Machinery and vehicles', 'cat' => 'machines', 'gross' => $mach, 'acc' => $a, 'rem' => ($dep > 0 && $nbv > 0) ? max(1, FsPlanModel::round($nbv / $dep)) : 60, 'dep' => null];
        }

        $st   = $B($CL, '/loan|borrow|overdraft/i');
        $lt   = $B($NCL, '/loan|borrow|debt/i');
        $intr = $line('Income Statement', '/finance/i', '/./');
        $rate = ($st + $lt) > 0 && $intr > 0 ? FsPlanModel::clamp(FsPlanModel::toFixed($intr * 12 / ($st + $lt), 4), 0, 0.6) : 0.18;
        $ob['loans'] = [];
        if ($st > 0) {
            $ob['loans'][] = ['id' => $id(), 'name' => 'Existing short-term loans', 'bal' => FsPlanModel::round($st), 'rate' => $rate, 'inst' => FsPlanModel::round($st / 12), 'iv' => 'm', 'next' => $ms[0], 'incl' => false, 'acc' => 0];
        }
        if ($lt > 0) {
            $ob['loans'][] = ['id' => $id(), 'name' => 'Existing long-term loans', 'bal' => FsPlanModel::round($lt), 'rate' => $rate, 'inst' => FsPlanModel::round($lt / 36), 'iv' => 'm', 'next' => $ms[0], 'incl' => false, 'acc' => 0];
        }
        $ob['eq'] = ['paid' => $B($EQ, '/paid|capital/i'), 'legal' => 0, 're' => 0];
        $ob['free'] = ['oca' => [], 'onc' => [], 'ocl' => [], 'eq' => []];
        $ob['ok'] = false;
        unset($ob);
        $O = (new FsStatementsEngine())->openingBalance($plan, FsFinModel::fill($F));
        $F['ob']['eq']['re'] = FsPlanModel::round((float) bcsub(bcsub($O['assets0'], $O['liab0'], 6), (string) $F['ob']['eq']['paid'], 6));

        $F['basis'] = array_values(array_filter($F['basis'] ?? [], fn ($b) => ! str_starts_with((string) ($b['en'] ?? ''), 'Opening balance sheet taken')));
        $pc = rtrim(rtrim(number_format($rate * 100, 1, '.', ''), '0'), '.');
        $F['basis'][] = ['en' => "Opening balance sheet taken from the statements you entered, {$ym}. The loan interest rate ({$pc}% a year) is worked out from the finance cost and the loans in the same statements; instalments are an assumption (12 and 36 monthly instalments): change them. Livestock inventory comes from the opening herd of the plan, not from the statements, and retained earnings is set so that the sheet balances.",
            'ar' => "الميزانية الافتتاحية مأخوذة من القوائم المالية التي أدخلتها، شهر {$ym}. سعر الفائدة على القروض ({$pc}% سنوياً) محسوب من تكلفة التمويل والقروض في القوائم نفسها؛ الأقساط افتراض (12 و36 قسطاً شهرياً): عدّلها. مخزون الماشية يأتي من القطيع الافتتاحي في الخطة وليس من القوائم، والأرباح المحتجزة مضبوطة ليتوازن الميزان."];

        return true;
    }

    /** @return array[] date, ym, etype, cat, name, amount */
    private function expenseRows(int $companyId): array
    {
        $out = [];
        foreach (DB::table('ap_expenses')->where('company_id', $companyId)->orderBy('expense_date')->orderBy('id')->get(['expense_date', 'expense_type', 'category', 'name', 'amount']) as $r) {
            $d = substr((string) $r->expense_date, 0, 10);
            $out[] = ['date' => $d, 'ym' => substr($d, 0, 7), 'etype' => (string) $r->expense_type, 'cat' => (string) $r->category, 'name' => (string) $r->name, 'amount' => (float) $r->amount];
        }

        return $out;
    }
}
