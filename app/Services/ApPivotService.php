<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  ApPivotService — "More Analysis": the user builds their own table
//
//  📌 METHODOLOGY REFERENCE: ApPivotAnalysis (#59)
//
//  meta($lang, $companyId)              modes, dimensions, measures, quick views
//  values($companyId, $mode, $dim)      the distinct values of a dimension (filter picker)
//  run($companyId, $input, $lang)       the pivot table + chart of the first value
//  drill($companyId, $input, $lang)     the lines behind one number (first 200)
//  export($run, $lang)                  the table as an .xlsx (string)
//
//  All arithmetic is here. Money is summed with bcmath (4 dp); kg, days and
//  head are plain numbers. The page only draws what this service returns.
// ══════════════════════════════════════════════════════════════════

class ApPivotService
{
    public const MODES = ['sales', 'purchases', 'expenses', 'profit'];
    public const MAX_ROWS = 1000;
    public const MAX_COLS = 60;
    public const MAX_DRILL = 200;
    private const MAX_DIMS = 3;
    private const MAX_VALS = 6;
    private const TIME = ['y', 'h', 'q', 'ym', 'py'];
    private const AS = ['n', 'gt', 'rt', 'ct'];

    public function __construct(
        private ApOverviewService $overview,
        private ApReportService $reports,
        private ApWorkbookWriter $writer,
    ) {}

    // ── Definitions ──────────────────────────────────────────────────

