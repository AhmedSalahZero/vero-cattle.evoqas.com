<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Shared\Date as XlDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// ═══════════════════════════════════════════════════════════════════════════════════════════════
//  FsExportService — Excel and Board pack of a study (phase F9)
//
//  1. the Actual figures template   📌 ActualsTemplateRoundTrip (#87)
//       download: one row per typed figure, one column per month, the figures already typed are filled in;
//       upload:   each row is found again by Section + Item + Field, each column by its month (2026-03);
//                 nothing is saved here — the page gets the list of figures and puts them in the document it already saves.
//  2. the workbook and the Board pack   📌 StudyExportTables (#88)
//       ONE set of tables (sections → tables → rows) is built from the same services the pages use, from the SAVED documents.
//       The workbook writes them to sheets; the Board pack shows the same tables on screen and prints them.
//       So the two can never disagree with each other, or with the pages.
//
//  Nothing is calculated here: every figure comes from FsStatementsEngine / FsScenarioService / FsFlowSalesService /
//  FsFeedStockService / FsVarianceService. This class only arranges them and names them (English or Arabic).
// ═══════════════════════════════════════════════════════════════════════════════════════════════

class FsExportService
{
    public const SECTIONS = ['key', 'herd', 'feed', 'stm', 'scen', 'var', 'basis'];
    public const MAX_UPLOAD_BYTES = 2097152;   // 2 MB
    public const MAX_ROWS = 3000;
    public const MAX_COL = 'CZ';

    private const SECTION_TITLE = [
        'key'   => ['Key figures and scenario', 'الأرقام الرئيسية والسيناريو'],
        'herd'  => ['Herd and sales', 'القطيع والمبيعات'],
        'feed'  => ['Feed stock and purchases', 'مخزون العلف والمشتريات'],
        'stm'   => ['Financial statements', 'القوائم المالية'],
        'scen'  => ['Scenarios and sensitivity', 'السيناريوهات والحساسية'],
        'var'   => ['Variance and meeting notes', 'الانحراف وملاحظات الاجتماع'],
        'basis' => ['Basis of the study', 'أساس الدراسة'],
    ];

    /** figures worked out once per call of sections(): the summary feeds two sections */
    private array $memo = [];

    public function __construct(
        private ?FsVarianceService $variance = null,
        private ?FsFinancePlanService $fin = null,
        private ?FsFlowSalesService $flow = null,
        private ?FsFeedStockService $feed = null,
    ) {
        $this->variance ??= new FsVarianceService();
        $this->fin ??= new FsFinancePlanService();
        $this->flow ??= new FsFlowSalesService();
        $this->feed ??= new FsFeedStockService();
    }

    public static function sectionTitle(string $key, string $lang): string
    {
        return FsLabels::pick(self::SECTION_TITLE[$key], $lang);
    }

    // ═══ 1. the Actual figures template ═══════════════════════════════════════════════════════

