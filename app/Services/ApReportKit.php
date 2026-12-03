<?php

namespace App\Services;

use Carbon\CarbonImmutable;

// ══════════════════════════════════════════════════════════════════
//  ApReportKit — the shared tools of the 22 analytical reports
//
//  Money is summed with bcmath (strings, 4 decimals); divisions go
//  through bcdiv at 8 decimals and come out as floats only at the end.
//  Physical measures (kg, days) are plain numbers.
//
//  Every text the user reads is chosen here with t(english, arabic), so
//  a report is built in ONE language (the page asks again when the
//  language changes).
//
//  📌 METHODOLOGY REFERENCE: ApAnalyticalReports (#58)
// ══════════════════════════════════════════════════════════════════

class ApReportKit
{
    public const DUR_ORDER = ['1 to 3 months', '4 to 6 months', '7 to 9 months', '10 to 12 months', 'Over 12 months', 'Unknown'];
    public const WB_ORDER  = ['Under 350 kg', '350 to 450 kg', '450 to 550 kg', 'Over 550 kg'];
    public const ETYPES    = ['COGS', 'Marketing', 'Sales', 'General'];

    private const MON_EN = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    private const MON_AR = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    public function __construct(public string $lang = 'en') {}

    public function ar(): bool
    {
        return $this->lang === 'ar';
    }

    public function t(string $en, string $ar): string
    {
        return $this->ar() ? $ar : $en;
    }

    // ── Text formatting (tiles and notes) ────────────────────────────

    public function fmt($v, int $d = 0): string
    {
        if ($v === null || (is_float($v) && ! is_finite($v))) {
            return 'n/a';
        }
        $s = number_format((float) $v, $d, '.', ',');
        return $this->ar() ? strtr($s, ['0' => '٠', '1' => '١', '2' => '٢', '3' => '٣', '4' => '٤', '5' => '٥', '6' => '٦', '7' => '٧', '8' => '٨', '9' => '٩', '.' => '٫', ',' => '٬']) : $s;
    }

    public function fmtM($v): string
    {
        if ($v === null) {
            return 'n/a';
        }
        return abs((float) $v) < 1e6 ? $this->fmt($v) : $this->fmt((float) $v / 1e6, 2) . $this->t(' m', ' مليون');
    }

    public function sgn($v, int $d = 1): string
    {
        return $v === null ? '' : (($v > 0 ? '+' : '') . $this->fmt($v, $d));
    }

    public function sgnP($v, int $d = 1): string
    {
        return $v === null ? '' : $this->sgn($v, $d) . '%';
    }

    // ── Math (money as bcmath strings) ───────────────────────────────

    public function num($v): string
    {
        return sprintf('%.8F', (float) $v);
    }

    /** Sum of a money key over rows, exact, as a 4-decimal string. */
    public function sum(array $rows, string $key): string
    {
        $t = '0';
        foreach ($rows as $r) {
            $t = bcadd($t, (string) ($r[$key] ?? '0'), 4);
        }
        return $t;
    }

    /** Sum of a physical (float) key. */
    public function fsum(array $rows, string $key): float
    {
        $t = 0.0;
        foreach ($rows as $r) {
            $t += (float) ($r[$key] ?? 0);
        }
        return $t;
    }

    public function div($a, $b): ?float
    {
        if ($a === null || $b === null || bccomp($this->num($b), '0', 8) === 0) {
            return null;
        }
        return (float) bcdiv($this->num($a), $this->num($b), 8);
    }

    public function pct($a, $b): ?float
    {
        $d = $this->div($a, $b);
        return $d === null ? null : $d * 100;
    }

    /** Percentage change a vs b; null when b is zero. */
    public function chg($a, $b): ?float
    {
        if ($a === null || $b === null || bccomp($this->num($b), '0', 8) === 0) {
            return null;
        }
        return ((float) bcdiv($this->num($a), $this->num($b), 8) - 1) * 100;
    }

    public function mean(array $v): ?float
    {
        $v = array_values(array_filter($v, fn ($x) => $x !== null));
        return $v ? array_sum($v) / count($v) : null;
    }

