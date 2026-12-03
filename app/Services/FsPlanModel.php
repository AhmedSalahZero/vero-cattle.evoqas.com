<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  FsPlanModel — the shape of a study's `plan` document and the
//  small rules that keep it complete (Financial Studies, phase F1)
//
//  Everything here is a pure function of the plan array: no database,
//  no request. It is the PHP twin of the V8 prototype's
//  newPlanBase / planFillMonths / planFeedEnsure / fitPhases.
//
//  📌 METHODOLOGY REFERENCE: CycleFitToPhases (#71)
//  📌 METHODOLOGY REFERENCE: PlanSeedFromHistory (#70) — the shape part
//
//  Numbers follow JavaScript's own rounding (toFixed / Math.round),
//  because the V8 prototype is the reference the business approved.
// ══════════════════════════════════════════════════════════════════

final class FsPlanModel
{
    /** Days per month used for daily gain and daily feed cost. */
    public const DPM = 30;

    /** A ton of mixed feed costs this much when nothing else is known; it only turns EGP into kg. */
    public const FEED_REF_PRICE = 8000;
    public const FEED_REF_KG    = 8.0;

    // ── JavaScript-compatible rounding ────────────────────────────

    /** Number.prototype.toFixed: exact decimal value, a tie goes away from zero. Returns a float. */
    public static function toFixed(float $x, int $d): float
    {
        if (! is_finite($x)) {
            return $x;
        }
        $neg   = $x < 0;
        $exact = sprintf('%.30F', abs($x));
        $half  = bcdiv('5', bcpow('10', (string) ($d + 1)), $d + 2);
        $r     = bcadd(bcadd($exact, $half, 40), '0', $d);

        return (float) ($neg ? '-' . $r : $r);
    }

    /** Math.round: halves go up (toward +infinity). Returns an int. */
    public static function round(float $x): int
    {
        return (int) floor($x + 0.5);
    }

    public static function clamp(float $v, float $a, float $b): float
    {
        return min($b, max($a, $v));
    }

    // ── Months ────────────────────────────────────────────────────

    /** The n month names 'YYYY-MM' from the start month. */
    public static function months(string $start, int $n): array
    {
        [$y, $m] = array_map('intval', explode('-', $start));
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = sprintf('%04d-%02d', $y, $m);
            if (++$m > 12) {
                $m = 1;
                $y++;
            }
        }

