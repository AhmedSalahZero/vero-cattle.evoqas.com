<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

// ══════════════════════════════════════════════════════════════════
//  FsPlanSeedService — the starting figures of a new study
//
//  Reads the company's uploaded history (sales, purchases, mortality)
//  and builds a complete `plan` document from it: cattle types with
//  their weights, prices, cycle, feeding phases, monthly purchases,
//  yearly price changes and pen capacity. A company with no sales
//  history gets a blank plan.
//
//  The company is always given by the caller (the server), never read
//  from a request. Nothing is saved here; the caller saves.
//
//  📌 METHODOLOGY REFERENCE: PlanSeedFromHistory (#70)
// ══════════════════════════════════════════════════════════════════

class FsPlanSeedService
{
    private const MON    = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    private const MON_AR = ['يناير', 'فبراير', 'مارس', 'أبريل', 'مايو', 'يونيو', 'يوليو', 'أغسطس', 'سبتمبر', 'أكتوبر', 'نوفمبر', 'ديسمبر'];

    /**
     * A complete plan for the company.
     *
     * @param  array{start?:string,n?:int,scen?:string}  $bar  the study's own plan bar; it wins over the history's suggestion
     */
    public function seed(int $companyId, array $bar = []): array
    {
        $S = $this->salesRows($companyId);
        $P = FsPlanModel::newPlanBase();

        if (! $S) {
            // a new company with no sales history: a blank plan the user fills in
            $P['start']           = $bar['start'] ?? Carbon::today()->startOfMonth()->addMonth()->format('Y-m');
            $P['feed']['cleared'] = true;
            $P['basis']           = [[
                'en' => 'No sales history is loaded, so this plan starts blank. Add your cattle types in the Assumptions step, then type the prices, the cycle, the feeding phases and the purchases. Pay, expenses and assets are typed in steps 8 to 10.',
                'ar' => 'لا يوجد سجل مبيعات محمّل، لذلك تبدأ هذه الخطة فارغة. أضف أنواع الماشية في خطوة الافتراضات، ثم اكتب الأسعار والدورة ومراحل التغذية والمشتريات. الأجور والمصروفات والأصول تُكتب في الخطوات من 8 إلى 10.',
            ]];
            $P = $this->applyBar($P, $bar);

            return FsPlanModel::fill($P);
        }

        [$purchases, $mortality] = [$this->purchaseRows($companyId), $this->mortalityRows($companyId)];

        $asOf     = max(array_column($S, 'sd'));
        $dataFrom = min(array_column($S, 'sd'));
        $maxPd    = '0000';
        foreach ($S as $r) {
            if ($r['pd'] !== null && strcmp($r['pd'], $maxPd) > 0) {
                $maxPd = $r['pd'];
            }
        }

        $P['start'] = FsPlanModel::addYm(substr($asOf, 0, 7), 1);

        $cut    = FsPlanModel::addMonthsIso($asOf, -24);
        $win    = array_values(array_filter($S, fn ($r) => strcmp($r['sd'], $cut) > 0));
        $useAll = count($win) < 30;
        if ($useAll) {
            $win = $S;
        }

        $groups = [];
        foreach ($win as $r) {
            $groups[$r['type']][] = $r;
        }
        $list = array_filter($groups, fn ($rs) => count($rs) >= 10);
        uasort($list, fn ($a, $b) => count($b) <=> count($a));   // stable: equal sizes keep the order of first appearance
        $list = array_slice($list, 0, 6, true);
        if (! $list) {
            $list = $groups;
            uasort($list, fn ($a, $b) => count($b) <=> count($a));
            $list = array_slice($list, 0, 3, true);
        }

        $P['types'] = [];
        foreach (array_keys($list) as $name) {
            $rows = array_values(array_filter($S, fn ($r) => $r['type'] === $name && ($useAll || strcmp($r['sd'], $cut) > 0)));
            $P['types'][] = $this->specFromRows((string) $name, $rows, $maxPd, $asOf, $purchases, $mortality);
        }

        // yearly change of prices and feed cost: the last 12 months against the 12 before
        $win12 = function (array $rows, string $key, int $a, int $b) use ($asOf) {
            $lo = FsPlanModel::addMonthsIso($asOf, $a);
            $hi = FsPlanModel::addMonthsIso($asOf, $b);

            return array_values(array_filter($rows, fn ($r) => ($r[$key] ?? '') !== '' && strcmp($r[$key], $lo) > 0 && strcmp($r[$key], $hi) <= 0));
        };
        $chg = function (?float $x, ?float $y): float {
            return ($x && $y) ? FsPlanModel::clamp(FsPlanModel::toFixed(($x / $y - 1) * 100, 1), -10, 40) : 0.0;
        };
        $P['growth'] = [
            'sell' => $this->num($chg($this->pricePerKg($win12($S, 'sd', -12, 0)), $this->pricePerKg($win12($S, 'sd', -24, -12)))),
            'buy'  => $this->num($chg($this->buyPerKg($win12($S, 'pd', -24, -12)), $this->buyPerKg($win12($S, 'pd', -36, -24)))),
            'feed' => $this->num($chg($this->feedPerDay($win12($S, 'sd', -12, 0)), $this->feedPerDay($win12($S, 'sd', -24, -12)))),
        ];

        $P = $this->applyBar($P, $bar);
        $P['n'] = (int) ($bar['n'] ?? $P['n']);
        $P = FsPlanModel::fill($P);

        // pen capacity: the busiest month end in the history, plus 10%
        $P['capacity'] = (int) (ceil($this->busiestMonthEnd($S, $dataFrom, $asOf) * 1.1 / 10) * 10);

        $P['basis'] = [
            [
                'en' => 'History used: sales from ' . $this->dateLabel(strcmp($cut, $dataFrom) > 0 ? $cut : $dataFrom) . ' to ' . $this->dateLabel($asOf) . '. Purchase prices come from the latest 12 months of purchase dates, sale prices from the latest 12 months of sales.',
                'ar' => 'السجل المستخدم: مبيعات من ' . $this->dateLabel(strcmp($cut, $dataFrom) > 0 ? $cut : $dataFrom, true) . ' إلى ' . $this->dateLabel($asOf, true) . '. أسعار الشراء من آخر 12 شهراً حسب تاريخ الشراء، وأسعار البيع من آخر 12 شهراً من المبيعات.',
            ],
            [
                'en' => 'Monthly purchases equal the head bought in the latest 12 months of purchase dates, divided by 12. Only head that were later sold appear in the sales file, so recent months are understated: check them.',
                'ar' => 'المشتريات الشهرية تساوي عدد الرؤوس المشتراة في آخر 12 شهراً حسب تاريخ الشراء مقسوماً على 12. لا تظهر في ملف المبيعات إلا الرؤوس التي بيعت لاحقاً، لذلك تكون الشهور الأخيرة أقل من الواقع: راجعها.',
            ],
            [
                'en' => 'Price and feed cost changes per year compare the last 12 months with the 12 months before (limited to between -10% and +40%).',
                'ar' => 'تغيّر الأسعار وتكلفة العلف في السنة يقارن آخر 12 شهراً بالـ 12 شهراً التي قبلها (بحد أدنى -10٪ وأقصى +40٪).',
            ],
            [
                'en' => 'Pen capacity is the busiest month end in the history plus 10%.',
                'ar' => 'سعة العنابر هي أعلى عدد رؤوس في نهاية شهر في السجل مضافاً إليها 10٪.',
            ],
        ];

        return $P;
    }

