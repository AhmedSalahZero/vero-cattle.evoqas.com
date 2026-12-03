<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ApPurchaseExpenseReports — purchasing (p1 … p4) and expenses (e1 … e5)
//
//  📌 METHODOLOGY REFERENCE: ApAnalyticalReports (#58)
//    p1 ApPurchasesBySupplier   p2 ApPurchasesByType   p3 ApPurchasePriceTrend   p4 ApBestMonthsToBuy
//    e1 ApCostBreakdown   e2 ApBiggestCostItems   e3 ApCostTrend
//    e4 ApBreakEven       e5 ApCostPerHeadAndKg
//
//  $c: from,to,cf,ct · S,SB (sold head) · P,PB (purchases: date,ym,y,supplier,type,head,weight,price)
//      · E,EB (expenses: date,ym,etype,cat,name,amount) · p (options) · gran
// ══════════════════════════════════════════════════════════════════

class ApPurchaseExpenseReports
{
    public function __construct(private ApReportKit $k) {}

    public function run(string $id, array $c): array
    {
        return match ($id) {
            'p1' => $this->breakdown($c, fn ($r) => $r['supplier'] !== '' ? $r['supplier'] : $this->k->t('(no supplier)', '(بدون مورد)'), $this->k->t('Supplier', 'المورد'), $this->k->t('By supplier', 'حسب المورد')),
            'p2' => $this->breakdown($c, fn ($r) => $r['type'], $this->k->t('Cattle type', 'نوع الماشية'), $this->k->t('By cattle type', 'حسب نوع الماشية')),
            default => $this->{$id}($c),
        };
    }

    // ── purchase helpers (money strings in, floats out) ──────────────

    private function spend(array $rs): float { return (float) $this->k->sum($rs, 'price'); }
    private function head(array $rs): float { return $this->k->fsum($rs, 'head'); }
    private function kg(array $rs): float { return $this->k->fsum($rs, 'weight'); }
    private function ppk(array $rs): ?float { return $this->k->div($this->k->sum($rs, 'price'), $this->k->sum($rs, 'weight')); }
    private function pph(array $rs): ?float { return $this->k->div($this->k->sum($rs, 'price'), $this->k->sum($rs, 'head')); }
    private function avgw(array $rs): ?float { return $this->k->div($this->k->sum($rs, 'weight'), $this->k->sum($rs, 'head')); }
    private function e(array $rs): float { return (float) $this->k->sum($rs, 'amount'); }

    private function rangeLab(array $c): string
    {
        return $c['cf'] . ' → ' . $c['ct'];
    }

    // ── p1 / p2 ──────────────────────────────────────────────────────

