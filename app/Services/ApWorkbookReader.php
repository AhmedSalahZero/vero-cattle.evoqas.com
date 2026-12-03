<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\IOFactory;

// ══════════════════════════════════════════════════════════════════
//  ApWorkbookReader — reads one uploaded Excel / CSV file and checks it
//
//  Pure: no database, nothing is saved. It returns what was read, what
//  was rejected (and why) and what is only a warning. The caller shows
//  this to the user and saves only after the user confirms.
//
//  📌 METHODOLOGY REFERENCE: ApExcelUploadValidation (#56)
// ══════════════════════════════════════════════════════════════════

class ApWorkbookReader
{
    private const MON = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    private const MONL = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

    /** @var string[] cattle types the company already uses (used to warn about new ones) */
    private array $knownTypes = [];

    /**
     * @param  string   $path        the uploaded file
     * @param  string   $dataset     sales | purchases | mortality | expenses | statements
     * @param  string[] $knownTypes  cattle types already on file for this company
     * @return array{id:string,sheet:?string,layout:string,issues:array,rows:array,read:int,missing:array,months:array,blank:int}
     */
    public function read(string $path, string $dataset, array $knownTypes = []): array
    {
        abort_unless(ApDatasets::isDataset($dataset), 422, 'Unknown data set.');

        $this->knownTypes = array_values(array_unique(array_merge(array_values(ApDatasets::TYPE_LIST), $knownTypes)));

        $sheets = $this->loadSheets($path);

        $res = $this->empty($dataset);
        if (! $sheets) {
            $res['issues'][] = ['row' => null, 'lvl' => 'error', 'msg' => 'The file has no sheets or could not be read.'];
            return $res;
        }

        $sheet = $this->pickSheet(array_keys($sheets));

        if ($dataset === ApDatasets::STATEMENTS) {
            return $this->readStatements($sheets[$sheet], $sheet);
        }

        if ($dataset === ApDatasets::SALES) {
            foreach ($sheets as $name => $rows) {
                for ($i = 0, $n = min(count($rows), 15); $i < $n; $i++) {
                    foreach ($rows[$i] as $cell) {
                        if (str_contains((string) $cell, 'اسم العميل')) {
                            return $this->readSalesOriginal($rows, $name, $i);
                        }
                    }
                }
            }
        }

        return $this->readGeneric($sheets[$sheet], $sheet, $dataset);
    }

    // ── Template layout (sales, purchases, mortality, expenses) ──────