    /** The starting figures of ONE cattle type from the company's history (used when the user adds a type by hand). */
    public function typeSpec(int $companyId, string $name): array
    {
        $S     = $this->salesRows($companyId);
        $maxPd = '0000';
        foreach ($S as $r) {
            if ($r['pd'] !== null && strcmp($r['pd'], $maxPd) > 0) {
                $maxPd = $r['pd'];
            }
        }
        $asOf = $S ? max(array_column($S, 'sd')) : null;
        $rows = array_values(array_filter($S, fn ($r) => $r['type'] === $name));

        return $this->specFromRows($name, $rows, $maxPd, (string) $asOf, $this->purchaseRows($companyId), $this->mortalityRows($companyId));
    }

    /**
     * Cattle types the user can pick when adding one: those in the company's uploaded data
     * AND every type already typed in any of the company's studies (saved with the study,
     * so a type typed once is offered in every other study).
     * 📌 METHODOLOGY REFERENCE: SavedCattleTypeAndFeedCatalogue (#92)
     */
    public function knownTypes(int $companyId): array
    {
        $out = [];
        $add = function ($t) use (&$out) {
            $t = trim((string) $t);
            if ($t !== '' && ! in_array($t, $out, true)) {
                $out[] = $t;
            }
        };
        foreach (['ap_sales', 'ap_purchases', 'ap_mortality'] as $table) {
            foreach (DB::table($table)->where('company_id', $companyId)->distinct()->orderBy('cattle_type')->pluck('cattle_type') as $t) {
                $add($t);
            }
        }
        foreach ($this->studyPlans($companyId) as $plan) {
            foreach ((array) ($plan['types'] ?? []) as $ty) {
                $add(is_array($ty) ? ($ty['name'] ?? '') : '');
            }
        }

        return $out;
    }