        return $out;
    }

    /** The month i months after 'YYYY-MM' (i may be negative). */
    public static function addYm(string $ym, int $i): string
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        $t = $y * 12 + ($m - 1) + $i;

        return sprintf('%04d-%02d', intdiv($t, 12), ($t % 12) + 1);
    }

    /** 'YYYY-MM-DD' plus n months; the day is kept, or cut to the last day of a shorter month. */
    public static function addMonthsIso(string $iso, int $n): string
    {
        [$y, $m, $d] = array_map('intval', explode('-', substr($iso, 0, 10)));
        $t  = $y * 12 + ($m - 1) + $n;
        $ny = intdiv($t, 12);
        $nm = ($t % 12) + 1;
        $dim = (int) date('t', mktime(0, 0, 0, $nm, 1, $ny));

        return sprintf('%04d-%02d-%02d', $ny, $nm, min($d, $dim));
    }

    /** Growth factor of a yearly rate g (%) over m months. */
    public static function growF(float $g, int $m): float
    {
        return pow(1 + $g / 100, $m / 12);
    }

    // ── Plan shape ────────────────────────────────────────────────

    public static function newPlanBase(): array
    {
        return [
            'v' => 1, 'start' => '2026-01', 'n' => 24, 'scen' => 'base', 'capacity' => 0, 'custDays' => 30, 'suppDays' => 0,
            'growth'    => ['sell' => 0, 'buy' => 0, 'feed' => 0],
            'feed'      => ['nid' => 2, 'items' => []],
            'scenarios' => [
                'low'  => ['sell' => -10, 'buy' => 5, 'feed' => 10, 'adg' => -8, 'mort' => 1],
                'base' => ['sell' => 0, 'buy' => 0, 'feed' => 0, 'adg' => 0, 'mort' => 0],
                'high' => ['sell' => 10, 'buy' => -3, 'feed' => -5, 'adg' => 5, 'mort' => -0.5],
            ],
            'types' => [], 'open' => [], 'basis' => [],
        ];
    }

    public static function isTonUnit($u): bool
    {
        return (bool) preg_match('/^(t|ton|tons|tonne|tonnes|mt)$/i', trim((string) $u));
    }

    /** The kg per head per day of the one default feed item that costs the given EGP per day. */
    public static function rationOf(float $egpPerDay): array
    {
        return ['f1' => self::toFixed($egpPerDay / self::FEED_REF_KG, 2)];
    }

    /** The two feeding phases of a type with no history. */
    public static function genericPhases(): array
    {
        return [
            ['m' => 3, 'adg' => 1.3, 'ration' => self::rationOf(60)],
            ['m' => 3, 'adg' => 1.0, 'ration' => self::rationOf(80)],
        ];
    }

    /** The cycle of a type: the months of its feeding phases. */
    public static function cycleOf(array $spec): int
    {
        $c = 0;
        foreach ($spec['phases'] ?? [] as $p) {
            $m = (float) ($p['m'] ?? 0);
            if ($m > 0) {
                $c += (int) $m;
            }
        }

        return $c;
    }

    /**
     * 📌 METHODOLOGY REFERENCE: CycleFitToPhases (#71)
     * The user typed a cycle of $D months: the phases keep their proportions, in whole months, each at least 1.
     * Returns the spec with its new `phases` (and `pbase`, kept from the first fitting).
     */
    public static function fitPhases(array $spec, $D): array
    {
        $D = (int) self::clamp((float) self::round((float) $D), 1, 36);
        if (empty($spec['pbase'])) {
            $spec['pbase'] = $spec['phases'] ?? [];
        }
        $ph = array_values(array_filter($spec['pbase'], fn ($p) => (float) ($p['m'] ?? 0) > 0));
        if (! $ph) {
            $spec['phases'] = [['m' => $D, 'adg' => 1.2, 'ration' => self::rationOf(70)]];

            return $spec;
        }
        if ($D < count($ph)) {
            $ph = array_slice($ph, 0, $D);
        }
        $S   = array_sum(array_map(fn ($p) => (float) $p['m'], $ph));
        $raw = array_map(fn ($p) => (float) $p['m'] * $D / $S, $ph);
        $fl  = array_map(fn ($v) => (int) max(1, floor($v)), $raw);
        $diff = $D - array_sum($fl);

        $order = [];
        foreach ($raw as $i => $v) {
            $order[] = [$v - floor($v), $i];
        }
        usort($order, fn ($a, $b) => $b[0] <=> $a[0]);   // stable: equal fractions keep the earlier phase first

        $k = 0;
        while ($diff > 0) {
            $fl[$order[$k % count($order)][1]]++;
            $diff--;
            $k++;
        }
        while ($diff < 0) {
            $j = array_search(max($fl), $fl, true);
            if ($fl[$j] <= 1) {
                break;
            }
            $fl[$j]--;
            $diff++;
        }
        $spec['phases'] = array_map(fn ($p, $i) => array_merge($p, ['m' => $fl[$i]]), $ph, array_keys($ph));

        return $spec;
    }

    // ── Keeping the plan complete ─────────────────────────────────

    /**
     * Feed items of the plan, and the conversion of an older plan that had a feed cost per day.
     * V8: planFeedEnsure.
     */
    private static function feedEnsure(array $P): array
    {
        if (! isset($P['feed']) || ! is_array($P['feed']) || ! isset($P['feed']['items']) || ! is_array($P['feed']['items'])) {
            $P['feed'] = ['nid' => 2, 'items' => []];
        }
        $P['types'] = $P['types'] ?? [];

        if (! $P['feed']['items'] && empty($P['feed']['cleared'])) {
            $g      = (float) ($P['growth']['feed'] ?? 0);
            $prices = [];
            foreach (self::months($P['start'], (int) $P['n']) as $i => $ym) {
                $prices[$ym] = self::round(self::FEED_REF_PRICE * self::growF($g, $i) / 10) * 10;
            }
            $P['feed']['items'][] = [
                'id' => 'f1', 'name' => 'Mixed feed', 'uom' => 'ton', 'rUom' => 'kg', 'conv' => 1000,
                'openQty' => 0, 'openValue' => 0, 'cover' => 15, 'moq' => 0, 'prices' => $prices,
            ];
        }

        foreach ($P['feed']['items'] as &$it) {
            if (empty($it['uom'])) {
                $it['uom']  = 'ton';
                $it['rUom'] = 'kg';
                $it['conv'] = 1000;
            } else {
                if (! isset($it['rUom']) || $it['rUom'] === '') {
                    $it['rUom'] = self::isTonUnit($it['uom']) ? 'kg' : $it['uom'];
                }
                if (! ((float) ($it['conv'] ?? 0) > 0)) {
                    $it['conv'] = self::isTonUnit($it['uom']) ? 1000 : 1;
                }
            }
        }
        unset($it);

        foreach ($P['types'] as &$t) {
            foreach (['phases', 'pbase'] as $key) {
                if (empty($t[$key]) || ! is_array($t[$key])) {
                    continue;
                }
                foreach ($t[$key] as &$p) {
                    if (isset($p['feed'])) {
                        if (empty($p['ration']) || ! is_array($p['ration'])) {
                            $p['ration'] = self::rationOf((float) $p['feed']);
                        }
                        unset($p['feed']);
                    }
                    if (! isset($p['ration']) || ! is_array($p['ration'])) {
                        $p['ration'] = [];
                    }
                }
                unset($p);
            }
        }
        unset($t);

        return $P;
    }

    /**
     * Makes the plan complete for its months: every month has a head and a price cell, every
     * feed item a price, every active type an opening row. Calling it twice changes nothing.
     * V8: planFillMonths.
     */
    public static function fill(array $P): array
    {
        $P  = self::feedEnsure($P);
        $ms = self::months($P['start'], (int) $P['n']);
        $px = new FsPriceService();

        foreach ($P['types'] as &$t) {
            $t['buys']  = is_array($t['buys'] ?? null) ? $t['buys'] : [];
            $t['buys']['head'] = is_array($t['buys']['head'] ?? null) ? $t['buys']['head'] : [];
            $t['buys']['w']    = is_array($t['buys']['w'] ?? null) ? $t['buys']['w'] : [];
            $t['buys']['ppk']  = is_array($t['buys']['ppk'] ?? null) ? $t['buys']['ppk'] : [];
            $t['sells'] = is_array($t['sells'] ?? null) ? $t['sells'] : [];
            $t['sells']['ppk'] = is_array($t['sells']['ppk'] ?? null) ? $t['sells']['ppk'] : [];

            if (empty($t['_pm'])) {   // an older type with one price: it becomes the first year's prices
                $t['_pm'] = 1;
                if ((float) ($t['buyPpk'] ?? 0) > 0 && ! $t['buys']['ppk']) {
                    foreach (array_slice($ms, 0, 12) as $ym) {
                        $t['buys']['ppk'][$ym] = (float) $t['buyPpk'];
                    }
                }
                if ((float) ($t['sellPpk'] ?? 0) > 0 && ! $t['sells']['ppk']) {
                    foreach (array_slice($ms, 0, 12) as $ym) {
                        $t['sells']['ppk'][$ym] = (float) $t['sellPpk'];
                    }
                }
            }
            $t['buyPpk']  = $px->series($t['buys']['ppk'], $P['start'], 1, 0)[0];
            $t['sellPpk'] = $px->series($t['sells']['ppk'], $P['start'], 1, 0)[0];
        }
        unset($t);

        foreach ($P['feed']['items'] as &$it) {
            $prices = is_array($it['prices'] ?? null) ? $it['prices'] : [];
            $last   = null;
            foreach ($ms as $ym) {
                $v = $prices[$ym] ?? null;
                if ($v === null || $v === '') {
                    if ($last !== null) {
                        $prices[$ym] = $last;
                    }
                } else {
                    $last = (float) $v;
                }
            }
            $first = null;
            foreach ($ms as $ym) {
                if (isset($prices[$ym]) && $prices[$ym] !== '') {
                    $first = $prices[$ym];
                    break;
                }
            }
            if ($first !== null) {
                foreach ($ms as $ym) {
                    if (! isset($prices[$ym]) || $prices[$ym] === '') {
                        $prices[$ym] = $first;
                    }
                }
            }
            $it['prices'] = $prices;
        }
        unset($it);

        $P['open'] = is_array($P['open'] ?? null) ? array_values($P['open']) : [];
        foreach ($P['types'] as $t) {
            if (empty($t['active'])) {
                continue;
            }
            $has = false;
            foreach ($P['open'] as $o) {
                if (($o['type'] ?? null) === $t['name']) {
                    $has = true;
                    break;
                }
            }
            if (! $has) {
                $P['open'][] = ['type' => $t['name'], 'head' => 0, 'w' => $t['w0'] ?? 0, 'fed' => 0, 'cost' => 0];
            }
        }

        foreach ($P['types'] as &$t) {
            foreach ($ms as $ym) {
                if (! array_key_exists($ym, $t['buys']['head'])) {
                    $t['buys']['head'][$ym] = ! empty($t['bh']) ? $t['bh'] : 0;
                }
            }
        }
        unset($t);

        return $P;
    }
}