    private function readGeneric(array $rows, string $sheet, string $id): array
    {
        $S   = ApDatasets::schema($id);
        $out = $this->empty($id);
        $out['sheet'] = $sheet;

        // the heading row is the one in the first 25 rows that matches the most known column names
        $best = null;
        for ($i = 0, $n = min(count($rows), 25); $i < $n; $i++) {
            $map = [];
            foreach ($rows[$i] as $j => $cell) {
                $nm = ApDatasets::norm($cell);
                if ($nm === '') {
                    continue;
                }
                foreach ($S['cols'] as $c) {
                    if (! isset($map[$c['k']]) && in_array($nm, ApDatasets::colNames($c), true)) {
                        $map[$c['k']] = $j;
                    }
                }
            }
            if ($best === null || count($map) > $best['cnt']) {
                $best = ['i' => $i, 'map' => $map, 'cnt' => count($map)];
            }
        }

        foreach ($S['cols'] as $c) {
            if ($c['req'] && ! isset($best['map'][$c['k']])) {
                $out['missing'][] = $c['l'];
            }
        }
        if ($out['missing']) {
            return $out;
        }

        for ($i = $best['i'] + 1, $n = count($rows); $i < $n; $i++) {
            $cells = $rows[$i];
            if ($this->allBlank($cells)) {
                continue;
            }
            $rowNo = $i + 1;
            $rec   = ['row' => $rowNo];
            $bad   = false;
            $out['read']++;
            $add = function (string $lvl, string $msg) use (&$out, &$bad, $rowNo) {
                $out['issues'][] = ['row' => $rowNo, 'lvl' => $lvl, 'msg' => $msg];
                if ($lvl === 'error') {
                    $bad = true;
                }
            };

            foreach ($S['cols'] as $c) {
                $j   = $best['map'][$c['k']] ?? null;
                $raw = $j === null ? null : ($cells[$j] ?? null);
                $val = null;
                if ($c['req'] && $this->isBlank($raw)) {
                    $add('error', $c['l'] . ' is missing');
                } elseif ($c['t'] === 'text' || $c['t'] === 'etype') {
                    $val = $this->isBlank($raw) ? '' : trim((string) $raw);
                } elseif ($c['t'] === 'type') {
                    $val = ApDatasets::canonType($raw);
                } elseif ($c['t'] === 'num') {
                    if (! $this->isBlank($raw)) {
                        $val = $this->parseNum($raw);
                        if ($val === null) {
                            $add('error', $c['l'] . ' must be a number (found "' . $raw . '")');
                        }
                    }
                } elseif ($c['t'] === 'date') {
                    if (! $this->isBlank($raw)) {
                        $val = $this->parseDate($raw);
                        if (! $val) {
                            $add('error', $c['l'] . ' is not a valid date (found "' . $raw . '")');
                        }
                    }
                } elseif ($c['t'] === 'ym') {
                    if (! $this->isBlank($raw)) {
                        $val = $this->parseYM($raw);
                        if (! $val) {
                            $add('error', $c['l'] . ' must be a month like 2025-03 (found "' . $raw . '")');
                        }
                    }
                }
                $rec[$c['k']] = $val;
            }

            if (! $bad) {
                $this->rules($id, $rec, $add);
            }
            if (! $bad) {
                $out['rows'][] = $rec;
            }
        }

        return $out;
    }

    /** The dataset's own rules. Errors reject the row, warnings keep it. */
    private function rules(string $id, array &$r, callable $add): void
    {
        switch ($id) {
            case ApDatasets::SALES:
                if ($r['sd'] && $r['pd'] && $r['sd'] < $r['pd']) {
                    $add('error', 'Sale date is before the purchase date');
                }
                if ($r['pw'] !== null && $r['pw'] <= 0) {
                    $add('error', 'Purchase weight must be above zero');
                }
                if ($r['sw'] !== null && $r['sw'] <= 0) {
                    $add('error', 'Sale weight must be above zero');
                }
                if ($r['sp'] !== null && $r['sp'] <= 0) {
                    $add('error', 'Sale price must be above zero');
                }
                if ($r['pp'] !== null && $r['pp'] <= 0) {
                    $add('error', 'Purchase price must be above zero');
                }
                $r['med']  ??= 0;
                $r['feed'] ??= 0;
                if ($r['med'] < 0 || $r['feed'] < 0) {
                    $add('error', 'Medicine and feed costs cannot be negative');
                }
                $r['days']   = ($r['sd'] && $r['pd']) ? $this->dayDiff($r['sd'], $r['pd']) : null;
                $r['range']  = $r['days'] === null ? '' : max(1, (int) ceil($r['days'] / 30)) . ' Mth/s';
                $r['profit'] = null;
                break;

            case ApDatasets::PURCHASES:
                if ($r['head'] !== null && ($r['head'] < 1 || floor($r['head']) != $r['head'])) {
                    $add('error', 'Head count must be a whole number of 1 or more');
                }
                if ($r['weight'] !== null && $r['weight'] <= 0) {
                    $add('error', 'Total weight must be above zero');
                }
                if ($r['price'] !== null && $r['price'] <= 0) {
                    $add('error', 'Total price must be above zero');
                }
                if ($r['type'] && ! in_array($r['type'], $this->knownTypes, true)) {
                    $add('warn', 'New cattle type "' . $r['type'] . '" will be added to the list');
                }
                break;

            case ApDatasets::MORTALITY:
                if ($r['count'] !== null && ($r['count'] < 1 || floor($r['count']) != $r['count'])) {
                    $add('error', 'Head died must be a whole number of 1 or more');
                }
                break;

            case ApDatasets::EXPENSES:
                $e = ApDatasets::EXP_TYPES[ApDatasets::norm($r['etype'])] ?? null;
                if ($r['etype'] && ! $e) {
                    $add('error', 'Expense type must be COGS, Marketing, Sales or General (found "' . $r['etype'] . '")');
                } elseif ($e) {
                    $r['etype'] = $e;
                }
                if ($r['amount'] !== null && (float) $r['amount'] === 0.0) {
                    $add('error', 'Amount cannot be zero');
                }
                if ($r['amount'] !== null && $r['amount'] < 0) {
                    $add('warn', 'Negative amount, treated as a credit');
                }
                break;
        }
    }