    /** The template as an .xlsx file (its bytes). Figures already typed in the study are filled in. */
    public function actualsTemplate(int $companyId, array $P, array $F, array $var): string
    {
        $var = FsVarModel::fill($var);
        $def = $this->variance->cells($companyId, $P, $F, $var);
        $ms  = $def['ms'];

        $book = new Spreadsheet();
        $ws   = $book->getActiveSheet();
        $ws->setTitle('Data');
        $head = array_merge(['Section', 'Item', 'Field', 'Unit'], $ms);
        foreach ($head as $j => $h) {
            $this->put($ws, $j + 1, 1, (string) $h, true);   // months are written as text so Excel does not turn 2026-03 into a date
        }
        $r = 2;
        foreach ($def['cells'] as $c) {
            foreach ([$c['sec'], $c['item'], $c['field'], $c['unit']] as $j => $t) {
                $this->put($ws, $j + 1, $r, (string) $t);
            }
            $key = json_encode($c['path'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            foreach ($ms as $k => $ym) {
                $v = $var['a2'][$key][$ym] ?? null;
                if ($v !== null && $v !== '' && is_numeric($v)) {
                    $ws->setCellValueExplicit([5 + $k, $r], (float) $v, DataType::TYPE_NUMERIC);
                }
            }
            $r++;
        }
        $this->head($ws, 1, count($head));
        $ws->freezePane('E2');
        foreach ([1 => 18, 2 => 46, 3 => 28, 4 => 14] as $col => $w) {
            $ws->getColumnDimensionByColumn($col)->setWidth($w);
        }
        for ($k = 0; $k < count($ms); $k++) {
            $ws->getColumnDimensionByColumn(5 + $k)->setWidth(12);
        }

        $in = $book->createSheet();
        $in->setTitle('Instructions');
        $lines = [
            ['Actual figures by month  |  الأرقام الفعلية شهراً بشهر', true],
            ['', false],
            ['1. Fill the sheet Data: one row per figure, one column per month (2026-03). Keep the Section, Item and Field names as they are.', false],
            ['١. املأ ورقة Data: صف لكل رقم وعمود لكل شهر (2026-03). أبقِ أسماء Section وItem وField كما هي.', false],
            ['2. Weights and amounts of the herd rows are TOTALS for all the head of that type in the month, not per head.', false],
            ['٢. الأوزان والمبالغ في صفوف القطيع هي إجماليات لكل رؤوس النوع في الشهر وليست للرأس.', false],
            ['3. Leave a cell empty to keep what is already in the study. A figure left blank counts as zero in the variance of that month.', false],
            ['٣. اترك الخانة فارغة للإبقاء على ما هو موجود في الدراسة. الرقم الفارغ يُحتسب بصفر في انحراف ذلك الشهر.', false],
            ['4. Other income / (expense): positive for a gain, negative for a loss.', false],
            ['٤. إيرادات / (مصروفات) أخرى: موجب للربح وسالب للخسارة.', false],
            ['5. Months that are not in the plan, and rows with a name the study does not know, are left out when you upload; the page tells you how many.', false],
            ['٥. الأشهر التي ليست في الخطة والصفوف ذات الأسماء غير المعروفة تُهمل عند الرفع، وتخبرك الصفحة بعددها.', false],
        ];
        foreach ($lines as $i => [$t, $bold]) {
            $this->put($in, 1, $i + 1, $t, $bold);
        }
        $in->getColumnDimensionByColumn(1)->setWidth(120);
        $book->setActiveSheetIndex(0);

        return $this->bytes($book);
    }

    /**
     * Read a filled template.
     *
     * @return array{ok: bool, code: ?string, cells: array<int, array{path: array, ym: string, value: string}>, applied: int, left: int, outside: int, bad: int}
     */
    public function readActuals(string $file, int $companyId, array $P, array $F, array $var): array
    {
        $res = ['ok' => false, 'code' => null, 'cells' => [], 'applied' => 0, 'left' => 0, 'outside' => 0, 'bad' => 0];
        if (! is_file($file) || filesize($file) > self::MAX_UPLOAD_BYTES) {
            $res['code'] = 'tooBig';

            return $res;
        }
        try {
            $reader = IOFactory::createReaderForFile($file, ['Xlsx', 'Xls', 'Csv']);
            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class (self::MAX_ROWS, self::MAX_COL) implements IReadFilter {
                public function __construct(private int $rows, private string $col) {}

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= $this->rows && strlen($columnAddress) <= 2 && (strlen($columnAddress) < strlen($this->col) || strcmp($columnAddress, $this->col) <= 0);
                }
            });
            $book  = $reader->load($file);
            $ws    = $book->getSheetByName('Data') ?? $book->getSheet(0);
            $rows  = $ws->toArray(null, true, false, false);
        } catch (\Throwable $e) {
            $res['code'] = 'unreadable';

            return $res;
        }

        $def = $this->variance->cells($companyId, $P, $F, FsVarModel::fill($var));
        $ms  = $def['ms'];
        $hi  = null;
        foreach (array_slice($rows, 0, 20, true) as $i => $r) {
            if (is_array($r) && strtolower(trim((string) ($r[0] ?? ''))) === 'section') {
                $hi = $i;
                break;
            }
        }
        if ($hi === null) {
            $res['code'] = 'notTemplate';

            return $res;
        }
        $col = [];
        foreach ($rows[$hi] as $j => $h) {
            $ym = $this->monthOf($h);
            if ($ym !== null) {
                $col[$j] = $ym;
            }
        }
        $byName = [];
        foreach ($def['cells'] as $c) {
            $byName[strtolower($c['sec'] . '|' . $c['item'] . '|' . $c['field'])] = $c;
        }
        foreach (array_slice($rows, $hi + 1) as $r) {
            if (! is_array($r) || trim((string) ($r[0] ?? '')) === '') {
                continue;
            }
            $name = strtolower(implode('|', array_map(fn ($x) => trim((string) ($x ?? '')), [$r[0] ?? '', $r[1] ?? '', $r[2] ?? ''])));
            $c = $byName[$name] ?? null;
            if ($c === null) {
                $res['left']++;

                continue;
            }
            foreach ($col as $j => $ym) {
                $raw = $r[$j] ?? null;
                if ($raw === null || $raw === '') {
                    continue;
                }
                $num = is_string($raw) ? str_replace(',', '', trim($raw)) : $raw;
                if (! is_numeric($num) || ! is_finite((float) $num)) {
                    $res['bad']++;

                    continue;
                }
                if (! in_array($ym, $ms, true)) {
                    $res['outside']++;

                    continue;
                }
                $res['cells'][] = ['path' => $c['path'], 'ym' => $ym, 'value' => self::plain((float) $num)];
                $res['applied']++;
            }
        }
        $res['ok'] = true;

        return $res;
    }