    /** Everything that describes the four modes. Labels are written in one language. */
    private function defs(ApReportKit $k): array
    {
        $t = fn (string $en, string $ar) => $k->t($en, $ar);
        $time = [
            'y'  => [$t('Year', 'السنة'), fn ($r) => (string) $r['y']],
            'h'  => [$t('Half-year', 'نصف السنة'), fn ($r) => (string) $r['h']],
            'q'  => [$t('Quarter', 'الربع'), fn ($r) => (string) $r['q']],
            'ym' => [$t('Month', 'الشهر'), fn ($r) => (string) $r['ym']],
        ];
        // measure: [label, kind(amt|qty|ratio), num, den|null, decimals, pc, numIsMoney, denIsMoney]
        $M = fn (string $l, string $kind, callable $num, ?callable $den = null, int $d = 0, bool $pc = false, bool $nm = false, bool $dm = false) =>
            ['l' => $l, 'kind' => $kind, 'num' => $num, 'den' => $den, 'd' => $d, 'pc' => $pc, 'nm' => $nm, 'dm' => $dm];
        $one = fn ($r) => 1.0;

        $sales = [
            'sales' => $M($t('Sales (EGP)', 'المبيعات (جنيه)'), 'amt', fn ($r) => $r['sp'], null, 0, false, true),
            'cost'  => $M($t('Cost: purchase, feed, medicine (EGP)', 'التكلفة: الشراء والعلف والدواء (جنيه)'), 'amt', fn ($r) => $r['cost'], null, 0, false, true),
            'gp'    => $M($t('Gross profit (EGP)', 'مجمل الربح (جنيه)'), 'amt', fn ($r) => $r['mg'], null, 0, false, true),
            'feed'  => $M($t('Feed cost (EGP)', 'تكلفة العلف (جنيه)'), 'amt', fn ($r) => $r['feed'], null, 0, false, true),
            'med'   => $M($t('Medicine cost (EGP)', 'تكلفة الدواء (جنيه)'), 'amt', fn ($r) => $r['med'], null, 0, false, true),
            'head'  => $M($t('Head sold', 'الرؤوس المباعة'), 'qty', $one),
            'kg'    => $M($t('Weight sold (kg)', 'الوزن المباع (كجم)'), 'qty', fn ($r) => (float) $r['sw']),
            'price' => $M($t('Sale price per kg (EGP)', 'سعر البيع للكيلو (جنيه)'), 'ratio', fn ($r) => $r['sp'], fn ($r) => (float) $r['sw'], 2, false, true),
            'mph'   => $M($t('Margin per head (EGP)', 'الهامش للرأس (جنيه)'), 'ratio', fn ($r) => $r['mg'], $one, 0, false, true),
            'gm'    => $M($t('Gross margin %', 'هامش مجمل الربح %'), 'ratio', fn ($r) => $r['mg'], fn ($r) => $r['sp'], 1, true, true, true),
            'adg'   => $M($t('Daily gain (kg per day)', 'الزيادة اليومية (كجم/يوم)'), 'ratio', fn ($r) => $r['adg'] !== null ? (float) $r['gain'] : 0.0, fn ($r) => $r['adg'] !== null ? (float) $r['dd'] : 0.0, 2),
            'days'  => $M($t('Average days fed', 'متوسط أيام التسمين'), 'ratio', fn ($r) => $r['dd'] !== null ? (float) $r['dd'] : 0.0, fn ($r) => $r['dd'] !== null ? 1.0 : 0.0, 0),
        ];
        $purch = [
            'spend'   => $M($t('Spend (EGP)', 'الإنفاق (جنيه)'), 'amt', fn ($r) => $r['price'], null, 0, false, true),
            'head'    => $M($t('Head bought', 'الرؤوس المشتراة'), 'qty', fn ($r) => (float) $r['head']),
            'kg'      => $M($t('Weight bought (kg)', 'الوزن المشترى (كجم)'), 'qty', fn ($r) => (float) $r['weight']),
            'batches' => $M($t('Number of batches', 'عدد الدفعات'), 'qty', $one),
            'ppk'     => $M($t('Price per kg (EGP)', 'السعر للكيلو (جنيه)'), 'ratio', fn ($r) => $r['price'], fn ($r) => (float) $r['weight'], 2, false, true),
            'pph'     => $M($t('Price per head (EGP)', 'السعر للرأس (جنيه)'), 'ratio', fn ($r) => $r['price'], fn ($r) => (float) $r['head'], 0, false, true),
            'avgw'    => $M($t('Average weight (kg)', 'متوسط الوزن (كجم)'), 'ratio', fn ($r) => (float) $r['weight'], fn ($r) => (float) $r['head'], 0),
        ];
        $exp = [
            'amount' => $M($t('Amount (EGP)', 'المبلغ (جنيه)'), 'amt', fn ($r) => $r['amount'], null, 0, false, true),
            'lines'  => $M($t('Number of lines', 'عدد البنود'), 'qty', $one),
        ];
        $prof = [
            'sales'  => $M($t('Sales (EGP)', 'المبيعات (جنيه)'), 'amt', fn ($r) => $r['sales'], null, 0, false, true),
            'direct' => $M($t('Cattle, feed and medicine (EGP)', 'الماشية والعلف والدواء (جنيه)'), 'amt', fn ($r) => $r['direct'], null, 0, false, true),
            'gp'     => $M($t('Gross profit (EGP)', 'مجمل الربح (جنيه)'), 'amt', fn ($r) => bcsub($r['sales'], $r['direct'], 4), null, 0, false, true),
            'opex'   => $M($t('Marketing, Sales and General expenses (EGP)', 'مصروفات التسويق والمبيعات والعمومية (جنيه)'), 'amt', fn ($r) => $r['opex'], null, 0, false, true),
            'op'     => $M($t('Operating profit (EGP)', 'الربح التشغيلي (جنيه)'), 'amt', fn ($r) => bcsub(bcsub($r['sales'], $r['direct'], 4), $r['opex'], 4), null, 0, false, true),
            'cogsx'  => $M($t('COGS-type expenses, for information (EGP)', 'مصروفات من نوع تكلفة المبيعات، للعلم فقط (جنيه)'), 'amt', fn ($r) => $r['cogsx'], null, 0, false, true),
            'head'   => $M($t('Head sold', 'الرؤوس المباعة'), 'qty', fn ($r) => (float) $r['head']),
            'gm'     => $M($t('Gross margin %', 'هامش مجمل الربح %'), 'ratio', fn ($r) => bcsub($r['sales'], $r['direct'], 4), fn ($r) => $r['sales'], 1, true, true, true),
            'om'     => $M($t('Operating margin %', 'الهامش التشغيلي %'), 'ratio', fn ($r) => bcsub(bcsub($r['sales'], $r['direct'], 4), $r['opex'], 4), fn ($r) => $r['sales'], 1, true, true, true),
        ];

        $v = fn (string $m, string $as = 'n') => ['m' => $m, 'as' => $as];
        return [
            'sales' => [
                'label' => $t('Sales', 'المبيعات'),
                'dims' => $time + [
                    'type' => [$t('Cattle type', 'نوع الماشية'), fn ($r) => (string) $r['type']],
                    'cust' => [$t('Customer', 'العميل'), fn ($r) => (string) $r['cust']],
                    'dur'  => [$t('Feeding duration', 'مدة التسمين'), fn ($r) => (string) $r['dur']],
                    'wb'   => [$t('Sale weight band', 'شريحة وزن البيع'), fn ($r) => (string) $r['wb']],
                    'py'   => [$t('Purchase year', 'سنة الشراء'), fn ($r) => (string) $r['py']],
                ],
                'meas' => $sales,
                'def' => ['rows' => ['type'], 'cols' => ['y'], 'vals' => [$v('sales')]],
                'presets' => [
                    [$t('Sales by cattle type and year', 'المبيعات حسب النوع والسنة'), ['rows' => ['type'], 'cols' => ['y'], 'vals' => [$v('sales')]]],
                    [$t('Cattle type mix by quarter (% of column)', 'تركيبة الأنواع حسب الربع (% من العمود)'), ['rows' => ['type'], 'cols' => ['q'], 'vals' => [$v('sales', 'ct')]]],
                    [$t('Customer by cattle type', 'العميل حسب النوع'), ['rows' => ['cust'], 'cols' => ['type'], 'vals' => [$v('sales')]]],
                    [$t('Margin per head by type and year', 'الهامش للرأس حسب النوع والسنة'), ['rows' => ['type'], 'cols' => ['y'], 'vals' => [$v('mph')]]],
                    [$t('Feeding duration by year', 'مدة التسمين حسب السنة'), ['rows' => ['dur'], 'cols' => ['y'], 'vals' => [$v('head'), $v('mph'), $v('adg')]]],
                    [$t('Price per kg by month', 'سعر الكيلو حسب الشهر'), ['rows' => ['type'], 'cols' => ['ym'], 'vals' => [$v('price')]]],
                ],
            ],
            'purchases' => [
                'label' => $t('Purchases', 'المشتريات'),
                'dims' => $time + [
                    'supplier' => [$t('Supplier', 'المورد'), fn ($r) => $r['supplier'] !== '' ? (string) $r['supplier'] : '(none)'],
                    'type'     => [$t('Cattle type', 'نوع الماشية'), fn ($r) => (string) $r['type']],
                ],
                'meas' => $purch,
                'def' => ['rows' => ['supplier'], 'cols' => ['y'], 'vals' => [$v('spend')]],
                'presets' => [
                    [$t('Spend by supplier and year', 'الإنفاق حسب المورد والسنة'), ['rows' => ['supplier'], 'cols' => ['y'], 'vals' => [$v('spend')]]],
                    [$t('Price per kg by type and year', 'سعر الكيلو حسب النوع والسنة'), ['rows' => ['type'], 'cols' => ['y'], 'vals' => [$v('ppk')]]],
                    [$t('Head bought by type and quarter', 'الرؤوس المشتراة حسب النوع والربع'), ['rows' => ['type'], 'cols' => ['q'], 'vals' => [$v('head')]]],
                ],
            ],
            'expenses' => [
                'label' => $t('Expenses', 'المصروفات'),
                'dims' => $time + [
                    'etype' => [$t('Expense type', 'نوع المصروف'), fn ($r) => (string) $r['etype']],
                    'cat'   => [$t('Category', 'الفئة'), fn ($r) => (string) $r['cat']],
                    'name'  => [$t('Expense item', 'بند المصروف'), fn ($r) => (string) $r['name']],
                ],
                'meas' => $exp,
                'def' => ['rows' => ['etype', 'cat'], 'cols' => ['y'], 'vals' => [$v('amount')]],
                'presets' => [
                    [$t('Type and category by year', 'النوع والفئة حسب السنة'), ['rows' => ['etype', 'cat'], 'cols' => ['y'], 'vals' => [$v('amount')]]],
                    [$t('Cost structure by quarter (% of column)', 'هيكل التكلفة حسب الربع (% من العمود)'), ['rows' => ['etype'], 'cols' => ['q'], 'vals' => [$v('amount', 'ct')]]],
                    [$t('Monthly cost by type', 'التكلفة الشهرية حسب النوع'), ['rows' => ['etype'], 'cols' => ['ym'], 'vals' => [$v('amount')]]],
                ],
            ],
            'profit' => [
                'label' => $t('Profitability (sales + expenses)', 'الربحية (المبيعات + المصروفات)'),
                'dims' => $time,
                'meas' => $prof,
                'def' => ['rows' => [], 'cols' => ['q'], 'vals' => [$v('sales'), $v('gp'), $v('opex'), $v('op')]],
                'presets' => [
                    [$t('Profit and loss by quarter', 'الأرباح والخسائر حسب الربع'), ['rows' => [], 'cols' => ['q'], 'vals' => [$v('sales'), $v('gp'), $v('opex'), $v('op')]]],
                    [$t('Margins by year', 'الهوامش حسب السنة'), ['rows' => [], 'cols' => ['y'], 'vals' => [$v('gm'), $v('om')]]],
                    [$t('Monthly operating profit', 'الربح التشغيلي الشهري'), ['rows' => [], 'cols' => ['ym'], 'vals' => [$v('op')]]],
                ],
            ],
        ];
    }

