<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  ApOverviewService — the Overview page of Analysis & Planning
//
//  📌 METHODOLOGY REFERENCE: ApOverviewComparison (#57)
//  Money is summed with bcmath. Physical measures (kg, days) are floats.
// ══════════════════════════════════════════════════════════════════

class ApOverviewService
{
    public const PRESETS = ['l12', 'ytd', 'ly', 'all'];
    public const CMP_MODES = ['ly', 'prev', 'custom'];

    private const DUR = ['1 to 3 months', '4 to 6 months', '7 to 9 months', '10 to 12 months', 'Over 12 months', 'Unknown'];
    private const SCALE = 6;

    public function __construct(private ApDataStore $store) {}

    // ── Period ───────────────────────────────────────────────────────

    /** First and last sale date of the company, or [null, null]. */
    public function dataRange(int $companyId): array
    {
        $r = DB::table('ap_sales')->where('company_id', $companyId)->selectRaw('min(sale_date) a, max(sale_date) b')->first();
        return [$r?->a ? substr((string) $r->a, 0, 10) : null, $r?->b ? substr((string) $r->b, 0, 10) : null];
    }

    /**
     * Turns what the page sent into a full period + comparison.
     * input: preset | from,to  ·  cmp_mode (ly|prev|custom) · cmp_from,cmp_to
     */
    public function resolvePeriod(int $companyId, array $input): array
    {
        [$dataFrom, $asOf] = $this->dataRange($companyId);
        $end = $asOf ? CarbonImmutable::parse($asOf) : CarbonImmutable::parse('2025-12-31');

        $preset = $input['preset'] ?? null;
        if ($preset !== null && ! in_array($preset, self::PRESETS, true)) {
            $preset = null;
        }

        if ($preset === null && ! empty($input['from']) && ! empty($input['to'])) {
            $from = $this->date($input['from']);
            $to   = $this->date($input['to']);
        } else {
            $preset ??= 'ytd';
            $monthEnd = $end->endOfMonth();
            [$from, $to] = match ($preset) {
                'l12'   => [$monthEnd->startOfMonth()->subMonthsNoOverflow(11), $monthEnd],
                'ly'    => [$end->setDate($end->year - 1, 1, 1), $end->setDate($end->year - 1, 12, 31)],
                'all'   => [CarbonImmutable::parse($dataFrom ?? $end->format('Y-m-d'))->startOfMonth(), $monthEnd],
                default => [$end->setDate($end->year, 1, 1), $monthEnd],
            };
        }
        if ($from->greaterThan($to)) {
            throw ValidationException::withMessages(['from' => 'The start date is after the end date.']);
        }

        $mode = in_array($input['cmp_mode'] ?? 'ly', self::CMP_MODES, true) ? ($input['cmp_mode'] ?? 'ly') : 'ly';
        if ($mode === 'custom' && ! empty($input['cmp_from']) && ! empty($input['cmp_to'])) {
            $cf = $this->date($input['cmp_from']);
            $ct = $this->date($input['cmp_to']);
            if ($cf->greaterThan($ct)) {
                throw ValidationException::withMessages(['cmp_from' => 'The comparison start date is after its end date.']);
            }
        } elseif ($mode === 'prev') {
            $n  = $this->monthCount($from, $to);
            $ct = $from->subDay();
            $cf = $from->subMonthsNoOverflow($n);
        } else {
            $mode = $mode === 'custom' ? 'ly' : $mode;
            $cf = $from->subMonthsNoOverflow(12);
            $ct = $to->subMonthsNoOverflow(12);
        }

        return [
            'preset' => $preset, 'from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'),
            'cmp_mode' => $mode, 'cmp_from' => $cf->format('Y-m-d'), 'cmp_to' => $ct->format('Y-m-d'),
            'data_from' => $dataFrom, 'as_of' => $asOf,
        ];
    }

    // ── Overview ─────────────────────────────────────────────────────

    public function overview(int $companyId, array $period): array
    {
        $S = $this->rows($companyId, $period['from'], $period['to']);
        $B = $this->rows($companyId, $period['cmp_from'], $period['cmp_to']);

        $out = ['period' => $period, 'has_sales' => count($S) > 0, 'tiles' => null, 'charts' => null, 'insights' => []];
        if (! $S) {
            return $out;
        }

        $k1 = $this->measures($S);
        $k0 = $this->measures($B);
        $byCustomer = $this->groups($S, fn ($r) => $r['cust'], 'sp');
        $top = $byCustomer[0] ?? null;
        $topShare = $top ? $this->pct($top['v'], $k1['sales']) : null;

        $out['tiles'] = [
            'sales'  => $this->tile($k1['sales'], $k0['sales']),
            'head'   => $this->tile($k1['head'], $k0['head']),
            'avgw'   => $this->tile($k1['avgw'], $k0['avgw']),
            'price'  => $this->tile($k1['price'], $k0['price']),
            'mph'    => $this->tile($k1['mph'], $k0['mph']),
            'gm'     => ['value' => $this->f($k1['gm']), 'points' => ($k1['gm'] !== null && $k0['gm'] !== null) ? round($k1['gm'] - $k0['gm'], 1) : null],
            'adg'    => $this->tile($k1['adg'], $k0['adg']),
            'top_customer' => ['share' => $topShare === null ? null : round($topShare, 1), 'name' => $top['k'] ?? null],
        ];
        $out['charts'] = $this->charts($S, $period, $byCustomer);
        $out['insights'] = $this->insights($S, $B, $k1, $k0, $byCustomer, $period['cmp_from'], $period['cmp_to'], $this->store->salesChecks($companyId));

        return $out;
    }

    // ── Measures ─────────────────────────────────────────────────────

    /** @param array<int,array> $rows */
    public function measures(array $rows): array
    {
        $n = count($rows);
        $sp = $this->sum($rows, 'sp');
        $sw = array_sum(array_column($rows, 'sw'));
        $mg = $this->sum($rows, 'mg');

        $gain = 0.0;
        $days = 0;
        foreach ($rows as $r) {
            if ($r['adg'] !== null) {
                $gain += $r['gain'];
                $days += $r['dd'];
            }
        }

        return [
            'sales' => (float) $sp,
            'head'  => $n,
            'avgw'  => $n ? $sw / $n : null,
            'price' => ($sw > 0) ? (float) bcdiv($sp, sprintf('%.4F', $sw), self::SCALE) : null,
            'mph'   => $n ? (float) bcdiv($mg, (string) $n, self::SCALE) : null,
            'gm'    => bccomp($sp, '0', 4) !== 0 ? (float) bcmul(bcdiv($mg, $sp, 8), '100', self::SCALE) : null,
            'adg'   => $days > 0 ? $gain / $days : null,
        ];
    }

    /** Loads sold head of a period (or all of them when no dates are given), with derived fields. Also used by the reports. */
    public function rows(int $companyId, ?string $from = null, ?string $to = null): array
    {
        $out = [];
        $q = DB::table('ap_sales')->where('company_id', $companyId)->orderBy('sale_date')->orderBy('id');
        if ($from !== null && $to !== null) {
            $q->whereBetween('sale_date', [$from, $to]);
        }
        foreach ($q->cursor() as $r) {
            $sd = substr((string) $r->sale_date, 0, 10);
            $pd = $r->purchase_date ? substr((string) $r->purchase_date, 0, 10) : null;
            $sw = $r->sale_weight_kg !== null ? (float) $r->sale_weight_kg : 0.0;
            $pw = $r->purchase_weight_kg !== null ? (float) $r->purchase_weight_kg : null;

            $dd = ($r->days_fed !== null && (int) $r->days_fed > 0) ? (int) $r->days_fed
                : ($pd ? (int) round((strtotime($sd . ' UTC') - strtotime($pd . ' UTC')) / 86400) : null);
            $gain = ($pw !== null && $r->sale_weight_kg !== null) ? $sw - $pw : null;

            $sp   = $this->m($r->sale_price);
            $cost = bcadd(bcadd($this->m($r->purchase_price), $this->m($r->medicine_cost), 4), $this->m($r->feed_cost), 4);
            $mo   = $dd !== null ? $dd / 30.4 : null;

            $out[] = [
                'sd' => $sd, 'ym' => substr($sd, 0, 7), 'y' => substr($sd, 0, 4), 'date' => $sd,
                'pd' => $pd, 'pym' => $pd ? substr($pd, 0, 7) : null, 'py' => $pd ? substr($pd, 0, 4) : '',
                'head' => $r->head_no,
                'med' => $this->m($r->medicine_cost), 'feed' => $this->m($r->feed_cost), 'cost' => $cost,
                'wb' => $r->sale_weight_kg === null ? 'Unknown' : ($sw < 350 ? 'Under 350 kg' : ($sw < 450 ? '350 to 450 kg' : ($sw < 550 ? '450 to 550 kg' : 'Over 550 kg'))),
                'cust' => trim((string) $r->customer) !== '' ? trim((string) $r->customer) : '(no name)',
                'type' => (string) $r->cattle_type,
                'sp' => $sp, 'pp' => $this->m($r->purchase_price), 'mg' => bcsub($sp, $cost, 4),
                'sw' => $sw, 'pw' => $pw, 'gain' => $gain, 'dd' => $dd,
                'adg' => ($gain !== null && $dd !== null && $dd > 0) ? $gain / $dd : null,
                'dur' => $mo === null ? self::DUR[5] : ($mo <= 3 ? self::DUR[0] : ($mo <= 6 ? self::DUR[1] : ($mo <= 9 ? self::DUR[2] : ($mo <= 12 ? self::DUR[3] : self::DUR[4])))),
            ];
        }
        return $out;
    }

    // ── Charts ───────────────────────────────────────────────────────

    private function charts(array $S, array $period, array $byCustomer): array
    {
        $months = $this->months($period['from'], $period['to']);
        $byMonth = [];
        foreach ($S as $r) {
            $byMonth[$r['ym']][] = $r;
        }

        // 1. stacked sales by month and cattle type (EGP million): top 5 types + "Other types"
        $typeTotals = $this->groups($S, fn ($r) => $r['type'], 'sp');
        $keep = array_slice(array_column($typeTotals, 'k'), 0, 5);
        $series = [];
        foreach ($keep as $t) {
            $series[] = ['name' => $t, 'v' => array_map(fn ($m) => $this->millions(array_filter($byMonth[$m] ?? [], fn ($r) => $r['type'] === $t)), $months)];
        }
        if (count($typeTotals) > 5) {
            $series[] = ['name' => null, 'other' => true, 'v' => array_map(fn ($m) => $this->millions(array_filter($byMonth[$m] ?? [], fn ($r) => ! in_array($r['type'], $keep, true))), $months)];
        }

        // 2. sale vs purchase price per kg, by month
        $sale = [];
        $buy  = [];
        foreach ($months as $m) {
            $rs = $byMonth[$m] ?? [];
            $sw = array_sum(array_column($rs, 'sw'));
            $sale[] = ($rs && $sw > 0) ? round((float) bcdiv($this->sum($rs, 'sp'), sprintf('%.4F', $sw), self::SCALE), 2) : null;
            $with = array_filter($rs, fn ($r) => $r['pw'] !== null && bccomp($r['pp'], '0', 4) > 0);
            $pw = array_sum(array_column($with, 'pw'));
            $buy[] = ($with && $pw > 0) ? round((float) bcdiv($this->sum($with, 'pp'), sprintf('%.4F', $pw), self::SCALE), 2) : null;
        }

        // 3. customers: top 7 + Other
        $cust = array_map(fn ($g) => ['name' => $g['k'], 'value' => round((float) $g['v'] / 1e6, 4)], $byCustomer);
        if (count($cust) > 8) {
            $rest = array_slice($cust, 7);
            $cust = array_slice($cust, 0, 7);
            $cust[] = ['name' => null, 'other' => true, 'value' => round(array_sum(array_column($rest, 'value')), 4)];
        }

        // 4. margin per head by type (>= 5 head), best first, top 10
        $types = [];
        foreach ($this->groups($S, fn ($r) => $r['type'], 'mg') as $g) {
            if (count($g['rows']) >= 5) {
                $types[] = ['name' => $g['k'], 'head' => count($g['rows']), 'value' => round((float) bcdiv($g['v'], (string) count($g['rows']), self::SCALE), 2)];
            }
        }
        usort($types, fn ($a, $b) => $b['value'] <=> $a['value']);

        return [
            'months' => $months,
            'stack'  => $series,
            'price'  => ['sale' => $sale, 'purchase' => $buy],
            'customers' => $cust,
            'types'  => array_slice($types, 0, 10),
        ];
    }

    // ── Attention list ───────────────────────────────────────────────

    private function insights(array $S, array $B, array $k1, array $k0, array $byCustomer, string $cmpFrom, string $cmpTo, array $checks): array
    {
        $out = [];
        $add = function (string $cls, string $code, array $p = [], ?string $open = null, ?string $goto = null) use (&$out) {
            $out[] = ['cls' => $cls, 'code' => $code, 'p' => $p, 'open' => $open, 'goto' => $goto];
        };
        $tot = (string) $k1['sales'];
        $top = $byCustomer[0] ?? null;

        if ($top) {
            $sh = $this->pct($top['v'], $tot);
            if ($sh >= 40) {
                $add('attn', 'customer_concentrated', ['name' => $top['k'], 'share' => round($sh, 0)], 's7');
            } else {
                $top3 = array_sum(array_map(fn ($g) => (float) $g['v'], array_slice($byCustomer, 0, 3)));
                $add('done', 'customer_spread', ['name' => $top['k'], 'share' => round($sh, 0), 'top3' => round($this->pct((string) $top3, $tot), 0)], 's7');
            }
        }

        if ($B) {
            $g1 = $k1['gm'];
            $g0 = $k0['gm'];
            if ($g1 !== null && $g0 !== null) {
                $d = round($g1 - $g0, 6);   // rounded so a drop of exactly 2 points is not lost to float noise
                $code = $d <= -2 ? 'gm_fell' : ($d >= 0 ? 'gm_up' : 'gm_stable');
                $add($d <= -2 ? 'attn' : 'done', $code, ['points' => round(abs($d), 1), 'now' => round($g1, 1), 'before' => round($g0, 1), 'cmp_from' => $cmpFrom, 'cmp_to' => $cmpTo], 's2');
            }
            $a1 = $k1['adg'];
            $a0 = $k0['adg'];
            if ($a1 !== null && $a0) {
                $dd = round(($a1 / $a0 - 1) * 100, 6);
                $add($dd <= -10 ? 'attn' : 'done', $dd <= -10 ? 'adg_dropped' : 'adg_steady', ['pct' => round(abs($dd), 0), 'now' => round($a1, 2), 'before' => round($a0, 2)], 's6');
            }

            $now = array_flip(array_column($S, 'cust'));
            $lost = array_filter($this->groups($B, fn ($r) => $r['cust'], 'sp'), fn ($g) => ! isset($now[$g['k']]));
            $lostSum = '0';
            foreach ($lost as $g) {
                $lostSum = bcadd($lostSum, $g['v'], 4);
            }
            $bTot = $this->sum($B, 'sp');
            if ($lost && bccomp($bTot, '0', 4) > 0 && bccomp(bcdiv($lostSum, $bTot, 6), '0.05', 6) >= 0) {
                $add('attn', 'customers_lost', ['count' => count($lost), 'sales' => round((float) $lostSum, 0), 'pct' => round($this->pct($lostSum, $bTot), 0), 'cmp_from' => $cmpFrom, 'cmp_to' => $cmpTo], 's7');
            }
        }

        $neg = [];
        foreach ($this->groups($S, fn ($r) => $r['type'], 'sp') as $g) {
            if (count($g['rows']) >= 10) {
                $mph = (float) bcdiv($this->sum($g['rows'], 'mg'), (string) count($g['rows']), self::SCALE);
                if ($mph < 0) {
                    $neg[] = ['name' => $g['k'], 'mph' => round($mph, 0)];
                }
            }
        }
        if ($neg) {
            $add('attn', 'types_losing', ['count' => count($neg), 'types' => $neg], 's5');
        }

        $best = null;
        foreach ($this->groups($S, fn ($r) => $r['dur'], 'sp') as $g) {
            if (count($g['rows']) >= 20 && $g['k'] !== self::DUR[5]) {
                $mph = (float) bcdiv($this->sum($g['rows'], 'mg'), (string) count($g['rows']), self::SCALE);
                if ($best === null || $mph > $best['mph']) {
                    $best = ['name' => $g['k'], 'mph' => round($mph, 0), 'head' => count($g['rows'])];
                }
            }
        }
        if ($best) {
            $add('done', 'best_duration', $best, 's6');
        }

        $bad = count(array_filter($checks, fn ($c) => $c['n'] > 0));
        if ($bad) {
            $add('attn', 'checks_bad', ['count' => $bad], null, 'checks');
        }

        return $out;
    }

    // ── Small helpers ────────────────────────────────────────────────

    private function tile($now, $before): array
    {
        return [
            'value'  => is_int($now) ? $now : $this->f($now),
            'change' => ($now !== null && $before) ? round(($now / $before - 1) * 100, 1) : null,
        ];
    }

    private function f($v): ?float
    {
        return $v === null ? null : round((float) $v, 4);
    }

    /** Money text with a safe scale, never a float. */
    private function m($v): string
    {
        return $v === null || $v === '' ? '0.0000' : bcadd((string) $v, '0', 4);
    }

    private function sum(array $rows, string $key): string
    {
        $t = '0';
        foreach ($rows as $r) {
            $t = bcadd($t, $r[$key], 4);
        }
        return $t;
    }

    private function millions(array $rows): float
    {
        return round((float) bcdiv($this->sum($rows, 'sp'), '1000000', 6), 4);
    }

    private function pct(string|float $a, string|float $b): ?float
    {
        $b = (string) $b;
        return bccomp($b, '0', 4) === 0 ? null : (float) bcmul(bcdiv(sprintf('%.4F', (float) $a), sprintf('%.4F', (float) $b), 8), '100', 6);
    }

    /**
     * Groups rows by key, value = sum of $by (money string), biggest first.
     * @return array<int,array{k:string,rows:array,v:string}>
     */
    private function groups(array $rows, callable $keyFn, string $by): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $keyFn($r)][] = $r;
        }
        $out = [];
        foreach ($map as $k => $rs) {
            $out[] = ['k' => (string) $k, 'rows' => $rs, 'v' => $this->sum($rs, $by)];
        }
        usort($out, fn ($a, $b) => bccomp($b['v'], $a['v'], 4));
        return $out;
    }

    private function date(string $s): CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) || ! checkdate((int) substr($s, 5, 2), (int) substr($s, 8, 2), (int) substr($s, 0, 4))) {
            throw ValidationException::withMessages(['from' => 'Dates must look like 2025-01-31.']);
        }
        return CarbonImmutable::parse($s);
    }

    private function monthCount(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return ($to->year - $from->year) * 12 + ($to->month - $from->month) + 1;
    }

    /** @return string[] YYYY-MM from the month of $from to the month of $to */
    private function months(string $from, string $to): array
    {
        $out = [];
        $c = CarbonImmutable::parse($from)->startOfMonth();
        $end = CarbonImmutable::parse($to)->startOfMonth();
        while ($c <= $end && count($out) < 600) {
            $out[] = $c->format('Y-m');
            $c = $c->addMonth();
        }
        return $out;
    }
}