    /**
     * Feed (stock) items typed in any study of the company, newest study first, one per name,
     * with the units and cover they were given, so a new study can pick them from a list.
     *
     * @return array<int,array{name:string,uom:string,rUom:string,conv:float,cover:float,moq:float}>
     */
    public function knownFeedItems(int $companyId): array
    {
        $out = [];
        foreach ($this->studyPlans($companyId) as $plan) {
            foreach ((array) ($plan['feed']['items'] ?? []) as $it) {
                $name = trim((string) ($it['name'] ?? ''));
                $key  = mb_strtolower($name);
                if (! is_array($it) || $name === '' || $name === 'New feed item' || isset($out[$key])) {
                    continue;
                }
                $out[$key] = ['name' => $name, 'uom' => (string) ($it['uom'] ?? ''), 'rUom' => (string) ($it['rUom'] ?? ''),
                    'conv' => (float) ($it['conv'] ?? 1), 'cover' => (float) ($it['cover'] ?? 15), 'moq' => (float) ($it['moq'] ?? 0)];
            }
        }

        return array_values($out);
    }

    /** The saved plan documents of the company's studies, newest first (the company is given by the server). */
    private function studyPlans(int $companyId): \Generator
    {
        $rows = DB::table('fs_study_docs as d')
            ->join('fs_studies as s', 's.id', '=', 'd.study_id')
            ->where('s.company_id', $companyId)->where('d.doc', 'plan')
            ->orderByDesc('d.updated_at')->orderByDesc('d.id')->pluck('d.payload');
        foreach ($rows as $payload) {
            $p = json_decode((string) $payload, true);
            if (is_array($p)) {
                yield $p;
            }
        }
    }

    /** Does the company have any sales history? */
    public function hasHistory(int $companyId): bool
    {
        return DB::table('ap_sales')->where('company_id', $companyId)->exists();
    }

    // ── One cattle type ───────────────────────────────────────────