    // ── The original Farm House sales file (fixed column positions) ──

    private function readSalesOriginal(array $rows, string $sheet, int $headerAt): array
    {
        $out = $this->empty(ApDatasets::SALES);
        $out['sheet']  = $sheet;
        $out['layout'] = 'original';

        for ($i = $headerAt + 1, $n = count($rows); $i < $n; $i++) {
            $c = $rows[$i];
            if (! is_int($c[0] ?? null) && ! is_float($c[0] ?? null)) {
                continue;
            }
            $out['read']++;
            $r = [
                'row'    => (int) $c[0],
                'cust'   => $this->isBlank($c[1] ?? null) ? '' : trim((string) $c[1]),
                'sd'     => $this->parseDate($c[4] ?? null),
                'pd'     => $this->parseDate($c[5] ?? null),
                'type'   => ApDatasets::canonType($c[8] ?? null),
                'head'   => $this->isBlank($c[9] ?? null) ? '' : (string) $c[9],
                'pw'     => $this->parseNum($c[10] ?? null),
                'sw'     => $this->parseNum($c[11] ?? null),
                'days'   => $this->parseNum($c[15] ?? null),
                'range'  => $this->isBlank($c[16] ?? null) ? '' : trim((string) $c[16]),
                'sp'     => $this->parseNum($c[17] ?? null),
                'pp'     => $this->parseNum($c[18] ?? null),
                'med'    => $this->parseNum($c[19] ?? null) ?: 0,
                'feed'   => $this->parseNum($c[20] ?? null) ?: 0,
                'profit' => $this->parseNum($c[21] ?? null),
            ];
            $bad = [];
            if (! $r['sd'])        { $bad[] = 'Sale date is missing or not a date'; }
            if (! $r['pd'])        { $bad[] = 'Purchase date is missing or not a date'; }
            if ($r['sp'] === null) { $bad[] = 'Sale price is missing'; }
            if ($r['pp'] === null) { $bad[] = 'Purchase price is missing'; }
            if ($r['sw'] === null) { $bad[] = 'Sale weight is missing'; }
            if ($r['type'] === '') { $bad[] = 'Cattle type is missing'; }

            if ($bad) {
                foreach ($bad as $m) {
                    $out['issues'][] = ['row' => $r['row'], 'lvl' => 'error', 'msg' => $m];
                }
            } else {
                $out['rows'][] = $r;
            }
        }

        return $out;
    }

    // ── Financial statements (one line per row, one column per month) ─

