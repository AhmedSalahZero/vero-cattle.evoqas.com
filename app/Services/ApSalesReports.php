<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ApSalesReports — the nine sales reports (s1 … s9)
//
//  📌 METHODOLOGY REFERENCE: ApAnalyticalReports (#58)
//    s1 ApSalesTrend            s2 ApSalesBreakdown        s3 ApSalesMatrix
//    s4 ApPricePerKg            s5 ApMarginPerHead         s6 ApFeedingDuration
//    s7 ApCustomerConcentration s8 ApSeasonality           s9 ApHerdFlow
//
//  $c (context): from,to,cf,ct · S,SB sold head (period, comparison) · all (every sale)
//  · P purchases of the period · mort (ym => head died) · p (chosen options) · gran
// ══════════════════════════════════════════════════════════════════

class ApSalesReports
{
    public function __construct(private ApReportKit $k) {}

    public function run(string $id, array $c): array
    {
        return $this->{$id}($c);
    }

    private function rangeLab(string $a, string $b): string
    {
        return "$a → $b";
    }

    // ── s1 Trend over time ───────────────────────────────────────────

    private function s1(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        $mk = $c['p']['metric'];
        $m = $k->metricInfo($mk);
        $g = $c['gran'];
        $ratio = $m['ratio'];
        $ts = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric($mk, $rs), $ratio);
        $tn = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric('sales', $rs));
        $th = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric('head', $rs));
        $tp = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric('price', $rs), true);
        $tm = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric('mph', $rs), true);
        $gP = $k->growth($tn['v'], 1);
        $gY = $k->growth($tn['v'], $k->yoyLag($g));

        $rows = [];
        foreach ($ts['ps'] as $i => $p) {
            $rows[] = ['p' => $ts['labels'][$i], 'sales' => $tn['v'][$i], 'head' => $th['v'][$i], 'price' => $tp['v'][$i], 'mph' => $tm['v'][$i], 'gp' => $gP[$i], 'gy' => $gY[$i]];
        }

        $live = [];
        foreach ($ts['v'] as $i => $v) {
            if ($v !== null && $v > 0) {
                $live[] = [$v, $i];
            }
        }
        $best = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b[0] > $a[0]) ? $b : $a) : null;
        $worst = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b[0] < $a[0]) ? $b : $a) : null;
        $first = $live[0] ?? null;
        $last = $live ? $live[count($live) - 1] : null;
        $cg = ($first && $last && $first[0]) ? ($last[0] / $first[0] - 1) * 100 : null;
        $gn = $k->gname($g);

        $sc = $m['sc'];
        $scale = fn (array $v) => array_map(fn ($x) => $x === null ? null : $x / $sc, $v);
        $charts = [$k->chart($m['l'] . ' · ' . $gn, 'lines', ['labels' => $ts['labels'], 'series' => [['name' => $m['l'], 'v' => $scale($ts['v'])]], 'unit' => $m['u'], 'digits' => 2])];
        if ($ratio) {
            $series = [];
            foreach (array_slice(array_column($k->groups($S, fn ($r) => $r['type']), 'k'), 0, 6) as $t) {
                $series[] = ['name' => $t, 'v' => array_map(function ($p) use ($ts, $t, $mk, $k) {
                    $rs = array_values(array_filter($ts['g'][$p] ?? [], fn ($r) => $r['type'] === $t));
                    return $rs ? $k->metric($mk, $rs) : null;
                }, $ts['ps'])];
            }
            $charts[] = $k->chart($m['l'] . ' · ' . $k->t('by cattle type', 'حسب نوع الماشية'), 'lines', ['labels' => $ts['labels'], 'series' => $series, 'unit' => $m['u'], 'digits' => 2]);
        } else {
            $charts[] = $k->chart($m['l'] . ' · ' . $k->t('by cattle type', 'حسب نوع الماشية'), 'stack', ['labels' => $ts['labels'], 'series' => $k->typeStack($S, $ts['ps'], $ts['g'], fn ($rs) => $k->metric($mk, $rs) / $sc, 6), 'unit' => $m['u'], 'digits' => 2]);
        }

        $tiles = [
            $k->tile($k->t('Sales', 'المبيعات'), $k->fmtM($k->metric('sales', $S)), $k->t('EGP, this period', 'جنيه، هذه الفترة')),
            $k->tile($k->t('Head sold', 'رؤوس مباعة'), $k->fmt(count($S)), $k->fmt($k->fsum($S, 'sw') / 1000, 0) . $k->t(' tonnes live weight', ' طن وزن حي')),
            $k->tile($k->t('Sale price per kg', 'سعر البيع للكيلو'), $k->fmt($k->metric('price', $S), 2), $k->t('EGP per kg', 'جنيه للكيلو')),
            $k->tile($k->t('Margin per head', 'الهامش للرأس'), $k->fmt($k->metric('mph', $S), 0), $k->t('EGP, gross margin ', 'جنيه، هامش إجمالي ') . $k->fmt($k->metric('gm', $S), 1) . '%'),
        ];
        if ($best) {
            $tiles[] = $k->tile($k->t('Highest ', 'الأعلى: ') . $gn, $ts['labels'][$best[1]], $k->metricText($mk, $best[0]));
        }
        if ($worst) {
            $tiles[] = $k->tile($k->t('Lowest ', 'الأدنى: ') . $gn, $ts['labels'][$worst[1]], $k->metricText($mk, $worst[0]));
        }
        if ($cg !== null) {
            $tiles[] = $k->tile($k->t('First to last ', 'من الأول إلى الأخير: ') . $gn, $k->sgnP($cg, 1), $ts['labels'][$first[1]] . ' → ' . $ts['labels'][$last[1]], $cg >= 0 ? 'ok' : 'warn');
        }

        $cols = [$k->col('p', $k->t('Period', 'الفترة')), $k->col('sales', $k->t('Sales (EGP)', 'المبيعات (جنيه)'), 'usd'), $k->col('head', $k->t('Head sold', 'رؤوس مباعة'), 'int'), $k->col('price', $k->t('Price per kg (EGP)', 'سعر الكيلو (جنيه)'), 'n2'), $k->col('mph', $k->t('Margin per head (EGP)', 'الهامش للرأس (جنيه)'), 'usd'), $k->col('gp', $k->t('Sales vs previous ', 'المبيعات مقابل ') . $gn . $k->t('', ' سابق'), 'sp'), $k->col('gy', $k->t('Sales vs same ', 'المبيعات مقابل نفس ') . $gn . $k->t(' last year', ' السنة الماضية'), 'sp')];
        $total = ['sales' => (float) $k->sum($S, 'sp'), 'head' => count($S), 'price' => $k->metric('price', $S), 'mph' => $k->metric('mph', $S)];
        $notes = $cg !== null ? [$k->note($k->t("Reading: {$m['l']} went from ", "القراءة: {$m['l']} انتقل من ") . $k->metricText($mk, $first[0]) . $k->t(' in ', ' في ') . $ts['labels'][$first[1]] . $k->t(' to ', ' إلى ') . $k->metricText($mk, $last[0]) . $k->t(' in ', ' في ') . $ts['labels'][$last[1]] . ' (' . $k->sgnP($cg, 1) . ').' . $k->t(' The highest ', ' الأعلى: ') . $gn . ' ' . $ts['labels'][$best[1]] . '.', $cg >= 0 ? 'ok' : '')] : [];

        return ['missing' => [], 'tiles' => $tiles, 'charts' => $charts, 'tables' => [$k->table($k->t('Detail by ', 'التفاصيل حسب ') . $gn, $cols, $rows, $total)], 'notes' => $notes];
    }

    // ── s2 Sales breakdown ───────────────────────────────────────────

    private function s2(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        [$dl, $kf] = $k->dim($c['p']['dim']);
        $mk = $c['p']['metric'];
        $m = $k->metricInfo($mk);
        $tot = $k->sum($S, 'sp');
        $gB = $k->groupBy($c['SB'], $kf);
        $gs = $k->groups($S, $kf, fn ($rs) => $k->metric($mk, $rs));
        $gs = $this->orderDim($gs, $c['p']['dim']);

        $rows = [];
        foreach ($gs as $x) {
            $rs = $x['rows'];
            $sl = $k->sum($rs, 'sp');
            $sb = isset($gB[$x['k']]) ? $k->sum($gB[$x['k']], 'sp') : null;
            $rows[] = ['g' => $x['k'], 'sales' => (float) $sl, 'share' => $k->pct($sl, $tot), 'head' => count($rs), 'kg' => $k->fsum($rs, 'sw'), 'price' => $k->metric('price', $rs), 'mph' => $k->metric('mph', $rs), 'gm' => $k->metric('gm', $rs), 'adg' => $k->metric('adg', $rs), 'vs' => $sb !== null ? $k->chg($sl, $sb) : null];
        }
        $maxShare = max(array_column($rows, 'share'));
        $largest = $rows;
        usort($largest, fn ($a, $b) => $b['sales'] <=> $a['sales']);
        $top = $rows;
        usort($top, fn ($a, $b) => ($b['mph'] ?? -INF) <=> ($a['mph'] ?? -INF));
        $top = array_slice($top, 0, 14);
        $don = $k->withOther(array_map(fn ($x) => ['name' => $x['k'], 'value' => $x['v'] / $m['sc']], $gs), 8);

        $cols = [$k->col('g', $dl), $k->col('sales', $k->t('Sales (EGP)', 'المبيعات (جنيه)'), 'usd'), $k->col('share', $k->t('Share of sales', 'حصة المبيعات'), 'pct'), $k->col('head', $k->t('Head sold', 'رؤوس مباعة'), 'int'), $k->col('kg', $k->t('Weight (kg)', 'الوزن (كجم)'), 'int'), $k->col('price', $k->t('Price per kg', 'سعر الكيلو'), 'n2'), $k->col('mph', $k->t('Margin per head', 'الهامش للرأس'), 'usd'), $k->col('gm', $k->t('Gross margin', 'هامش إجمالي'), 'pct'), $k->col('adg', $k->t('Daily gain (kg)', 'الزيادة اليومية (كجم)'), 'n2'), $k->col('vs', $k->t('Sales vs ', 'المبيعات مقابل ') . $this->rangeLab($c['cf'], $c['ct']), 'sp')];
        $total = ['sales' => (float) $tot, 'share' => 100, 'head' => count($S), 'kg' => $k->fsum($S, 'sw'), 'price' => $k->metric('price', $S), 'mph' => $k->metric('mph', $S), 'gm' => $k->metric('gm', $S), 'adg' => $k->metric('adg', $S), 'vs' => $c['SB'] ? $k->chg($tot, $k->sum($c['SB'], 'sp')) : null];

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Groups', 'المجموعات'), $k->fmt(count($gs)), $dl),
                $k->tile($k->t('Largest group', 'أكبر مجموعة'), (string) $largest[0]['g'], $k->fmt($maxShare, 0) . $k->t('% of sales', '% من المبيعات'), ($maxShare >= 60 && count($gs) > 2) ? 'warn' : ''),
                $k->tile($k->t('Sales', 'المبيعات'), $k->fmtM($tot), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Gross margin', 'هامش إجمالي'), $k->fmt($k->metric('gm', $S), 1) . '%', $k->t('on all groups', 'على كل المجموعات')),
            ],
            'charts' => [
                $k->chart($m['l'] . ' · ' . $dl, 'donut', ['items' => $don, 'unit' => $m['u']]),
                $k->chart($k->t('Margin per head by ', 'الهامش للرأس حسب ') . $dl . $k->t(' (EGP)', ' (جنيه)'), 'hbar', ['labels' => array_column($top, 'g'), 'series' => [['name' => $k->t('Margin per head', 'الهامش للرأس'), 'v' => array_column($top, 'mph')]], 'unit' => 'EGP']),
            ],
            'tables' => [$k->table($k->t('Detail by ', 'التفاصيل حسب ') . $dl, $cols, $rows, $total)],
            'notes' => [],
        ];
    }

    private function orderDim(array $gs, string $dim): array
    {
        if ($dim === 'dur') {
            usort($gs, fn ($a, $b) => array_search($a['k'], ApReportKit::DUR_ORDER, true) <=> array_search($b['k'], ApReportKit::DUR_ORDER, true));
        } elseif ($dim === 'wb') {
            usort($gs, fn ($a, $b) => array_search($a['k'], ApReportKit::WB_ORDER, true) <=> array_search($b['k'], ApReportKit::WB_ORDER, true));
        } elseif ($dim === 'y') {
            usort($gs, fn ($a, $b) => strcmp($a['k'], $b['k']));
        }
        return $gs;
    }

    // ── s3 Two-dimension matrix ──────────────────────────────────────

    private function s3(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        if ($c['p']['rowd'] === $c['p']['cold']) {
            return $k->empty($k->t('Choose two different groupings for rows and columns.', 'اختر تجميعين مختلفين للصفوف والأعمدة.'));
        }
        [$rl, $rf] = $k->dim($c['p']['rowd']);
        [$cl, $cf] = $k->dim($c['p']['cold']);
        $mk = $c['p']['metric'];
        $m = $k->metricInfo($mk);
        $rg = $k->groups($S, $rf);
        $cg = $k->groups($S, $cf);
        $colKeys = array_slice(array_column($cg, 'k'), 0, 8);
        $hasOther = count($cg) > 8;
        $cell = fn (array $rs) => $rs ? $k->metric($mk, $rs) : null;
        $type = match ($mk) { 'sales', 'gp', 'mph' => 'usd', 'head', 'kg' => 'int', 'gm' => 'pct', default => 'n2' };

        $cols = [$k->col('g', $rl)];
        foreach ($colKeys as $i => $ck) {
            $cols[] = $k->col('c' . $i, (string) $ck, $type);
        }
        if ($hasOther) {
            $cols[] = $k->col('cx', $k->t('Other', 'أخرى'), $type);
        }
        $cols[] = $k->col('tot', $k->t('Total', 'الإجمالي'), $type);

        $line = function (array $rs) use ($colKeys, $hasOther, $cf, $cell) {
            $o = ['tot' => $cell($rs)];
            foreach ($colKeys as $i => $ck) {
                $o['c' . $i] = $cell(array_values(array_filter($rs, fn ($r) => (string) $cf($r) === (string) $ck)));
            }
            if ($hasOther) {
                $o['cx'] = $cell(array_values(array_filter($rs, fn ($r) => ! in_array((string) $cf($r), array_map('strval', $colKeys), true))));
            }
            return $o;
        };
        $rows = [];
        foreach (array_slice($rg, 0, 25) as $x) {
            $rows[] = ['g' => $x['k']] + $line($x['rows']);
        }
        $note = (count($rg) > 25 ? $k->t('The 25 largest groups are shown. ', 'يتم عرض أكبر 25 مجموعة. ') : '') . ($hasOther ? $k->t('The 8 largest columns have their own column.', 'أكبر 8 مجموعات لها عمود خاص.') : '');
        $whole = $k->metric($mk, $S);

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($m['l'], in_array($mk, ['sales', 'gp'], true) ? $k->fmtM($whole) : $k->metricText($mk, $whole), $k->t('whole period', 'كل الفترة')),
                $k->tile($rl . $k->t(' groups', ' مجموعات'), $k->fmt(count($rg))),
                $k->tile($cl . $k->t(' groups', ' مجموعات'), $k->fmt(count($cg))),
            ],
            'charts' => [],
            'tables' => [$k->table($m['l'] . ': ' . $rl . ' × ' . $cl, $cols, $rows, $line($S) + ['g' => null], $note ?: null)],
            'notes' => [],
        ];
    }

    // ── s4 Price per kg ──────────────────────────────────────────────

    private function s4(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        $g = $c['gran'];
        $tsale = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->metric('price', $rs), true);
        $tbuy = $k->series($S, $c['from'], $c['to'], $g, fn ($rs) => $k->buyPerKg($rs), true);
        $P = $c['P'];
        $tpf = $P ? $k->series($P, $c['from'], $c['to'], $g, fn ($rs) => $k->div($k->sum($rs, 'price'), $k->fsum($rs, 'weight')), true) : null;

        $rows = [];
        foreach ($tsale['ps'] as $i => $p) {
            $b = $tbuy['v'][$i];
            $s = $tsale['v'][$i];
            $rows[] = ['p' => $tsale['labels'][$i], 'buy' => $b, 'sell' => $s, 'sp' => ($b !== null && $s !== null) ? $s - $b : null, 'spp' => $b ? ($s / $b - 1) * 100 : null, 'bf' => $tpf ? $tpf['v'][$i] : null];
        }
        $series = [['name' => $k->t('Sale price per kg', 'سعر البيع للكيلو'), 'v' => $tsale['v']], ['name' => $k->t('Purchase price per kg (of the head sold)', 'سعر الشراء للكيلو (للرؤوس المباعة)'), 'v' => $tbuy['v']]];
        if ($tpf) {
            $series[] = ['name' => $k->t('Purchase price per kg (purchases file)', 'سعر الشراء للكيلو (ملف المشتريات)'), 'v' => $tpf['v']];
        }

        $tg = [];
        foreach ($k->groups($S, fn ($r) => $r['type']) as $x) {
            $b = $k->buyPerKg($x['rows']);
            $s = $k->metric('price', $x['rows']);
            $tg[] = ['g' => $x['k'], 'head' => count($x['rows']), 'buy' => $b, 'sell' => $s, 'sp' => ($b !== null && $s !== null) ? $s - $b : null, 'spp' => ($b && $s !== null) ? ($s / $b - 1) * 100 : null];
        }
        $aB = $k->buyPerKg($S);
        $aS = $k->metric('price', $S);
        $live = array_values(array_filter($rows, fn ($r) => $r['sp'] !== null));
        $ls = $live ? $live[count($live) - 1] : null;
        $mn = $live ? array_reduce($live, fn ($a, $b) => ($a === null || $b['sp'] < $a['sp']) ? $b : $a) : null;

        $tiles = [
            $k->tile($k->t('Sale price per kg', 'سعر البيع للكيلو'), $k->fmt($aS, 2), $k->t('EGP, whole period', 'جنيه، كل الفترة')),
            $k->tile($k->t('Purchase price per kg', 'سعر الشراء للكيلو'), $k->fmt($aB, 2), $k->t('EGP, of the head sold', 'جنيه، للرؤوس المباعة')),
            $k->tile($k->t('Average spread', 'متوسط الفارق'), $k->fmt($aS - $aB, 2), $k->t('EGP per kg, ', 'جنيه للكيلو، ') . $k->fmt($aB ? ($aS / $aB - 1) * 100 : null, 0) . $k->t('% above purchase', '% فوق الشراء'), $aS > $aB ? 'ok' : 'warn'),
        ];
        if ($ls) {
            $tiles[] = $k->tile($k->t('Latest ', 'آخر ') . $k->gname($g) . $k->t(' spread', ' فارق'), $k->fmt($ls['sp'], 2), $ls['p']);
        }
        if ($mn) {
            $tiles[] = $k->tile($k->t('Narrowest spread', 'أضيق فارق'), $k->fmt($mn['sp'], 2), $mn['p'], $mn['sp'] < 0 ? 'warn' : '');
        }

        $cols = [$k->col('p', $k->t('Period (by sale date)', 'الفترة (بتاريخ البيع)')), $k->col('buy', $k->t('Purchase price per kg', 'سعر الشراء للكيلو'), 'n2'), $k->col('sell', $k->t('Sale price per kg', 'سعر البيع للكيلو'), 'n2'), $k->col('sp', $k->t('Spread (EGP per kg)', 'الفارق (جنيه/كجم)'), 'sg'), $k->col('spp', $k->t('Spread (% of purchase)', 'الفارق (% من الشراء)'), 'sp')];
        if ($tpf) {
            $cols[] = $k->col('bf', $k->t('Purchases file price per kg (by purchase date)', 'سعر الكيلو في ملف المشتريات'), 'n2');
        }

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Sale and purchase price per kg', 'سعر البيع والشراء للكيلو'), 'lines', ['labels' => $tsale['labels'], 'series' => $series, 'unit' => 'EGP', 'digits' => 2]),
                $k->chart($k->t('Spread per kg by cattle type (EGP)', 'الفارق للكيلو حسب النوع (جنيه)'), 'hbar', ['labels' => array_column($tg, 'g'), 'series' => [['name' => $k->t('Spread per kg', 'الفارق للكيلو'), 'v' => array_column($tg, 'sp')]], 'unit' => 'EGP']),
            ],
            'tables' => [
                $k->table($k->t('Detail by ', 'التفاصيل حسب ') . $k->gname($g), $cols, $rows, ['buy' => $aB, 'sell' => $aS, 'sp' => $aS - $aB]),
                $k->table($k->t('By cattle type', 'حسب نوع الماشية'), [$k->col('g', $k->t('Cattle type', 'نوع الماشية')), $k->col('head', $k->t('Head sold', 'رؤوس مباعة'), 'int'), $k->col('buy', $k->t('Purchase price per kg', 'سعر الشراء للكيلو'), 'n2'), $k->col('sell', $k->t('Sale price per kg', 'سعر البيع للكيلو'), 'n2'), $k->col('sp', $k->t('Spread (EGP per kg)', 'الفارق (جنيه/كجم)'), 'sg'), $k->col('spp', $k->t('Spread (% of purchase)', 'الفارق (% من الشراء)'), 'sp')], $tg),
            ],
            'notes' => [$k->note($k->t('Purchase price per kg is worked out on the head that were sold in each period (their purchase price divided by their purchase weight). Young calves cost more per kg than heavy cattle, so compare the spread within a cattle type.', 'سعر الشراء للكيلو محسوب على الرؤوس المباعة في كل فترة (سعر شرائها مقسوماً على وزن شرائها). العجول الصغيرة أغلى للكيلو من الماشية الثقيلة، فقارن الفارق داخل النوع الواحد.'))],
        ];
    }

    // ── s5 Margin per head ───────────────────────────────────────────

    private function s5(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        [$dl, $kf] = $k->dim($c['p']['dim']);
        $gs = $k->groups($S, $kf, fn ($rs) => $k->metric('mph', $rs));
        $rows = [];
        foreach ($gs as $x) {
            $v = array_map(fn ($r) => (float) $r['mg'], $x['rows']);
            $rows[] = ['g' => $x['k'], 'head' => count($v), 'avg' => array_sum($v) / count($v), 'mn' => min($v), 'p10' => $k->pctile($v, 0.1), 'med' => $k->pctile($v, 0.5), 'p90' => $k->pctile($v, 0.9), 'mx' => max($v), 'loss' => count(array_filter($v, fn ($a) => $a < 0)) / count($v) * 100, 'gp' => (float) $k->sum($x['rows'], 'mg')];
        }
        $all = array_map(fn ($r) => (float) $r['mg'], $S);
        $bounds = [-1e12, -10000, 0, 10000, 20000, 30000, 40000, 50000, 1e12];
        $labs = [$k->t('Below -10k', 'أقل من -10 ألف'), '-10k to 0', '0 to 10k', '10k to 20k', '20k to 30k', '30k to 40k', '40k to 50k', $k->t('Above 50k', 'أكثر من 50 ألف')];
        $hist = [];
        foreach ($labs as $i => $_) {
            $hist[] = count(array_filter($all, fn ($v) => $v >= $bounds[$i] && $v < $bounds[$i + 1]));
        }
        $lossN = count(array_filter($all, fn ($v) => $v < 0));
        $top = array_slice($rows, 0, 14);

        $cols = [$k->col('g', $dl), $k->col('head', $k->t('Head', 'الرؤوس'), 'int'), $k->col('avg', $k->t('Average', 'المتوسط'), 'usd'), $k->col('mn', $k->t('Lowest', 'الأدنى'), 'usd'), $k->col('p10', $k->t('10th percentile', 'الشريحة العاشرة'), 'usd'), $k->col('med', $k->t('Median', 'الوسيط'), 'usd'), $k->col('p90', $k->t('90th percentile', 'الشريحة التسعون'), 'usd'), $k->col('mx', $k->t('Highest', 'الأعلى'), 'usd'), $k->col('loss', $k->t('Head with a loss', 'رؤوس بخسارة'), 'pct'), $k->col('gp', $k->t('Total gross profit', 'إجمالي الربح'), 'usd')];

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Average margin per head', 'متوسط الهامش للرأس'), $k->fmt(array_sum($all) / count($all), 0), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Median head', 'الرأس الوسيط'), $k->fmt($k->pctile($all, 0.5), 0), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Best 10% of head earn at least', 'أفضل 10% من الرؤوس تحقق على الأقل'), $k->fmt($k->pctile($all, 0.9), 0), $k->t('EGP', 'جنيه')),
                $k->tile($k->t('Head that lost money', 'رؤوس خسرت'), $k->fmt($lossN), $k->fmt($lossN / count($all) * 100, 1) . $k->t('% of head', '% من الرؤوس'), $lossN / count($all) > 0.1 ? 'warn' : 'ok'),
            ],
            'charts' => [
                $k->chart($k->t('Average margin per head by ', 'متوسط الهامش للرأس حسب ') . $dl, 'hbar', ['labels' => array_column($top, 'g'), 'series' => [['name' => $k->t('Average margin per head', 'متوسط الهامش للرأس'), 'v' => array_column($top, 'avg')]], 'unit' => 'EGP']),
                $k->chart($k->t('How many head earned how much', 'كم رأساً حقق كم'), 'group', ['labels' => $labs, 'series' => [['name' => $k->t('Head', 'رؤوس'), 'v' => $hist]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
            ],
            'tables' => [$k->table($k->t('Margin per head by ', 'الهامش للرأس حسب ') . $dl . ' (EGP)', $cols, $rows, ['head' => count($S), 'avg' => array_sum($all) / count($all), 'gp' => (float) $k->sum($S, 'mg')])],
            'notes' => [],
        ];
    }

    // ── s6 Feeding duration and daily gain ───────────────────────────

    private function s6(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (($c['p']['type'] ?? 'all') !== 'all') {
            $S = array_values(array_filter($S, fn ($r) => $r['type'] === $c['p']['type']));
        }
        if (! $S) {
            return $k->nodata('sales');
        }
        $gs = $k->groupBy($S, fn ($r) => $r['dur']);
        $rows = [];
        foreach (ApReportKit::DUR_ORDER as $d) {
            if (! isset($gs[$d])) {
                continue;
            }
            $rs = $gs[$d];
            $gn = array_values(array_filter($rs, fn ($r) => $r['gain'] !== null && $r['gain'] > 0));
            $ok = array_values(array_filter($rs, fn ($r) => $r['dd'] !== null && $r['dd'] > 0));
            $rows[] = [
                'g' => $d, 'head' => count($rs), 'share' => count($rs) / count($S) * 100,
                'days' => $k->mean(array_map(fn ($r) => $r['dd'], array_filter($rs, fn ($r) => $r['dd'] !== null))),
                'adg' => $k->metric('adg', $rs), 'sw' => $k->fsum($rs, 'sw') / count($rs), 'price' => $k->metric('price', $rs), 'mph' => $k->metric('mph', $rs),
                'mpm' => $k->div($k->sum($ok, 'mg'), array_sum(array_map(fn ($r) => $r['dd'] / 30.4, $ok))),
                'gm' => $k->metric('gm', $rs), 'fkg' => $k->div($k->sum($gn, 'feed'), $k->fsum($gn, 'gain')), 'mkg' => $k->div($k->sum($gn, 'med'), $k->fsum($gn, 'gain')),
            ];
        }
        $ok = array_values(array_filter($rows, fn ($r) => $r['head'] >= 20 && $r['g'] !== 'Unknown'));
        $pick = fn ($key) => $ok ? array_reduce($ok, fn ($a, $b) => ($a === null || ($b[$key] ?? -INF) > ($a[$key] ?? -INF)) ? $b : $a) : null;
        $best = $pick('mph');
        $bestM = $pick('mpm');
        $fastest = $pick('adg');
        $lab = fn (array $r) => $r['g'];

        $tiles = [
            $k->tile($k->t('Head in this view', 'الرؤوس في هذا العرض'), $k->fmt(count($S)), ($c['p']['type'] ?? 'all') === 'all' ? $k->t('all cattle types', 'كل الأنواع') : $c['p']['type']),
            $k->tile($k->t('Average days fed', 'متوسط أيام التسمين'), $k->fmt($k->mean(array_map(fn ($r) => $r['dd'], array_filter($S, fn ($r) => $r['dd'] !== null))), 0), $k->t('days', 'يوم')),
            $k->tile($k->t('Daily gain', 'الزيادة اليومية'), $k->fmt($k->metric('adg', $S), 2), $k->t('kg per day, weighted', 'كجم يومياً (موزون)')),
        ];
        if ($best) {
            $tiles[] = $k->tile($k->t('Highest margin per head', 'أعلى هامش للرأس'), $best['g'], $k->fmt($best['mph'], 0) . $k->t(' EGP per head', ' جنيه للرأس'), 'ok');
        }
        if ($bestM) {
            $tiles[] = $k->tile($k->t('Best return per month on feed', 'أفضل عائد شهري على العلف'), $bestM['g'], $k->fmt($bestM['mpm'], 0) . $k->t(' EGP per head per month', ' جنيه للرأس شهرياً'), 'ok');
        }

        $labels = array_column($rows, 'g');
        $col = fn ($key) => array_column($rows, $key);
        $cols = [$k->col('g', $k->t('Feeding duration', 'مدة التسمين')), $k->col('head', $k->t('Head', 'الرؤوس'), 'int'), $k->col('share', $k->t('Share of head', 'حصة الرؤوس'), 'pct'), $k->col('days', $k->t('Average days', 'متوسط الأيام'), 'int'), $k->col('adg', $k->t('Daily gain (kg)', 'الزيادة اليومية (كجم)'), 'n2'), $k->col('sw', $k->t('Sale weight (kg)', 'وزن البيع (كجم)'), 'int'), $k->col('price', $k->t('Price per kg', 'سعر الكيلو'), 'n2'), $k->col('mph', $k->t('Margin per head', 'الهامش للرأس'), 'usd'), $k->col('mpm', $k->t('Margin per head per month on feed', 'الهامش للرأس شهرياً'), 'usd'), $k->col('gm', $k->t('Gross margin', 'هامش إجمالي'), 'pct'), $k->col('fkg', $k->t('Feed per kg gained (EGP)', 'علف لكل كجم زيادة (جنيه)'), 'n2'), $k->col('mkg', $k->t('Medicine per kg gained (EGP)', 'دواء لكل كجم زيادة (جنيه)'), 'n2')];

        $notes = [];
        if ($best) {
            $text = $k->t('Reading: the highest margin per head comes from head fed ', 'القراءة: أعلى هامش للرأس من الرؤوس المسمنة ') . $best['g'] . ' (' . $k->fmt($best['mph'], 0) . $k->t(' EGP per head). ', ' جنيه للرأس). ');
            $text .= ($bestM && $bestM['g'] !== $best['g'])
                ? $k->t('But a pen place is occupied longer: per month on feed the best return is ', 'لكن مكان الحظيرة يُشغل لفترة أطول: أفضل عائد شهري هو ') . $bestM['g'] . ' (' . $k->fmt($bestM['mpm'], 0) . '). '
                : $k->t('It is also the best return per month on feed. ', 'وهو أيضاً أفضل عائد شهري على العلف. ');
            if ($fastest) {
                $text .= $k->t('Head grow fastest at ', 'أسرع نمو عند ') . $fastest['g'] . ' (' . $k->fmt($fastest['adg'], 2) . $k->t(' kg per day). ', ' كجم يومياً). ');
            }
            $text .= $k->t('Groups with fewer than 20 head are not used for this reading.', 'المجموعات الأقل من 20 رأساً لا تُستخدم في هذه القراءة.');
            $notes[] = $k->note($text, 'ok');
        }

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Margin per head by feeding duration (EGP)', 'الهامش للرأس حسب مدة التسمين (جنيه)'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Margin per head', 'الهامش للرأس'), 'v' => $col('mph')]], 'unit' => 'EGP', 'digits' => 0]),
                $k->chart($k->t('Margin per head per month on feed (EGP)', 'الهامش للرأس شهرياً (جنيه)'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Per month', 'شهرياً'), 'v' => $col('mpm')]], 'unit' => 'EGP', 'digits' => 0]),
                $k->chart($k->t('Daily gain by feeding duration (kg per day)', 'الزيادة اليومية حسب مدة التسمين'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Daily gain', 'الزيادة اليومية'), 'v' => $col('adg')]], 'unit' => 'kg', 'digits' => 2]),
            ],
            'tables' => [$k->table($k->t('By feeding duration', 'حسب مدة التسمين'), $cols, $rows)],
            'notes' => $notes,
        ];
    }

    // ── s7 Customers: concentration and loyalty ──────────────────────

    private function s7(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        $tot = $k->sum($S, 'sp');
        $first = [];
        $lastSale = [];
        foreach ($c['all'] as $r) {
            if (! isset($first[$r['cust']]) || $r['sd'] < $first[$r['cust']]) {
                $first[$r['cust']] = $r['sd'];
            }
            if (! isset($lastSale[$r['cust']]) || $r['sd'] > $lastSale[$r['cust']]) {
                $lastSale[$r['cust']] = $r['sd'];
            }
        }
        $gs = $k->groups($S, fn ($r) => $r['cust']);
        $gB = $k->groupBy($c['SB'], fn ($r) => $r['cust']);
        $cum = 0.0;
        $rows = [];
        foreach ($gs as $x) {
            $cum += $x['v'];
            $rows[] = ['g' => $x['k'], 'sales' => $x['v'], 'share' => $k->pct($x['v'], $tot), 'cum' => $k->pct($cum, $tot), 'head' => count($x['rows']), 'price' => $k->metric('price', $x['rows']), 'mph' => $k->metric('mph', $x['rows']), 'gm' => $k->metric('gm', $x['rows']),
                'nat' => ($first[$x['k']] ?? '') >= $c['from'] ? $k->t('New', 'جديد') : $k->t('Repeating', 'متكرر'), 'last' => $lastSale[$x['k']] ?? null,
                'vs' => isset($gB[$x['k']]) ? $k->chg($x['v'], $k->sum($gB[$x['k']], 'sp')) : null];
        }
        $share = fn (int $n) => array_sum(array_map(fn ($r) => $r['share'], array_slice($rows, 0, $n)));
        $hhi = array_sum(array_map(fn ($r) => $r['share'] ** 2, $rows));
        $newLab = $k->t('New', 'جديد');
        $newR = array_values(array_filter($rows, fn ($r) => $r['nat'] === $newLab));
        $repR = array_values(array_filter($rows, fn ($r) => $r['nat'] !== $newLab));

        $now = array_flip(array_column($gs, 'k'));
        $prevTot = $k->sum($c['SB'], 'sp');
        $lost = [];
        foreach ($k->groups($c['SB'], fn ($r) => $r['cust']) as $x) {
            if (! isset($now[$x['k']])) {
                $lost[] = ['g' => $x['k'], 'sales' => $x['v'], 'share' => $k->pct($x['v'], $prevTot), 'last' => $lastSale[$x['k']] ?? null, 'idle' => isset($lastSale[$x['k']]) ? $k->dayDiff($c['to'], $lastSale[$x['k']]) : null];
            }
        }
        $top10 = array_slice($rows, 0, 10);

        $tables = [$k->table($k->t('Customers in this period', 'عملاء هذه الفترة'), [$k->col('g', $k->t('Customer', 'العميل')), $k->col('nat', $k->t('New or repeating', 'جديد أم متكرر')), $k->col('sales', $k->t('Sales (EGP)', 'المبيعات (جنيه)'), 'usd'), $k->col('share', $k->t('Share', 'الحصة'), 'pct'), $k->col('cum', $k->t('Cumulative share', 'الحصة التراكمية'), 'pct'), $k->col('head', $k->t('Head', 'الرؤوس'), 'int'), $k->col('price', $k->t('Price per kg', 'سعر الكيلو'), 'n2'), $k->col('mph', $k->t('Margin per head', 'الهامش للرأس'), 'usd'), $k->col('gm', $k->t('Gross margin', 'هامش إجمالي'), 'pct'), $k->col('last', $k->t('Last purchase', 'آخر شراء'), 'date'), $k->col('vs', $k->t('Sales vs ', 'المبيعات مقابل ') . $this->rangeLab($c['cf'], $c['ct']), 'sp')], $rows, ['sales' => (float) $tot, 'share' => 100, 'head' => count($S)])];
        if ($lost) {
            $tables[] = $k->table($k->t('Customers who bought in ', 'عملاء اشتروا في ') . $this->rangeLab($c['cf'], $c['ct']) . $k->t(' and not in this period', ' ولم يشتروا في هذه الفترة'), [$k->col('g', $k->t('Customer', 'العميل')), $k->col('sales', $k->t('Sales then (EGP)', 'المبيعات حينها (جنيه)'), 'usd'), $k->col('share', $k->t('Share of sales then', 'حصة المبيعات حينها'), 'pct'), $k->col('last', $k->t('Last purchase', 'آخر شراء'), 'date'), $k->col('idle', $k->t('Days since last purchase', 'أيام منذ آخر شراء'), 'int')], $lost);
        }

        return [
            'missing' => [],
            'tiles' => [
                $k->tile($k->t('Active customers', 'العملاء النشطون'), $k->fmt(count($gs)), $k->t('bought in this period', 'اشتروا في هذه الفترة')),
                $k->tile($k->t('Largest customer', 'أكبر عميل'), $k->fmt($share(1), 0) . '%', $rows[0]['g'], $share(1) >= 40 ? 'warn' : ''),
                $k->tile($k->t('Top 3 customers', 'أكبر 3 عملاء'), $k->fmt($share(3), 0) . '%', $k->t('of sales', 'من المبيعات'), $share(3) >= 70 ? 'warn' : ''),
                $k->tile($k->t('Top 5 customers', 'أكبر 5 عملاء'), $k->fmt($share(5), 0) . '%', $k->t('of sales', 'من المبيعات')),
                $k->tile($k->t('Concentration index (HHI)', 'مؤشر التركز (HHI)'), $k->fmt($hhi, 0), $hhi < 1500 ? $k->t('low concentration', 'تركز منخفض') : ($hhi < 2500 ? $k->t('moderate', 'متوسط') : $k->t('high concentration', 'تركز مرتفع')), $hhi >= 2500 ? 'warn' : ($hhi < 1500 ? 'ok' : '')),
                $k->tile($k->t('New customers', 'عملاء جدد'), $k->fmt(count($newR)), $k->fmt(array_sum(array_column($newR, 'share')), 0) . $k->t('% of sales', '% من المبيعات')),
                $k->tile($k->t('Customers lost', 'عملاء فُقدوا'), $k->fmt(count($lost)), $lost ? $k->fmtM(array_sum(array_column($lost, 'sales'))) . $k->t(' EGP in ', ' جنيه في ') . $this->rangeLab($c['cf'], $c['ct']) : $k->t('none', 'لا أحد'), $lost ? 'warn' : 'ok'),
            ],
            'charts' => [
                $k->chart($k->t('Top 10 customers by sales (EGP m)', 'أكبر 10 عملاء بالمبيعات (مليون جنيه)'), 'hbar', ['labels' => array_column($top10, 'g'), 'series' => [['name' => $k->t('Sales', 'المبيعات'), 'v' => array_map(fn ($r) => $r['sales'] / 1e6, $top10)]], 'unit' => 'EGP m']),
                $k->chart($k->t('New and repeating customers (share of sales)', 'العملاء الجدد والمتكررون (حصة المبيعات)'), 'donut', ['items' => [['name' => $k->t('Repeating customers', 'عملاء متكررون'), 'value' => array_sum(array_column($repR, 'sales'))], ['name' => $k->t('New customers', 'عملاء جدد'), 'value' => array_sum(array_column($newR, 'sales'))]], 'unit' => 'EGP']),
            ],
            'tables' => $tables,
            'notes' => [$k->note($k->t('New or repeating: a customer is "New" when its very first purchase in the whole file falls inside this period. The concentration index adds up the squared shares of sales: under 1,500 is low, 1,500 to 2,500 moderate, above 2,500 high.', 'جديد أم متكرر: العميل "جديد" إذا وقع أول شراء له في الملف كله داخل هذه الفترة. مؤشر التركز يجمع مربعات الحصص: أقل من 1,500 منخفض، من 1,500 إلى 2,500 متوسط، فوق 2,500 مرتفع.'))],
        ];
    }

    // ── s8 Seasonality ───────────────────────────────────────────────

    private function s8(array $c): array
    {
        $k = $this->k;
        $S = $c['S'];
        if (! $S) {
            return $k->nodata('sales');
        }
        $years = count(array_unique(array_column($S, 'y')));
        $rows = [];
        for ($i = 0; $i < 12; $i++) {
            $rs = array_values(array_filter($S, fn ($r) => (int) substr($r['ym'], 5, 2) === $i + 1));
            $rows[] = ['m' => $k->monthName($i), 'head' => count($rs) / $years, 'tot' => count($rs), 'price' => $rs ? $k->metric('price', $rs) : null, 'buy' => $rs ? $k->buyPerKg($rs) : null, 'mph' => $rs ? $k->metric('mph', $rs) : null, 'gm' => $rs ? $k->metric('gm', $rs) : null];
        }
        $live = array_values(array_filter($rows, fn ($r) => $r['tot'] >= 5));
        $pick = fn ($key, $max = true) => $live ? array_reduce($live, fn ($a, $b) => ($a === null || ($max ? $b[$key] > $a[$key] : $b[$key] < $a[$key])) ? $b : $a) : null;
        $bestP = $pick('price');
        $worstP = $pick('price', false);
        $bestM = $pick('mph');
        $busy = array_reduce($rows, fn ($a, $b) => ($a === null || $b['head'] > $a['head']) ? $b : $a);

        $tiles = [$k->tile($k->t('Years in this view', 'السنوات في العرض'), $k->fmt($years)), $k->tile($k->t('Busiest month', 'أنشط شهر'), $busy['m'], $k->fmt($busy['head'], 0) . $k->t(' head per year', ' رأس سنوياً'))];
        if ($bestP) {
            $tiles[] = $k->tile($k->t('Highest sale price per kg', 'أعلى سعر بيع للكيلو'), $bestP['m'], $k->fmt($bestP['price'], 2) . ' EGP', 'ok');
        }
        if ($worstP) {
            $tiles[] = $k->tile($k->t('Lowest sale price per kg', 'أدنى سعر بيع للكيلو'), $worstP['m'], $k->fmt($worstP['price'], 2) . ' EGP');
        }
        if ($bestM) {
            $tiles[] = $k->tile($k->t('Best margin per head', 'أفضل هامش للرأس'), $bestM['m'], $k->fmt($bestM['mph'], 0) . ' EGP', 'ok');
        }
        $labels = array_column($rows, 'm');

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Head sold per calendar month (average per year)', 'الرؤوس المباعة لكل شهر (متوسط سنوي)'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Head per year', 'رؤوس سنوياً'), 'v' => array_column($rows, 'head')]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
                $k->chart($k->t('Price per kg by calendar month (EGP)', 'سعر الكيلو لكل شهر (جنيه)'), 'lines', ['labels' => $labels, 'series' => [['name' => $k->t('Sale price per kg', 'سعر البيع للكيلو'), 'v' => array_column($rows, 'price')], ['name' => $k->t('Purchase price per kg', 'سعر الشراء للكيلو'), 'v' => array_column($rows, 'buy')]], 'unit' => 'EGP', 'digits' => 2]),
            ],
            'tables' => [$k->table($k->t('By calendar month', 'حسب شهر التقويم'), [$k->col('m', $k->t('Month', 'الشهر')), $k->col('head', $k->t('Head per year', 'رؤوس سنوياً'), 'n1'), $k->col('tot', $k->t('Head in total', 'إجمالي الرؤوس'), 'int'), $k->col('price', $k->t('Sale price per kg', 'سعر البيع للكيلو'), 'n2'), $k->col('buy', $k->t('Purchase price per kg', 'سعر الشراء للكيلو'), 'n2'), $k->col('mph', $k->t('Margin per head', 'الهامش للرأس'), 'usd'), $k->col('gm', $k->t('Gross margin', 'هامش إجمالي'), 'pct')], $rows)],
            'notes' => [$k->note($k->t('Months are grouped by the sale date. Prices include the effect of cattle type and weight, so a clear pattern needs several years of data. Months with fewer than 5 head are not used for the highest and lowest readings.', 'تُجمع الشهور حسب تاريخ البيع. الأسعار تتأثر بنوع الماشية والوزن، لذا يحتاج النمط الواضح إلى عدة سنوات. الشهور بأقل من 5 رؤوس لا تدخل في قراءات الأعلى والأدنى.'))],
        ];
    }

    // ── s9 Herd flow ─────────────────────────────────────────────────

    private function s9(array $c): array
    {
        $k = $this->k;
        $ms = $k->monthsBetween($c['from'], $c['to']);
        if (! $ms || ! $c['all']) {
            return $k->nodata('sales');
        }
        $hasMort = (bool) $c['mort'];
        $rows = [];
        foreach ($ms as $ym) {
            $eom = date('Y-m-t', strtotime($ym . '-01'));
            $buy = count(array_filter($c['all'], fn ($r) => $r['pym'] === $ym));
            $sold = count(array_filter($c['all'], fn ($r) => $r['ym'] === $ym));
            $on = count(array_filter($c['all'], fn ($r) => $r['pd'] && $r['pd'] <= $eom && $r['sd'] > $eom));
            $rows[] = ['p' => $k->monthLabel($ym), 'buy' => $buy, 'sold' => $sold, 'died' => $c['mort'][$ym] ?? 0, 'net' => $buy - $sold, 'on' => $on];
        }
        $avgOn = array_sum(array_column($rows, 'on')) / count($rows);
        $peak = array_reduce($rows, fn ($a, $b) => ($a === null || $b['on'] > $a['on']) ? $b : $a);
        $soldTot = array_sum(array_column($rows, 'sold'));
        $turn = $avgOn ? $soldTot / $avgOn * (12 / count($ms)) : null;

        $tiles = [
            $k->tile($k->t('Head bought', 'رؤوس مشتراة'), $k->fmt(array_sum(array_column($rows, 'buy'))), $k->t('that were later sold', 'التي بيعت لاحقاً')),
            $k->tile($k->t('Head sold', 'رؤوس مباعة'), $k->fmt($soldTot)),
            $k->tile($k->t('Average head on the farm', 'متوسط الرؤوس في المزرعة'), $k->fmt($avgOn, 0), $k->t('month-end count', 'عدد نهاية الشهر')),
            $k->tile($k->t('Peak on the farm', 'ذروة الرؤوس في المزرعة'), $k->fmt($peak['on']), $peak['p']),
        ];
        if ($turn !== null) {
            $tiles[] = $k->tile($k->t('Herd turnover', 'دوران القطيع'), $k->fmt($turn, 2) . ' x', $k->t('times per year', 'مرة سنوياً'));
        }
        if ($hasMort) {
            $tiles[] = $k->tile($k->t('Head died', 'رؤوس نافقة'), $k->fmt(array_sum(array_column($rows, 'died'))), $k->t('from the mortality entries', 'من سجل النفوق'));
        }
        $cols = [$k->col('p', $k->t('Month', 'الشهر')), $k->col('buy', $k->t('Bought', 'مشترى'), 'int'), $k->col('sold', $k->t('Sold', 'مباع'), 'int'), $k->col('net', $k->t('Bought minus sold', 'المشترى ناقص المباع'), 'sgi'), $k->col('on', $k->t('On the farm at month end', 'في المزرعة آخر الشهر'), 'int')];
        if ($hasMort) {
            $cols[] = $k->col('died', $k->t('Died (mortality entries)', 'نافق (سجل النفوق)'), 'int');
        }
        $labels = array_column($rows, 'p');

        return [
            'missing' => [],
            'tiles' => $tiles,
            'charts' => [
                $k->chart($k->t('Head bought and sold by month', 'الرؤوس المشتراة والمباعة بالشهر'), 'group', ['labels' => $labels, 'series' => [['name' => $k->t('Bought', 'مشترى'), 'v' => array_column($rows, 'buy')], ['name' => $k->t('Sold', 'مباع'), 'v' => array_column($rows, 'sold')]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
                $k->chart($k->t('Head on the farm at month end', 'الرؤوس في المزرعة آخر الشهر'), 'lines', ['labels' => $labels, 'series' => [['name' => $k->t('On the farm', 'في المزرعة'), 'v' => array_column($rows, 'on')]], 'unit' => $k->t('head', 'رأس'), 'digits' => 0]),
            ],
            'tables' => [$k->table($k->t('Month by month', 'شهراً بشهر'), $cols, $rows, ['buy' => array_sum(array_column($rows, 'buy')), 'sold' => $soldTot, 'died' => array_sum(array_column($rows, 'died'))])],
            'notes' => [$k->note($k->t('How this is worked out: a head is on the farm from its purchase date to its sale date. Head still on the farm and not yet sold are not in the sales file, so the most recent months are understated.', 'طريقة الحساب: الرأس في المزرعة من تاريخ شرائه حتى تاريخ بيعه. الرؤوس التي لم تُبع بعد غير موجودة في ملف المبيعات، لذا الشهور الأخيرة أقل من الحقيقة.'))],
        ];
    }
}