    // ── Catalogue for the page ───────────────────────────────────────

    public function meta(string $lang, int $companyId): array
    {
        $k = new ApReportKit($lang);
        $defs = $this->defs($k);
        $has = [
            'sales'     => DB::table('ap_sales')->where('company_id', $companyId)->count(),
            'purchases' => DB::table('ap_purchases')->where('company_id', $companyId)->count(),
            'expenses'  => DB::table('ap_expenses')->where('company_id', $companyId)->count(),
        ];
        $has['profit'] = $has['sales'];

        $modes = [];
        foreach (self::MODES as $m) {
            $d = $defs[$m];
            $modes[] = [
                'id'      => $m,
                'label'   => $d['label'],
                'lines'   => $has[$m],
                'dims'    => array_map(fn ($key) => ['k' => $key, 'l' => $d['dims'][$key][0]], array_keys($d['dims'])),
                'meas'    => array_map(fn ($key) => ['k' => $key, 'l' => $d['meas'][$key]['l'], 'kind' => $d['meas'][$key]['kind']], array_keys($d['meas'])),
                'def'     => $d['def'],
                'presets' => array_map(fn ($p) => ['l' => $p[0]] + $p[1], $d['presets']),
            ];
        }
        return ['modes' => $modes];
    }

    /** Distinct values of one dimension, in display order. @return array<int,array{v:string,l:string}> */
    public function values(int $companyId, string $mode, string $dim, string $lang): array
    {
        $k = new ApReportKit($lang);
        $defs = $this->defs($k);
        $mode = in_array($mode, self::MODES, true) ? $mode : 'sales';
        abort_unless(isset($defs[$mode]['dims'][$dim]), 404);

        $f = $defs[$mode]['dims'][$dim][1];
        $seen = [];
        foreach ($this->load($companyId, $mode) as $r) {
            $seen[$f($r)] = true;
        }
        $vals = $this->sortKeys($dim, array_map('strval', array_keys($seen)));
        return array_map(fn ($v) => ['v' => $v, 'l' => $this->label($k, $dim, $v)], $vals);
    }

    // ── Clean the request ────────────────────────────────────────────

