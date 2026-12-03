<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  ApReportService — the catalogue of the 22 analytical reports,
//  the data each one needs, and the Excel export of a result.
//
//  📌 METHODOLOGY REFERENCE: ApAnalyticalReports (#58)
//
//  catalog($lang, $companyId)    reports, groups, options and defaults
//  run($companyId, $id, $input)  one report for the period chosen
//  export($result)               the result as an .xlsx file (string)
// ══════════════════════════════════════════════════════════════════

class ApReportService
{
    public const GROUPS = ['sales', 'pur', 'exp', 'rat'];

    public function __construct(
        private ApOverviewService $overview,
        private ApWorkbookWriter $writer,
    ) {}

    // ── Catalogue ────────────────────────────────────────────────────

    public function catalog(string $lang, array $types = []): array
    {
        $k = new ApReportKit($lang);
        $gran = $k->granOptions();
        $metrics = array_map(fn ($m) => [$m, $k->metricInfo($m)['l']], ApReportKit::METRICS);
        $typeOpts = array_merge([['all', $k->t('All cattle types', 'كل أنواع الماشية')]], array_map(fn ($t) => [$t, $t], $types));
        $etypes = array_map(fn ($t) => [$t, $t], ApReportKit::ETYPES);
        $treat = fn ($def, $opts) => ['v' => $k->t('Variable', 'متغير'), 'f' => $k->t('Fixed', 'ثابت'), 'ig' => $k->t('Already in the sales file', 'موجود في ملف المبيعات')];
        $tr = $treat(null, null);
        $p = fn (string $key, string $label, array $opts, string $def) => ['k' => $key, 'l' => $label, 'opts' => $opts, 'def' => $def];
        $rep = fn (string $id, string $grp, array $needs, bool $cmp, string $en, string $ar, string $den, string $dar, array $params = []) => ['id' => $id, 'group' => $grp, 'needs' => $needs, 'cmp' => $cmp, 'title' => $k->t($en, $ar), 'desc' => $k->t($den, $dar), 'params' => $params];

        return [
            'groups' => [
                ['id' => 'sales', 'label' => $k->t('Sales', 'المبيعات')],
                ['id' => 'pur', 'label' => $k->t('Purchasing', 'المشتريات')],
                ['id' => 'exp', 'label' => $k->t('Expenses', 'المصروفات')],
                ['id' => 'rat', 'label' => $k->t('Ratios', 'النسب المالية')],
            ],
            'reports' => [
                $rep('s1', 'sales', ['sales'], false, 'Trend over time', 'الاتجاه عبر الزمن', 'How sales, head sold, price per kg and margin move month by month, quarter by quarter or year by year.', 'كيف تتحرك المبيعات والرؤوس وسعر الكيلو والهامش شهراً بشهر أو ربعاً بربع أو سنة بسنة.', [$p('metric', $k->t('Measure', 'المقياس'), $metrics, 'sales'), $p('gran', $k->t('Period', 'الفترة'), $gran, 'month')]),
                $rep('s2', 'sales', ['sales'], true, 'Sales breakdown', 'تحليل المبيعات', 'Where sales and margin come from: by cattle type, customer, feeding duration, sale weight band or year.', 'من أين تأتي المبيعات والهامش: حسب النوع أو العميل أو مدة التسمين أو شريحة الوزن أو السنة.', [$p('dim', $k->t('Group by', 'التجميع حسب'), $k->dimOptions(['type', 'cust', 'dur', 'wb', 'y']), 'type'), $p('metric', $k->t('Chart measure', 'مقياس الرسم'), array_values(array_filter($metrics, fn ($m) => in_array($m[0], ['sales', 'head', 'kg', 'gp'], true))), 'sales')]),
                $rep('s3', 'sales', ['sales'], false, 'Two-dimension matrix', 'مصفوفة ببعدين', 'Cross two groupings, for example customers against cattle types, and see where the money and the margin are.', 'قاطع تجميعين، مثل العملاء مقابل الأنواع، وانظر أين المال والهامش.', [$p('rowd', $k->t('Rows', 'الصفوف'), $k->dimOptions(['cust', 'type', 'dur', 'wb', 'y']), 'cust'), $p('cold', $k->t('Columns', 'الأعمدة'), $k->dimOptions(['type', 'cust', 'dur', 'wb', 'y']), 'type'), $p('metric', $k->t('Measure', 'المقياس'), $metrics, 'sales')]),
                $rep('s4', 'sales', ['sales'], false, 'Price per kg', 'سعر الكيلو', 'Purchase price against sale price per kg of live weight, and the spread between them.', 'سعر الشراء مقابل سعر البيع للكيلو من الوزن الحي، والفارق بينهما.', [$p('gran', $k->t('Period', 'الفترة'), $gran, 'month')]),
                $rep('s5', 'sales', ['sales'], false, 'Margin per head', 'الهامش للرأس', 'How much each head earns after purchase, feed and medicine, and how widely it varies.', 'كم يربح كل رأس بعد الشراء والعلف والدواء، ومدى تفاوته.', [$p('dim', $k->t('Group by', 'التجميع حسب'), $k->dimOptions(['type', 'cust', 'dur', 'y']), 'type')]),
                $rep('s6', 'sales', ['sales'], false, 'Feeding duration and daily gain', 'مدة التسمين والزيادة اليومية', 'How long head stay on feed against how fast they grow and what they earn.', 'كم تبقى الرؤوس على العلف مقابل سرعة نموها وما تربحه.', [$p('type', $k->t('Cattle type', 'نوع الماشية'), $typeOpts, 'all')]),
                $rep('s7', 'sales', ['sales'], true, 'Customers: concentration and loyalty', 'العملاء: التركز والولاء', 'How dependent sales are on a few customers, which are new or repeating, and which stopped buying.', 'مدى اعتماد المبيعات على قلة من العملاء، أيهم جديد أو متكرر، ومن توقف عن الشراء.'),
                $rep('s8', 'sales', ['sales'], false, 'Seasonality', 'الموسمية', 'Which calendar months sell the most head, at which price per kg, and with which margin.', 'أي شهور التقويم تبيع أكثر، بأي سعر للكيلو وبأي هامش.'),
                $rep('s9', 'sales', ['sales'], false, 'Herd flow', 'حركة القطيع', 'Head bought, sold and on the farm month by month, and herd turnover.', 'الرؤوس المشتراة والمباعة وفي المزرعة شهراً بشهر، ودوران القطيع.'),
                $rep('p1', 'pur', ['purchases'], true, 'Purchases by supplier', 'المشتريات حسب المورد', 'Who the cattle are bought from, how much is spent with each supplier, and at what price per kg.', 'ممن تُشترى الماشية، وكم يُنفق مع كل مورد، وبأي سعر للكيلو.'),
                $rep('p2', 'pur', ['purchases'], true, 'Purchases by cattle type', 'المشتريات حسب النوع', 'How much of each cattle type is bought, the average weight and the price per kg and per head.', 'كم يُشترى من كل نوع، ومتوسط الوزن وسعر الكيلو وسعر الرأس.'),
                $rep('p3', 'pur', ['purchases'], false, 'Purchase price per kg over time', 'سعر الشراء للكيلو عبر الزمن', 'How the price paid per kg of live weight moves, for all purchases and for the main cattle types.', 'كيف يتحرك السعر المدفوع للكيلو الحي، لكل المشتريات ولأهم الأنواع.', [$p('gran', $k->t('Period', 'الفترة'), $gran, 'month')]),
                $rep('p4', 'pur', ['purchases'], false, 'Best months to buy', 'أفضل شهور الشراء', 'Which calendar months have the lowest price per kg and how much is bought in each.', 'أي الشهور أقل سعراً للكيلو وكم يُشترى في كل منها.'),
                $rep('e1', 'exp', ['expenses'], true, 'Cost breakdown', 'تحليل التكاليف', 'Where the money goes: by expense type, by category or by item.', 'أين يذهب المال: حسب نوع المصروف أو التصنيف أو البند.', [$p('level', $k->t('Level', 'المستوى'), [['etype', $k->t('Expense type', 'نوع المصروف')], ['cat', $k->t('Category', 'التصنيف')], ['name', $k->t('Item', 'البند')]], 'etype')]),
                $rep('e2', 'exp', ['expenses'], false, 'Biggest cost items', 'أكبر بنود التكلفة', 'The individual cost items ranked by amount, with the cumulative share.', 'بنود التكلفة مرتبة بالمبلغ مع الحصة التراكمية.', [$p('n', $k->t('Show', 'عرض'), [['15', $k->t('Top 15', 'أكبر 15')], ['25', $k->t('Top 25', 'أكبر 25')], ['50', $k->t('Top 50', 'أكبر 50')]], '25'), $p('et', $k->t('Expense type', 'نوع المصروف'), array_merge([['all', $k->t('All types', 'كل الأنواع')]], $etypes), 'all')]),
                $rep('e3', 'exp', ['expenses'], false, 'Cost trend', 'اتجاه التكاليف', 'How expenses move over time, in total and by expense type.', 'كيف تتحرك المصروفات عبر الزمن، إجمالاً وحسب النوع.', [$p('gran', $k->t('Period', 'الفترة'), $gran, 'month')]),
                $rep('e4', 'exp', ['expenses', 'sales'], false, 'Fixed, variable and break-even', 'ثابت ومتغير والتعادل', 'Splits costs into fixed and variable, then works out the sales needed to break even.', 'يقسم التكاليف إلى ثابتة ومتغيرة ثم يحسب المبيعات اللازمة للتعادل.', [$p('cogs', $k->t('COGS expenses', 'مصروفات تكلفة المبيعات'), [['ig', $tr['ig']], ['v', $tr['v']], ['f', $tr['f']]], 'ig'), $p('mkt', $k->t('Marketing', 'التسويق'), [['f', $tr['f']], ['v', $tr['v']]], 'f'), $p('sal', $k->t('Sales', 'المبيعات'), [['v', $tr['v']], ['f', $tr['f']]], 'v'), $p('gen', $k->t('General', 'عامة'), [['f', $tr['f']], ['v', $tr['v']]], 'f')]),
                $rep('e5', 'exp', ['expenses', 'sales'], false, 'Cost per head and per kg', 'التكلفة للرأس وللكيلو', 'Expenses divided by the head and the kilograms sold in the same period.', 'المصروفات مقسومة على الرؤوس والكيلوجرامات المباعة في نفس الفترة.', [$p('gran', $k->t('Period', 'الفترة'), $gran, 'quarter'), $p('scope', $k->t('Expenses', 'المصروفات'), [['all', $k->t('All expenses', 'كل المصروفات')], ['opex', $k->t('Without COGS-type expenses', 'بدون مصروفات تكلفة المبيعات')]], 'opex')]),
                $rep('r1', 'rat', ['statements'], false, 'Liquidity ratios', 'نسب السيولة', 'Can the farm pay what it owes in the short term?', 'هل تستطيع المزرعة سداد التزاماتها قصيرة الأجل؟'),
                $rep('r2', 'rat', ['statements'], false, 'Profitability ratios', 'نسب الربحية', 'How much of every pound of sales is kept as profit, and what assets and capital earn.', 'كم يبقى من كل جنيه مبيعات كربح، وما تحققه الأصول ورأس المال.'),
                $rep('r3', 'rat', ['statements'], false, 'Leverage ratios', 'نسب المديونية', 'How much of the business is funded by borrowing, and whether profit covers the interest.', 'كم من النشاط ممول بالاقتراض وهل يغطي الربح الفوائد.'),
                $rep('r4', 'rat', ['statements'], false, 'Efficiency ratios', 'نسب الكفاءة', 'How well assets, the herd, customers and suppliers are managed, and how long cash is tied up.', 'كفاءة إدارة الأصول والقطيع والعملاء والموردين ومدة احتجاز النقد.'),
            ],
        ];
    }

