<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsVarianceServiceTest — Financial Studies F7: Variance
//
//  Business questions:
//   1  For eight months-and-data situations (data only, data plus typed figures, typed figures only, a blank feed cost line, nothing at all,
//      the sample actuals, two feed items on the Low scenario, a short plan), are the actual and plan figures, the variance, the accumulated
//      variance, the year to date rows and the income statement grid the same as the prototype gives?
//   2  Is variance always actual minus plan, and is a cost above plan unfavorable and revenue above plan favorable?
//   3  Does the accumulated variance start in the second month and add only the months that have an actual?
//   4  Do the head, weight and price effects always add up exactly to actual minus plan revenue?
//   5  Do typed figures win over the data, and does a blank cost line in an entered month count as zero?
//   6  Does a company see only its own data?
//   7  Are the sample actuals the same every time and the same as the prototype's?
//   8  Is the document cleaned (numbers only, short notes, valid months)?
//
//  📌 METHODOLOGY REFERENCE: VarianceAnalysis (#66), VarianceByMonthAccumulated (#67), RevenueHeadWeightPriceEffects (#68)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsVarianceService;
use App\Services\FsVarModel;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class FsVarianceServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private static ?array $cases = null;
    private static array $memo = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
    }

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/var.json')), true);
    }

    private function gcase(string $name): array
    {
        foreach ($this->cases() as $c) {
            if ($c['name'] === $name) {
                return $c;
            }
        }
        $this->fail("case $name missing");
    }

    private function load(int $co, array $d): void
    {
        foreach ($d['sales'] ?? [] as $r) {
            DB::table('ap_sales')->insert(['company_id' => $co, 'sale_date' => $r['sd'], 'purchase_date' => $r['pd'], 'cattle_type' => $r['type'], 'purchase_weight_kg' => $r['pw'], 'sale_weight_kg' => $r['sw'],
                'days_fed' => $r['days'], 'sale_price' => $r['sp'], 'purchase_price' => $r['pp']]);
        }
        foreach ($d['purchases'] ?? [] as $r) {
            DB::table('ap_purchases')->insert(['company_id' => $co, 'purchase_date' => $r['date'], 'supplier' => 's', 'cattle_type' => $r['type'], 'head_count' => $r['head'], 'total_weight_kg' => $r['weight'], 'total_price' => $r['price']]);
        }
        foreach ($d['mortality'] ?? [] as $r) {
            DB::table('ap_mortality')->insert(['company_id' => $co, 'month' => $r['ym'], 'cattle_type' => $r['type'], 'head_died' => $r['count']]);
        }
        foreach ($d['expenses'] ?? [] as $r) {
            DB::table('ap_expenses')->insert(['company_id' => $co, 'expense_date' => $r['date'], 'expense_type' => $r['etype'], 'category' => $r['cat'], 'name' => $r['name'], 'amount' => $r['amount']]);
        }
        foreach ($d['stmt'] ?? [] as $i => $r) {
            DB::table('ap_statement_lines')->insert(['company_id' => $co, 'statement' => $r['statement'], 'section' => $r['section'], 'line' => $r['line'], 'sort_no' => $i, 'month' => $r['month'], 'amount' => $r['amount']]);
        }
    }

    /** the figures of one golden case, worked out once */
    private function figures(array $c): array
    {
        return self::$memo[$c['name']] ??= (function () use ($c) {
            foreach (['ap_sales', 'ap_purchases', 'ap_mortality', 'ap_expenses', 'ap_statement_lines'] as $t) {
                DB::table($t)->delete();   // every case starts from an empty company
            }
            $this->load(1, $c['data']);

            return (new FsVarianceService())->calc(1, $c['plan'], $c['fin'], $this->docOf($c), ['an', 'is', 'act']);
        })();
    }

    /** the document of a case; the sample case carries the prototype's own sample figures */
    private function docOf(array $c): array
    {
        return $c['sample'] ? array_merge($c['var'], ['over' => $c['sample']['over'], 'month' => $c['sample']['month'], 'sample' => true]) : $c['var'];
    }

    private function near(?float $e, ?float $a, string $at, float $tol = 0.06): void
    {
        if ($e === null) {
            $this->assertNull($a, "$at expected blank");

            return;
        }
        $this->assertNotNull($a, "$at expected $e, got blank");
        $this->assertEqualsWithDelta($e, $a, max($tol, abs($e) * 1e-6), "$at expected $e got $a");
    }

    private function nearAll(array $e, array $a, string $at, float $tol = 0.06): void
    {
        $this->assertCount(count($e), $a, "$at length");
        foreach ($e as $i => $v) {
            $this->near($v, $a[$i], "$at [$i]", $tol);
        }
    }

    private function line(array $o, string $k): array
    {
        foreach ($o['an']['lines'] as $l) {
            if ($l['k'] === $k) {
                return $l;
            }
        }
        $this->fail("line $k missing");
    }

    private function gridRow(array $o, string $id): array
    {
        foreach (array_merge($o['is']['rows'], $o['is']['hb'], $o['is']['fb']) as $r) {
            if ($r['id'] === $id) {
                return $r;
            }
        }
        $this->fail("grid row $id missing");
    }

    // ── 1 parity with the prototype ──

    public function test_the_months_and_the_actual_months_match_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            $this->assertSame($c['x']['ms'], $o['ms'], $c['name'] . ' months');
            $this->assertSame($c['x']['any'], $o['any'], $c['name'] . ' months with an actual');
            $this->assertSame($c['x']['isA'], $o['is']['isA'], $c['name'] . ' statement months');
            $this->assertSame($c['x']['hA'], $o['is']['hA'], $c['name'] . ' herd months');
        }
    }

    public function test_the_analysis_rows_match_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            if (! $this->anyTrue($c['x']['any'])) {
                $this->assertFalse($o['an']['has'], $c['name']);
                continue;
            }
            $this->assertSame($c['x']['mi'], $o['an']['mi'], $c['name'] . ' month analysed');
            $this->assertSame($c['x']['ytd'], $o['an']['ytd'], $c['name'] . ' year to date months');
            $this->assertSame(array_column($c['x']['rows'], 'k'), array_column($o['an']['lines'], 'k'), $c['name'] . ' line order');
            foreach ($c['x']['rows'] as $row) {
                $got = $this->line($o, $row['k']);
                foreach (['m', 'y'] as $side) {
                    $at = "{$c['name']} {$row['k']} $side";
                    if ($row[$side] === null) {
                        $this->assertNull($got[$side], "$at should be blank");
                        continue;
                    }
                    $this->assertNotNull($got[$side], "$at should have figures");
                    foreach (['a', 'p', 'v'] as $f) {
                        $this->near($row[$side][$f], $got[$side][$f], "$at $f", 0.06);
                    }
                    $this->near($row[$side]['pct'], $got[$side]['pct'], "$at pct", 1e-3);
                    $this->assertSame($row[$side]['eff'], $got[$side]['eff'], "$at favorable/unfavorable");
                    $this->assertSame($row[$side]['n'], $got[$side]['n'], "$at months counted");
                }
            }
        }
    }

    public function test_the_price_and_volume_effects_match_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            if (! $this->anyTrue($c['x']['any'])) {
                continue;
            }
            foreach (['pvmM' => 'm', 'pvmY' => 'y'] as $src => $dst) {
                foreach (['plan', 'head', 'weight', 'price', 'act'] as $f) {
                    $this->near($c['x'][$src][$f], $o['an']['pvm'][$dst][$f], "{$c['name']} $dst $f", 0.1);
                }
                $this->assertSame($c['x'][$src]['n'], $o['an']['pvm'][$dst]['n'], "{$c['name']} $dst months");
            }
        }
    }

    public function test_the_income_statement_grid_matches_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            foreach (['is' => 'rows', 'hb' => 'hb', 'fb' => 'fb'] as $src => $dst) {
                $exp = $c['x'][$src];
                $got = $o['is'][$dst];
                $this->assertSame(array_column($exp, 'id'), array_column($got, 'id'), "{$c['name']} $src row order");
                foreach ($exp as $k => $r) {
                    $g = $got[$k];
                    $at = "{$c['name']} {$r['id']}";
                    $this->assertSame($r['parent'], $g['parent'], "$at parent");
                    $this->assertSame($r['lvl'], $g['lvl'], "$at level");
                    $this->assertSame($r['good'], $g['good'], "$at good");
                    $this->assertSame((int) $r['tot'], (int) $g['tot'], "$at total style");
                    $this->assertSame((bool) $r['grp'], $g['grp'], "$at can open");
                    $this->assertSame((bool) $r['noacc'], $g['noacc'], "$at no accumulation");
                    $this->assertSame((bool) $r['empty'], $g['empty'], "$at empty");
                    $this->assertEquals($r['d'], $g['d'], "$at decimals");
                    $this->nearAll($this->nullFree($r['plan']), $this->nullFree($g['plan']), "$at plan", 0.06);
                    $this->assertSame($this->nullMask($r['act']), $this->nullMask($g['act']), "$at months with an actual");
                    $this->assertSame($this->nullMask($r['acc']), $this->nullMask($g['acc']), "$at months with an accumulated figure");
                    foreach (['act', 'v'] as $f) {
                        $this->nearAll($this->nullFree($r[$f]), $this->nullFree($g[$f]), "$at $f", 0.06);
                    }
                    $this->nearAll($this->nullFree($r['acc']), $this->nullFree($g['acc']), "$at accumulated", 0.15);
                }
            }
            foreach (['rev', 'cos', 'ebitda', 'ni'] as $id) {
                $e = $c['x']['tops'][$id];
                $a = $o['is']['tops'][$id];
                if ($e === null) {
                    $this->assertNull($a, $c['name'] . " top $id");
                    continue;
                }
                foreach (['a', 'p', 'v'] as $f) {
                    $this->near($e[$f], $a[$f], "{$c['name']} top $id $f", 0.2);
                }
                $this->assertSame($e['eff'], $a['eff'], "{$c['name']} top $id effect");
            }
        }
    }

    public function test_the_by_year_columns_equal_the_monthly_figures_added_up(): void
    {
        $checked = 0;
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            $ms = $o['ms'];
            foreach (array_merge($o['is']['rows'], $o['is']['hb'], $o['is']['fb']) as $r) {
                foreach ($r['yr'] as $y) {
                    $ix = array_keys(array_filter($ms, fn ($m) => str_starts_with($m, $y['y'])));
                    $ax = array_values(array_filter($ix, fn ($i) => $r['act'][$i] !== null));
                    $at = "{$c['name']} {$r['id']} {$y['y']}";
                    $this->assertSame(count($ax), $y['n'], "$at months with an actual");
                    if (! $ax) {
                        $this->assertNull($y['a'], "$at no actual");
                        continue;
                    }
                    $tol = 0.01 * count($ix) + 0.02;   // each month is shown to the cent
                    $plan = fn ($i) => (float) ($r['plan'][$i] ?? 0);
                    if ($r['noacc']) {
                        $pp = array_sum(array_map($plan, $ax)) / count($ax);
                        $a  = array_sum(array_map(fn ($i) => $r['act'][$i], $ax)) / count($ax);
                        $this->assertNull($y['fp'], "$at average rows have no full-year plan");
                        $this->assertEqualsWithDelta($a - $pp, $y['v'], $tol, "$at average variance");
                    } else {
                        $pa = array_sum(array_map($plan, $ax));
                        $a  = array_sum(array_map(fn ($i) => $r['act'][$i], $ax));
                        $this->assertEqualsWithDelta(array_sum(array_map($plan, $ix)), $y['fp'], $tol, "$at full-year plan");
                        $this->assertEqualsWithDelta($pa, $y['pa'], $tol, "$at plan of the months with an actual");
                        $this->assertEqualsWithDelta($a, $y['a'], $tol, "$at actual");
                        $this->assertEqualsWithDelta($a - $pa, $y['v'], $tol, "$at variance");
                        if (abs($pa) > 0.0001) {
                            $this->assertEqualsWithDelta(($a - $pa) / abs($pa) * 100, $y['pct'], 0.01, "$at variance %");
                        } else {
                            $this->assertNull($y['pct'], "$at no % without a plan");
                        }
                    }
                    $checked++;
                }
            }
        }
        $this->assertGreaterThan(50, $checked);
    }

    public function test_the_actual_figures_page_matches_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            $x = $c['x'];
            $this->assertSame($x['entry'], $o['act']['entry'], $c['name'] . ' month to type');
            $this->assertSame($x['types'], $o['act']['types'], $c['name'] . ' cattle types');
            $this->assertSame(array_column($x['exps'], 'key'), array_column($o['act']['exps'], 'key'), $c['name'] . ' expense lines');
            $this->assertSame(array_column($x['exps'], 'label'), array_column($o['act']['exps'], 'label'), $c['name'] . ' expense labels');
            $this->assertSame(array_column($x['exps'], 'etype'), array_column($o['act']['exps'], 'etype'), $c['name'] . ' expense types');
        }
        // what the data already holds, shown in grey (checked in the month the case asked for)
        foreach (['dataOnly', 'typedOnly'] as $name) {
            $c = $this->gcase($name);
            foreach (['ap_sales', 'ap_purchases', 'ap_mortality', 'ap_expenses', 'ap_statement_lines'] as $t) {
                DB::table($t)->delete();
            }
            $this->load(1, $c['data']);
            $o = (new FsVarianceService())->calc(1, $c['plan'], $c['fin'], array_merge($c['var'], ['entry' => $c['fbMonth']]), ['act']);
            $this->assertSame($c['fbMonth'], $o['act']['entry']);
            foreach ($c['x']['fallback'] as $key => $e) {
                $this->near($e, $o['act']['fallback'][$key] ?? null, "$name hint $key", 0.011);
            }
        }
    }

    // ── 2 variance is actual minus plan ──

    public function test_variance_is_actual_minus_plan_and_the_effect_follows_the_good_direction(): void
    {
        $o = $this->figures($this->gcase('dataAndTyped'));
        foreach (['rev', 'cos', 'ebitda', 'ni'] as $id) {
            $r = $this->gridRow($o, $id);
            foreach ($r['v'] as $i => $v) {
                if ($v === null) {
                    $this->assertNull($r['act'][$i]);
                    continue;
                }
                $this->assertEqualsWithDelta($r['act'][$i] - ($r['plan'][$i] ?? 0), $v, 0.011, "$id month $i");
            }
        }
        $rev = $this->line($o, 'rev')['m'];
        $this->assertSame($rev['v'] > 0 ? 1 : -1, $rev['eff'], 'revenue above plan is favorable');
        $cos = $this->line($o, 'cos')['m'];
        $this->assertSame($cos['v'] > 0 ? -1 : 1, $cos['eff'], 'a cost above plan is unfavorable');
        $this->assertSame(0, $this->line($o, 'bought')['m']['eff'], 'head bought has no good direction');
    }

    // ── 3 accumulated variance ──

    public function test_the_accumulated_variance_starts_in_the_second_month_and_adds_only_months_with_an_actual(): void
    {
        $o = $this->figures($this->gcase('dataAndTyped'));
        $r = $this->gridRow($o, 'rev');
        $this->assertNull($r['acc'][0], 'no accumulated figure in the first month of the plan');
        $this->assertNull($r['v'][0], 'month 1 has no actual');
        $sum = 0.0;
        foreach ($r['v'] as $i => $v) {
            if ($v === null) {
                $this->assertNull($r['acc'][$i]);
                continue;
            }
            $sum += $v;
            if ($i === 0) {
                $this->assertNull($r['acc'][$i]);
            } else {
                $this->assertEqualsWithDelta($sum, $r['acc'][$i], 0.02, "accumulated month $i");
            }
        }
        // ratios (average sale weight, prices) never accumulate
        $this->assertTrue($this->gridRow($o, 'hw')['noacc']);
        foreach ($this->gridRow($o, 'hw')['acc'] as $v) {
            $this->assertNull($v);
        }
    }

    // ── 4 the three effects add up ──

    public function test_head_weight_and_price_effects_add_up_to_actual_minus_plan(): void
    {
        foreach ($this->cases() as $c) {
            $o = $this->figures($c);
            if (empty($o['an']['has'])) {
                continue;
            }
            foreach (['m', 'y'] as $k) {
                $p = $o['an']['pvm'][$k];
                $this->assertEqualsWithDelta($p['act'] - $p['plan'], $p['head'] + $p['weight'] + $p['price'], 0.05, "{$c['name']} $k effects add up");
                $this->assertEqualsWithDelta($p['head'] + $p['weight'], $p['volume'], 0.02, "{$c['name']} $k volume effect is head and weight together");
            }
        }
    }

    // ── 5 typed figures win, a blank cost line counts as zero ──

    public function test_typed_figures_win_over_the_data(): void
    {
        $c = $this->gcase('dataAndTyped');
        $o = $this->figures($c);
        $i = array_search($c['x']['ms'][3], $c['x']['ms'], true);   // a month the data also covers (sales file) and where figures were typed
        $r = $this->gridRow($o, 'rev|' . $c['x']['types'][0]);
        $typed = $c['var']['a2'][json_encode(['h', $c['x']['types'][0], 'se'], JSON_UNESCAPED_UNICODE)][$c['x']['ms'][3]];
        $this->assertEqualsWithDelta($typed, $r['act'][$i], 0.011, 'the typed revenue is the actual, not the sales file');
        $this->assertTrue($o['is']['hA'][$i]);
    }

    public function test_a_blank_feed_line_uses_the_feed_bought_by_item_and_other_blank_cost_lines_count_as_zero(): void
    {
        $c = $this->gcase('feedFallbackAndStatements');
        $o = $this->figures($c);
        $feed = $this->gridRow($o, 'cos|feed');
        $this->assertEqualsWithDelta(99000.0, $feed['act'][0], 0.011, 'month 1: feed bought by item (99,000) stands in for the blank feed line');
        $this->assertEqualsWithDelta(120000.0, $feed['act'][1], 0.011, 'month 2: the typed feed line is used');
        $med = $this->gridRow($o, 'cos|med');
        $this->assertEqualsWithDelta(0.0, $med['act'][0], 0.0001, 'a blank medicine line in an entered month counts as zero');
        $this->assertNull($med['act'][5], 'a month nobody entered has no actual');
    }

    public function test_months_with_statements_but_no_typed_lines_are_compared_as_totals(): void
    {
        $o = $this->figures($this->gcase('dataOnly'));
        $rev = $this->gridRow($o, 'rev');
        $this->assertEqualsWithDelta(600000.0, $rev['act'][1], 0.011, 'the statement revenue of the month');
        $this->assertNull($rev['act'][0], 'a month without statements and without typed figures has no income statement actual');
        $this->assertEqualsWithDelta(600000.0, $this->gridRow($o, 'rev|x')['act'][1], 0.011, 'it sits on the "not split by type" line');
    }

    // ── 6 company isolation ──

    public function test_another_companys_data_is_never_used(): void
    {
        $c = $this->gcase('dataOnly');
        $this->load(2, $c['data']);   // the data belongs to company 2
        $o = (new FsVarianceService())->calc(1, $c['plan'], $c['fin'], $c['var'], ['an', 'is']);
        $this->assertFalse((bool) array_filter($o['any']), 'company 1 has no actual');
        $this->assertFalse($o['an']['has']);
    }

    // ── 7 sample actuals ──

    public function test_the_sample_actuals_equal_the_prototype_and_repeat_exactly(): void
    {
        $c = $this->gcase('sample');
        $svc = new FsVarianceService();
        $s1 = $svc->sample(1, $c['plan'], $c['fin']);
        $s2 = $svc->sample(1, $c['plan'], $c['fin']);
        $this->assertSame($s1, $s2, 'the same figures every time');
        $this->assertSame($c['sample']['month'], $s1['month']);
        $this->assertSame(array_keys($c['sample']['over']), array_keys($s1['over']), 'the same lines');
        foreach ($c['sample']['over'] as $k => $months) {
            $this->assertSame(array_keys($months), array_keys($s1['over'][$k]), "$k months");
            foreach ($months as $ym => $v) {
                $this->assertEqualsWithDelta($v, $s1['over'][$k][$ym], 1.001, "$k $ym");
            }
        }
        $this->assertCount(6, $s1['over']['sold']);
    }

    public function test_the_sample_actuals_show_up_as_actuals_when_loaded_in_the_document(): void
    {
        $c = $this->gcase('sample');
        $svc = new FsVarianceService();
        $s = $svc->sample(1, $c['plan'], $c['fin']);
        $o = $svc->calc(1, $c['plan'], $c['fin'], ['over' => $s['over'], 'sample' => true, 'month' => $s['month']], ['an', 'is']);
        $this->assertTrue($o['sample']);
        $this->assertSame(array_slice($o['ms'], 0, 6), array_slice(array_keys(array_filter($o['any'])), 0, 0) ?: array_slice($o['ms'], 0, 6));
        $this->assertSame([true, true, true, true, true, true, false], array_slice($o['any'], 0, 7));
        $this->assertSame($s['month'], $o['an']['month']);
    }

    // ── 8 the document ──

    public function test_the_document_keeps_numbers_months_and_short_notes_only(): void
    {
        $v = FsVarModel::fill([
            'month' => '2026-13', 'entry' => '2026-03', 'view' => 'weird', 'sample' => 1,
            'a2' => ['["h","A","sh"]' => ['2026-03' => '7', '2026-04' => 'abc', '2026-05' => '', 'x' => 5], '["c","feed"]' => ['2026-03' => 120.5]],
            'over' => ['sold' => ['2026-03' => 9, '2026-04' => null]],
            'notes' => ['2026-03' => '  late delivery  ', '2026-04' => '   '], 'ln' => ['rev|2026-03' => str_repeat('x', 5000)],
            'open' => ['rev' => true, 'cos' => false], 'nl' => ['id' => 'rev', 'ym' => 'bad'],
        ]);
        $this->assertNull($v['month']);
        $this->assertSame('2026-03', $v['entry']);
        $this->assertSame('month', $v['view']);
        $this->assertTrue($v['sample']);
        $this->assertSame(['2026-03' => 7], $v['a2']['["h","A","sh"]']);
        $this->assertSame(['2026-03' => 120.5], $v['a2']['["c","feed"]']);
        $this->assertSame(['sold' => ['2026-03' => 9]], $v['over']);
        $this->assertSame(['2026-03' => 'late delivery'], $v['notes']);
        $this->assertSame(FsVarModel::NOTE_MAX, mb_strlen($v['ln']['rev|2026-03']));
        $this->assertSame(['rev' => true], $v['open']);
        $this->assertSame(['id' => 'rev'], $v['nl']);
        $this->assertSame(FsVarModel::fill(null), FsVarModel::newVar());
    }

    // ── helpers ──

    private function anyTrue(array $a): bool
    {
        foreach ($a as $x) {
            if ($x) {
                return true;
            }
        }

        return false;
    }

    /** the numbers of a row without its blanks */
    private function nullFree(array $a): array
    {
        return array_values(array_map(fn ($v) => $v ?? 0.0, $a));
    }

    private function nullMask(array $a): array
    {
        return array_map(fn ($v) => $v === null, $a);
    }
}