    /** Anything unknown is dropped; a request can never fail because of a stale field. */
    public function clean(array $in, string $lang = 'en'): array
    {
        $defs = $this->defs(new ApReportKit($lang));
        $mode = in_array($in['mode'] ?? '', self::MODES, true) ? $in['mode'] : 'sales';
        $d = $defs[$mode];

        $list = fn ($x) => is_array($x) ? array_values(array_unique(array_filter(array_map('strval', $x), fn ($k) => isset($d['dims'][$k])))) : [];
        $rows = array_slice($list($in['rows'] ?? []), 0, self::MAX_DIMS);
        $cols = array_slice(array_values(array_diff($list($in['cols'] ?? []), $rows)), 0, self::MAX_DIMS);

        $pick = function ($x) use ($d) {
            $out = [];
            foreach (is_array($x) ? $x : [] as $k => $vs) {
                if (isset($d['dims'][$k]) && is_array($vs) && $vs) {
                    $out[$k] = array_values(array_unique(array_map('strval', $vs)));
                }
            }
            return $out;
        };

        $vals = [];
        foreach (is_array($in['vals'] ?? null) ? $in['vals'] : [] as $v) {
            $m = is_array($v) ? (string) ($v['m'] ?? '') : '';
            if (! isset($d['meas'][$m]) || count($vals) >= self::MAX_VALS) {
                continue;
            }
            $want = $v['as'] ?? 'n';
            $as = in_array($want, self::AS, true) ? $want : 'n';
            $vals[] = ['m' => $m, 'as' => $d['meas'][$m]['kind'] === 'ratio' ? 'n' : $as];
        }

        return [
            'mode' => $mode, 'rows' => $rows, 'cols' => $cols, 'vals' => $vals,
            'filters' => $pick($in['filters'] ?? []), 'sel' => $pick($in['sel'] ?? []),
            'totals' => ! array_key_exists('totals', $in) || filter_var($in['totals'], FILTER_VALIDATE_BOOLEAN),
            'subtotals' => ! array_key_exists('subtotals', $in) || filter_var($in['subtotals'], FILTER_VALIDATE_BOOLEAN),
            'chart' => ! array_key_exists('chart', $in) || filter_var($in['chart'], FILTER_VALIDATE_BOOLEAN),
        ];
    }

    // ── Run ──────────────────────────────────────────────────────────

    public function run(int $companyId, array $input, string $lang = 'en'): array
    {
        $k = new ApReportKit($lang);
        $st = $this->clean($input, $lang);
        $d = $this->defs($k)[$st['mode']];
        $out = ['state' => $st, 'empty' => null, 'truncated' => false, 'lineCount' => 0, 'rowDims' => [], 'colHeads' => [], 'vals' => [], 'lines' => [], 'chart' => null];

        $out['vals'] = array_map(fn ($v) => ['m' => $v['m'], 'as' => $v['as'], 'l' => $d['meas'][$v['m']]['l'], 'kind' => $d['meas'][$v['m']]['kind'], 'd' => $d['meas'][$v['m']]['d'], 'pc' => $d['meas'][$v['m']]['pc']], $st['vals']);
        if (! $st['vals']) {
            $out['empty'] = 'novalues';
            return $out;
        }

        $R = $this->compute($st, $d, $this->load($companyId, $st['mode']));
        $out['lineCount'] = $R['count'];
        if (! $R['rowList']) {
            $out['empty'] = 'norows';
            return $out;
        }
        $out['rowDims'] = $st['rows'] ? array_map(fn ($key) => $d['dims'][$key][0], $st['rows']) : [$k->t('All', 'الكل')];

        $rowList = $R['rowList'];
        $colList = $R['colList'];
        if (count($rowList) > self::MAX_ROWS || count($colList) > self::MAX_COLS) {
            $out['truncated'] = true;
            $rowList = array_slice($rowList, 0, self::MAX_ROWS);
            $colList = array_slice($colList, 0, self::MAX_COLS);
        }
        $hasC = (bool) $st['cols'];
        $vals = $st['vals'];
        $M = fn (int $i) => $d['meas'][$vals[$i]['m']];

        foreach ($colList as $c) {
            $out['colHeads'][] = ['label' => $this->join($k, $st['cols'], $c['a']), 'key' => $c['a'], 'total' => false];
        }
        if (! $hasC) {
            $out['colHeads'] = [['label' => '', 'key' => [], 'total' => false]];
        }
        if ($hasC && $st['totals']) {
            $out['colHeads'][] = ['label' => $k->t('Total', 'الإجمالي'), 'key' => [], 'total' => true];
        }

        // one cell
        $cell = function (array $acc, ?array $rowRef, ?array $colRef) use ($vals, $M, $R) {
            $cells = [];
            foreach ($vals as $i => $v) {
                $x = $acc[$i]['c'] === 0 ? null : $this->value($M($i), $v['as'], $acc[$i], $R['grand'][$i], $rowRef[$i] ?? null, $colRef[$i] ?? null);
                $cells[] = ['v' => $x === null ? null : round($x, 4), 'n' => $acc[$i]['c']];
            }
            return $cells;
        };
        // the cells of a line: $keys = list of row keys merged (a row, a group) or null for the grand line
        $lineCells = function (?array $keys, ?array $rt) use ($cell, $colList, $hasC, $st, $R, $d, $vals) {
            $cells = [];
            $merge = function (string $cs) use ($keys, $R, $vals, $d) {
                if ($keys === null) {
                    return $cs === '' ? $R['grandAcc'] : $R['cT'][$cs];
                }
                $acc = $this->newAcc($vals, $d);
                foreach ($keys as $rs) {
                    if (isset($R['cells'][$rs . "\x02" . $cs])) {
                        $this->mergeAcc($acc, $R['cells'][$rs . "\x02" . $cs], $vals, $d);
                    }
                }
                return $acc;
            };
            if ($hasC) {
                foreach ($colList as $c) {
                    $cells = array_merge($cells, $cell($merge($c['s']), $rt, $R['cT'][$c['s']]));
                }
                if ($st['totals']) {
                    $cells = array_merge($cells, $cell($keys === null ? $R['grandAcc'] : $rt, $rt, null));
                }
            } else {
                $cells = $cell($merge(''), $rt, null);
            }
            return $cells;
        };

        $multi = count($st['rows']) > 1;
        $groups = [];
        if ($multi && $st['subtotals']) {
            foreach ($rowList as $r) {
                $groups[$r['a'][0]][] = $r['s'];
            }
        }
        $flush = function (string $g) use (&$out, $groups, $R, $lineCells, $k, $st, $vals, $d) {
            $keys = $groups[$g];
            $rt = $this->newAcc($vals, $d);
            foreach ($keys as $rs) {
                $this->mergeAcc($rt, $R['rT'][$rs], $vals, $d);
            }
            $out['lines'][] = ['kind' => 'sub', 'labels' => [$this->label($k, $st['rows'][0], $g) . $k->t(' total', ' الإجمالي')], 'r' => [$g], 'cells' => $lineCells($keys, $rt)];
        };

        $lastG = null;
        foreach ($rowList as $r) {
            if ($multi && $st['subtotals'] && $lastG !== null && $r['a'][0] !== $lastG) {
                $flush($lastG);
            }
            if ($st['rows']) {
                $labels = [];
                foreach ($st['rows'] as $i => $key) {
                    $labels[] = ($i === 0 && $multi && $lastG === $r['a'][0]) ? '' : $this->label($k, $key, $r['a'][$i]);
                }
            } else {
                $labels = [$k->t('All lines', 'كل البنود')];
            }
            $out['lines'][] = ['kind' => 'row', 'labels' => $labels, 'r' => $r['a'], 'cells' => $lineCells([$r['s']], $R['rT'][$r['s']])];
            $lastG = $r['a'][0] ?? null;
        }
        if ($multi && $st['subtotals'] && $lastG !== null) {
            $flush($lastG);
        }
        if ($st['totals']) {
            $out['lines'][] = ['kind' => 'total', 'labels' => [$k->t('Grand total', 'الإجمالي العام')], 'r' => [], 'cells' => $lineCells(null, null)];
        }

        if ($st['chart']) {
            $out['chart'] = $this->chart($k, $st, $d, $R, $rowList, $colList);
        }
        return $out;
    }

