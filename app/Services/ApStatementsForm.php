<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  ApStatementsForm — the financial statements typed on screen (Data tab)
//
//  The second way to give Analysis & Planning its financial statements
//  (the first is the Excel upload). Both end in the same table, so every
//  report and the plan read them the same way.
//
//  📌 METHODOLOGY REFERENCE: StatementsOnScreenEntry (#90)
//
//  The user types lines (statement, section, line item) and one amount per
//  month. This class turns that into the same shape the Excel reader gives:
//    rows   [{ row, stmt, section, line, vals{ 'YYYY-MM' => amount } }]
//    months ['YYYY-MM', …]
//    issues [{ row, lvl, msg }]   (the balance sheet check is a warning, never a block)
//  Lines with a name but no amount are ignored; amounts without a name are an error.
//  Money is checked with bcmath (the balance sheet must balance in every month with data).
//
//  Nothing is calculated for display here: the screen shows live totals for the
//  user's comfort, and the reports recalculate from the saved lines.
// ══════════════════════════════════════════════════════════════════

class ApStatementsForm
{
    public const MAX_MONTHS = 36;
    public const MAX_LINES  = 400;

    /** A blank form: the preset lines of a new company, and n months from $startYm. */
    public function blank(?string $startYm = null, int $n = 12): array
    {
        $startYm = $this->isYm($startYm) ? $startYm : date('Y') . '-01';

        return [
            'months' => $this->months($startYm, $n),
            'lines'  => array_map(fn ($r) => ['stmt' => $r[0], 'section' => $r[1], 'line' => $r[2], 'vals' => (object) []], ApDatasets::STMT_PRESET),
            'saved'  => false,
        ];
    }

    /** 'YYYY-MM' × n, from $start. */
    public function months(string $start, int $n): array
    {
        [$y, $m] = array_map('intval', explode('-', $start));
        $n = max(1, min(self::MAX_MONTHS, $n));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = sprintf('%04d-%02d', $y, $m);
            if (++$m > 12) { $m = 1; $y++; }
        }

        return $out;
    }

    /**
     * Check what the user typed and shape it like an uploaded file.
     *
     * @param  array $months  ['YYYY-MM', …]
     * @param  array $lines   [{ stmt, section, line, vals{ym:number|null} }, …]
     * @throws ValidationException when a month, a name or an amount is not valid
     */
    public function normalize(array $months, array $lines): array
    {
        $months = array_values(array_unique(array_filter(array_map('strval', $months), fn ($m) => $this->isYm($m))));
        sort($months);
        if (! $months || count($months) > self::MAX_MONTHS) {
            throw ValidationException::withMessages(['months' => 'Choose between 1 and ' . self::MAX_MONTHS . ' months.']);
        }
        if (count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['lines' => 'At most ' . self::MAX_LINES . ' lines.']);
        }

        $out = ['layout' => 'form', 'sheet' => null, 'missing' => [], 'rows' => [], 'issues' => [], 'months' => $months, 'read' => 0, 'blank' => 0];
        $errors = [];

        foreach (array_values($lines) as $i => $l) {
            $no   = $i + 1;
            $name = trim((string) ($l['line'] ?? ''));
            $sec  = trim((string) ($l['section'] ?? ''));
            $st   = ApDatasets::STMT_NAMES[ApDatasets::norm($l['stmt'] ?? '')] ?? null;
            $vals = [];
            foreach ((array) ($l['vals'] ?? []) as $ym => $v) {
                if (! in_array($ym, $months, true) || $v === null || $v === '') {
                    continue;
                }
                if (! is_numeric($v) || abs((float) $v) > 9_999_999_999_999) {
                    $errors["lines.$i.vals.$ym"] = "Line $no: the amount for $ym must be a number.";
                    continue;
                }
                $vals[$ym] = (float) $v;
            }
            if (! $vals) {
                $out['blank']++;
                continue;   // a line with no amount is ignored, whatever its name
            }
            $out['read']++;
            if (! $st)        { $errors["lines.$i.stmt"] = "Line $no: the statement must be Income Statement, Balance Sheet or Cash Flow."; }
            if ($sec === '')  { $errors["lines.$i.section"] = "Line $no: the section is missing."; }
            if ($name === '') { $errors["lines.$i.line"] = "Line $no: the line item has amounts but no name."; }
            if ($st && $sec !== '' && $name !== '') {
                $out['rows'][] = ['row' => $no, 'stmt' => $st, 'section' => mb_substr($sec, 0, 250), 'line' => mb_substr($name, 0, 250), 'vals' => $vals];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        foreach ($this->unbalanced($out['rows'], $months) as $w) {
            $out['issues'][] = ['row' => null, 'lvl' => 'warn', 'msg' => $w];
        }

        return $out;
    }

    /** Months where the balance sheet does not balance (difference above 1 EGP): ["… in 2025-03: assets X against liabilities plus equity Y"]. */
    public function unbalanced(array $rows, array $months): array
    {
        $warn = [];
        foreach ($months as $ym) {
            $A = $L = $E = '0';
            $has = false;
            foreach ($rows as $r) {
                if ($r['stmt'] !== 'Balance Sheet' || ! isset($r['vals'][$ym])) {
                    continue;
                }
                $has = true;
                $s = ApDatasets::norm($r['section']);
                $v = sprintf('%.4F', $r['vals'][$ym]);
                if (str_contains($s, 'asset'))                                        { $A = bcadd($A, $v, 4); }
                elseif (str_contains($s, 'liabilit'))                                 { $L = bcadd($L, $v, 4); }
                elseif (str_contains($s, 'equity') || str_contains($s, 'capital'))    { $E = bcadd($E, $v, 4); }
            }
            $le   = bcadd($L, $E, 4);
            $diff = ltrim(bcsub($A, $le, 4), '-');
            if ($has && bccomp($diff, '1', 4) > 0) {
                $warn[] = 'The balance sheet does not balance in ' . $ym . ': assets ' . number_format((float) $A) . ' against liabilities plus equity ' . number_format((float) $le) . '.';
            }
        }

        return $warn;
    }

    private function isYm($v): bool
    {
        return is_string($v) && (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v);
    }
}
