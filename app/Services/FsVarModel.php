<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsVarModel — the Variance document of a study (phase F7)
//
//  Everything the user types on the Variance pages, and which page state is worth keeping (V8 App.var):
//    a2     typed actual figures:   { '["h","Cattle type","sh"]': { '2026-03': 8 } }  (the key is the JSON path of the figure)
//    over   one figure of a line for a month, loaded by the sample or an Excel template:  { 'sold': { '2026-03': 12 } }
//    notes  one note per month (the analysis page)
//    ln     one note per line and month  { 'rev|2026-03': 'text' }
//    nl     which line and month the note box shows now
//    open   which totals are open in the grids, view = month | year, entry = the month being typed, month = the month analysed
//    sample the invented sample actuals are loaded (a warning is shown until they are cleared)
// ══════════════════════════════════════════════════════════════════

class FsVarModel
{
    public const NOTE_MAX = 4000;

    public static function newVar(): array
    {
        return ['month' => null, 'over' => [], 'notes' => [], 'sample' => false, 'a2' => [], 'open' => [], 'view' => 'month', 'entry' => null, 'ln' => [], 'nl' => []];
    }

    /** The document with every part present and clean: numbers are numbers, notes are short text, nothing else is kept. */
    public static function fill(?array $v): array
    {
        $v ??= [];
        $o  = self::newVar();
        $o['month']  = self::ym($v['month'] ?? null);
        $o['entry']  = self::ym($v['entry'] ?? null);
        $o['sample'] = ! empty($v['sample']);
        $o['view']   = ($v['view'] ?? 'month') === 'year' ? 'year' : 'month';
        $o['a2']     = self::numMap($v['a2'] ?? []);
        $o['over']   = self::numMap($v['over'] ?? []);
        foreach (['notes', 'ln'] as $k) {
            foreach ((array) ($v[$k] ?? []) as $key => $text) {
                $text = is_scalar($text) ? trim((string) $text) : '';
                if ($text !== '') {
                    $o[$k][(string) $key] = mb_substr($text, 0, self::NOTE_MAX);
                }
            }
        }
        foreach ((array) ($v['open'] ?? []) as $id => $on) {
            if ($on) {
                $o['open'][(string) $id] = true;
            }
        }
        $nl = (array) ($v['nl'] ?? []);
        $o['nl'] = array_filter(['id' => isset($nl['id']) ? (string) $nl['id'] : null, 'ym' => self::ym($nl['ym'] ?? null)], fn ($x) => $x !== null);

        return $o;
    }

    /** { key: { ym: number } } without the entries that are not numbers or not months. */
    private static function numMap($m): array
    {
        $out = [];
        foreach ((array) $m as $key => $byMonth) {
            foreach ((array) $byMonth as $ym => $x) {
                if (self::ym($ym) !== null && $x !== null && $x !== '' && is_numeric($x) && is_finite((float) $x)) {
                    $out[(string) $key][(string) $ym] = $x + 0;
                }
            }
        }

        return $out;
    }

    private static function ym($v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $v) ? $v : null;
    }
}