    // ── The engine ───────────────────────────────────────────────────

    private function compute(array $st, array $d, array $rows): array
    {
        $vals = $st['vals'];
        $inUse = array_merge($st['rows'], $st['cols']);
        $sel = array_filter($st['sel'], fn ($k) => in_array($k, $inUse, true), ARRAY_FILTER_USE_KEY);

        $cells = [];
        $rT = [];
        $cT = [];
        $grand = $this->newAcc($vals, $d);
        $rowSeen = [];
        $colSeen = [];
        $count = 0;

        foreach ($rows as $r) {
            if (! $this->passes($d, $st['filters'], $r) || ! $this->passes($d, $sel, $r)) {
                continue;
            }
            $count++;
            $rk = array_map(fn ($key) => (string) $d['dims'][$key][1]($r), $st['rows']);
            $ck = array_map(fn ($key) => (string) $d['dims'][$key][1]($r), $st['cols']);
            $rs = implode("\x01", $rk);
            $cs = implode("\x01", $ck);
            $rowSeen[$rs] = $rk;
            $colSeen[$cs] = $ck;
            $key = $rs . "\x02" . $cs;
            $cells[$key] ??= $this->newAcc($vals, $d);
            $rT[$rs] ??= $this->newAcc($vals, $d);
            $cT[$cs] ??= $this->newAcc($vals, $d);
            foreach ($vals as $i => $v) {
                $m = $d['meas'][$v['m']];
                $n = $m['num']($r);
                $dd = $m['den'] ? $m['den']($r) : ($m['dm'] ? '0.0000' : 0.0);
                $add = function (array &$a) use ($i, $m, $n, $dd) {
                    $a[$i]['n'] = $m['nm'] ? bcadd($a[$i]['n'], (string) $n, 4) : $a[$i]['n'] + $n;
                    $a[$i]['d'] = $m['dm'] ? bcadd($a[$i]['d'], (string) $dd, 4) : $a[$i]['d'] + $dd;
                    $a[$i]['c']++;
                };
                $add($cells[$key]);
                $add($rT[$rs]);
                $add($cT[$cs]);
                $add($grand);
            }
        }

        return [
            'cells' => $cells, 'rT' => $rT, 'cT' => $cT, 'grand' => $grand, 'grandAcc' => $grand, 'count' => $count,
            'rowList' => $this->order($rowSeen, $st['rows'], $rT),
            'colList' => $this->order($colSeen, $st['cols'], $cT),
        ];
    }

    private function passes(array $d, array $filters, array $r): bool
    {
        foreach ($filters as $k => $allowed) {
            if (! in_array((string) $d['dims'][$k][1]($r), $allowed, true)) {
                return false;
            }
        }
        return true;
    }