    private function readStatements(array $rows, string $sheet): array
    {
        $out = $this->empty(ApDatasets::STATEMENTS);
        $out['sheet'] = $sheet;

        $hi = -1; $iS = $iSec = $iL = -1;
        for ($i = 0, $n = min(count($rows), 25); $i < $n && $hi < 0; $i++) {
            $ns = array_map([ApDatasets::class, 'norm'], $rows[$i]);
            $a = array_search('statement', $ns, true);
            $b = array_search('section', $ns, true);
            $c = false;
            foreach (['lineitem', 'line', 'item'] as $k) {
                if (($p = array_search($k, $ns, true)) !== false) { $c = $p; break; }
            }
            if ($a !== false && $b !== false && $c !== false) {
                [$hi, $iS, $iSec, $iL] = [$i, $a, $b, $c];
            }
        }
        if ($hi < 0) {
            $out['missing'] = ['Statement', 'Section', 'Line item'];
            return $out;
        }

        $first = max($iS, $iSec, $iL) + 1;
        $mcols = [];
        foreach ($rows[$hi] as $j => $h) {
            if ($j >= $first && ($ym = $this->parseYM($h))) {
                $mcols[] = ['j' => $j, 'ym' => $ym];
            }
        }
        if (! $mcols) {
            $out['issues'][] = ['row' => $hi + 1, 'lvl' => 'error', 'msg' => 'No month columns found. Use month headers such as 2025-01'];
            return $out;
        }
        $months = array_map(fn ($m) => $m['ym'], $mcols);
        sort($months);
        $out['months'] = array_values(array_unique($months));

        for ($i = $hi + 1, $n = count($rows); $i < $n; $i++) {
            $cells = $rows[$i];
            if ($this->allBlank($cells)) {
                continue;
            }
            $rowNo = $i + 1;
            $out['read']++;
            $stRaw = $cells[$iS] ?? null;
            $sec   = $this->isBlank($cells[$iSec] ?? null) ? '' : trim((string) $cells[$iSec]);
            $line  = $this->isBlank($cells[$iL] ?? null) ? '' : trim((string) $cells[$iL]);
            $st    = ApDatasets::STMT_NAMES[ApDatasets::norm($stRaw)] ?? null;
            $vals  = [];
            $bad   = false;
            $any   = false;
            $add = function (string $lvl, string $msg) use (&$out, &$bad, $rowNo) {
                $out['issues'][] = ['row' => $rowNo, 'lvl' => $lvl, 'msg' => $msg];
                if ($lvl === 'error') { $bad = true; }
            };
            if (! $st)       { $add('error', 'Statement must be Income Statement, Balance Sheet or Cash Flow (found "' . ($this->isBlank($stRaw) ? '' : $stRaw) . '")'); }
            if ($sec === '')  { $add('error', 'Section is missing'); }
            if ($line === '') { $add('error', 'Line item is missing'); }
            foreach ($mcols as $m) {
                $raw = $cells[$m['j']] ?? null;
                if ($this->isBlank($raw)) {
                    continue;
                }
                $v = $this->parseNum($raw);
                if ($v === null) {
                    $add('error', $this->ymLabel($m['ym']) . ': amount must be a number (found "' . $raw . '")');
                } else {
                    $vals[$m['ym']] = $v;
                    $any = true;
                }
            }
            if ($bad) {
                continue;
            }
            if (! $any) {
                $out['blank']++;
                $out['read']--;
                continue;
            }
            $out['rows'][] = ['row' => $rowNo, 'stmt' => $st, 'section' => $sec, 'line' => $line, 'vals' => $vals];
        }

        // the balance sheet must balance in every month that has data (bcmath: money)
        foreach ($out['months'] as $ym) {
            $A = $L = $E = '0'; $has = false;
            foreach ($out['rows'] as $r) {
                if ($r['stmt'] !== 'Balance Sheet' || ! isset($r['vals'][$ym])) {
                    continue;
                }
                $has = true;
                $s = ApDatasets::norm($r['section']);
                $v = sprintf('%.4F', $r['vals'][$ym]);
                if (str_contains($s, 'asset')) { $A = bcadd($A, $v, 4); }
                elseif (str_contains($s, 'liabilit')) { $L = bcadd($L, $v, 4); }
                elseif (str_contains($s, 'equity') || str_contains($s, 'capital')) { $E = bcadd($E, $v, 4); }
            }
            $le = bcadd($L, $E, 4);
            $diff = ltrim(bcsub($A, $le, 4), '-');
            if ($has && bccomp($diff, '1', 4) > 0) {
                $out['issues'][] = ['row' => null, 'lvl' => 'warn', 'msg' => 'Balance sheet does not balance in ' . $this->ymLabel($ym)
                    . ': assets ' . number_format((float) $A) . ' against liabilities plus equity ' . number_format((float) $le)];
            }
        }

        return $out;
    }

    // ── Value parsing (same rules as V8) ─────────────────────────────

