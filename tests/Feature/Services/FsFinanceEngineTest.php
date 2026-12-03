<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinanceEngineTest — Financial Studies F4: pay, expenses and fixed assets by month
//
//  Business questions:
//   1  For nine finance documents (pay with hires and yearly raises, every expense method and payment term,
//      assets with every payment term, disposals and opening assets), does every monthly figure equal what the
//      prototype's own finance engine gives?
//   2  Small cases worked out by hand: the raise month, on-cost, one-time spread, quarterly in advance and prepaid,
//      customised payment days, instalments with interest, depreciation to the salvage value, sale gain or loss.
//   3  Bad input never crashes and never invents figures; money is exact and the documents are not changed.
//
//  📌 METHODOLOGY REFERENCE: ManpowerCostByCostCenter (#75), ExpensePlanningAndPaymentTerms (#76), CapexAndDepreciation (#77)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFinanceEngine;
use App\Services\FsFinModel;
use App\Services\FsPlanModel;
use Tests\TestCase;

class FsFinanceEngineTest extends TestCase
{
    private static ?array $cases = null;

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/fin.json')), true);
    }

    private function arr(array $exp, array $act, string $at, float $abs = 0.011): void
    {
        $this->assertCount(count($exp), $act, "$at length");
        foreach ($exp as $i => $v) {
            $this->assertEqualsWithDelta((float) $v, (float) $act[$i], max($abs, abs((float) $v) * 1e-7), "{$at}[{$i}] expected {$v} got {$act[$i]}");
        }
    }

    /** a one-type plan with no herd money, so only the finance document speaks */
    private function plan(array $over = []): array
    {
        return array_replace([
            'v' => 1, 'start' => '2027-01', 'n' => 12, 'scen' => 'base', 'capacity' => 0, 'custDays' => 0, 'suppDays' => 0,
            'growth' => ['sell' => 0, 'buy' => 0, 'feed' => 0], 'scenarios' => [], 'feed' => ['nid' => 1, 'items' => [], 'cleared' => true],
            'types' => [], 'open' => [], 'basis' => [],
        ], $over);
    }

    private function fin(array $over = []): array
    {
        return array_replace(FsFinModel::newFinBase(), $over);
    }

    private function go(array $F, ?array $P = null): array
    {
        return (new FsFinanceEngine())->run($P ?? $this->plan(), $F);
    }

    // ══ 1 parity with the prototype ══════════════════════════════

    public function test_every_monthly_figure_equals_the_prototypes(): void
    {
        $this->assertCount(9, $this->cases());
        foreach ($this->cases() as $c) {
            $X = (new FsFinanceEngine())->run($c['plan'], $c['fin']);
            $g = $c['X'];
            $n = $c['name'];
            foreach (['heads', 'payAll', 'exAll', 'expBill', 'expPaid', 'expPre', 'expAP', 'dep', 'depOpen', 'depNew', 'accDep', 'capex', 'assetBill', 'assetPaid', 'assetAP', 'instInt', 'proceeds', 'gainLoss'] as $k) {
                $this->arr($g[$k], $X[$k], "$n.$k");
            }
            foreach (FsFinModel::CCS as $cc) {
                $this->arr($g['pay'][$cc], $X['pay'][$cc], "$n.pay.$cc");
                $this->arr($g['headsBy'][$cc], $X['headsBy'][$cc], "$n.headsBy.$cc");
            }
            foreach (FsFinModel::ETYPES as $t) {
                $this->arr($g['ex'][$t], $X['ex'][$t], "$n.ex.$t");
            }
            foreach (FsFinModel::CLASSES as $cl) {
                $this->arr($g['gross'][$cl], $X['gross'][$cl], "$n.gross.$cl");
            }
            $this->arr($g['revenue'], $X['rev'], "$n.rev");
            $this->arr($g['sold'], $X['sold'], "$n.sold", 1e-6);
        }
    }

    public function test_the_fixture_really_exercises_every_branch(): void
    {
        $by = array_column($this->cases(), null, 'name');
        $this->assertGreaterThan(0, array_sum($by['expenses']['X']['expPre']));
        $this->assertGreaterThan(0, array_sum($by['capex']['X']['instInt']));
        $this->assertNotEquals(0, array_sum($by['capex']['X']['gainLoss']));
        $this->assertGreaterThan(0, array_sum($by['capex']['X']['depOpen']));
        $this->assertEquals(0, array_sum($by['empty']['X']['payAll']));
    }

    // ══ 2 by hand ═══════════════════════════════════════════════

    public function test_pay_is_head_times_salary_with_on_cost_and_the_raise_in_the_chosen_month(): void
    {
        $F = $this->fin(['sal' => ['oncost' => 20, 'raise' => 10, 'raiseMonth' => 4],
            'man' => [['cc' => 'Operations', 'title' => 'W', 'head' => 2, 'sal' => 1000, 'hire' => ['2027-02' => 1]]]]);
        $X = $this->go($F);
        $this->assertSame(2400.0, $X['pay']['Operations'][0]);           // 2 x 1000 x 1.20
        $this->assertSame(3600.0, $X['pay']['Operations'][1]);           // a third person starts in February
        $this->assertSame(3600.0, $X['pay']['Operations'][2]);
        $this->assertSame(3960.0, $X['pay']['Operations'][3]);           // April: the salary rises 10%
        $this->assertSame(3960.0, $X['pay']['Operations'][11]);
        $this->assertSame([2.0, 3.0], array_slice($X['heads'], 0, 2));
        $this->assertSame(0.0, $X['pay']['General'][0]);
    }

    public function test_the_raise_is_not_applied_in_the_first_month_even_when_it_is_the_raise_month(): void
    {
        $F = $this->fin(['sal' => ['oncost' => 0, 'raise' => 10, 'raiseMonth' => 1],
            'man' => [['cc' => 'General', 'title' => 'A', 'head' => 1, 'sal' => 1000, 'hire' => []]]]);
        $X = $this->go($F, $this->plan(['n' => 14]));
        $this->assertSame(1000.0, $X['pay']['General'][0]);
        $this->assertSame(1100.0, $X['pay']['General'][12]);             // January of the second year
        $this->assertSame(1100.0, $X['pay']['General'][13]);
    }

    public function test_the_three_cost_centres_stay_apart_and_an_unknown_one_becomes_operations(): void
    {
        $F = $this->fin(['sal' => ['oncost' => 0, 'raise' => 0, 'raiseMonth' => 1], 'man' => [
            ['cc' => 'Sales & Marketing', 'title' => 'S', 'head' => 1, 'sal' => 500, 'hire' => []],
            ['cc' => 'General', 'title' => 'G', 'head' => 1, 'sal' => 300, 'hire' => []],
            ['cc' => 'Nonsense', 'title' => 'O', 'head' => 1, 'sal' => 100, 'hire' => []],
        ]]);
        $X = $this->go($F);
        $this->assertSame([100.0, 500.0, 300.0], [$X['pay']['Operations'][0], $X['pay']['Sales & Marketing'][0], $X['pay']['General'][0]]);
        $this->assertSame(900.0, $X['payAll'][0]);
    }

    public function test_a_fixed_expense_grows_monthly_with_the_yearly_cost_increase(): void
    {
        $F = $this->fin(['infl' => 12, 'exp' => [['etype' => 'General', 'cat' => 'a', 'name' => 'a', 'method' => 'fixed', 'amt' => 1000, 'terms' => 'monthly']]]);
        $X = $this->go($F, $this->plan(['n' => 13]));
        $this->assertSame(1000.0, $X['ex']['General'][0]);
        $this->assertEqualsWithDelta(1000 * pow(1.12, 1 / 12), $X['ex']['General'][1], 0.006);
        $this->assertEqualsWithDelta(1120.0, $X['ex']['General'][12], 0.006);
        $this->assertSame($X['ex']['General'], $X['exAll']);
    }

    public function test_a_one_time_expense_is_billed_at_once_spread_over_the_months_and_the_rest_is_prepaid(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'Marketing', 'cat' => 'c', 'name' => 'Campaign', 'method' => 'once', 'amt' => 120000, 'ym' => '2027-01', 'n' => 3, 'terms' => 'monthly']]]);
        $X = $this->go($F);
        $this->assertSame([40000.0, 40000.0, 40000.0, 0.0], array_slice($X['ex']['Marketing'], 0, 4));
        $this->assertSame(120000.0, $X['expBill'][0]);
        $this->assertSame(120000.0, $X['expPaid'][0]);                   // monthly terms: paid in the month it happens
        $this->assertSame([80000.0, 40000.0, 0.0], array_slice($X['expPre'], 0, 3));
        $this->assertSame(0.0, $X['expAP'][5]);
        $this->assertSame(['state' => 'ok', 'perMonth' => 40000.0, 'from' => '2027-01', 'to' => '2027-03', 'months' => 3, 'spills' => false], $X['onceInfo'][0]);
    }

    public function test_a_one_time_expense_that_runs_past_the_plan_says_so_and_a_month_outside_the_plan_costs_nothing(): void
    {
        $F = $this->fin(['exp' => [
            ['etype' => 'General', 'cat' => 'a', 'name' => 'a', 'method' => 'once', 'amt' => 1200, 'ym' => '2027-11', 'n' => 6, 'terms' => 'monthly'],
            ['etype' => 'General', 'cat' => 'b', 'name' => 'b', 'method' => 'once', 'amt' => 900, 'ym' => '2020-01', 'n' => 2, 'terms' => 'monthly'],
        ]]);
        $X = $this->go($F);
        $this->assertSame([200.0, 200.0], array_slice($X['ex']['General'], 10, 2));
        $this->assertTrue($X['onceInfo'][0]['spills']);
        $this->assertSame('2027-12', $X['onceInfo'][0]['to']);
        $this->assertSame(['state' => 'choose'], $X['onceInfo'][1]);
        $this->assertSame(0.0, array_sum(array_slice($X['ex']['General'], 0, 10)));
    }

    public function test_quarterly_in_advance_pays_three_months_at_the_start_and_the_unexpensed_part_is_prepaid(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'General', 'cat' => 'r', 'name' => 'Rent', 'method' => 'fixed', 'amt' => 1000, 'terms' => 'q']]]);
        $X = $this->go($F);
        $this->assertSame([3000.0, 0.0, 0.0, 3000.0], array_slice($X['expPaid'], 0, 4));
        $this->assertSame([2000.0, 1000.0, 0.0, 2000.0], array_slice($X['expPre'], 0, 4));
        $this->assertSame(1000.0, $X['ex']['General'][1]);
    }

    public function test_advance_terms_on_a_percentage_expense_fall_back_to_monthly(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'Sales', 'cat' => 'c', 'name' => 'c', 'method' => 'pctSales', 'amt' => 2, 'terms' => 'a']]]);
        $X = $this->go($F);
        $this->assertSame($X['ex']['Sales'], $X['expPaid']);
        $this->assertSame(array_fill(0, 12, 0.0), $X['expPre']);
    }

    public function test_customised_payment_days_split_the_bill_across_months(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'COGS', 'cat' => 'w', 'name' => 'Water', 'method' => 'fixed', 'amt' => 1000, 'terms' => 'custom',
            'custom' => [['p' => 0.5, 'd' => 0], ['p' => 0.5, 'd' => 45]]]]]);
        $X = $this->go($F);
        $this->assertSame(500.0, $X['expPaid'][0]);                      // half at once
        $this->assertSame(1000.0, $X['expPaid'][1]);                     // Feb: half of January's bill (day 45) and half of Feb's
        $this->assertSame(500.0, $X['expAP'][0]);
        $this->assertSame(500.0, $X['expAP'][5]);                        // always one half owed
    }

    public function test_a_payment_that_falls_after_the_plan_stays_payable(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'General', 'cat' => 'a', 'name' => 'a', 'method' => 'fixed', 'amt' => 100, 'terms' => 'custom', 'custom' => [['p' => 1, 'd' => 90]]]]]);
        $X = $this->go($F, $this->plan(['n' => 4]));
        $this->assertSame([0.0, 0.0, 0.0, 100.0], $X['expPaid']);        // January's bill falls due on 1 April
        $this->assertSame(400.0 - 100.0, $X['expAP'][3]);
    }

    public function test_percentage_and_per_head_expenses_follow_revenue_and_head_sold(): void
    {
        $P = $this->plan(['types' => [[
            'name' => 'A', 'active' => true, 'w0' => 100, 'vacc' => 0, 'med' => 0, 'mort' => 0, 'bh' => 0, '_pm' => 1,
            'phases' => [['m' => 2, 'adg' => 1.0, 'ration' => []]], 'pbase' => [],
            'buys' => ['head' => ['2027-01' => 10], 'w' => [], 'ppk' => ['2027-01' => 10]], 'sells' => ['ppk' => ['2027-01' => 20]],
        ]]]);
        $F = $this->fin(['exp' => [
            ['etype' => 'Sales', 'cat' => 'c', 'name' => 'Commission', 'method' => 'pctSales', 'amt' => 2, 'terms' => 'monthly'],
            ['etype' => 'Sales', 'cat' => 'd', 'name' => 'Delivery', 'method' => 'perHead', 'amt' => 50, 'terms' => 'monthly'],
        ]]);
        $X = $this->go($F, $P);
        $m = array_search(10.0, $X['sold'], true);
        $this->assertNotFalse($m);
        $this->assertEqualsWithDelta($X['rev'][$m] * 0.02 + 500 * pow(1.0, 1), $X['ex']['Sales'][$m], 0.011);
        $this->assertGreaterThan(0, $X['tot']['rev']);
    }

    public function test_cash_purchase_depreciates_from_the_month_after_down_to_the_salvage_value(): void
    {
        $F = $this->fin(['cap' => [['name' => 'M', 'cls' => 'Machinery and vehicles', 'ym' => '2027-01', 'cost' => 120000, 'life' => 1, 'method' => 'sl', 'salv' => 10, 'terms' => 'cash', 'disp' => '', 'proceeds' => 0]]]);
        $X = $this->go($F, $this->plan(['n' => 14]));
        $this->assertSame(120000.0, $X['capex'][0]);
        $this->assertSame(120000.0, $X['assetPaid'][0]);
        $this->assertSame(0.0, $X['assetAP'][0]);
        $this->assertSame(0.0, $X['dep'][0]);                            // nothing in the month of purchase
        $this->assertSame(9000.0, $X['dep'][1]);                         // (120,000 - 12,000) / 12
        $this->assertSame(9000.0, $X['dep'][12]);                        // the twelfth and last month
        $this->assertSame(0.0, $X['dep'][13]);                           // fully depreciated to the salvage value
        $this->assertSame(108000.0, $X['accDep'][13]);
        $this->assertSame(120000.0, $X['gross']['Machinery and vehicles'][13]);
    }

    public function test_land_and_no_depreciation_assets_are_never_depreciated(): void
    {
        $F = $this->fin(['cap' => [
            ['name' => 'Plot', 'cls' => 'Land', 'ym' => '2027-01', 'cost' => 1000000, 'life' => 5, 'method' => 'sl', 'salv' => 0, 'terms' => 'cash'],
            ['name' => 'Fence', 'cls' => 'Buildings and pens', 'ym' => '2027-01', 'cost' => 50000, 'life' => 5, 'method' => 'none', 'salv' => 0, 'terms' => 'cash'],
        ]]);
        $X = $this->go($F);
        $this->assertSame(0.0, array_sum($X['dep']));
        $this->assertSame(1000000.0, $X['gross']['Land'][11]);
        $this->assertSame(50000.0, $X['gross']['Buildings and pens'][11]);
    }

    public function test_selling_an_asset_gives_the_proceeds_and_the_gain_or_loss_against_its_book_value(): void
    {
        $F = $this->fin(['cap' => [['name' => 'T', 'cls' => 'Machinery and vehicles', 'ym' => '2027-01', 'cost' => 120000, 'life' => 10, 'method' => 'sl', 'salv' => 0, 'terms' => 'cash', 'disp' => '2027-05', 'proceeds' => 100000]]]);
        $X = $this->go($F);
        $this->assertSame(1000.0, $X['dep'][1]);                         // 120,000 / 120
        $this->assertSame(100000.0, $X['proceeds'][4]);
        $this->assertSame(0.0, $X['dep'][4]);                            // no depreciation in the month it is sold
        $this->assertSame(100000.0 - (120000 - 3000), $X['gainLoss'][4]);
        $this->assertSame(0.0, $X['accDep'][4]);                         // its accumulated depreciation leaves with it
        $this->assertSame(0.0, $X['gross']['Machinery and vehicles'][4]);
        $this->assertSame(120000.0, $X['gross']['Machinery and vehicles'][3]);
    }

    public function test_instalments_pay_a_down_payment_then_equal_parts_with_interest_on_the_unpaid_balance(): void
    {
        $F = $this->fin(['cap' => [['name' => 'P', 'cls' => 'Buildings and pens', 'ym' => '2027-01', 'cost' => 100000, 'life' => 10, 'method' => 'sl', 'salv' => 0, 'terms' => 'inst',
            'inst' => ['down' => 0.2, 'n' => 4, 'iv' => 'q', 'int' => 0.12]]]]);
        $X = $this->go($F, $this->plan(['n' => 24]));
        $this->assertSame(20000.0, $X['assetPaid'][0]);
        $this->assertSame(20000.0, $X['assetPaid'][3]);                  // 80,000 / 4, a quarter later
        $this->assertSame(20000.0, $X['assetPaid'][12]);
        $this->assertSame(80000.0, $X['assetAP'][0]);
        $this->assertSame(0.0, $X['assetAP'][12]);
        $this->assertSame(2400.0, $X['instInt'][3]);                     // 80,000 x 12% x 3/12
        $this->assertSame(600.0, $X['instInt'][12]);                     // 20,000 x 12% x 3/12
        $this->assertSame(0.0, $X['instInt'][4]);
    }

    public function test_instalments_that_fall_after_the_plan_are_left_owed(): void
    {
        $F = $this->fin(['cap' => [['name' => 'P', 'cls' => 'Machinery and vehicles', 'ym' => '2027-01', 'cost' => 100000, 'life' => 5, 'method' => 'sl', 'salv' => 0, 'terms' => 'inst',
            'inst' => ['down' => 0, 'n' => 20, 'iv' => 'm', 'int' => 0]]]]);
        $X = $this->go($F);
        $this->assertSame(5000.0, $X['assetPaid'][1]);
        $this->assertSame(5000.0, $X['assetPaid'][11]);
        $this->assertSame(100000.0 - 11 * 5000.0, $X['assetAP'][11]);    // nine instalments fall after the plan and stay owed
    }

    public function test_an_asset_against_a_loan_is_paid_in_full_in_cash_here_and_its_loan_comes_in_phase_f5(): void
    {
        $F = $this->fin(['cap' => [['name' => 'T', 'cls' => 'Machinery and vehicles', 'ym' => '2027-02', 'cost' => 500000, 'life' => 5, 'method' => 'sl', 'salv' => 0, 'terms' => 'loan', 'eqPct' => 30]]]);
        $X = $this->go($F);
        $this->assertSame(500000.0, $X['assetPaid'][1]);
        $this->assertSame(500000.0, $X['capex'][1]);
    }

    public function test_assets_owned_before_the_plan_are_depreciated_over_their_remaining_months_and_land_never(): void
    {
        $F = $this->fin();
        $F['ob']['fa'] = [
            ['id' => 1, 'name' => 'Land', 'cat' => 'land', 'gross' => 5000000, 'acc' => 0, 'rem' => 0, 'dep' => null],
            ['id' => 2, 'name' => 'Pens', 'cat' => 'building', 'gross' => 2400000, 'acc' => 600000, 'rem' => 90, 'dep' => null],
            ['id' => 3, 'name' => 'Tractor', 'cat' => 'vehicles', 'gross' => 900000, 'acc' => 840000, 'rem' => 0, 'dep' => 25000],
        ];
        $X = $this->go($F);
        $this->assertSame(20000.0 + 25000.0, $X['depOpen'][0]);          // 1,800,000 / 90 and 25,000 a month
        $this->assertSame(45000.0, $X['depOpen'][1]);
        $this->assertSame(30000.0, $X['depOpen'][2]);                    // the tractor has only 60,000 left: 25,000 + 25,000 + 10,000
        $this->assertSame(20000.0, $X['depOpen'][3]);                    // then only the pens
        $this->assertSame(5000000.0, $X['gross']['Land'][0]);
        $this->assertSame(2400000.0, $X['gross']['Buildings and pens'][5]);
        $this->assertSame(900000.0, $X['gross']['Machinery and vehicles'][5]);
        $this->assertSame(600000.0 + 840000.0 + 45000.0, $X['accDep'][0]);
    }

    // ══ 3 bad input and exactness ════════════════════════════════

    public function test_text_and_blanks_in_numbers_count_as_zero_and_nothing_crashes(): void
    {
        $F = $this->fin(['sal' => ['oncost' => 'x', 'raise' => '', 'raiseMonth' => 99],
            'man' => [['cc' => 'General', 'title' => null, 'head' => 'abc', 'sal' => '', 'hire' => ['2027-01' => 'q']], 'bad'],
            'exp' => [['etype' => 'Oops', 'method' => 'nope', 'amt' => 'zz', 'terms' => 'weird'], 5],
            'cap' => [['ym' => 'nope', 'cost' => 'many'], ['ym' => '2027-01', 'cost' => '1000', 'life' => 'x', 'salv' => '', 'terms' => 'strange', 'cls' => 'Spaceship']]]);
        $X = $this->go($F);
        $this->assertSame(0.0, array_sum($X['payAll']));
        $this->assertSame(0.0, array_sum($X['exAll']));
        $this->assertSame(1000.0, $X['capex'][0]);
        $this->assertSame(1000.0, $X['gross']['Machinery and vehicles'][0]);
    }

    public function test_the_documents_are_not_changed_and_the_run_is_repeatable(): void
    {
        $P = $this->plan();
        $F = $this->fin(['exp' => [['etype' => 'General', 'cat' => 'a', 'name' => 'a', 'method' => 'fixed', 'amt' => 100, 'terms' => 'q']]]);
        $p0 = json_encode($P); $f0 = json_encode($F);
        $a = (new FsFinanceEngine())->run($P, $F);
        $b = (new FsFinanceEngine())->run($P, $F);
        $this->assertSame($p0, json_encode($P));
        $this->assertSame($f0, json_encode($F));
        $this->assertEquals($a, $b);
    }

    public function test_repeating_decimals_stay_exact_to_the_cent(): void
    {
        $F = $this->fin(['exp' => [['etype' => 'General', 'cat' => 'a', 'name' => 'a', 'method' => 'once', 'amt' => 100, 'ym' => '2027-01', 'n' => 3, 'terms' => 'monthly']]]);
        $X = $this->go($F);
        $this->assertSame([33.33, 33.33, 33.33], array_slice($X['ex']['General'], 0, 3));
        $this->assertSame(100.0, $X['expBill'][0]);
        $this->assertSame([66.67, 33.33, 0.0], array_slice($X['expPre'], 0, 3));
    }

    public function test_an_empty_document_gives_zeros_for_every_month_of_the_plan(): void
    {
        $X = $this->go($this->fin(), $this->plan(['n' => 7]));
        $this->assertSame(7, $X['N']);
        foreach (['payAll', 'exAll', 'dep', 'capex', 'accDep', 'assetAP'] as $k) {
            $this->assertSame(array_fill(0, 7, 0.0), $X[$k], $k);
        }
        $this->assertTrue($X['noOpen']);
    }
}