    /** Rows or columns in display order (see methodology step 6). */
    private function order(array $seen, array $dimKeys, array $totals): array
    {
        $list = [];
        foreach ($seen as $s => $a) {
            $list[] = ['s' => (string) $s, 'a' => $a, 'tot' => isset($totals[$s][0]) ? (float) $totals[$s][0]['n'] : 0.0];
        }
        $grp = [];
        foreach ($list as $x) {
            if ($dimKeys) {
                $grp[$x['a'][0]] = ($grp[$x['a'][0]] ?? 0.0) + $x['tot'];
            }
        }
        usort($list, function ($x, $y) use ($dimKeys, $grp) {
            foreach ($dimKeys as $i => $k) {
                if ($x['a'][$i] === $y['a'][$i]) {
                    continue;
                }
                if (in_array($k, self::TIME, true)) {
                    return strcmp($x['a'][$i], $y['a'][$i]);
                }
                if ($ord = $this->orderOf($k)) {
                    return $this->idx($ord, $x['a'][$i]) <=> $this->idx($ord, $y['a'][$i]);
                }
                if ($i === 0 && count($dimKeys) > 1 && $grp[$x['a'][0]] != $grp[$y['a'][0]]) {
                    return $grp[$y['a'][0]] <=> $grp[$x['a'][0]];
                }
                if ($i === 0 && count($dimKeys) > 1) {
                    return strcmp($x['a'][0], $y['a'][0]);      // equal group totals: keep each group together
                }
                return ($y['tot'] <=> $x['tot']) ?: strcmp($x['a'][$i], $y['a'][$i]);
            }
            return 0;
        });
        return $list;
    }

    private function orderOf(string $k): ?array
    {
        return match ($k) {
            'dur' => array_merge(ApReportKit::DUR_ORDER, []),
            'wb'  => array_merge(ApReportKit::WB_ORDER, ['Unknown']),
            default => null,
        };
    }

    private function idx(array $ord, string $v): int
    {
        $i = array_search($v, $ord, true);
        return $i === false ? -1 : $i;
    }

    private function sortKeys(string $dim, array $vals): array
    {
        if (in_array($dim, self::TIME, true)) {
            sort($vals, SORT_STRING);
        } elseif ($ord = $this->orderOf($dim)) {
            usort($vals, fn ($a, $b) => $this->idx($ord, $a) <=> $this->idx($ord, $b));
        } else {
            sort($vals, SORT_STRING);
        }
        return $vals;
    }

    // ── Accumulators and values ──────────────────────────────────────

    private function newAcc(array $vals, array $d): array
    {
        $out = [];
        foreach ($vals as $v) {
            $m = $d['meas'][$v['m']];
            $out[] = ['n' => $m['nm'] ? '0.0000' : 0.0, 'd' => $m['dm'] ? '0.0000' : 0.0, 'c' => 0];
        }
        return $out;
    }

    private function mergeAcc(array &$into, array $from, array $vals, array $d): void
    {
        foreach ($vals as $i => $v) {
            $m = $d['meas'][$v['m']];
            $into[$i]['n'] = $m['nm'] ? bcadd($into[$i]['n'], $from[$i]['n'], 4) : $into[$i]['n'] + $from[$i]['n'];
            $into[$i]['d'] = $m['dm'] ? bcadd($into[$i]['d'], $from[$i]['d'], 4) : $into[$i]['d'] + $from[$i]['d'];
            $into[$i]['c'] += $from[$i]['c'];
        }
    }

    /** The number shown in a cell (methodology: Value and Percent of total). */
    private function value(array $m, string $as, array $a, array $grand, ?array $rowRef, ?array $colRef): ?float
    {
        if ($m['den']) {
            if ((float) $a['d'] == 0.0) {
                return null;
            }
            $x = ($m['nm'] && $m['dm']) ? (float) bcdiv($a['n'], $a['d'], 8) : (float) $a['n'] / (float) $a['d'];
            return $m['pc'] ? $x * 100 : $x;
        }
        if ($as === 'n') {
            return (float) $a['n'];
        }
        $ref = $as === 'gt' ? $grand : ($as === 'rt' ? $rowRef : $colRef);
        if ($ref === null || (float) $ref['n'] == 0.0) {
            return null;
        }
        return $m['nm'] ? (float) bcdiv(bcmul($a['n'], '100', 8), $ref['n'], 8) : (float) $a['n'] / (float) $ref['n'] * 100;
    }

    // ── Chart (first value) ──────────────────────────────────────────