    public function pctile(array $v, float $p): ?float
    {
        if (! $v) {
            return null;
        }
        sort($v);
        $i = (count($v) - 1) * $p;
        $lo = (int) floor($i);
        $hi = (int) ceil($i);
        return $v[$lo] + ($v[$hi] - $v[$lo]) * ($i - $lo);
    }

    // ── Grouping ─────────────────────────────────────────────────────

    /**
     * @param callable $valueFn rows -> number (default: sum of 'sp')
     * @return array<int,array{k:string,rows:array,v:float}> biggest first
     */
    public function groups(array $rows, callable $keyFn, ?callable $valueFn = null): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $keyFn($r)][] = $r;
        }
        $out = [];
        foreach ($map as $k => $rs) {
            $out[] = ['k' => (string) $k, 'rows' => $rs, 'v' => (float) ($valueFn ? $valueFn($rs) : $this->sum($rs, 'sp'))];
        }
        usort($out, fn ($a, $b) => $b['v'] <=> $a['v']);
        return $out;
    }

    public function groupBy(array $rows, callable $keyFn): array
    {
        $map = [];
        foreach ($rows as $r) {
            $map[(string) $keyFn($r)][] = $r;
        }
        return $map;
    }

    /** Top n-1 items plus an "Other" row. Items: [{name,value}] biggest first. */
    public function withOther(array $items, int $n, ?string $label = null): array
    {
        if (count($items) <= $n) {
            return $items;
        }
        $top = array_slice($items, 0, $n - 1);
        $rest = array_slice($items, $n - 1);
        $top[] = ['name' => $label ?? $this->t('Other', 'أخرى'), 'value' => array_sum(array_column($rest, 'value')), 'other' => true];
        return $top;
    }

    // ── Time ─────────────────────────────────────────────────────────

    public function periodKey(string $iso, string $gran): string
    {
        $y = substr($iso, 0, 4);
        $m = (int) substr($iso, 5, 2);
        return match ($gran) {
            'year' => $y,
            'quarter' => $y . ' Q' . (intdiv($m - 1, 3) + 1),
            default => substr($iso, 0, 7),
        };
    }

    public function monthLabel(string $ym): string
    {
        $m = (int) substr($ym, 5, 2) - 1;
        return ($this->ar() ? self::MON_AR[$m] : self::MON_EN[$m]) . ' ' . substr($ym, 2, 2);
    }

    public function monthName(int $i): string
    {
        return $this->ar() ? self::MON_AR[$i] : self::MON_EN[$i];
    }

    public function periodLabel(string $key, string $gran): string
    {
        return $gran === 'month' ? $this->monthLabel($key) : $key;
    }

    /** @return string[] YYYY-MM from..to */
    public function monthsBetween(string $from, string $to): array
    {
        $out = [];
        $c = CarbonImmutable::parse($from)->startOfMonth();
        $e = CarbonImmutable::parse($to)->startOfMonth();
        while ($c <= $e && count($out) < 600) {
            $out[] = $c->format('Y-m');
            $c = $c->addMonth();
        }
        return $out;
    }

    public function periodsBetween(string $from, string $to, string $gran): array
    {
        $out = [];
        foreach ($this->monthsBetween($from, $to) as $ym) {
            $k = $this->periodKey($ym . '-01', $gran);
            if (! $out || end($out) !== $k) {
                $out[] = $k;
            }
        }
        return $out;
    }

    /**
     * One value per period.
     * @return array{ps:string[],g:array,labels:string[],v:array}
     */
    public function series(array $rows, string $from, string $to, string $gran, callable $getter, bool $blankNull = false): array
    {
        $ps = $this->periodsBetween($from, $to, $gran);
        $g = $this->groupBy($rows, fn ($r) => $this->periodKey($r['date'], $gran));
        $v = [];
        foreach ($ps as $p) {
            $v[] = isset($g[$p]) ? $getter($g[$p]) : ($blankNull ? null : 0);
        }
        return ['ps' => $ps, 'g' => $g, 'labels' => array_map(fn ($p) => $this->periodLabel($p, $gran), $ps), 'v' => $v];
    }

    public function growth(array $vals, int $lag): array
    {
        $out = [];
        foreach ($vals as $i => $v) {
            $out[] = ($i >= $lag && ! empty($vals[$i - $lag]) && $v !== null) ? ($v / $vals[$i - $lag] - 1) * 100 : null;
        }
        return $out;
    }

    public function yoyLag(string $gran): int
    {
        return $gran === 'month' ? 12 : ($gran === 'quarter' ? 4 : 1);
    }

    public function gname(string $g): string
    {
        return $g === 'month' ? $this->t('month', 'شهر') : ($g === 'quarter' ? $this->t('quarter', 'ربع سنة') : $this->t('year', 'سنة'));
    }

    public function dayDiff(string $a, string $b): int
    {
        return (int) round((strtotime($a . ' UTC') - strtotime($b . ' UTC')) / 86400);
    }

    // ── Sales measures (SM of the prototype) ─────────────────────────

    /** Label, unit, scale, whether it is a ratio, whether it is a percentage. */
    public function metricInfo(string $k): array
    {
        return match ($k) {
            'sales' => ['l' => $this->t('Sales (EGP)', 'المبيعات (جنيه)'), 'u' => $this->t('EGP m', 'مليون جنيه'), 'sc' => 1e6, 'ratio' => false, 'pct' => false],
            'head'  => ['l' => $this->t('Head sold', 'رؤوس مباعة'), 'u' => $this->t('head', 'رأس'), 'sc' => 1, 'ratio' => false, 'pct' => false],
            'kg'    => ['l' => $this->t('Weight sold (kg)', 'الوزن المباع (كجم)'), 'u' => $this->t('tonnes', 'طن'), 'sc' => 1000, 'ratio' => false, 'pct' => false],
            'price' => ['l' => $this->t('Sale price per kg (EGP)', 'سعر البيع للكيلو (جنيه)'), 'u' => $this->t('EGP per kg', 'جنيه للكيلو'), 'sc' => 1, 'ratio' => true, 'pct' => false],
            'gp'    => ['l' => $this->t('Gross profit (EGP)', 'إجمالي الربح (جنيه)'), 'u' => $this->t('EGP m', 'مليون جنيه'), 'sc' => 1e6, 'ratio' => false, 'pct' => false],
            'gm'    => ['l' => $this->t('Gross margin %', 'هامش الربح الإجمالي %'), 'u' => $this->t('% of sales', '% من المبيعات'), 'sc' => 1, 'ratio' => true, 'pct' => true],
            'mph'   => ['l' => $this->t('Margin per head (EGP)', 'الهامش للرأس (جنيه)'), 'u' => $this->t('EGP per head', 'جنيه للرأس'), 'sc' => 1, 'ratio' => true, 'pct' => false],
            default => ['l' => $this->t('Daily gain (kg per day)', 'الزيادة اليومية (كجم/يوم)'), 'u' => $this->t('kg per day', 'كجم يومياً'), 'sc' => 1, 'ratio' => true, 'pct' => false],
        };
    }

    public function metric(string $k, array $rows): ?float
    {
        $n = count($rows);
        return match ($k) {
            'sales' => (float) $this->sum($rows, 'sp'),
            'head'  => (float) $n,
            'kg'    => $this->fsum($rows, 'sw'),
            'price' => $this->div($this->sum($rows, 'sp'), $this->fsum($rows, 'sw')),
            'gp'    => (float) $this->sum($rows, 'mg'),
            'gm'    => $this->pct($this->sum($rows, 'mg'), $this->sum($rows, 'sp')),
            'mph'   => $n ? $this->div($this->sum($rows, 'mg'), $n) : null,
            default => (function () use ($rows) {
                $g = 0.0;
                $d = 0;
                foreach ($rows as $r) {
                    if ($r['adg'] !== null) {
                        $g += $r['gain'];
                        $d += $r['dd'];
                    }
                }
                return $d > 0 ? $g / $d : null;
            })(),
        };
    }

    public const METRICS = ['sales', 'head', 'kg', 'price', 'gp', 'gm', 'mph', 'adg'];

    /** Text of a metric value as the prototype's m.f(). */
    public function metricText(string $k, ?float $v): string
    {
        return match ($k) {
            'price', 'adg' => $this->fmt($v, 2),
            'gm' => $v === null ? 'n/a' : $this->fmt($v, 1) . '%',
            default => $this->fmt($v, 0),
        };
    }

    /** Group dimensions of the sales reports. */
    public function dim(string $k): array
    {
        return match ($k) {
            'cust' => [$this->t('Customer', 'العميل'), fn ($r) => $r['cust']],
            'dur'  => [$this->t('Feeding duration', 'مدة التسمين'), fn ($r) => $r['dur']],
            'wb'   => [$this->t('Sale weight band', 'شريحة وزن البيع'), fn ($r) => $r['wb']],
            'y'    => [$this->t('Year', 'السنة'), fn ($r) => $r['y']],
            'py'   => [$this->t('Purchase year', 'سنة الشراء'), fn ($r) => $r['py']],
            default => [$this->t('Cattle type', 'نوع الماشية'), fn ($r) => $r['type']],
        };
    }

    public function dimOptions(array $keys): array
    {
        return array_map(fn ($k) => [$k, $this->dim($k)[0]], $keys);
    }

    public function granOptions(): array
    {
        return [['month', $this->t('Monthly', 'شهري')], ['quarter', $this->t('Quarterly', 'ربع سنوي')], ['year', $this->t('Yearly', 'سنوي')]];
    }

    // ── Result pieces ────────────────────────────────────────────────

    public function tile(string $l, string $v, ?string $s = null, string $cls = ''): array
    {
        return ['l' => $l, 'v' => $v, 's' => $s, 'cls' => $cls];
    }

    public function note(string $text, string $cls = ''): array
    {
        return ['cls' => $cls, 'text' => $text];
    }

    /** Column. t: text|usd|int|n1|n2|pct|sp|sg|sgi|date|badge  inv: a rise is bad (expenses). */
    public function col(string $k, string $l, string $t = 'text', bool $inv = false): array
    {
        return ['k' => $k, 'l' => $l, 't' => $t] + ($inv ? ['inv' => true] : []);
    }

    public function table(string $title, array $cols, array $rows, ?array $total = null, ?string $note = null): array
    {
        return ['title' => $title, 'cols' => $cols, 'rows' => $rows, 'total' => $total, 'note' => $note];
    }

    /** kind: lines | stack | group | donut | hbar */
    public function chart(string $title, string $kind, array $data): array
    {
        return ['title' => $title, 'kind' => $kind] + $data;
    }

    public function nodata(string ...$needs): array
    {
        return ['missing' => $needs, 'tiles' => [], 'charts' => [], 'tables' => [], 'notes' => []];
    }

    public function empty(string $text): array
    {
        return ['missing' => [], 'tiles' => [], 'charts' => [], 'tables' => [], 'notes' => [$this->note($text)]];
    }

    /** Top n-1 cattle types as stacked series, the rest as "Other types". */
    public function typeStack(array $S, array $ps, array $g, callable $getter, int $n): array
    {
        $tops = array_column($this->groups($S, fn ($r) => $r['type']), 'k');
        $keep = array_slice($tops, 0, $n - 1);
        $rest = array_slice($tops, $n - 1);
        $mk = fn ($name, $test, $other = false) => ['name' => $name, 'other' => $other, 'v' => array_map(fn ($k) => $getter(array_values(array_filter($g[$k] ?? [], $test))), $ps)];
        $out = [];
        foreach ($keep as $t) {
            $out[] = $mk($t, fn ($r) => $r['type'] === $t);
        }
        if ($rest) {
            $out[] = $mk($this->t('Other types', 'أنواع أخرى'), fn ($r) => in_array($r['type'], $rest, true), true);
        }
        return $out;
    }

    /** Purchase price per kg of the head sold (rows with a purchase weight and price). */
    public function buyPerKg(array $rows): ?float
    {
        $a = array_values(array_filter($rows, fn ($r) => $r['pw'] !== null && bccomp($r['pp'], '0', 4) > 0));
        return $this->div($this->sum($a, 'pp'), $this->fsum($a, 'pw'));
    }
}
