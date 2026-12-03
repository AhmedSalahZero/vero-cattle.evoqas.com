<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ApRatioReports — the four ratio groups (r1 … r4, sixteen ratios)
//
//  📌 METHODOLOGY REFERENCE: ApAnalyticalReports (#58) — section "Ratios"
//    r1 ApLiquidityRatios  r2 ApProfitabilityRatios  r3 ApLeverageRatios  r4 ApEfficiencyRatios
//
//  Input $c['stmt']: statement lines {statement, section, line, month, amount}
//  Per month the statements are reduced to the figures the ratios need
//  (revenue, cost of sales, gross profit, operating profit, net income, finance cost,
//   current assets/liabilities, total assets/liabilities, equity, cash, receivables,
//   herd, payables). Profit-based ratios use one month x 12 where marked "annualised".
// ══════════════════════════════════════════════════════════════════

class ApRatioReports
{
    public const IS = 'Income Statement';
    public const BS = 'Balance Sheet';

    public function __construct(private ApReportKit $k) {}

    public function run(string $id, array $c): array
    {
        $keys = match ($id) {
            'r1' => ['cur', 'quick', 'cash', 'wc'],
            'r2' => ['gm', 'om', 'nm', 'roa', 'roe'],
            'r3' => ['de', 'da', 'ic'],
            default => ['at', 'hd', 'rd', 'pd', 'ccc'],
        };
        $title = match ($id) {
            'r1' => $this->k->t('Liquidity ratios', 'نسب السيولة'),
            'r2' => $this->k->t('Profitability ratios', 'نسب الربحية'),
            'r3' => $this->k->t('Leverage ratios', 'نسب المديونية'),
            default => $this->k->t('Efficiency ratios', 'نسب الكفاءة'),
        };
        return $this->report($keys, $title, $c);
    }

    /** Statement lines → per-month figures. */
    public function figures(array $lines): array
    {
        $sec = [];   // [statement][month][section] => sum
        $months = [];
        foreach ($lines as $l) {
            $months[$l['month']] = true;
            $sec[$l['statement']][$l['month']][$l['section']] = bcadd($sec[$l['statement']][$l['month']][$l['section']] ?? '0', (string) $l['amount'], 4);
        }
        $ln = function (string $st, string $secRe, string $re, string $ym) use ($lines) {
            $t = '0';
            foreach ($lines as $l) {
                if ($l['statement'] === $st && $l['month'] === $ym && preg_match($secRe, $l['section']) && preg_match($re, $l['line'])) {
                    $t = bcadd($t, (string) $l['amount'], 4);
                }
            }
            return (float) $t;
        };
        $out = [];
        $ms = array_keys($months);
        sort($ms);
        foreach ($ms as $ym) {
            $v = fn (string $s) => (float) ($sec[self::IS][$ym][$s] ?? 0);
            $b = fn (string $s) => (float) ($sec[self::BS][$ym][$s] ?? 0);
            $gp = $v('Revenue') - $v('Cost of sales');
            $ebit = $gp - $v('Selling and marketing expenses') - $v('General and administrative expenses') - $v('Depreciation');
            $pbt = $ebit + $v('Other income / (expense)') - $v('Finance cost');
            $debt = 0.0;
            foreach ($lines as $l) {
                if ($l['statement'] === self::BS && $l['month'] === $ym && preg_match('/liabilit/i', $l['section']) && preg_match('/loan|borrow|overdraft|debt/i', $l['line'])) {
                    $debt += (float) $l['amount'];
                }
            }
            $out[$ym] = [
                'rev' => $v('Revenue'), 'cos' => $v('Cost of sales'), 'gp' => $gp, 'ebit' => $ebit, 'ni' => $pbt - $v('Income tax'), 'fin' => $v('Finance cost'),
                'ca' => $b('Current assets'), 'cl' => $b('Current liabilities'),
                'ta' => $b('Current assets') + $b('Non-current assets'), 'tl' => $b('Current liabilities') + $b('Non-current liabilities'), 'eq' => $b('Equity'),
                'cash' => $ln(self::BS, '/^current assets/i', '/cash|bank/i', $ym), 'ar' => $ln(self::BS, '/^current assets/i', '/receivable/i', $ym),
                'herd' => $ln(self::BS, '/^current assets/i', '/livestock|herd|cattle/i', $ym), 'ap' => $ln(self::BS, '/^current liabilities/i', '/payable/i', $ym), 'debt' => $debt,
            ];
        }
        return $out;
    }