    /**
     * 📌 METHODOLOGY REFERENCE: PlanSeedFromHistory (#70) — "Per cattle type"
     *
     * @param  array[]  $rows  the sales rows of this type
     */
    public function specFromRows(string $name, array $rows, string $maxPd, string $asOf, array $purchases, array $mortality): array
    {
        $spec = [
            'name' => $name, 'active' => true, 'w0' => 300, 'buyPpk' => 0, 'sellPpk' => 0, 'phases' => FsPlanModel::genericPhases(),
            'vacc' => 0, 'med' => 0, 'mort' => 2, 'bh' => 0, 'buys' => ['head' => [], 'w' => []], 'basis' => [],
        ];
        if (! $rows) {
            $spec['basis'][] = [
                'en' => 'No history for this type: enter the prices and the feeding phases.',
                'ar' => 'لا يوجد سجل لهذا النوع: أدخل الأسعار ومراحل التغذية.',
            ];

            return $spec;
        }

        $wpr       = array_values(array_filter($rows, fn ($r) => $r['pw'] !== null && $r['pp'] > 0));
        $pdCut     = FsPlanModel::addMonthsIso($maxPd, -12);
        $recentBuy = array_values(array_filter($wpr, fn ($r) => $r['pd'] !== null && strcmp($r['pd'], $pdCut) >= 0));
        $bsrc      = count($recentBuy) >= 8 ? $recentBuy : $wpr;
        $sdCut     = FsPlanModel::addMonthsIso($asOf, -12);
        $recentSell = array_values(array_filter($rows, fn ($r) => strcmp($r['sd'], $sdCut) >= 0));
        $ssrc      = count($recentSell) >= 8 ? $recentSell : $rows;

        $meanPw = $wpr ? array_sum(array_column($wpr, 'pw')) / count($wpr) : null;
        $spec['w0'] = FsPlanModel::round($meanPw ?: 300);
        $sumPw = array_sum(array_column($bsrc, 'pw'));
        $spec['buyPpk']  = ($bsrc && $sumPw > 0) ? FsPlanModel::toFixed(array_sum(array_column($bsrc, 'pp')) / $sumPw, 2) : 0;
        $spec['sellPpk'] = FsPlanModel::toFixed($this->pricePerKg($ssrc) ?: 0, 2);

        $dd     = array_values(array_filter($rows, fn ($r) => $r['dd'] > 0));
        $meanDd = $dd ? array_sum(array_column($dd, 'dd')) / count($dd) : null;
        $D      = (int) FsPlanModel::clamp(FsPlanModel::round(($meanDd ?? 0) / 30.4), 3, 14);
        $gainRows = array_values(array_filter($rows, fn ($r) => $r['adg'] !== null));
        $sumDdG = array_sum(array_column($gainRows, 'dd'));
        $adg    = ($gainRows && $sumDdG) ? array_sum(array_column($gainRows, 'gain')) / $sumDdG : null;
        $adg    = $adg ?: 1.0;
        $feedDay = $dd ? array_sum(array_column($dd, 'feed')) / array_sum(array_column($dd, 'dd')) : 70;
        $medAvg  = array_sum(array_column($rows, 'med')) / count($rows);

        if ($D <= 3) {
            $spec['phases'] = [['m' => $D, 'adg' => FsPlanModel::toFixed($adg, 2), 'ration' => FsPlanModel::rationOf($feedDay)]];
        } else {
            $m1 = FsPlanModel::round($D / 2);
            $spec['phases'] = [
                ['m' => $m1, 'adg' => FsPlanModel::toFixed($adg * 1.15, 2), 'ration' => FsPlanModel::rationOf($feedDay * 0.85)],
                ['m' => $D - $m1, 'adg' => FsPlanModel::toFixed($adg * 0.85, 2), 'ration' => FsPlanModel::rationOf($feedDay * 1.15)],
            ];
        }
        $spec['vacc'] = FsPlanModel::round(0.25 * $medAvg);
        $spec['med']  = FsPlanModel::round(0.75 * $medAvg / $D);

        $recentPd = array_filter($rows, fn ($r) => $r['pd'] !== null && strcmp($r['pd'], $pdCut) >= 0);
        $spec['bh'] = FsPlanModel::round(count($recentPd) / 12);

        if ($purchases && $mortality) {
            $b = 0;
            foreach ($purchases as $p) {
                if ($p['type'] === $name) {
                    $b += $p['head'];
                }
            }
            $d = 0;
            foreach ($mortality as $m) {
                if ($m['type'] === $name) {
                    $d += $m['count'];
                }
            }
            if ($b >= 50) {
                $spec['mort'] = FsPlanModel::toFixed($d / $b * 100, 1);
                $pct = $this->numText($spec['mort']);
                $spec['basis'][] = [
                    'en' => "Mortality {$pct}% from your mortality entries and purchases.",
                    'ar' => "النفوق {$pct}٪ محسوب من سجلات النفوق والمشتريات لديك.",
                ];
            }
        }
        if ($spec['mort'] == 2) {
            $spec['basis'][] = [
                'en' => 'Mortality 2% is a default. Enter deaths and purchases in the Data tab to replace it.',
                'ar' => 'نسبة النفوق 2٪ قيمة افتراضية. أدخل حالات النفوق والمشتريات في تبويب البيانات لاستبدالها.',
            ];
        }

        $kg = $this->numText(FsPlanModel::toFixed($feedDay / FsPlanModel::FEED_REF_KG, 1));
        $n  = number_format(count($rows));
        $fd = FsPlanModel::round($feedDay);
        $ref = number_format(FsPlanModel::FEED_REF_PRICE);
        array_unshift($spec['basis'], [
            'en' => "{$n} head of this type in the history. Cycle {$D} months, daily gain " . number_format(FsPlanModel::toFixed($adg, 2), 2, '.', '') . " kg, feed {$fd} EGP per head per day (about {$kg} kg a day at {$ref} EGP a ton: replace it with your real ration).",
            'ar' => "{$n} رأس من هذا النوع في السجل. الدورة {$D} شهراً، الزيادة اليومية " . number_format(FsPlanModel::toFixed($adg, 2), 2, '.', '') . " كجم، العلف {$fd} جنيه للرأس يومياً (حوالي {$kg} كجم يومياً بسعر {$ref} جنيه للطن: استبدلها بعليقتك الفعلية).",
        ]);
        if ($D > 3) {
            $spec['basis'][] = [
                'en' => 'The history has only a purchase weight and a sale weight, so the daily gain is split 15% faster in the first half and 15% slower in the second half. Change it if you know better.',
                'ar' => 'السجل يحتوي فقط على وزن الشراء ووزن البيع، لذلك قُسمت الزيادة اليومية: أسرع بنسبة 15٪ في النصف الأول وأبطأ بنسبة 15٪ في النصف الثاني. غيّرها إن كنت تعرف أفضل.',
            ];
        }

        return $spec;
    }

