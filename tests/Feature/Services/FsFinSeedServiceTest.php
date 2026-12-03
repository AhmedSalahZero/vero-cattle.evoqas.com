<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinSeedServiceTest — Financial Studies F4: the starting pay, expenses and cost increase of a study
//
//  Business questions:
//   1  From a company's expenses file, does the starting document equal what the prototype builds
//      (pay lines per cost centre, expense lines with their method, the yearly cost increase)?
//   2  Is a company with no expenses given three empty pay lines, and never another company's data?
//   3  Are feed, medicine and vaccination rows kept out, and pay rows kept out of the expense lines?
//   4  Do commission and delivery become % of sales and per head sold only when there are sales?
//   5  Is the cost increase left at 0 when there is no earlier year to compare with, and limited to 0–40%?
//   6  Are the explanations stored in both languages?
//
//  📌 METHODOLOGY REFERENCE: FinanceSeedFromExpenses (#78)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFinModel;
use App\Services\FsFinSeedService;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class FsFinSeedServiceTest extends TestCase
{
    use ApSqliteScaffold;

    private FsFinSeedService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsFinSeedService();
    }

    private function golden(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/finseed.json')), true);
    }

    private function load(int $co, array $c): void
    {
        foreach ($c['expenses'] as $e) {
            DB::table('ap_expenses')->insert(['company_id' => $co, 'expense_date' => $e['date'], 'expense_type' => $e['etype'], 'category' => $e['cat'], 'name' => $e['name'], 'amount' => $e['amount']]);
        }
        foreach ($c['sales'] as $s) {
            DB::table('ap_sales')->insert(['company_id' => $co, 'cattle_type' => 'A', 'sale_date' => $s['sd'], 'purchase_date' => '2024-06-01', 'sale_price' => $s['sp'], 'purchase_price' => 1]);
        }
    }

    private function plan(array $c): array
    {
        return ['start' => $c['plan']['start'], 'n' => $c['plan']['n']];
    }

    private function same(array $exp, array $act, string $at): void
    {
        $this->assertCount(count($exp['man']), $act['man'], "$at pay lines");
        foreach ($exp['man'] as $i => $m) {
            $this->assertSame($m['cc'], $act['man'][$i]['cc'], "$at pay $i cc");
            $this->assertSame($m['title'], $act['man'][$i]['title'], "$at pay $i title");
            $this->assertEqualsWithDelta($m['head'], $act['man'][$i]['head'], 0, "$at pay $i head");
            $this->assertEqualsWithDelta($m['sal'], $act['man'][$i]['sal'], 0.0001, "$at pay $i sal");
        }
        $this->assertCount(count($exp['exp']), $act['exp'], "$at expense lines");
        foreach ($exp['exp'] as $i => $e) {
            foreach (['etype', 'cat', 'name', 'method', 'ym', 'terms'] as $k) {
                $this->assertSame($e[$k], $act['exp'][$i][$k], "$at exp $i $k");
            }
            $this->assertEqualsWithDelta($e['amt'], $act['exp'][$i]['amt'], 0.0001, "$at exp $i amt");
            $this->assertEquals($e['n'], $act['exp'][$i]['n']);
        }
        $this->assertEqualsWithDelta($exp['infl'], $act['infl'], 0.0001, "$at infl");
    }

    // ── 1 parity ──
    public function test_each_prototype_case_gives_the_same_starting_document(): void
    {
        foreach ($this->golden() as $k => $c) {
            DB::table('ap_expenses')->delete(); DB::table('ap_sales')->delete();
            $this->load(3, $c);
            $this->same($c['fin'], $this->svc->seed(3, $this->plan($c)), $c['name']);
        }
    }

    public function test_the_sample_really_has_commission_delivery_pay_and_a_cost_increase(): void
    {
        $by = array_column($this->golden(), null, 'name');
        $methods = array_column($by['full']['fin']['exp'], 'method');
        $this->assertContains('pctSales', $methods);
        $this->assertContains('perHead', $methods);
        $this->assertContains('fixed', $methods);
        $this->assertGreaterThan(0, $by['full']['fin']['infl']);
        $this->assertSame(['Operations', 'General', 'Sales & Marketing'], array_column($by['full']['fin']['man'], 'cc'));
        $this->assertNotContains('pctSales', array_column($by['noSales']['fin']['exp'], 'method'));
    }

    // ── 2 blank company, other company ──
    public function test_a_company_with_no_expenses_gets_three_empty_pay_lines(): void
    {
        $F = $this->svc->seed(3, ['start' => '2027-01', 'n' => 12]);
        $this->assertSame(FsFinModel::CCS, array_column($F['man'], 'cc'));
        $this->assertSame([0, 0, 0], array_column($F['man'], 'head'));
        $this->assertSame([], $F['exp']);
        $this->assertSame(0.0, (float) $F['infl']);
        $this->assertFalse($this->svc->hasExpenses(3));
    }

    public function test_another_companys_expenses_are_never_used(): void
    {
        $this->load(4, $this->golden()[0]);
        $this->assertTrue($this->svc->hasExpenses(4));
        $this->assertFalse($this->svc->hasExpenses(3));
        $F = $this->svc->seed(3, ['start' => '2027-01', 'n' => 12]);
        $this->assertSame([], $F['exp']);
    }

    // ── 3 what is left out ──
    public function test_herd_costs_and_pay_rows_are_not_expense_lines(): void
    {
        $this->load(3, $this->golden()[0]);
        $names = array_column($this->svc->seed(3, ['start' => '2027-01', 'n' => 12])['exp'], 'name');
        foreach (['Feed purchase', 'Medicine', 'Farm labor salaries', 'Staff payroll', 'Sales staff wages'] as $n) {
            $this->assertNotContains($n, $names, $n);
        }
        $this->assertContains('Electricity', $names);
    }

    // ── 4 / 5 by hand ──
    public function test_a_small_file_is_worked_out_by_hand(): void
    {
        foreach ([['2026-10-05', 'General', 'Rent', 'Office rent', 3000], ['2026-11-05', 'General', 'Rent', 'Office rent', 3000], ['2026-12-05', 'General', 'Rent', 'Office rent', 3300],
                  ['2026-12-06', 'COGS', 'Labor', 'Salaries', 12000], ['2026-11-06', 'COGS', 'Labor', 'Salaries', 12000]] as [$d, $t, $c, $n, $a]) {
            DB::table('ap_expenses')->insert(['company_id' => 3, 'expense_date' => $d, 'expense_type' => $t, 'category' => $c, 'name' => $n, 'amount' => $a]);
        }
        $F = $this->svc->seed(3, ['start' => '2027-01', 'n' => 12]);
        $this->assertCount(1, $F['exp']);
        $this->assertEqualsWithDelta(3100, $F['exp'][0]['amt'], 0.0001);       // 9,300 over 3 months
        $this->assertSame('fixed', $F['exp'][0]['method']);
        $this->assertSame('2027-01', $F['exp'][0]['ym']);
        $this->assertSame(1, (int) $F['exp'][0]['n']);
        $this->assertSame(['cc' => 'Operations', 'head' => 1, 'sal' => 6667], array_intersect_key($F['man'][0], array_flip(['cc', 'head', 'sal'])));   // 24,000 over 3 months = 8,000, / 1.2
        $this->assertEqualsWithDelta(0, (float) $F['infl'], 0.0001);           // nothing earlier to compare with
    }

    public function test_the_cost_increase_is_limited_to_forty_percent(): void
    {
        foreach ([['2025-01-10', 100], ['2026-01-10', 1000]] as [$d, $a]) {
            DB::table('ap_expenses')->insert(['company_id' => 3, 'expense_date' => $d, 'expense_type' => 'General', 'category' => 'x', 'name' => 'y', 'amount' => $a]);
        }
        $this->assertEqualsWithDelta(40.0, (float) $this->svc->seed(3, ['start' => '2027-01', 'n' => 12])['infl'], 0.0001);
    }

    // ── 6 languages and completeness ──
    public function test_the_explanations_are_in_both_languages_and_the_document_is_complete(): void
    {
        $F = $this->svc->seed(3, ['start' => '2027-01', 'n' => 12]);
        foreach ($F['basis'] as $b) {
            $this->assertNotSame('', $b['en']);
            $this->assertNotSame('', $b['ar']);
        }
        $this->assertCount(3, $F['basis']); // expenses note, no-statements note (F5), tax note
        $this->assertSame($F, FsFinModel::fill($F));
        $this->assertSame(2, $F['v']);
        $this->assertSame(22.5, (float) $F['tax']['rate']);
    }
}