    private function breakdown(array $c, callable $kf, string $label, string $title): array
    {
        $k = $this->k;
        $P = $c['P'];
        if (! $P) {
            return $k->nodata('purchases');
        }
        $tot = $this->spend($P);
        $gB = $k->groupBy($c['PB'], $kf);
        $gs = $k->groups($P, $kf, fn ($rs) => $this->spend($rs));
        $rows = [];
        foreach ($gs as $x) {
            $rs = $x['rows'];
            $sp = $this->spend($rs);
            $sb = isset($gB[$x['k']]) ? $this->spend($gB[$x['k']]) : null;
            $rows[] = ['g' => $x['k'], 'batches' => count($rs), 'head' => $this->head($rs), 'kg' => $this->kg($rs), 'avgw' => $this->avgw($rs), 'spend' => $sp, 'share' => $k->pct($sp, $tot), 'ppk' => $this->ppk($rs), 'pph' => $this->pph($rs), 'vs' => $sb ? $k->chg($sp, $sb) : null];
        }
        $top = $rows;
        usort($top, fn ($a, $b) => ($b['ppk'] ?? -INF) <=> ($a['ppk'] ?? -INF));
        $top = array_slice($top, 0, 14);
        $don = $k->withOther(array_map(fn ($x) => ['name' => $x['k'], 'value' => $x['v'] / 1e6], $gs), 8);
        $cols = [$k->col('g', $label), $k->col('batches', $k->t('Batches', 'الدفعات'), 'int'), $k->col('head', $k->t('Head', 'الرؤوس'), 'int'), $k->col('kg', $k->t('Weight (kg)', 'الوزن (كجم)'), 'int'), $k->col('avgw', $k->t('Average weight (kg)', 'متوسط الوزن (كجم)'), 'int'), $k->col('spend', $k->t('Spend (EGP)', 'الإنفاق (جنيه)'), 'usd'), $k->col('share', $k->t('Share of spend', 'حصة الإنفاق'), 'pct'), $k->col('ppk', $k->t('Price per kg', 'سعر الكيلو'), 'n2'), $k->col('pph', $k->t('Price per head', 'سعر الرأس'), 'usd'), $k->col('vs', $k->t('Spend vs ', 'الإنفاق مقابل ') . $this->rangeLab($c), 'sp')];

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Spend on purchases', 'الإنفاق على المشتريات'), $k->fmtM($tot), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Head bought', 'رؤوس مشتراة'), $k->fmt($this->head($P)), $k->fmt(count($P)) . $k->t(' batches', ' دفعة')),
                $k->tile($k->t('Average weight', 'متوسط الوزن'), $k->fmt($this->avgw($P), 0), $k->t('kg per head', 'كجم للرأس')),
                $k->tile($k->t('Price per kg', 'سعر الكيلو'), $k->fmt($this->ppk($P), 2), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Price per head', 'سعر الرأس'), $k->fmt($this->pph($P), 0), $k->t('EGP', 'جنيه')),
            ],
            'charts' => [
                $k->chart($k->t('Spend by ', 'الإنفاق حسب ') . $label . $k->t(' (EGP m)', ' (مليون جنيه)'), 'donut', ['items' => $don, 'unit' => 'EGP m']),
                $k->chart($k->t('Price per kg by ', 'سعر الكيلو حسب ') . $label . $k->t(' (EGP)', ' (جنيه)'), 'hbar', ['labels' => array_column($top, 'g'), 'series' => [['name' => $k->t('Price per kg', 'سعر الكيلو'), 'v' => array_column($top, 'ppk')]], 'unit' => 'EGP']),
            ],
            'tables' => [$k->table($title, $cols, $rows, ['batches' => count($P), 'head' => $this->head($P), 'kg' => $this->kg($P), 'avgw' => $this->avgw($P), 'spend' => $tot, 'share' => 100, 'ppk' => $this->ppk($P), 'pph' => $this->pph($P)])],
            'notes' => [],
        ];
    }

    // ── p3 price over time ───────────────────────────────────────────

    private function p3(array $c): array
    {
        $k = $this->k;
        $P = $c['P'];
        if (! $P) {
            return $k->nodata('purchases');
        }
        $g = $c['gran'];
        $tot = $k->series($P, $c['from'], $c['to'], $g, fn ($rs) => $this->ppk($rs), true);
        $th = $k->series($P, $c['from'], $c['to'], $g, fn ($rs) => $this->head($rs));
        $tp = $k->series($P, $c['from'], $c['to'], $g, fn ($rs) => $this->spend($rs));
        $tw = $k->series($P, $c['from'], $c['to'], $g, fn ($rs) => $this->avgw($rs), true);
        $types = array_slice(array_column($k->groups($P, fn ($r) => $r['type'], fn ($rs) => $this->head($rs)), 'k'), 0, 5);
        $rows = [];
        foreach ($tot['ps'] as $i => $p) {
            $rows[] = ['p' => $tot['labels'][$i], 'head' => $th['v'][$i], 'spend' => $tp['v'][$i], 'avgw' => $tw['v'][$i], 'ppk' => $tot['v'][$i]];
        }
        $live = array_values(array_filter($rows, fn ($r) => $r['ppk'] !== null));
        $first = $live[0] ?? null;
        $last = $live ? $live[count($live) - 1] : null;
        $lo = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b['ppk'] < $a['ppk']) ? $b : $a) : null;
        $hi = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b['ppk'] > $a['ppk']) ? $b : $a) : null;
        $gn = $k->gname($g);

        $series = [['name' => $k->t('All purchases', 'كل المشتريات'), 'v' => $tot['v']]];
        foreach ($types as $t) {
            $series[] = ['name' => $t, 'v' => array_map(function ($p) use ($tot, $t) {
                $rs = array_values(array_filter($tot['g'][$p] ?? [], fn ($r) => $r['type'] === $t));
                return $rs ? $this->ppk($rs) : null;
            }, $tot['ps'])];
        }
        $tiles = [$k->tile($k->t('Average price per kg', 'متوسط سعر الكيلو'), $k->fmt($this->ppk($P), 2), $k->t('EGP, whole period', 'جنيه، كل الفترة'))];
        if ($last) {
            $tiles[] = $k->tile($k->t('Latest ', 'آخر ') . $gn, $k->fmt($last['ppk'], 2), $last['p']);
        }
        if ($lo) {
            $tiles[] = $k->tile($k->t('Lowest ', 'الأدنى ') . $gn, $k->fmt($lo['ppk'], 2), $lo['p'], 'ok');
        }
        if ($hi) {
            $tiles[] = $k->tile($k->t('Highest ', 'الأعلى ') . $gn, $k->fmt($hi['ppk'], 2), $hi['p'], 'warn');
        }
        if ($first && $last && $first['ppk']) {
            $tiles[] = $k->tile($k->t('First to last ', 'من الأول إلى الأخير ') . $gn, $k->sgnP(($last['ppk'] / $first['ppk'] - 1) * 100, 1), $first['p'] . ' → ' . $last['p']);
        }
        $cols = [$k->col('p', $k->t('Period', 'الفترة')), $k->col('head', $k->t('Head bought', 'رؤوس مشتراة'), 'int'), $k->col('spend', $k->t('Spend (EGP)', 'الإنفاق (جنيه)'), 'usd'), $k->col('avgw', $k->t('Average weight (kg)', 'متوسط الوزن (كجم)'), 'int'), $k->col('ppk', $k->t('Price per kg', 'سعر الكيلو'), 'n2')];

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Purchase price per kg (EGP)', 'سعر الشراء للكيلو (جنيه)'), 'lines', ['labels' => $tot['labels'], 'series' => $series, 'unit' => 'EGP', 'digits' => 2]),
                $k->chart($k->t('Head bought', 'الرؤوس المشتراة'), 'group', ['labels' => $tot['labels'], 'series' => [['name' => $k->t('Head bought', 'رؤوس مشتراة'), 'v' => $th['v']]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
            ],
            'tables' => [$k->table($k->t('Detail by ', 'التفاصيل حسب ') . $gn, $cols, $rows, ['head' => array_sum(array_column($rows, 'head')), 'spend' => array_sum(array_column($rows, 'spend')), 'avgw' => $this->avgw($P), 'ppk' => $this->ppk($P)])],
            'notes' => [$k->note($k->t('The price per kg depends on the mix of cattle types and weights bought, so a rise can also mean heavier head. The lines for each cattle type remove that effect.', 'سعر الكيلو يتأثر بخليط الأنواع والأوزان المشتراة، فقد يعني الارتفاع رؤوساً أثقل. خطوط كل نوع تزيل هذا الأثر.'))],
        ];
    }

    // ── p4 best months to buy ────────────────────────────────────────

    private function p4(array $c): array
    {
        $k = $this->k;
        $P = $c['P'];
        if (! $P) {
            return $k->nodata('purchases');
        }
        $years = count(array_unique(array_column($P, 'y')));
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $rs = array_values(array_filter($P, fn ($r) => (int) substr($r['ym'], 5, 2) === $i + 1));
            $rows[] = ['m' => $k->monthName($i), 'head' => $this->head($rs) / $years, 'tot' => $this->head($rs), 'spend' => $this->spend($rs) / $years, 'ppk' => $rs ? $this->ppk($rs) : null, 'avgw' => $rs ? $this->avgw($rs) : null];
        }
        $live = array_values(array_filter($rows, fn ($r) => $r['tot'] >= 10 && $r['ppk'] !== null));
        $lo = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b['ppk'] < $a['ppk']) ? $b : $a) : null;
        $hi = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b['ppk'] > $a['ppk']) ? $b : $a) : null;
        $avg = $this->ppk($P);
        $tiles = [$k->tile($k->t('Years in this view', 'السنوات في العرض'), $k->fmt($years))];
        if ($lo && $avg) {
            $tiles[] = $k->tile($k->t('Cheapest month to buy', 'أرخص شهر للشراء'), $lo['m'], $k->fmt($lo['ppk'], 2) . $k->t(' EGP per kg, ', ' جنيه للكيلو، ') . $k->sgnP(($lo['ppk'] / $avg - 1) * 100, 0) . $k->t(' against average', ' مقابل المتوسط'), 'ok');
        }
        if ($hi && $avg) {
            $tiles[] = $k->tile($k->t('Dearest month', 'أغلى شهر'), $hi['m'], $k->fmt($hi['ppk'], 2) . $k->t(' EGP per kg, ', ' جنيه للكيلو، ') . $k->sgnP(($hi['ppk'] / $avg - 1) * 100, 0) . $k->t(' against average', ' مقابل المتوسط'), 'warn');
        }
        $tiles[] = $k->tile($k->t('Average price per kg', 'متوسط سعر الكيلو'), $k->fmt($avg, 2), $k->t('EGP', 'جنيه'));
        $labels = array_column($rows, 'm');

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Price per kg by calendar month (EGP)', 'سعر الكيلو لكل شهر (جنيه)'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Price per kg', 'سعر الكيلو'), 'v' => array_column($rows, 'ppk')]], 'unit' => 'EGP', 'digits' => 1]),
                $k->chart($k->t('Head bought per calendar month (average per year)', 'الرؤوس المشتراة لكل شهر (متوسط سنوي)'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Head per year', 'رؤوس سنوياً'), 'v' => array_column($rows, 'head')]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
            ],
            'tables' => [$k->table($k->t('By calendar month', 'حسب شهر التقويم'), [$k->col('m', $k->t('Month', 'الشهر')), $k->col('head', $k->t('Head per year', 'رؤوس سنوياً'), 'n1'), $k->col('tot', $k->t('Head in total', 'إجمالي الرؤوس'), 'int'), $k->col('spend', $k->t('Spend per year (EGP)', 'الإنفاق سنوياً (جنيه)'), 'usd'), $k->col('avgw', $k->t('Average weight (kg)', 'متوسط الوزن (كجم)'), 'int'), $k->col('ppk', $k->t('Price per kg', 'سعر الكيلو'), 'n2')], $rows)],
            'notes' => [$k->note($k->t('Months with fewer than 10 head bought are not used for the cheapest and dearest readings. Weight and type mix change from month to month, so look at the same cattle type in Purchases by cattle type before changing the buying calendar.', 'الشهور بأقل من 10 رؤوس لا تدخل في قراءتي الأرخص والأغلى. الوزن وخليط الأنواع يتغيران من شهر لآخر، فراجع النوع نفسه في المشتريات حسب النوع قبل تغيير تقويم الشراء.'))],
        ];
    }

    // ── expenses ─────────────────────────────────────────────────────

    private function etypeLabel(string $t): string
    {
        return $this->k->t($t, ['COGS' => 'تكلفة المبيعات', 'Marketing' => 'التسويق', 'Sales' => 'المبيعات', 'General' => 'عامة'][$t] ?? $t);
    }

    private function level(string $level): array
    {
        $k = $this->k;
        return match ($level) {
            'etype' => [$k->t('Expense type', 'نوع المصروف'), fn ($r) => $r['etype']],
            'cat' => [$k->t('Category', 'التصنيف'), fn ($r) => $r['etype'] . ' / ' . $r['cat']],
            default => [$k->t('Expense item', 'بند المصروف'), fn ($r) => $r['etype'] . ' / ' . $r['cat'] . ' / ' . $r['name']],
        };
    }

    private function e1(array $c): array
    {
        $k = $this->k;
        $E = $c['E'];
        if (! $E) {
            return $k->nodata('expenses');
        }
        [$ll, $lf] = $this->level($c['p']['level']);
        $tot = $this->e($E);
        $sales = (float) $k->sum($c['S'], 'sp');
        $gB = $k->groupBy($c['EB'], $lf);
        $gs = $k->groups($E, $lf, fn ($rs) => $this->e($rs));
        $rows = [];
        foreach ($gs as $x) {
            $a = $this->e($x['rows']);
            $b = isset($gB[$x['k']]) ? $this->e($gB[$x['k']]) : null;
            $rows[] = ['g' => $x['k'], 'amount' => $a, 'share' => $k->pct($a, $tot), 'pos' => $sales ? $k->pct($a, $sales) : null, 'lines' => count($x['rows']), 'vs' => $b ? $k->chg($a, $b) : null];
        }
        $byType = [];
        $tiles = [$k->tile($k->t('Total expenses', 'إجمالي المصروفات'), $k->fmtM($tot), $k->t('EGP', 'جنيه'))];
        foreach (ApReportKit::ETYPES as $t) {
            $v = $this->e(array_values(array_filter($E, fn ($e) => $e['etype'] === $t)));
            $tiles[] = $k->tile($this->etypeLabel($t), $k->fmtM($v), $k->fmt($k->pct($v, $tot), 0) . $k->t('% of expenses', '% من المصروفات'));
            if ($v > 0) {
                $byType[] = ['name' => $this->etypeLabel($t), 'value' => $v / 1e6];
            }
        }
        if ($sales) {
            $tiles[] = $k->tile($k->t('Expenses as % of sales', 'المصروفات % من المبيعات'), $k->fmt($k->pct($tot, $sales), 1) . '%', $k->t('sales ', 'المبيعات ') . $k->fmtM($sales) . $k->t(' EGP', ' جنيه'));
        }
        $top = array_slice($rows, 0, 14);
        $cols = [$k->col('g', $ll), $k->col('amount', $k->t('Amount (EGP)', 'المبلغ (جنيه)'), 'usd'), $k->col('share', $k->t('Share of expenses', 'حصة المصروفات'), 'pct')];
        if ($sales) {
            $cols[] = $k->col('pos', $k->t('% of sales', '% من المبيعات'), 'pct');
        }
        $cols[] = $k->col('lines', $k->t('Lines', 'السطور'), 'int');
        $cols[] = $k->col('vs', $k->t('vs ', 'مقابل ') . $this->rangeLab($c), 'sp', true);

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Expenses by type (EGP m)', 'المصروفات حسب النوع (مليون جنيه)'), 'donut', ['items' => $byType, 'unit' => 'EGP m']),
                $k->chart($ll . $k->t(' ranking (EGP m)', ' ترتيب (مليون جنيه)'), 'hbar', ['labels' => array_column($top, 'g'), 'series' => [['name' => $k->t('Expenses', 'المصروفات'), 'v' => array_map(fn ($r) => $r['amount'] / 1e6, $top)]], 'unit' => 'EGP m']),
            ],
            'tables' => [$k->table($k->t('By ', 'حسب ') . $ll, $cols, $rows, ['amount' => $tot, 'share' => 100, 'pos' => $sales ? $k->pct($tot, $sales) : null, 'lines' => count($E)])],
            'notes' => [],
        ];
    }

    private function e2(array $c): array
    {
        $k = $this->k;
        $E = $c['E'];
        if (($c['p']['et'] ?? 'all') !== 'all') {
            $E = array_values(array_filter($E, fn ($e) => $e['etype'] === $c['p']['et']));
        }
        if (! $E) {
            return $k->nodata('expenses');
        }
        $tot = $this->e($E);
        $n = (int) $c['p']['n'];
        $gs = $k->groups($E, fn ($r) => $r['etype'] . '|' . $r['cat'] . '|' . $r['name'], fn ($rs) => $this->e($rs));
        $cum = 0.0;
        $rows = [];
        foreach (array_slice($gs, 0, $n) as $i => $x) {
            $cum += $x['v'];
            [$t, $ca, $nm] = explode('|', $x['k'], 3);
            $rows[] = ['rank' => $i + 1, 'name' => $nm, 'cat' => $ca, 'etype' => $t, 'amount' => $x['v'], 'share' => $k->pct($x['v'], $tot), 'cum' => $k->pct($cum, $tot)];
        }
        $s = 0.0;
        $n80 = 0;
        foreach ($gs as $x) {
            $s += $x['v'];
            $n80++;
            if ($s >= $tot * 0.8) {
                break;
            }
        }
        $last = $rows[count($rows) - 1];
        $top = array_slice($rows, 0, 15);

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Cost items', 'بنود التكلفة'), $k->fmt(count($gs))),
                $k->tile($k->t('Items that make 80%', 'بنود تصنع 80%'), $k->fmt($n80), $k->t('of ', 'من ') . $k->fmtM($tot) . $k->t(' EGP', ' جنيه')),
                $k->tile($k->t('Largest item', 'أكبر بند'), $k->fmt($rows[0]['share'], 0) . '%', $rows[0]['name']),
                $k->tile($k->t('Top ', 'أكبر ') . $k->fmt(count($rows)) . $k->t(' together', ' معاً'), $k->fmt($last['cum'], 0) . '%', $k->t('of expenses', 'من المصروفات')),
            ],
            'charts' => [$k->chart($k->t('Top items (EGP m)', 'أكبر البنود (مليون جنيه)'), 'hbar', ['labels' => array_column($top, 'name'), 'series' => [['name' => $k->t('Amount', 'المبلغ'), 'v' => array_map(fn ($r) => $r['amount'] / 1e6, $top)]], 'unit' => 'EGP m'])],
            'tables' => [$k->table($k->t('Ranking', 'الترتيب'), [$k->col('rank', '#', 'int'), $k->col('name', $k->t('Item', 'البند')), $k->col('cat', $k->t('Category', 'التصنيف')), $k->col('etype', $k->t('Type', 'النوع')), $k->col('amount', $k->t('Amount (EGP)', 'المبلغ (جنيه)'), 'usd'), $k->col('share', $k->t('Share', 'الحصة'), 'pct'), $k->col('cum', $k->t('Cumulative share', 'الحصة التراكمية'), 'pct')], $rows)],
            'notes' => [],
        ];
    }

    private function e3(array $c): array
    {
        $k = $this->k;
        $E = $c['E'];
        if (! $E) {
            return $k->nodata('expenses');
        }
        $g = $c['gran'];
        $get = fn ($rs) => $this->e($rs);
        $tt = $k->series($E, $c['from'], $c['to'], $g, $get);
        $gP = $k->growth($tt['v'], 1);
        $gY = $k->growth($tt['v'], $k->yoyLag($g));
        $by = [];
        foreach (ApReportKit::ETYPES as $t) {
            $by[$t] = $k->series(array_values(array_filter($E, fn ($e) => $e['etype'] === $t)), $c['from'], $c['to'], $g, $get);
        }
        $rows = [];
        foreach ($tt['ps'] as $i => $p) {
            $o = ['p' => $tt['labels'][$i], 'total' => $tt['v'][$i], 'gp' => $gP[$i], 'gy' => $gY[$i]];
            foreach ($by as $t => $s) {
                $o[$t] = $s['v'][$i];
            }
            $rows[] = $o;
        }
        $live = [];
        foreach ($tt['v'] as $i => $v) {
            if ($v > 0) {
                $live[] = [$v, $i];
            }
        }
        $hi = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b[0] > $a[0]) ? $b : $a) : null;
        $lo = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b[0] < $a[0]) ? $b : $a) : null;
        $first = $live[0] ?? null;
        $last = $live ? $live[count($live) - 1] : null;
        $cg = ($first && $last && $first[0]) ? ($last[0] / $first[0] - 1) * 100 : null;
        $gn = $k->gname($g);
        $tiles = [$k->tile($k->t('Total expenses', 'إجمالي المصروفات'), $k->fmtM($this->e($E)), $k->t('EGP', 'جنيه')), $k->tile($k->t('Average per ', 'المتوسط لكل ') . $gn, $k->fmtM($k->mean($tt['v'])), $k->t('EGP', 'جنيه'))];
        if ($hi) {
            $tiles[] = $k->tile($k->t('Highest ', 'الأعلى ') . $gn, $tt['labels'][$hi[1]], $k->fmtM($hi[0]) . $k->t(' EGP', ' جنيه'), 'warn');
        }
        if ($lo) {
            $tiles[] = $k->tile($k->t('Lowest ', 'الأدنى ') . $gn, $tt['labels'][$lo[1]], $k->fmtM($lo[0]) . $k->t(' EGP', ' جنيه'));
        }
        if ($cg !== null) {
            $tiles[] = $k->tile($k->t('First to last ', 'من الأول إلى الأخير ') . $gn, $k->sgnP($cg, 1), $tt['labels'][$first[1]] . ' → ' . $tt['labels'][$last[1]], $cg > 15 ? 'warn' : '');
        }
        $cols = [$k->col('p', $k->t('Period', 'الفترة'))];
        foreach (ApReportKit::ETYPES as $t) {
            $cols[] = $k->col($t, $this->etypeLabel($t) . $k->t(' (EGP)', ' (جنيه)'), 'usd');
        }
        $cols[] = $k->col('total', $k->t('Total (EGP)', 'الإجمالي (جنيه)'), 'usd');
        $cols[] = $k->col('gp', $k->t('vs previous ', 'مقابل ') . $gn . $k->t('', ' سابق'), 'sp', true);
        $cols[] = $k->col('gy', $k->t('vs same ', 'مقابل نفس ') . $gn . $k->t(' last year', ' السنة الماضية'), 'sp', true);
        $total = ['total' => $this->e($E)];
        foreach (ApReportKit::ETYPES as $t) {
            $total[$t] = $this->e(array_values(array_filter($E, fn ($e) => $e['etype'] === $t)));
        }

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Expenses by ', 'المصروفات حسب ') . $gn . $k->t(' (EGP m)', ' (مليون جنيه)'), 'lines', ['labels' => $tt['labels'], 'series' => [['name' => $k->t('Total expenses', 'إجمالي المصروفات'), 'v' => array_map(fn ($v) => $v / 1e6, $tt['v'])]], 'unit' => 'EGP m', 'digits' => 2]),
                $k->chart($k->t('By expense type (EGP m)', 'حسب نوع المصروف (مليون جنيه)'), 'stack', ['labels' => $tt['labels'], 'series' => array_map(fn ($t) => ['name' => $this->etypeLabel($t), 'v' => array_map(fn ($v) => $v / 1e6, $by[$t]['v'])], ApReportKit::ETYPES), 'unit' => 'EGP m', 'digits' => 2]),
            ],
            'tables' => [$k->table($k->t('Detail by ', 'التفاصيل حسب ') . $gn, $cols, $rows, $total)],
            'notes' => [],
        ];
    }

    // ── e4 fixed / variable / break-even ─────────────────────────────

    private function e4(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        $E = $c['E'];
        if (! $S) {
            return $k->nodata('sales');
        }
        if (! $E) {
            return $k->nodata('expenses');
        }
        $treat = ['COGS' => $c['p']['cogs'], 'Marketing' => $c['p']['mkt'], 'Sales' => $c['p']['sal'], 'General' => $c['p']['gen']];
        $of = fn (string $m) => array_values(array_filter($E, fn ($e) => $treat[$e['etype']] === $m));
        $sales = (float) $k->sum($S, 'sp');
        $direct = (float) $k->sum($S, 'cost');
        $vE = $this->e($of('v'));
        $fE = $this->e($of('f'));
        $ign = $this->e($of('ig'));
        $variable = $direct + $vE;
        $contrib = $sales - $variable;
        $cmr = $sales ? $contrib / $sales : 0;
        $be = $cmr > 0 ? $fE / $cmr : null;
        $profit = $contrib - $fE;
        $mos = $be !== null ? ($sales - $be) / $sales * 100 : null;
        $perHead = $contrib / count($S);
        $beHead = $perHead > 0 ? $fE / $perHead : null;

        $tiles = [
            $k->tile($k->t('Sales', 'المبيعات'), $k->fmtM($sales), $k->t('EGP', 'جنيه')),
            $k->tile($k->t('Variable costs', 'التكاليف المتغيرة'), $k->fmtM($variable), $k->t('cattle, feed, medicine', 'ماشية وعلف ودواء') . ($vE ? $k->t(' and variable expenses', ' ومصروفات متغيرة') : '')),
            $k->tile($k->t('Fixed costs', 'التكاليف الثابتة'), $k->fmtM($fE), $k->t('EGP', 'جنيه')),
            $k->tile($k->t('Contribution margin', 'هامش المساهمة'), $k->fmt($cmr * 100, 1) . '%', $k->t('of sales', 'من المبيعات')),
        ];
        if ($be !== null) {
            $tiles[] = $k->tile($k->t('Break-even sales', 'مبيعات التعادل'), $k->fmtM($be), $k->t('EGP in this period', 'جنيه في هذه الفترة'), $sales >= $be ? 'ok' : 'warn');
            $tiles[] = $k->tile($k->t('Margin of safety', 'هامش الأمان'), $k->fmt($mos, 1) . '%', $sales >= $be ? $k->t('sales above break-even', 'المبيعات فوق التعادل') : $k->t('sales below break-even', 'المبيعات تحت التعادل'), $mos >= 15 ? 'ok' : 'warn');
        }
        if ($beHead) {
            $tiles[] = $k->tile($k->t('Break-even head', 'رؤوس التعادل'), $k->fmt($beHead, 0), $k->t('against ', 'مقابل ') . $k->fmt(count($S)) . $k->t(' sold', ' مباعة'));
        }
        $tiles[] = $k->tile($k->t('Profit after these costs', 'الربح بعد هذه التكاليف'), $k->fmtM($profit), $k->t('EGP', 'جنيه'), $profit >= 0 ? 'ok' : 'warn');

        $steps = [
            ['name' => $k->t('Sales', 'المبيعات'), 'v' => $sales / 1e6, 'total' => true],
            ['name' => $k->t('Cattle, feed and medicine', 'ماشية وعلف ودواء'), 'v' => -$direct / 1e6],
            ['name' => $k->t('Variable expenses', 'مصروفات متغيرة'), 'v' => -$vE / 1e6],
            ['name' => $k->t('Contribution', 'المساهمة'), 'v' => $contrib / 1e6, 'total' => true],
            ['name' => $k->t('Fixed costs', 'تكاليف ثابتة'), 'v' => -$fE / 1e6],
            ['name' => $k->t('Profit', 'الربح'), 'v' => $profit / 1e6, 'total' => true],
        ];
        $rows = [['g' => $k->t('Cattle purchase, feed and medicine (sales file)', 'شراء الماشية والعلف والدواء (ملف المبيعات)'), 't' => $k->t('Variable', 'متغير'), 'amount' => $direct]];
        foreach (ApReportKit::ETYPES as $t) {
            $rows[] = ['g' => $this->etypeLabel($t) . $k->t(' expenses', ' مصروفات'), 't' => match ($treat[$t]) { 'v' => $k->t('Variable', 'متغير'), 'f' => $k->t('Fixed', 'ثابت'), default => $k->t('Left out: already in the sales file', 'مستبعد: موجود في ملف المبيعات') }, 'amount' => $this->e(array_values(array_filter($E, fn ($e) => $e['etype'] === $t)))];
        }

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [$k->chart($k->t('From sales to profit (EGP m)', 'من المبيعات إلى الربح (مليون جنيه)'), 'waterfall', ['steps' => $steps, 'unit' => 'EGP m'])],
            'tables' => [$k->table($k->t('How the costs were treated', 'كيف عوملت التكاليف'), [$k->col('g', $k->t('Cost', 'التكلفة')), $k->col('t', $k->t('Treated as', 'تعامل كـ')), $k->col('amount', $k->t('Amount (EGP)', 'المبلغ (جنيه)'), 'usd')], $rows, ['amount' => $direct + $this->e($E)])],
            'notes' => [$k->note($k->t('How to read this: the sales file already carries cattle purchase, feed and medicine for every head, so COGS-type expenses are left out by default', 'طريقة القراءة: ملف المبيعات يحمل شراء الماشية والعلف والدواء لكل رأس، لذا تُستبعد مصروفات نوع تكلفة المبيعات افتراضياً') . ($ign ? $k->t(' (', ' (') . $k->fmtM($ign) . $k->t(' EGP here)', ' جنيه هنا)') : '') . $k->t(' to avoid counting feed and medicine twice. Use the selectors above to change how each expense type is treated. Break-even sales = fixed costs divided by the contribution margin.', ' لتجنب احتساب العلف والدواء مرتين. استخدم الاختيارات أعلاه لتغيير معاملة كل نوع. مبيعات التعادل = التكاليف الثابتة ÷ هامش المساهمة.'))],
        ];
    }

    // ── e5 cost per head and per kg ──────────────────────────────────

    private function e5(array $c): array
    {
        $k = $this->k;
        $E = $c['E'];
        $S = $c['S'];
        if ($c['p']['scope'] === 'opex') {
            $E = array_values(array_filter($E, fn ($e) => $e['etype'] !== 'COGS'));
        }
        if (! $E || ! $S) {
            return $k->nodata('expenses', 'sales');
        }
        $g = $c['gran'];
        $te = $k->series($E, $c['from'], $c['to'], $g, fn ($rs) => $this->e($rs));
        $ts = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => (float) $k->sum($rs, 'sp'));
        $th = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => count($rs));
        $tk = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->fsum($rs, 'sw'));
        $rows = [];
        foreach ($te['ps'] as $i => $p) {
            $rows[] = ['p' => $te['labels'][$i], 'exp' => $te['v'][$i], 'sales' => $ts['v'][$i], 'head' => $th['v'][$i], 'kg' => $tk['v'][$i], 'ph' => $th['v'][$i] ? $te['v'][$i] / $th['v'][$i] : null, 'pk' => $tk['v'][$i] ? $te['v'][$i] / $tk['v'][$i] : null, 'pos' => $ts['v'][$i] ? $te['v'][$i] / $ts['v'][$i] * 100 : null];
        }
        $tot = $this->e($E);
        $sTot = (float) $k->sum($S, 'sp');
        $kgTot = $k->fsum($S, 'sw');
        $gn = $k->gname($g);

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Expenses', 'المصروفات'), $k->fmtM($tot), $c['p']['scope'] === 'opex' ? $k->t('without COGS-type', 'بدون نوع تكلفة المبيعات') : $k->t('all types', 'كل الأنواع')),
                $k->tile($k->t('Cost per head sold', 'التكلفة للرأس المباع'), $k->fmt($tot / count($S), 0), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Cost per kg sold', 'التكلفة للكيلو المباع'), $k->fmt($kgTot ? $tot / $kgTot : null, 2), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Share of sales', 'حصة المبيعات'), $k->fmt($k->pct($tot, $sTot), 1) . '%'),
            ],
            'charts' => [
                $k->chart($k->t('Expense per head sold (EGP)', 'المصروف للرأس المباع (جنيه)'), 'lines', ['labels' => $te['labels'], 'series' => [['name' => $k->t('Per head sold', 'للرأس المباع'), 'v' => array_column($rows, 'ph')]], 'unit' => 'EGP', 'digits' => 0]),
                $k->chart($k->t('Expenses as % of sales', 'المصروفات % من المبيعات'), 'group', ['labels' => $te['labels'], 'series' => [['name' => $k->t('% of sales', '% من المبيعات'), 'v' => array_column($rows, 'pos')]], 'unit' => '%', 'digits' => 1]),
            ],
            'tables' => [$k->table($k->t('Detail by ', 'التفاصيل حسب ') . $gn, [$k->col('p', $k->t('Period', 'الفترة')), $k->col('exp', $k->t('Expenses (EGP)', 'المصروفات (جنيه)'), 'usd'), $k->col('sales', $k->t('Sales (EGP)', 'المبيعات (جنيه)'), 'usd'), $k->col('head', $k->t('Head sold', 'رؤوس مباعة'), 'int'), $k->col('kg', $k->t('Weight sold (kg)', 'الوزن المباع (كجم)'), 'int'), $k->col('ph', $k->t('Expense per head', 'المصروف للرأس'), 'usd'), $k->col('pk', $k->t('Expense per kg', 'المصروف للكيلو'), 'n2'), $k->col('pos', $k->t('% of sales', '% من المبيعات'), 'pct')], $rows, ['exp' => $tot, 'sales' => $sTot, 'head' => count($S), 'kg' => $kgTot, 'ph' => $tot / count($S), 'pk' => $kgTot ? $tot / $kgTot : null, 'pos' => $k->pct($tot, $sTot)])],
            'notes' => [$k->note($k->t('Expenses are matched to the head sold in the same period. If the expenses file has no entries for some months of the period, the figures for those months are understated.', 'تُطابق المصروفات مع الرؤوس المباعة في نفس الفترة. إن لم يحتوِ ملف المصروفات على قيود لبعض الشهور فأرقامها أقل من الحقيقة.'))],
        ];
    }
}