    /** 2026-03 as text, or a real Excel date in the header, becomes 'YYYY-MM'; anything else is not a month column. */
    private function monthOf($h): ?string
    {
        if (is_string($h) && preg_match('/^\s*(\d{4})-(\d{2})\s*$/', $h, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $m[1] . '-' . $m[2];
        }
        if (is_numeric($h) && (float) $h > 20000 && (float) $h < 80000) {
            return XlDate::excelToDateTimeObject((float) $h)->format('Y-m');
        }

        return null;
    }

    /** a number as plain text with no exponent and no trailing zeros: 12.5, 100, -3.25 */
    private static function plain(float $x): string
    {
        $s = number_format($x, 6, '.', '');
        $s = str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;

        return $s === '-0' || $s === '' ? '0' : $s;
    }

    // ═══ 2. the tables (workbook and Board pack) ═══════════════════════════════════════════════

    /**
     * 📌 METHODOLOGY REFERENCE: StudyExportTables (#88)
     * @param  string[]  $want  section keys (none, or none that exist = all)
     * @return array<int, array{key: string, title: string, tables: array}>
     */
    public function sections(int $companyId, array $study, array $P, array $F, array $var, string $lang = 'en', array $want = [], bool $monthly = false): array
    {
        $this->memo = [];
        $lang = $lang === 'ar' ? 'ar' : 'en';
        $want = array_values(array_intersect(self::SECTIONS, $want)) ?: self::SECTIONS;   // none chosen, or only unknown names: every section
        $var  = FsVarModel::fill($var);
        $out  = [];
        foreach (self::SECTIONS as $key) {
            if (! in_array($key, $want, true)) {
                continue;
            }
            $tables = match ($key) {
                'key'   => $this->tKey($study, $P, $F, $lang),
                'herd'  => $this->tHerd($P, $lang),
                'feed'  => $this->tFeed($P, $lang),
                'stm'   => $this->tStm($P, $F, $lang, $monthly),
                'scen'  => $this->tScen($P, $F, $lang),
                'var'   => $this->tVar($companyId, $P, $F, $var, $lang),
                'basis' => $this->tBasis($study, $P, $lang),
            };
            $out[] = ['key' => $key, 'title' => self::sectionTitle($key, $lang), 'tables' => $tables];
        }

        return $out;
    }

    private function summary(array $P, array $F): array
    {
        return $this->memo['sum'] ??= $this->fin->calc($P, $F, ['sum'])['sum'];
    }

    private static function L(string $lang, string $en, string $ar): string
    {
        return $lang === 'ar' ? $ar : $en;
    }

    private static function months(array $ms, string $lang): array
    {
        return array_map(fn ($ym) => self::ymLabel($ym, $lang), $ms);
    }

    private static function ymLabel(string $ym, string $lang): string
    {
        $names = $lang === 'ar'
            ? ['', 'يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر']
            : ['', 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        return $names[(int) substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
    }

    private static function num($v): ?float
    {
        return ($v === null || $v === '' || ! is_numeric($v)) ? null : (float) $v;
    }

    private static function row(string $kind, array $cells, ?string $fmt = null): array
    {
        return ['k' => $kind, 'c' => $cells] + ($fmt !== null ? ['f' => $fmt] : []);
    }

    // ── key figures ──

    private function tKey(array $study, array $P, array $F, string $lang): array
    {
        $L   = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $sum = $this->summary($P, $F);
        $T   = $sum['tiles'];
        $sc  = (string) ($sum['scen'] ?? 'base');
        $ms  = $sum['months'];
        $info = [
            self::row('line', [$L('Study', 'الدراسة'), (string) ($study['name'] ?? '')], 'text'),
            self::row('line', [$L('Scenario', 'السيناريو'), FsLabels::pick(FsLabels::SCEN[$sc] ?? FsLabels::SCEN['base'], $lang)], 'text'),
            self::row('line', [$L('First month', 'أول شهر'), $ms ? self::ymLabel($ms[0], $lang) : ''], 'text'),
            self::row('line', [$L('Last month', 'آخر شهر'), $ms ? self::ymLabel($ms[count($ms) - 1], $lang) : ''], 'text'),
            self::row('line', [$L('Months', 'عدد الأشهر'), count($ms)], 'int'),
        ];
        $money = fn (string $en, string $ar, $v, string $f = 'int') => self::row('line', [$L($en, $ar), self::num($v)], $f);
        $kpi = [
            $money('Head bought', 'الرؤوس المشتراة', $T['bought']),
            $money('Head sold', 'الرؤوس المباعة', $T['sold']),
            $money('Revenue (EGP)', 'الإيرادات (جنيه)', $T['rev']),
            $money('Gross margin per head sold (EGP)', 'هامش الربح للرأس المباع (جنيه)', $T['marginPerHead']),
            $money('EBITDA (EGP)', 'الأرباح قبل الفوائد والضريبة والإهلاك (جنيه)', $T['ebitda']),
            $money('EBITDA % of revenue', 'نسبة EBITDA من الإيرادات', $T['ebitdaPct'], 'pct'),
            $money('Net income (EGP)', 'صافي الدخل (جنيه)', $T['ni']),
            $money('Lowest cash (EGP)', 'أدنى نقد (جنيه)', $T['minCash']),
            $money('Peak funding need (EGP)', 'ذروة الحاجة للتمويل (جنيه)', $T['peakNeed']),
            $money('Return on the cost of what was sold %', 'العائد على تكلفة ما بيع ٪', $T['returnPct'], 'pct'),
            $money('Largest herd', 'أكبر قطيع', $T['peakHerd']),
        ];
        if (! empty($T['breakEven'])) {
            $kpi[] = $money('Break-even sale price per kg (EGP)', 'سعر البيع المتعادل للكيلو (جنيه)', $T['breakEven']['price'], 'd2');
        }

        return [
            ['title' => $L('The study', 'الدراسة'), 'head' => [$L('Item', 'البند'), $L('Value', 'القيمة')], 'fmt' => ['text', 'text'], 'rows' => $info],
            ['title' => $L('Key figures', 'الأرقام الرئيسية'), 'head' => [$L('Figure', 'الرقم'), $L('Value', 'القيمة')], 'fmt' => ['text', 'int'], 'rows' => $kpi],
        ];
    }

    // ── herd and sales ──

    private function tHerd(array $P, string $lang): array
    {
        $L = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $r = $this->flow->calc($P, ['flow', 'sales']);
        $flow = array_map(fn ($x) => self::row('line', [self::ymLabel($x['ym'], $lang), self::num($x['open']), self::num($x['bought']), self::num($x['died']), self::num($x['sold']), self::num($x['close']), self::num($x['use'])]), $r['flow']['rows']);
        $tot  = $r['flow']['totals'];
        $flow[] = self::row('total', [$L('Total', 'الإجمالي'), null, self::num($tot['bought']), self::num($tot['died']), self::num($tot['sold']), null, null]);
        $sales = array_map(fn ($x) => self::row('line', [self::ymLabel($x['ym'], $lang), self::num($x['rev']), self::num($x['cogs']), self::num($x['ml']), self::num($x['gp']), self::num($x['gm'])]), $r['sales']['rows']);
        $t = $r['sales']['totals'];
        $sales[] = self::row('total', [$L('Total', 'الإجمالي'), self::num($t['rev']), self::num($t['cogs']), self::num($t['ml']), self::num($t['gp']), self::num($t['gm'])]);

        return [
            ['title' => $L('Herd flow by month (head)', 'حركة القطيع بالشهر (رأس)'),
                'head' => [$L('Month', 'الشهر'), $L('Opening', 'أول الشهر'), $L('Bought', 'مشترى'), $L('Died', 'نافق'), $L('Sold', 'مباع'), $L('Closing', 'آخر الشهر'), $L('Capacity used %', 'استخدام الطاقة ٪')],
                'fmt' => ['text', 'int', 'int', 'int', 'int', 'int', 'pct'], 'rows' => $flow],
            ['title' => $L('Sales and cost of sales by month (EGP)', 'المبيعات وتكلفة المبيعات بالشهر (جنيه)'),
                'head' => [$L('Month', 'الشهر'), $L('Revenue', 'الإيراد'), $L('Cost of cattle sold', 'تكلفة المواشي المباعة'), $L('Mortality loss', 'خسائر النفوق'), $L('Gross profit', 'مجمل الربح'), $L('Gross margin %', 'هامش الربح ٪')],
                'fmt' => ['text', 'int', 'int', 'int', 'int', 'pct'], 'rows' => $sales],
        ];
    }

    // ── feed ──

    private function tFeed(array $P, string $lang): array
    {
        $L = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $s = $this->feed->calc($P, ['stock'])['stock'];
        $rows = array_map(fn ($x) => self::row('line', [self::ymLabel($x['ym'], $lang), self::num($x['pur']), self::num($x['con']), self::num($x['stock'])]), $s['rows']);
        $tl = $s['tiles'];
        $rows[] = self::row('total', [$L('Total', 'الإجمالي'), self::num($tl['purchased']), self::num($tl['eaten']), self::num($tl['endStock'])]);

        return [['title' => $L('Feed purchased, eaten and in stock (EGP)', 'العلف المشترى والمأكول والمخزون (جنيه)'),
            'head' => [$L('Month', 'الشهر'), $L('Purchased', 'مشترى'), $L('Eaten', 'مأكول'), $L('Stock at month end', 'المخزون آخر الشهر')],
            'fmt' => ['text', 'int', 'int', 'int'], 'rows' => $rows]];
    }

    // ── statements ──

    private function tStm(array $P, array $F, string $lang, bool $monthly): array
    {
        $S = $this->fin->calc($P, $F, ['stm'])['stm'];
        $out = [];
        $blocks = [['y', $S['years']]];
        if ($monthly) {
            $blocks[] = ['m', self::months($S['ms'], $lang)];
        }
        foreach (['IS', 'BS', 'CF'] as $w) {
            $heads = FsLabels::HEADS[$w];
            foreach ($blocks as [$per, $cols]) {
                $flow = $w !== 'BS';
                $rows = [];
                foreach ($S[$w] as $r) {
                    if (isset($heads[$r['id']])) {
                        $rows[] = self::row('head', [FsLabels::pick($heads[$r['id']], $lang)]);
                    }
                    $cells = array_map(fn ($v) => self::num($v), $per === 'y' ? $r['y'] : $r['m']);
                    if ($flow) {
                        $cells[] = self::num($r['t']);
                    }
                    $kind = in_array($r['kind'], ['total', 'sub'], true) ? $r['kind'] : ($r['kind'] === 'typerev' ? 'sub' : 'line');
                    $rows[] = self::row($kind, array_merge([str_starts_with((string) $r['id'], 'rev|') ? substr((string) $r['id'], 4) : FsLabels::stm($r['id'], $lang)], $cells), $r['kind'] === 'pct' ? 'pct' : null);
                }
                $head = array_merge([self::L($lang, 'Line', 'البند')], array_map('strval', $cols), $flow ? [self::L($lang, 'Total', 'الإجمالي')] : []);
                $title = FsLabels::pick(FsLabels::TITLES[$w], $lang) . ' — ' . ($per === 'y' ? self::L($lang, 'by year (EGP)', 'بالسنة (جنيه)') : self::L($lang, 'by month (EGP)', 'بالشهر (جنيه)'));
                $out[] = ['title' => $title, 'head' => $head, 'fmt' => array_merge(['text'], array_fill(0, count($head) - 1, 'int')), 'rows' => $rows];
            }
        }

        return $out;
    }

    // ── scenarios ──

    private function tScen(array $P, array $F, string $lang): array
    {
        $L = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $s = $this->summary($P, $F);
        $sel = (string) $s['scen'];
        $head = [$L('Figure', 'الرقم')];
        foreach (['low', 'base', 'high'] as $k) {
            $head[] = FsLabels::pick(FsLabels::SCEN[$k], $lang) . ($k === $sel ? $L(' (selected)', ' (المحدد)') : '');
        }
        $rows = [];
        foreach ($s['scenarios'] as $r) {
            $rows[] = self::row('line', [FsLabels::pick(FsLabels::SCEN_ROWS[$r['id']] ?? [$r['id'], $r['id']], $lang), self::num($r['low']), self::num($r['base']), self::num($r['high'])]);
        }
        $drv = [];
        foreach ($s['drivers'] as $d) {
            $drv[] = self::row('line', [FsLabels::pick(FsLabels::DRIVERS[$d['id']] ?? [$d['id'], $d['id']], $lang), self::num($d['up']), self::num($d['dn'])]);
        }

        return [
            ['title' => $L('The three scenarios side by side (EGP)', 'السيناريوهات الثلاثة جنباً إلى جنب (جنيه)'), 'head' => $head, 'fmt' => ['text', 'int', 'int', 'int'], 'rows' => $rows],
            ['title' => $L('Effect on net income of a 10% move (EGP)', 'أثر تغيّر 10٪ على صافي الدخل (جنيه)'),
                'head' => [$L('Driver', 'العامل'), $L('Up', 'ارتفاع'), $L('Down', 'انخفاض')], 'fmt' => ['text', 'int', 'int'], 'rows' => $drv],
        ];
    }

    // ── variance ──

    private function tVar(int $companyId, array $P, array $F, array $var, string $lang): array
    {
        $L = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $c = $this->variance->calc($companyId, $P, $F, $var, ['is']);
        $is = $c['is'] ?? null;
        if (! $is || ! (int) ($is['monthsWithActual'] ?? 0)) {
            return [['title' => $L('Variance', 'الانحراف'), 'head' => [$L('Note', 'ملاحظة')], 'fmt' => ['text'],
                'rows' => [self::row('line', [$L('No actual figures have been entered for this study yet.', 'لم تُدخل أرقام فعلية لهذه الدراسة بعد.')])]]];
        }
        $years = [];
        foreach ($is['rows'] as $r) {
            foreach ($r['yr'] as $y) {
                $years[$y['y']] = true;
            }
        }
        $years = array_keys($years);
        $head = [$L('Line', 'البند')];
        foreach ($years as $y) {
            foreach ([$L('Plan', 'الخطة'), $L('Actual', 'الفعلي'), $L('Variance', 'الانحراف'), $L('%', '٪')] as $h) {
                $head[] = $y . ' ' . $h;
            }
        }
        $fmt = ['text'];
        foreach ($years as $y) {
            array_push($fmt, 'int', 'int', 'int', 'pct');
        }
        $label = fn (array $r) => ($r['lvl'] ? '   ' : '') . ($lang === 'ar' && isset(FsLabels::VAR[$r['id']]) ? FsLabels::VAR[$r['id']][1] : $r['label']);
        $rows = [];
        $names = [];
        foreach (array_merge($is['rows'], $is['hb'], $is['fb']) as $r) {
            $names[$r['id']] = trim($label($r));
        }
        foreach ([[$L('Income statement', 'قائمة الدخل'), $is['rows']], [$L('Herd by cattle type', 'القطيع حسب النوع'), $is['hb']], [$L('Feed purchased by item', 'العلف المشترى حسب الصنف'), $is['fb']]] as [$title, $list]) {
            $body = [];
            foreach ($list as $r) {
                if (! empty($r['empty'])) {
                    continue;
                }
                $by = [];
                foreach ($r['yr'] as $y) {
                    $by[$y['y']] = $y;
                }
                $cells = [$label($r)];
                $any = false;
                foreach ($years as $y) {
                    $z = $by[$y] ?? null;
                    $any = $any || ($z && $z['a'] !== null);
                    array_push($cells, $z ? self::num($z['pa']) : null, $z ? self::num($z['a']) : null, $z ? self::num($z['v']) : null, $z ? self::num($z['pct']) : null);
                }
                if ($any) {
                    $body[] = self::row($r['tot'] ? 'total' : 'line', $cells);
                }
            }
            if ($body) {
                $rows[] = self::row('head', [$title]);
                array_push($rows, ...$body);
            }
        }
        $out = [['title' => $L('Variance by year (months with an actual figure only)', 'الانحراف بالسنة (الأشهر التي لها رقم فعلي فقط)'), 'head' => $head, 'fmt' => $fmt, 'rows' => $rows]];

        $notes = [];
        foreach ($var['notes'] as $ym => $t) {
            if (trim((string) $t) !== '') {
                $notes[] = self::row('line', [self::ymLabel($ym, $lang), '', (string) $t]);
            }
        }
        foreach ($var['ln'] as $k => $t) {
            if (trim((string) $t) === '') {
                continue;
            }
            $i = strrpos((string) $k, '|');
            $id = $i === false ? (string) $k : substr((string) $k, 0, $i);
            $ym = $i === false ? '' : substr((string) $k, $i + 1);
            $notes[] = self::row('line', [$ym !== '' ? self::ymLabel($ym, $lang) : '', $names[$id] ?? $id, (string) $t]);
        }
        usort($notes, fn ($a, $b) => strcmp((string) $a['c'][0], (string) $b['c'][0]));
        if ($notes) {
            $out[] = ['title' => $L('Notes for the meeting', 'ملاحظات للاجتماع'), 'head' => [$L('Month', 'الشهر'), $L('Line', 'البند'), $L('Note', 'الملاحظة')], 'fmt' => ['text', 'text', 'text'], 'rows' => $notes];
        }

        return $out;
    }

    // ── basis ──

    private function tBasis(array $study, array $P, string $lang): array
    {
        $L = fn (string $en, string $ar) => self::L($lang, $en, $ar);
        $rows = [
            self::row('line', [$L('Scenario', 'السيناريو'), FsLabels::pick(FsLabels::SCEN[$P['scen'] ?? 'base'] ?? FsLabels::SCEN['base'], $lang)], 'text'),
            self::row('line', [$L('Plan starts', 'تبدأ الخطة'), self::ymLabel((string) $P['start'], $lang)], 'text'),
            self::row('line', [$L('Months in the plan', 'عدد أشهر الخطة'), (float) $P['n']], 'int'),
            self::row('line', [$L('Herd capacity (head)', 'طاقة القطيع (رأس)'), self::num($P['capacity'] ?? null)], 'int'),
            self::row('line', [$L('Days customers take to pay', 'أيام سداد العملاء'), self::num($P['custDays'] ?? null)], 'int'),
            self::row('line', [$L('Days taken to pay suppliers', 'أيام السداد للموردين'), self::num($P['suppDays'] ?? null)], 'int'),
        ];
        $types = [];
        foreach ($P['types'] as $t) {
            $types[] = self::row('line', [(string) ($t['name'] ?? ''), ! empty($t['active']) ? $L('Used', 'مستخدم') : $L('Not used', 'غير مستخدم'), self::num($t['w0'] ?? null)]);
        }

        return [
            ['title' => $L('Plan settings', 'إعدادات الخطة'), 'head' => [$L('Item', 'البند'), $L('Value', 'القيمة')], 'fmt' => ['text', 'text'], 'rows' => $rows],
            ['title' => $L('Cattle types', 'أنواع المواشي'), 'head' => [$L('Type', 'النوع'), $L('Status', 'الحالة'), $L('Weight at purchase (kg)', 'وزن الشراء (كجم)')], 'fmt' => ['text', 'text', 'int'], 'rows' => $types],
        ];
    }

    // ═══ the workbook ═══════════════════════════════════════════════════════════════════════

    /** The whole study as an .xlsx file (its bytes): one sheet per section, every table under its title. */
    public function workbook(int $companyId, array $study, array $P, array $F, array $var, string $lang = 'en', array $want = []): string
    {
        $secs = $this->sections($companyId, $study, $P, $F, $var, $lang, $want, true);
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($secs as $s) {
            $ws = $book->createSheet();
            $ws->setTitle(self::sheetName($s['title']));
            if ($lang === 'ar') {
                $ws->setRightToLeft(true);
            }
            $r = 1;
            $this->put($ws, 1, $r, (string) ($study['name'] ?? '') . ' — ' . $s['title'], true);
            $ws->getStyle([1, $r])->getFont()->setSize(14);
            $r += 2;
            $widest = 1;
            foreach ($s['tables'] as $t) {
                $this->put($ws, 1, $r, $t['title'], true);
                $r++;
                foreach ($t['head'] as $j => $h) {
                    $this->put($ws, $j + 1, $r, (string) $h, true);
                }
                $this->head($ws, $r, count($t['head']), $r);
                $r++;
                foreach ($t['rows'] as $row) {
                    foreach ($row['c'] as $j => $v) {
                        $f = $row['f'] ?? ($t['fmt'][$j] ?? 'int');
                        if ($v === null || $v === '') {
                            continue;
                        }
                        if (is_string($v) || $f === 'text' || $j === 0) {
                            $this->put($ws, $j + 1, $r, (string) $v, in_array($row['k'], ['total', 'sub', 'head'], true));
                        } else {
                            $ws->setCellValueExplicit([$j + 1, $r], (float) $v, DataType::TYPE_NUMERIC);
                            $ws->getStyle([$j + 1, $r])->getNumberFormat()->setFormatCode(match ($f) {
                                'pct' => '0.0"%"', 'd2' => '#,##0.00', default => '#,##0;[Red]-#,##0',
                            });
                        }
                    }
                    $last = max(count($row['c']), 1);
                    if (in_array($row['k'], ['total', 'sub', 'head'], true)) {
                        $st = $ws->getStyle([1, $r, $last, $r]);
                        $st->getFont()->setBold(true);
                        if ($row['k'] === 'total') {
                            $st->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
                        }
                        if ($row['k'] === 'head') {
                            $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('EEF2EF');
                        }
                    }
                    $r++;
                }
                $widest = max($widest, count($t['head']));
                $r++;
            }
            $ws->getColumnDimensionByColumn(1)->setWidth(46);
            for ($j = 2; $j <= $widest; $j++) {
                $ws->getColumnDimensionByColumn($j)->setWidth(15);
            }
        }
        if ($book->getSheetCount() === 0) {
            $book->createSheet()->setTitle('Study');
        }
        $book->setActiveSheetIndex(0);

        return $this->bytes($book);
    }

    /** The variance of one study on its own sheet file (V8 "Download in Excel" on the Variance page). */
    public function varianceWorkbook(int $companyId, array $study, array $P, array $F, array $var, string $lang = 'en'): string
    {
        return $this->workbook($companyId, $study, $P, $F, $var, $lang, ['var']);
    }

    // ── file helpers ──

    /** Sheet names: at most 31 characters, none of  \ / ? * [ ] : */
    public static function sheetName(string $t): string
    {
        $t = trim(preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $t));

        return mb_substr($t !== '' ? $t : 'Sheet', 0, 31);
    }

    /** Text is always stored as text: a name that starts with = + - or @ can never run as a formula in Excel. */
    private function put($ws, int $col, int $row, string $text, bool $bold = false): void
    {
        $ws->setCellValueExplicit([$col, $row], $text, DataType::TYPE_STRING);
        if ($bold) {
            $ws->getStyle([$col, $row])->getFont()->setBold(true);
        }
    }

    private function head($ws, int $row, int $cols, ?int $unused = null): void
    {
        $st = $ws->getStyle([1, $row, max($cols, 1), $row]);
        $st->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $st->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('27402F');
        $st->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setWrapText(true);
    }

    private function bytes(Spreadsheet $book): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'fsx');
        try {
            (new Xlsx($book))->save($tmp);

            return (string) file_get_contents($tmp);
        } finally {
            @unlink($tmp);
            $book->disconnectWorksheets();
        }
    }
}