    /** Definition of every ratio: label, formula, format, getter, flag rule, reading. */
    public function defs(): array
    {
        $k = $this->k;
        $F = fn (callable $good, callable $watch) => fn ($v) => $good($v) ? 'good' : ($watch($v) ? 'watch' : 'weak');
        return [
            'cur' => ['l' => $k->t('Current ratio', 'نسبة التداول'), 'f' => $k->t('Current assets / current liabilities', 'الأصول المتداولة ÷ الخصوم المتداولة'), 'fm' => 'x', 'get' => fn ($o) => $o['cl'] ? $o['ca'] / $o['cl'] : null, 'flag' => $F(fn ($v) => $v >= 1.5, fn ($v) => $v >= 1), 'rd' => fn ($v) => $v >= 1.5 ? $k->t('Comfortable cover of short-term debts.', 'تغطية مريحة للديون قصيرة الأجل.') : ($v >= 1 ? $k->t('Covers short-term debts, with little room.', 'تغطي الديون قصيرة الأجل بهامش ضيق.') : $k->t('Short-term debts exceed short-term assets.', 'الديون قصيرة الأجل أكبر من الأصول قصيرة الأجل.'))],
            'quick' => ['l' => $k->t('Quick ratio', 'النسبة السريعة'), 'f' => $k->t('(Cash + receivables) / current liabilities', '(النقد + الذمم المدينة) ÷ الخصوم المتداولة'), 'fm' => 'x', 'get' => fn ($o) => $o['cl'] ? ($o['cash'] + $o['ar']) / $o['cl'] : null, 'flag' => $F(fn ($v) => $v >= 1, fn ($v) => $v >= 0.6), 'rd' => fn ($v) => $v >= 1 ? $k->t('Cash and receivables alone cover short-term debts.', 'النقد والذمم وحدهما يغطيان الديون قصيرة الأجل.') : $k->t('Short-term debts depend on selling cattle to be paid.', 'سداد الديون قصيرة الأجل يعتمد على بيع الماشية.')],
            'cash' => ['l' => $k->t('Cash ratio', 'نسبة النقد'), 'f' => $k->t('Cash / current liabilities', 'النقد ÷ الخصوم المتداولة'), 'fm' => 'x', 'get' => fn ($o) => $o['cl'] ? $o['cash'] / $o['cl'] : null, 'flag' => $F(fn ($v) => $v >= 0.3, fn ($v) => $v >= 0.1), 'rd' => fn ($v) => $v >= 0.3 ? $k->t('A healthy cash cushion.', 'وسادة نقدية جيدة.') : $k->t('Little cash against short-term debts.', 'نقد قليل مقابل الديون قصيرة الأجل.')],
            'wc' => ['l' => $k->t('Working capital (EGP)', 'رأس المال العامل (جنيه)'), 'f' => $k->t('Current assets - current liabilities', 'الأصول المتداولة - الخصوم المتداولة'), 'fm' => 'egp', 'get' => fn ($o) => $o['ca'] - $o['cl'], 'flag' => fn ($v) => $v >= 0 ? 'good' : 'weak', 'rd' => fn ($v) => $v >= 0 ? $k->t('Positive working capital.', 'رأس مال عامل موجب.') : $k->t('Negative working capital.', 'رأس مال عامل سالب.')],
            'gm' => ['l' => $k->t('Gross margin', 'هامش الربح الإجمالي'), 'f' => $k->t('Gross profit / revenue', 'الربح الإجمالي ÷ الإيراد'), 'fm' => 'pct', 'get' => fn ($o) => $o['rev'] ? $o['gp'] / $o['rev'] * 100 : null, 'flag' => null, 'rd' => fn ($v) => $k->t('Share of sales left after purchase, feed, medicine and direct labor.', 'حصة المبيعات المتبقية بعد الشراء والعلف والدواء والعمالة المباشرة.')],
            'om' => ['l' => $k->t('Operating margin', 'هامش التشغيل'), 'f' => $k->t('Operating profit / revenue', 'ربح التشغيل ÷ الإيراد'), 'fm' => 'pct', 'get' => fn ($o) => $o['rev'] ? $o['ebit'] / $o['rev'] * 100 : null, 'flag' => $F(fn ($v) => $v >= 10, fn ($v) => $v > 0), 'rd' => fn ($v) => $v >= 10 ? $k->t('Healthy operating result.', 'نتيجة تشغيل جيدة.') : ($v > 0 ? $k->t('Thin operating result.', 'نتيجة تشغيل ضعيفة.') : $k->t('Operating loss.', 'خسارة تشغيلية.'))],
            'nm' => ['l' => $k->t('Net margin', 'هامش صافي الربح'), 'f' => $k->t('Net income / revenue', 'صافي الدخل ÷ الإيراد'), 'fm' => 'pct', 'get' => fn ($o) => $o['rev'] ? $o['ni'] / $o['rev'] * 100 : null, 'flag' => $F(fn ($v) => $v >= 8, fn ($v) => $v > 0), 'rd' => fn ($v) => $v >= 8 ? $k->t('Strong bottom line.', 'صافي ربح قوي.') : ($v > 0 ? $k->t('Small profit after financing and tax.', 'ربح صغير بعد التمويل والضريبة.') : $k->t('Loss after financing and tax.', 'خسارة بعد التمويل والضريبة.'))],
            'roa' => ['l' => $k->t('Return on assets (annualised)', 'العائد على الأصول (سنوي)'), 'f' => $k->t('Net income x 12 / total assets', 'صافي الدخل × 12 ÷ إجمالي الأصول'), 'fm' => 'pct', 'get' => fn ($o) => $o['ta'] ? $o['ni'] * 12 / $o['ta'] * 100 : null, 'flag' => $F(fn ($v) => $v >= 8, fn ($v) => $v > 0), 'rd' => fn ($v) => $k->t('Annual profit earned on every 100 EGP of assets.', 'الربح السنوي لكل 100 جنيه من الأصول.')],
            'roe' => ['l' => $k->t('Return on equity (annualised)', 'العائد على حقوق الملكية (سنوي)'), 'f' => $k->t('Net income x 12 / equity', 'صافي الدخل × 12 ÷ حقوق الملكية'), 'fm' => 'pct', 'get' => fn ($o) => $o['eq'] ? $o['ni'] * 12 / $o['eq'] * 100 : null, 'flag' => $F(fn ($v) => $v >= 12, fn ($v) => $v > 0), 'rd' => fn ($v) => $k->t("Annual profit earned on the owners' capital.", 'الربح السنوي على رأس مال الملاك.')],
            'de' => ['l' => $k->t('Debt to equity', 'الديون إلى حقوق الملكية'), 'f' => $k->t('Total liabilities / equity', 'إجمالي الخصوم ÷ حقوق الملكية'), 'fm' => 'x', 'get' => fn ($o) => $o['eq'] ? $o['tl'] / $o['eq'] : null, 'flag' => $F(fn ($v) => $v <= 1, fn ($v) => $v <= 2), 'rd' => fn ($v) => $v <= 1 ? $k->t('Equity funds most of the business.', 'حقوق الملكية تمول معظم النشاط.') : ($v <= 2 ? $k->t('Borrowing is meaningful.', 'الاقتراض ملحوظ.') : $k->t('Heavily financed by borrowing.', 'تمويل بالاقتراض بشكل كبير.'))],
            'da' => ['l' => $k->t('Debt to assets', 'الديون إلى الأصول'), 'f' => $k->t('Total liabilities / total assets', 'إجمالي الخصوم ÷ إجمالي الأصول'), 'fm' => 'pct', 'get' => fn ($o) => $o['ta'] ? $o['tl'] / $o['ta'] * 100 : null, 'flag' => $F(fn ($v) => $v <= 50, fn ($v) => $v <= 70), 'rd' => fn ($v) => $k->t('Share of assets funded by creditors.', 'حصة الأصول الممولة من الدائنين.')],
            'ic' => ['l' => $k->t('Interest coverage', 'تغطية الفوائد'), 'f' => $k->t('Operating profit / finance cost', 'ربح التشغيل ÷ تكلفة التمويل'), 'fm' => 'x', 'get' => fn ($o) => $o['fin'] ? $o['ebit'] / $o['fin'] : null, 'flag' => $F(fn ($v) => $v >= 3, fn ($v) => $v >= 1.5), 'rd' => fn ($v) => $v >= 3 ? $k->t('Operating profit covers interest several times.', 'ربح التشغيل يغطي الفوائد عدة مرات.') : ($v >= 1.5 ? $k->t('Interest is covered, with limited room.', 'الفوائد مغطاة بهامش محدود.') : $k->t('Interest is barely covered or not covered.', 'الفوائد بالكاد مغطاة أو غير مغطاة.'))],
            'at' => ['l' => $k->t('Asset turnover (annualised)', 'دوران الأصول (سنوي)'), 'f' => $k->t('Revenue x 12 / total assets', 'الإيراد × 12 ÷ إجمالي الأصول'), 'fm' => 'x', 'get' => fn ($o) => $o['ta'] ? $o['rev'] * 12 / $o['ta'] : null, 'flag' => null, 'rd' => fn ($v) => $k->t('Sales produced by each 1 EGP of assets in a year.', 'المبيعات الناتجة عن كل جنيه من الأصول في السنة.')],
            'hd' => ['l' => $k->t('Herd days on hand', 'أيام القطيع'), 'f' => $k->t('Livestock inventory / cost of sales x 30', 'مخزون الماشية ÷ تكلفة المبيعات × 30'), 'fm' => 'days', 'get' => fn ($o) => $o['cos'] ? $o['herd'] / $o['cos'] * 30 : null, 'flag' => null, 'rd' => fn ($v) => $k->t('How many days of cost of sales are held as cattle on the farm.', 'كم يوماً من تكلفة المبيعات محتجزة كماشية في المزرعة.')],
            'rd' => ['l' => $k->t('Receivable days', 'أيام التحصيل'), 'f' => $k->t('Receivables / revenue x 30', 'الذمم المدينة ÷ الإيراد × 30'), 'fm' => 'days', 'get' => fn ($o) => $o['rev'] ? $o['ar'] / $o['rev'] * 30 : null, 'flag' => $F(fn ($v) => $v <= 30, fn ($v) => $v <= 60), 'rd' => fn ($v) => $v <= 30 ? $k->t('Customers pay quickly.', 'العملاء يسددون بسرعة.') : ($v <= 60 ? $k->t('Customers take 1 to 2 months to pay.', 'العملاء يسددون خلال شهر إلى شهرين.') : $k->t('Slow collection.', 'تحصيل بطيء.'))],
            'pd' => ['l' => $k->t('Payable days', 'أيام السداد'), 'f' => $k->t('Payables / cost of sales x 30', 'الذمم الدائنة ÷ تكلفة المبيعات × 30'), 'fm' => 'days', 'get' => fn ($o) => $o['cos'] ? $o['ap'] / $o['cos'] * 30 : null, 'flag' => null, 'rd' => fn ($v) => $k->t('How long suppliers wait to be paid.', 'كم ينتظر الموردون ليتم سدادهم.')],
            'ccc' => ['l' => $k->t('Cash conversion cycle', 'دورة تحويل النقد'), 'f' => $k->t('Herd days + receivable days - payable days', 'أيام القطيع + أيام التحصيل - أيام السداد'), 'fm' => 'days', 'get' => fn ($o) => ($o['cos'] && $o['rev']) ? $o['herd'] / $o['cos'] * 30 + $o['ar'] / $o['rev'] * 30 - $o['ap'] / $o['cos'] * 30 : null, 'flag' => null, 'rd' => fn ($v) => $k->t('Days between paying for cattle and feed and collecting cash from the sale.', 'الأيام بين دفع ثمن الماشية والعلف وتحصيل النقد من البيع.')],
        ];
    }