    // ── History rows ──────────────────────────────────────────────

    /** @return array[]  one entry per head sold, with the derived days, gain and daily gain */
    private function salesRows(int $companyId): array
    {
        $out  = [];
        $rows = DB::table('ap_sales')->where('company_id', $companyId)->orderBy('sale_date')->orderBy('id')
            ->get(['sale_date', 'purchase_date', 'cattle_type', 'purchase_weight_kg', 'sale_weight_kg', 'days_fed', 'sale_price', 'purchase_price', 'medicine_cost', 'feed_cost']);

        foreach ($rows as $r) {
            $sd   = substr((string) $r->sale_date, 0, 10);
            $pd   = $r->purchase_date ? substr((string) $r->purchase_date, 0, 10) : null;
            $pw   = $r->purchase_weight_kg !== null ? (float) $r->purchase_weight_kg : null;
            $sw   = $r->sale_weight_kg !== null ? (float) $r->sale_weight_kg : null;
            $days = $r->days_fed !== null ? (int) $r->days_fed : null;
            $dd   = ($days !== null && $days > 0) ? $days : ($pd ? $this->dayDiff($sd, $pd) : null);
            $gain = ($pw !== null && $sw !== null) ? $sw - $pw : null;
            $adg  = ($gain !== null && $dd > 0) ? $gain / $dd : null;
            $out[] = [
                'sd' => $sd, 'pd' => $pd, 'type' => (string) $r->cattle_type, 'pw' => $pw, 'sw' => $sw,
                'sp' => (float) $r->sale_price, 'pp' => (float) $r->purchase_price,
                'med' => (float) $r->medicine_cost, 'feed' => (float) $r->feed_cost,
                'dd' => $dd, 'gain' => $gain, 'adg' => $adg,
            ];
        }

        return $out;
    }