    private function chart(ApReportKit $k, array $st, array $d, array $R, array $rowList, array $colList): ?array
    {
        $v = $st['vals'][0];
        $m = $d['meas'][$v['m']];
        $as = $v['as'];
        $scale = ($m['kind'] === 'amt' && $as === 'n') ? 1e6 : 1.0;
        $unit = ($as !== 'n' && $m['kind'] !== 'ratio')
            ? '% ' . $k->t('of', 'من') . ' ' . ['gt' => $k->t('grand total', 'الإجمالي العام'), 'rt' => $k->t('row total', 'إجمالي الصف'), 'ct' => $k->t('column total', 'إجمالي العمود')][$as]
            : ($m['kind'] === 'amt' ? $k->t('EGP m', 'مليون جنيه') : $m['l']);
        $val = function (?array $acc, ?array $rt, ?array $ct) use ($m, $as, $R, $scale) {
            if ($acc === null || $acc[0]['c'] === 0) {
                return null;
            }
            $x = $this->value($m, $as, $acc[0], $R['grand'][0], $rt[0] ?? null, $ct[0] ?? null);
            return $x === null ? null : round($x / ($as === 'n' ? $scale : 1), 4);
        };

        $title = $m['l'] . ($st['rows'] ? $k->t(' by ', ' حسب ') . implode(' / ', array_map(fn ($key) => $d['dims'][$key][0], $st['rows'])) : '')
            . ($st['cols'] ? $k->t(' and ', ' و') . implode(' / ', array_map(fn ($key) => $d['dims'][$key][0], $st['cols'])) : '');
        $rl = $st['rows'] ? $rowList : [['s' => '', 'a' => []]];
        $name = fn (array $r) => $st['rows'] ? $this->join($k, $st['rows'], $r['a']) : $k->t('All lines', 'كل البنود');
        $digits = $as !== 'n' ? 1 : ($m['kind'] === 'ratio' ? $m['d'] : ($scale > 1 ? 1 : 0));

        if ($st['cols']) {
            $cats = array_slice($colList, 0, 40);
            $series = [];
            foreach (array_slice($rl, 0, 7) as $r) {
                $series[] = ['name' => $name($r), 'v' => array_map(fn ($c) => $val($R['cells'][$r['s'] . "\x02" . $c['s']] ?? null, $R['rT'][$r['s']] ?? null, $R['cT'][$c['s']]), $cats)];
            }
            $timeCol = count($st['cols']) === 1 && in_array($st['cols'][0], self::TIME, true);
            $nonNeg = ! array_filter($series, fn ($s) => array_filter($s['v'], fn ($x) => $x !== null && $x < 0));
            $kind = ($timeCol && count($cats) > 1) ? 'lines' : (($m['kind'] === 'amt' && $as === 'n' && count($series) > 1 && $nonNeg) ? 'stack' : 'group');
            return ['kind' => $kind, 'title' => $title, 'unit' => $unit, 'digits' => $digits, 'labels' => array_map(fn ($c) => $this->join($k, $st['cols'], $c['a']), $cats), 'series' => $series];
        }

        $items = array_slice($rl, 0, 14);
        return ['kind' => 'hbar', 'title' => $title, 'unit' => $unit, 'digits' => $digits,
            'labels' => array_map($name, $items),
            'series' => [['name' => $m['l'], 'v' => array_map(fn ($r) => $val($R['cells'][$r['s'] . "\x02"] ?? null, $R['rT'][$r['s']] ?? null, null), $items)]]];
    }

    // ── Drill-down ───────────────────────────────────────────────────

    public function drill(int $companyId, array $input, string $lang = 'en'): array
    {
        $k = new ApReportKit($lang);
        $st = $this->clean($input, $lang);
        $d = $this->defs($k)[$st['mode']];
        $rk = array_slice(array_map('strval', (array) ($input['row'] ?? [])), 0, count($st['rows']));
        $ck = array_slice(array_map('strval', (array) ($input['col'] ?? [])), 0, count($st['cols']));
        $inUse = array_merge($st['rows'], $st['cols']);
        $sel = array_filter($st['sel'], fn ($key) => in_array($key, $inUse, true), ARRAY_FILTER_USE_KEY);

        $hit = [];
        foreach ($this->load($companyId, $st['mode']) as $r) {
            if (! $this->passes($d, $st['filters'], $r) || ! $this->passes($d, $sel, $r)) {
                continue;
            }
            $a = array_map(fn ($key) => (string) $d['dims'][$key][1]($r), $st['rows']);
            $b = array_map(fn ($key) => (string) $d['dims'][$key][1]($r), $st['cols']);
            if (array_slice($a, 0, count($rk)) === $rk && array_slice($b, 0, count($ck)) === $ck) {
                $hit[] = $r;
            }
        }

        [$cols, $sumKey] = $this->drillCols($k, $st['mode']);
        $sum = null;
        if ($sumKey) {
            $sum = '0.0000';
            foreach ($hit as $r) {
                $sum = bcadd($sum, (string) $r[$sumKey], 4);
            }
            $sum = (float) $sum;
        }
        $shown = array_slice($hit, 0, self::MAX_DRILL);
        return [
            'cols'  => array_map(fn ($c) => ['k' => $c[0], 'l' => $c[1], 't' => $c[2]], $cols),
            'rows'  => array_map(fn ($r) => array_combine(array_column($cols, 0), array_map(fn ($c) => $this->drillCell($c[0], $r), $cols)), $shown),
            'count' => count($hit), 'shown' => count($shown), 'sum' => $sum, 'unit' => $k->t('EGP', 'جنيه'),
        ];
    }

    private function drillCols(ApReportKit $k, string $mode): array
    {
        $t = fn ($en, $ar) => $k->t($en, $ar);
        return match ($mode) {
            'sales' => [[['date', $t('Sale date', 'تاريخ البيع'), 'text'], ['cust', $t('Customer', 'العميل'), 'text'], ['type', $t('Cattle type', 'نوع الماشية'), 'text'], ['head', $t('Head no', 'رقم الرأس'), 'text'], ['pw', $t('Purchase kg', 'وزن الشراء'), 'int'], ['sw', $t('Sale kg', 'وزن البيع'), 'int'], ['sp', $t('Sale price', 'سعر البيع'), 'int'], ['cost', $t('Cost', 'التكلفة'), 'int'], ['mg', $t('Margin', 'الهامش'), 'int']], 'sp'],
            'purchases' => [[['date', $t('Date', 'التاريخ'), 'text'], ['supplier', $t('Supplier', 'المورد'), 'text'], ['type', $t('Cattle type', 'نوع الماشية'), 'text'], ['head', $t('Head', 'الرؤوس'), 'int'], ['weight', $t('Weight kg', 'الوزن كجم'), 'int'], ['price', $t('Price', 'السعر'), 'int']], 'price'],
            'expenses' => [[['date', $t('Date', 'التاريخ'), 'text'], ['etype', $t('Type', 'النوع'), 'text'], ['cat', $t('Category', 'الفئة'), 'text'], ['name', $t('Item', 'البند'), 'text'], ['amount', $t('Amount', 'المبلغ'), 'int']], 'amount'],
            default => [[['ym', $t('Month', 'الشهر'), 'text'], ['sales', $t('Sales', 'المبيعات'), 'int'], ['direct', $t('Cattle, feed, medicine', 'الماشية والعلف والدواء'), 'int'], ['opex', $t('Expenses', 'المصروفات'), 'int'], ['cogsx', $t('COGS-type expenses', 'مصروفات نوع تكلفة المبيعات'), 'int']], null],
        };
    }