    public function parseNum(mixed $v): ?float
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return is_finite((float) $v) ? (float) $v : null;
        }
        $s = (string) $v;
        $s = preg_replace_callback('/[\x{0660}-\x{0669}]/u', fn ($m) => (string) (mb_ord($m[0]) - 0x660), $s);
        $s = preg_replace_callback('/[\x{06F0}-\x{06F9}]/u', fn ($m) => (string) (mb_ord($m[0]) - 0x6F0), $s);
        $s = str_replace("\u{066B}", '.', $s);
        $s = preg_replace('/[\x{066C},\s]/u', '', $s);
        $s = preg_replace('/egp/i', '', $s);
        return preg_match('/^-?\d*\.?\d+$/', $s) ? (float) $s : null;
    }

    public function parseDate(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return ($v > 20000 && $v < 80000) ? $this->serialToIso((float) $v) : null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $this->validIso((int) $v->format('Y'), (int) $v->format('n'), (int) $v->format('j'));
        }
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})/', $s, $m)) {
            return $this->validIso((int) $m[1], (int) $m[2], (int) $m[3]);
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{4})$/', $s, $m)) {   // day first (Egypt)
            return $this->validIso((int) $m[3], (int) $m[2], (int) $m[1]);
        }
        return null;
    }

    public function parseYM(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return ($v > 20000 && $v < 80000) ? substr($this->serialToIso((float) $v), 0, 7) : null;
        }
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m');
        }
        $s = trim((string) $v);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})(?:[-\/.]\d{1,2})?$/', $s, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $m[1] . '-' . sprintf('%02d', $m[2]);
        }
        if (preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $s, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return $m[2] . '-' . sprintf('%02d', $m[1]);
        }
        if (preg_match('/^([A-Za-z]{3})[A-Za-z]*[-\s\/.\']*(\d{2}|\d{4})$/', $s, $m)) {
            $i = array_search(strtolower($m[1]), self::MON, true);
            if ($i !== false) {
                return (strlen($m[2]) === 2 ? '20' . $m[2] : $m[2]) . '-' . sprintf('%02d', $i + 1);
            }
        }
        return null;
    }

    private function validIso(int $y, int $m, int $d): ?string
    {
        if ($y < 1990 || $y > 2100 || $m < 1 || $m > 12 || $d < 1) {
            return null;
        }
        return checkdate($m, $d, $y) ? sprintf('%04d-%02d-%02d', $y, $m, $d) : null;
    }

    private function serialToIso(float $n): string
    {
        return gmdate('Y-m-d', (int) round((floor($n) - 25569) * 86400));
    }

    private function dayDiff(string $a, string $b): int
    {
        return (int) round((strtotime($a . ' UTC') - strtotime($b . ' UTC')) / 86400);
    }

    private function ymLabel(string $ym): string
    {
        return self::MONL[(int) substr($ym, 5, 2) - 1] . ' ' . substr($ym, 0, 4);
    }

    // ── File and cell helpers ────────────────────────────────────────

    /** @return array<string, array<int, array<int, mixed>>> sheet name → rows → cells (raw values) */
    private function loadSheets(string $path): array
    {
        try {
            $reader = IOFactory::createReaderForFile($path);
            $reader->setReadDataOnly(true);
            $book = $reader->load($path);
        } catch (\Throwable $e) {
            return [];
        }

        $out = [];
        foreach ($book->getWorksheetIterator() as $ws) {
            // raw values (no number formatting) and blank rows kept, so row numbers match Excel
            $out[$ws->getTitle()] = $ws->toArray(null, true, false, false);
        }
        return $out;
    }

    private function pickSheet(array $names): string
    {
        foreach ($names as $n) {
            if (preg_match('/^data$/i', trim($n))) {
                return $n;
            }
        }
        return $names[0];
    }

    private function isBlank(mixed $v): bool
    {
        return $v === null || (is_string($v) && trim($v) === '');
    }

    private function allBlank(array $cells): bool
    {
        foreach ($cells as $c) {
            if (! $this->isBlank($c)) {
                return false;
            }
        }
        return true;
    }

    private function empty(string $id): array
    {
        return ['id' => $id, 'sheet' => null, 'layout' => 'template', 'issues' => [], 'rows' => [], 'read' => 0, 'missing' => [], 'months' => [], 'blank' => 0];
    }
}