    private function purchaseRows(int $companyId): array
    {
        return DB::table('ap_purchases')->where('company_id', $companyId)
            ->get(['cattle_type', 'head_count'])
            ->map(fn ($r) => ['type' => (string) $r->cattle_type, 'head' => (int) $r->head_count])->all();
    }

    private function mortalityRows(int $companyId): array
    {
        return DB::table('ap_mortality')->where('company_id', $companyId)
            ->get(['cattle_type', 'head_died'])
            ->map(fn ($r) => ['type' => (string) $r->cattle_type, 'count' => (int) $r->head_died])->all();
    }

    // ── Small pieces ──────────────────────────────────────────────

    private function dayDiff(string $a, string $b): int
    {
        return (int) round((strtotime($a . ' UTC') - strtotime($b . ' UTC')) / 86400);
    }

    /** Sale price per kg of a set of rows: sum of sale prices over sum of sale weights. */
    private function pricePerKg(array $rows): ?float
    {
        $w = array_sum(array_column($rows, 'sw'));

        return $w ? array_sum(array_column($rows, 'sp')) / $w : null;
    }

    /** Purchase price per kg of the rows that have a purchase weight and price. */
    private function buyPerKg(array $rows): ?float
    {
        $a = array_filter($rows, fn ($r) => $r['pw'] !== null && $r['pp'] > 0);
        $w = array_sum(array_column($a, 'pw'));

        return $w ? array_sum(array_column($a, 'pp')) / $w : null;
    }

    /** Feed cost per head per day of the rows that have days fed. */
    private function feedPerDay(array $rows): ?float
    {
        $a = array_filter($rows, fn ($r) => $r['dd'] > 0);
        $d = array_sum(array_column($a, 'dd'));

        return $d ? array_sum(array_column($a, 'feed')) / $d : null;
    }

    /** The most head on the farm at any month end of the history (a head is on the farm from its purchase month to the month before its sale month). */
    private function busiestMonthEnd(array $S, string $from, string $to): int
    {
        $months = [];
        for ($ym = substr($from, 0, 7); strcmp($ym, substr($to, 0, 7)) <= 0; $ym = FsPlanModel::addYm($ym, 1)) {
            $months[$ym] = count($months);
        }
        $count = count($months);
        $diff  = array_fill(0, $count + 1, 0);
        foreach ($S as $r) {
            if ($r['pd'] === null) {
                continue;
            }
            $lo = $months[substr($r['pd'], 0, 7)] ?? (strcmp(substr($r['pd'], 0, 7), substr($from, 0, 7)) < 0 ? 0 : null);
            $hi = ($months[substr($r['sd'], 0, 7)] ?? $count) - 1;
            if ($lo === null || $hi < $lo) {
                continue;
            }
            $diff[$lo]++;
            $diff[$hi + 1]--;
        }
        $peak = 0;
        $run  = 0;
        for ($i = 0; $i < $count; $i++) {
            $run += $diff[$i];
            $peak = max($peak, $run);
        }

        return $peak;
    }

    private function applyBar(array $P, array $bar): array
    {
        foreach (['start' => 'start', 'n' => 'n', 'scen' => 'scen'] as $from => $to) {
            if (isset($bar[$from])) {
                $P[$to] = $bar[$from];
            }
        }

        return $P;
    }

    /** 15 Dec 2025 (or the Arabic month name). */
    private function dateLabel(string $d, bool $ar = false): string
    {
        $names = $ar ? self::MON_AR : self::MON;

        return ((int) substr($d, 8, 2)) . ' ' . $names[(int) substr($d, 5, 2) - 1] . ' ' . substr($d, 0, 4);
    }

    /** A number without needless decimals: 10.0 -> "10", 10.1 -> "10.1". */
    private function numText(float $x): string
    {
        return rtrim(rtrim(number_format($x, 4, '.', ''), '0'), '.');
    }

    /** 8.0 -> 8 so the stored JSON reads like the prototype's (integers stay integers). */
    private function num(float $x)
    {
        return floor($x) == $x ? (int) $x : $x;
    }
}
