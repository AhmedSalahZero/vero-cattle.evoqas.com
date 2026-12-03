<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPriceService — the price of a kg in each month of a study
//
//  The user types the first year month by month; a blank month copies
//  the month before. From the second year a yearly growth rate carries
//  the price on. A price typed for any month replaces the grown one.
//
//  📌 METHODOLOGY REFERENCE: MonthlyPriceWithYearlyGrowth (#61)
// ══════════════════════════════════════════════════════════════════

final class FsPriceService
{
    /** A price counts as typed when it is a number above zero (a blank, 0, text or negative is "not typed"). */
    public static function isTyped($v): bool
    {
        if ($v === null || $v === '' || is_bool($v)) {
            return false;
        }
        if (! (is_int($v) || is_float($v) || (is_string($v) && is_numeric($v)))) {
            return false;
        }
        $f = (float) $v;

        return is_finite($f) && $f > 0;
    }

    /**
     * The effective price of each of $L months from $start.
     *
     * @param  array<string,mixed>  $table  typed prices by month 'YYYY-MM'
     * @param  float                $g      yearly growth from year 2, in %
     * @return float[]
     */
    public function series(array $table, string $start, int $L, float $g): array
    {
        $out  = array_fill(0, max(0, $L), 0.0);
        $y1   = min(12, $L);
        $last = null;

        for ($i = 0; $i < $y1; $i++) {
            $v = $table[FsPlanModel::addYm($start, $i)] ?? null;
            if (self::isTyped($v)) {
                $last = (float) $v;
            }
            $out[$i] = $last ?? 0.0;
        }

        $first = null;
        for ($i = 0; $i < $y1; $i++) {
            if ($out[$i] > 0) {
                $first = $out[$i];
                break;
            }
        }
        if ($first !== null) {
            for ($i = 0; $i < $y1 && $out[$i] == 0.0; $i++) {
                $out[$i] = $first;
            }
        }

        for ($i = 12; $i < $L; $i++) {
            $v       = $table[FsPlanModel::addYm($start, $i)] ?? null;
            $out[$i] = self::isTyped($v) ? (float) $v : $out[$i - 12] * (1 + $g / 100);
        }

        return $out;
    }

    /**
     * The purchase and sale price series of every cattle type of the plan.
     * The series are $n + 60 months long, so a batch sold after the plan's end still has a price.
     *
     * @return array<string,array{buy:float[],sell:float[]}>  by cattle type name
     */
    public function forPlan(array $P): array
    {
        $L   = (int) $P['n'] + 60;
        $out = [];
        foreach ($P['types'] ?? [] as $t) {
            $out[$t['name']] = [
                'buy'  => $this->series($t['buys']['ppk'] ?? [], $P['start'], $L, (float) ($P['growth']['buy'] ?? 0)),
                'sell' => $this->series($t['sells']['ppk'] ?? [], $P['start'], $L, (float) ($P['growth']['sell'] ?? 0)),
            ];
        }

        return $out;
    }
}