    private function drillCell(string $key, array $r): mixed
    {
        return match ($key) {
            'date'   => $r['sd'] ?? $r['date'] ?? '',
            'cust'   => (string) $r['cust'],
            'head'   => $r['head'] === null ? '' : (string) $r['head'],
            'pw', 'sw' => $r[$key] === null ? null : (float) $r[$key],
            'sp', 'cost', 'mg', 'price', 'amount', 'sales', 'direct', 'opex', 'cogsx' => (float) $r[$key],
            'weight' => (float) $r[$key],
            default  => $r[$key] ?? '',
        };
    }

    // ── Excel ────────────────────────────────────────────────────────

    public function export(array $run, string $lang = 'en'): string
    {
        $k = new ApReportKit($lang);
        $defs = $this->defs($k);
        $st = $run['state'];
        $title = $defs[$st['mode']]['label'] . ' — ' . $k->t('Pivot analysis', 'تحليل متقاطع');
        $sheet = [[$title], []];

        if ($run['empty']) {
            $sheet[] = [$run['empty'] === 'novalues' ? $k->t('No value chosen.', 'لم يتم اختيار قيمة.') : $k->t('No lines match these filters.', 'لا توجد بنود تطابق هذه الفلاتر.')];
            return $this->writer->book([[$k->t('Pivot', 'التحليل'), $sheet, [40]]]);
        }

        $nv = count($run['vals']);
        $head = $run['rowDims'];
        $multi = $nv > 1;
        foreach ($run['colHeads'] as $c) {
            foreach ($run['vals'] as $v) {
                $head[] = trim($c['label'] . ($multi || $c['label'] === '' ? ($c['label'] !== '' ? ' — ' : '') . $v['l'] : ''));
            }
        }
        $sheet[] = $head;
        $nDim = count($run['rowDims']);
        foreach ($run['lines'] as $line) {
            $row = $line['labels'];
            while (count($row) < $nDim) {
                $row[] = '';
            }
            foreach ($line['cells'] as $c) {
                $row[] = $c['v'];
            }
            $sheet[] = $row;
        }
        $widths = array_map(fn ($i, $h) => $i < $nDim ? 28 : max(16, min(34, mb_strlen((string) $h) + 4)), array_keys($head), $head);
        return $this->writer->book([[$k->t('Pivot', 'التحليل'), $sheet, $widths]]);
    }

    // ── Data loading ─────────────────────────────────────────────────

    /** Source lines of a mode, with the half-year and quarter keys. */
    private function load(int $companyId, string $mode): array
    {
        $key = function (array $r, string $date): array {
            $mo = (int) substr($date, 5, 2);
            $y = substr($date, 0, 4);
            return $r + ['h' => $y . ($mo <= 6 ? ' H1' : ' H2'), 'q' => $y . ' Q' . (int) (floor(($mo - 1) / 3) + 1)];
        };

        if ($mode === 'purchases') {
            return array_map(fn ($r) => $key($r, $r['date']), $this->reports->purchases($companyId));
        }
        if ($mode === 'expenses') {
            return array_map(fn ($r) => $key($r, $r['date']), $this->reports->expenses($companyId));
        }
        $sales = array_map(fn ($r) => $key($r, $r['sd']), $this->overview->rows($companyId));
        if ($mode === 'sales') {
            return $sales;
        }

        // profit: each sold head and each expense line becomes one line (methodology: Profitability measures)
        $z = ['sales' => '0.0000', 'direct' => '0.0000', 'opex' => '0.0000', 'cogsx' => '0.0000', 'head' => 0];
        $out = [];
        foreach ($sales as $r) {
            $out[] = ['sales' => $r['sp'], 'direct' => $r['cost'], 'head' => 1, 'y' => $r['y'], 'h' => $r['h'], 'q' => $r['q'], 'ym' => $r['ym']] + $z;
        }
        foreach ($this->reports->expenses($companyId) as $e) {
            $e = $key($e, $e['date']);
            $o = ['y' => $e['y'], 'h' => $e['h'], 'q' => $e['q'], 'ym' => $e['ym']] + $z;
            $e['etype'] === 'COGS' ? $o['cogsx'] = $e['amount'] : $o['opex'] = $e['amount'];
            $out[] = $o;
        }
        return $out;
    }

    // ── Labels ───────────────────────────────────────────────────────

    private function label(ApReportKit $k, string $dim, string $v): string
    {
        if ($dim === 'ym' && preg_match('/^\d{4}-\d{2}$/', $v)) {
            return $k->monthLabel($v);
        }
        return $v === '' ? $k->t('(unknown)', '(غير معروف)') : $v;
    }

    private function join(ApReportKit $k, array $dims, array $vals): string
    {
        return implode(' / ', array_map(fn ($key, $v) => $this->label($k, $key, (string) $v), $dims, $vals));
    }
}