    public function find(string $id, string $lang = 'en'): ?array
    {
        foreach ($this->catalog($lang)['reports'] as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        return null;
    }

    /** Cattle types present in the sales, most head first. */
    public function saleTypes(int $companyId): array
    {
        return DB::table('ap_sales')->where('company_id', $companyId)->groupBy('cattle_type')->orderByRaw('count(*) desc')->pluck('cattle_type')->all();
    }

    /** Chosen options, each checked against the allowed list (anything else → the default). */
    public function cleanParams(array $report, array $given): array
    {
        $out = [];
        foreach ($report['params'] as $p) {
            $allowed = array_map(fn ($o) => (string) $o[0], $p['opts']);
            $v = isset($given[$p['k']]) ? (string) $given[$p['k']] : $p['def'];
            $out[$p['k']] = in_array($v, $allowed, true) ? $v : $p['def'];
        }
        return $out;
    }

    // ── Run ──────────────────────────────────────────────────────────

    /**
     * @param array $input  period (preset|from,to · cmp_*), params, lang
     * @return array{report:array,period:array,params:array,result:array}
     */
    public function run(int $companyId, string $id, array $input, string $lang = 'en'): array
    {
        $cat = $this->catalog($lang, $this->saleTypes($companyId));
        $report = collect($cat['reports'])->firstWhere('id', $id);
        abort_unless($report, 404);

        $period = $this->overview->resolvePeriod($companyId, $input);
        $params = $this->cleanParams($report, (array) ($input['params'] ?? []));
        $k = new ApReportKit($lang);

        // e1 shows expenses as % of sales when sales exist, so it reads them too
        $all = (in_array('sales', $report['needs'], true) || $id === 'e1') ? $this->overview->rows($companyId) : [];
        $between = fn (array $rows, string $a, string $b) => array_values(array_filter($rows, fn ($r) => $r['date'] >= $a && $r['date'] <= $b));
        $c = [
            'from' => $period['from'], 'to' => $period['to'], 'cf' => $period['cmp_from'], 'ct' => $period['cmp_to'],
            'S' => $between($all, $period['from'], $period['to']), 'SB' => $between($all, $period['cmp_from'], $period['cmp_to']), 'all' => $all,
            'P' => [], 'PB' => [], 'E' => [], 'EB' => [], 'mort' => [], 'stmt' => [],
            'p' => $params, 'gran' => $params['gran'] ?? 'month',
        ];
        if (in_array('purchases', $report['needs'], true) || $id === 's4') {
            $pa = $this->purchases($companyId);
            $c['P'] = $between($pa, $period['from'], $period['to']);
            $c['PB'] = $between($pa, $period['cmp_from'], $period['cmp_to']);
        }
        if ($id === 's9') {
            $c['mort'] = $this->mortality($companyId);
        }
        if (in_array('expenses', $report['needs'], true)) {
            $ea = $this->expenses($companyId);
            $c['E'] = $between($ea, $period['from'], $period['to']);
            $c['EB'] = $between($ea, $period['cmp_from'], $period['cmp_to']);
        }
        if (in_array('statements', $report['needs'], true)) {
            $c['stmt'] = $this->statements($companyId);
        }

        $result = match (true) {
            str_starts_with($id, 's') => (new ApSalesReports($k))->run($id, $c),
            str_starts_with($id, 'r') => (new ApRatioReports($k))->run($id, $c),
            default => (new ApPurchaseExpenseReports($k))->run($id, $c),
        };

        return ['report' => $report, 'period' => $period, 'params' => $params, 'result' => $result];
    }

    // ── Data loading ─────────────────────────────────────────────────

    private function m(mixed $v): string
    {
        return sprintf('%.4F', (float) ($v ?? 0));
    }

    public function purchases(int $companyId): array
    {
        $out = [];
        foreach (DB::table('ap_purchases')->where('company_id', $companyId)->orderBy('purchase_date')->orderBy('id')->cursor() as $r) {
            $d = substr((string) $r->purchase_date, 0, 10);
            $out[] = ['date' => $d, 'ym' => substr($d, 0, 7), 'y' => substr($d, 0, 4), 'supplier' => trim((string) $r->supplier), 'type' => (string) $r->cattle_type, 'head' => (int) $r->head_count, 'weight' => $this->m($r->total_weight_kg), 'price' => $this->m($r->total_price)];
        }
        return $out;
    }

    public function expenses(int $companyId): array
    {
        $out = [];
        foreach (DB::table('ap_expenses')->where('company_id', $companyId)->orderBy('expense_date')->orderBy('id')->cursor() as $r) {
            $d = substr((string) $r->expense_date, 0, 10);
            $out[] = ['date' => $d, 'ym' => substr($d, 0, 7), 'y' => substr($d, 0, 4), 'etype' => (string) $r->expense_type, 'cat' => (string) $r->category, 'name' => (string) $r->name, 'amount' => $this->m($r->amount)];
        }
        return $out;
    }

    public function mortality(int $companyId): array
    {
        return DB::table('ap_mortality')->where('company_id', $companyId)->groupBy('month')->selectRaw('month, sum(head_died) as n')->pluck('n', 'month')->map(fn ($n) => (int) $n)->all();
    }

    public function statements(int $companyId): array
    {
        return DB::table('ap_statement_lines')->where('company_id', $companyId)->orderBy('sort_no')->orderBy('id')->get()
            ->map(fn ($r) => ['statement' => (string) $r->statement, 'section' => (string) $r->section, 'line' => (string) $r->line, 'month' => (string) $r->month, 'amount' => $this->m($r->amount)])->all();
    }

    // ── Excel export ─────────────────────────────────────────────────

    /** The tables of a result as one workbook: a sheet per table, tiles on the first sheet. */
    public function export(array $run, string $lang = 'en'): string
    {
        $k = new ApReportKit($lang);
        $res = $run['result'];
        $title = $run['report']['title'];
        $sheets = [];

        $sum = [[$title], [$run['period']['from'] . ' → ' . $run['period']['to']], []];
        foreach ($res['tiles'] as $t) {
            $sum[] = [$t['l'], $t['v'], $t['s'] ?? ''];
        }
        foreach ($res['notes'] as $n) {
            $sum[] = [];
            $sum[] = [$n['text']];
        }
        $sheets[] = [$k->t('Summary', 'الملخص'), $sum, [40, 24, 50]];

        foreach ($res['tables'] as $i => $t) {
            $rows = [array_column($t['cols'], 'l')];
            foreach ($t['rows'] as $r) {
                $rows[] = array_map(fn ($c) => $this->cell($r[$c['k']] ?? null), $t['cols']);
            }
            if ($t['total']) {
                $rows[] = array_map(fn ($c, $j) => $j === 0 ? $k->t('Total', 'الإجمالي') : $this->cell($t['total'][$c['k']] ?? null), $t['cols'], array_keys($t['cols']));
            }
            $name = mb_substr(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', ($i + 1) . ' ' . $t['title']), 0, 31);
            $sheets[] = [$name, $rows, array_map(fn ($c) => max(14, mb_strlen($c['l']) + 4), $t['cols'])];
        }

        return $this->writer->book($sheets);
    }

    private function cell(mixed $v): mixed
    {
        if (is_array($v)) {
            return $v['t'] ?? '';
        }
        return is_float($v) ? round($v, 4) : $v;
    }
}