    private function rf(array $r, ?float $v): string
    {
        if ($v === null) {
            return '';
        }
        $k = $this->k;
        return match ($r['fm']) {
            'x' => $k->fmt($v, 2) . ' x',
            'pct' => $k->fmt($v, 1) . '%',
            'days' => $k->fmt($v, 0) . $k->t(' days', ' يوم'),
            default => $k->fmt($v, 0),
        };
    }

    private function ymShort(string $ym): string
    {
        return $this->k->monthLabel($ym);
    }

    private function report(array $keys, string $title, array $c): array
    {
        $k = $this->k;
        if (! $c['stmt']) {
            return $k->nodata('statements');
        }
        $F = $this->figures($c['stmt']);
        $all = array_keys($F);
        $ms = array_values(array_filter($all, fn ($ym) => $ym >= substr($c['from'], 0, 7) && $ym <= substr($c['to'], 0, 7)));
        if (! $ms) {
            return $k->empty($k->t('The statements have no months inside this period. They cover ', 'القوائم المالية ليس بها شهور داخل هذه الفترة. هي تغطي ') . $this->ymShort($all[0]) . ' → ' . $this->ymShort($all[count($all) - 1]) . $k->t('. Change the period above or the months in the Data tab.', '. غيّر الفترة أعلاه أو الشهور في تبويب البيانات.'));
        }
        $D = $this->defs();
        $last = $ms[count($ms) - 1];
        $show = array_slice($ms, -12);
        $cls = ['good' => 'ok', 'watch' => 'warn', 'weak' => 'warn'];
        $lab = ['good' => $k->t('Good', 'جيد'), 'watch' => $k->t('Watch', 'انتبه'), 'weak' => $k->t('Weak', 'ضعيف')];

        $tiles = [];
        $rows = [];
        foreach ($keys as $key) {
            $r = $D[$key];
            $v = $r['get']($F[$last]);
            $fl = ($v !== null && $r['flag']) ? $r['flag']($v) : null;
            $tiles[] = $k->tile($r['l'], $this->rf($r, $v) ?: 'n/a', $this->ymShort($last) . ($fl ? ', ' . $lab[$fl] : ''), $fl ? $cls[$fl] : '');
            $row = ['g' => $r['l'], 'f' => $r['f'], 'fl' => $fl ? ['t' => $lab[$fl], 'c' => $fl] : null, 'rd' => $v === null ? '' : $r['rd']($v)];
            foreach ($show as $i => $ym) {
                $row['m' . $i] = $this->rf($r, $r['get']($F[$ym]));
            }
            $rows[] = $row;
        }
        $cols = [$k->col('g', $k->t('Ratio', 'النسبة')), $k->col('fl', $k->t('Latest', 'الأحدث'), 'badge'), $k->col('rd', $k->t('Reading', 'القراءة')), $k->col('f', $k->t('Formula', 'المعادلة'))];
        foreach ($show as $i => $ym) {
            $cols[] = $k->col('m' . $i, $this->ymShort($ym));
        }
        $charts = [];
        foreach (array_slice($keys, 0, 4) as $key) {
            $r = $D[$key];
            $charts[] = $k->chart($r['l'], 'lines', ['labels' => array_map(fn ($ym) => $this->ymShort($ym), $ms), 'series' => [['name' => $r['l'], 'v' => array_map(fn ($ym) => $r['get']($F[$ym]), $ms)]], 'unit' => match ($r['fm']) { 'x' => $k->t('times', 'مرة'), 'pct' => '%', 'days' => $k->t('days', 'يوم'), default => 'EGP' }, 'digits' => 2]);
        }

        return ['missing' => [], 'tiles' => $tiles, 'charts' => $charts, 'tables' => [$k->table($title . $k->t(' by month', ' بالشهر'), $cols, $rows)], 'notes' => [$k->note($k->t('Ratios come from the financial statements entered in the Data tab. Ratios that use profit are annualised from one month. "Good", "Watch" and "Weak" use common rules of thumb and are only a guide for discussion.', 'النسب مأخوذة من القوائم المالية المدخلة في تبويب البيانات. النسب التي تستخدم الربح تُحسب سنوياً من شهر واحد. "جيد" و"انتبه" و"ضعيف" قواعد عامة للاسترشاد والنقاش فقط.'))]];
    }
}
