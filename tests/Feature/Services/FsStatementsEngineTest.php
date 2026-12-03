<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsStatementsEngineTest — Financial Studies F5: opening balance, loans, funding facility, tax and the three statements
//
//  Business questions:
//   1  For ten finance documents (opening balances with every settlement style, loans you already have, new loans of
//      each kind, loans against assets, funding facility, owners' money, tax across years), does every monthly line of
//      the income statement, balance sheet and cash flow equal what the prototype's own engine gives?
//   2  Does the balance sheet balance every month, and does closing cash equal opening cash plus the net cash flow?
//   3  Small cases worked out by hand: a single settlement, a loan paid off, the facility drawn to keep minimum cash, tax paid the year after.
//   4  Bad input never crashes and the documents are not changed.
//
//  📌 METHODOLOGY REFERENCE: OpeningBalanceSettlement (#79), LoansAndFundingFacility (#80), IncomeTaxOnYearToDateProfit (#81), ThreeStatementsFromTheModel (#82)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFinModel;
use App\Services\FsPlanModel;
use App\Services\FsStatementsEngine;
use Tests\TestCase;

class FsStatementsEngineTest extends TestCase
{
    private static ?array $cases = null;

    private function cases(): array
    {
        return self::$cases ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/stm.json')), true);
    }

    private function arr(array $exp, array $act, string $at): void
    {
        $this->assertCount(count($exp), $act, "$at length");
        foreach ($exp as $i => $v) {
            $this->assertEqualsWithDelta((float) $v, (float) $act[$i], max(0.011, abs((float) $v) * 1e-7), "{$at}[{$i}] expected {$v} got {$act[$i]}");
        }
    }

    public function test_every_line_matches_the_prototype(): void
    {
        $eng = new FsStatementsEngine();
        foreach ($this->cases() as $c) {
            // The prototype figures of 'newLoans' include a "bullet at the end" loan. That repayment method was removed
            // on purpose (a saved bullet loan becomes equal principal), so this one case is covered by
            // test_new_loans_without_bullet_still_balance and by FsLoanInstallmentIntervalTest instead.
            if ($c['name'] === 'newLoans') {
                continue;
            }
            $o = $eng->run($c['plan'], $c['fin']);
            $X = $c['X'];
            foreach (['IS', 'BS', 'CF'] as $st) {
                foreach ($X[$st] as $k => $a) {
                    $this->arr($a, $o[$st][$k], "{$c['name']} $st.$k");
                }
            }
            foreach (['assets', 'liab', 'equity', 'check'] as $k) {
                $this->arr($X[$k], $o[$k], "{$c['name']} $k");
            }
            foreach (['lb', 'cur', 'fac', 'need', 'gap', 'nd', 'lp', 'li'] as $k) {
                $this->arr($X[$k], $o[$k], "{$c['name']} $k");
            }
            foreach ($X['LR'] as $k => $a) {
                if ($k !== 'rows') {
                    $this->arr($a, $o['LR'][$k], "{$c['name']} LR.$k");
                }
            }
            $this->assertSame(count($X['LR']['rows']), count($o['LR']['rows']), $c['name'] . ' loan rows');
            foreach ($X['LR']['rows'] as $i => $r) {
                $done = $r['done'] !== null && $r['done'] < $o['N'] ? $r['done'] : null;
                $got = $o['LR']['rows'][$i]['doneYm'];
                $this->assertSame($done === null ? null : $o['ms'][$done], $got, $c['name'] . ' loan done ' . $r['name']);
            }
            foreach (['collRecv', 'relPre', 'payroll0'] as $k) {
                $this->arr($X[$k], $o[$k], "{$c['name']} $k");
            }
            foreach (['rev', 'gp', 'ebitda', 'ni', 'fin', 'tax', 'capex', 'sold', 'bought'] as $k) {
                $this->assertEqualsWithDelta((float) $X['tot'][$k], (float) $o['tot'][$k], max(0.011, abs((float) $X['tot'][$k]) * 1e-7), "{$c['name']} tot.$k");
            }
            $this->assertEqualsWithDelta($X['minCash'], $o['minCash'], 0.011, $c['name'] . ' minCash');
            $this->assertSame($X['minIdx'], $o['minIdx'], $c['name'] . ' minIdx');
            $this->assertEqualsWithDelta($X['peakNeed'], $o['peakNeed'], 0.011, $c['name'] . ' peakNeed');
            $this->assertSame($X['peakIdx'], $o['peakIdx'], $c['name'] . ' peakIdx');
            $this->assertEqualsWithDelta($X['re0'], $o['re0'], 0.011, $c['name'] . ' re0');
            foreach (['assets0', 'liab0', 'eqT', 'diff', 'stock', 'feedStock', 'loans0', 'accInt0', 'fa0', 'oca0', 'ocl0'] as $k) {
                $this->assertEqualsWithDelta($X['O'][$k], $o['O'][$k], 0.011, $c['name'] . ' O.' . $k);
            }
            $this->assertCount(count($X['openRows']), $o['openRows'], $c['name'] . ' openRows');
            foreach ($X['openRows'] as $i => $r) {
                $this->assertSame($r['kind'], $o['openRows'][$i]['kind']);
                $this->arr($r['a'], $o['openRows'][$i]['a'], "{$c['name']} openRows[$i]");
            }
        }
    }

    public function test_balance_sheet_balances_and_cash_ties_every_month(): void
    {
        $eng = new FsStatementsEngine();
        foreach ($this->cases() as $c) {
            $o = $eng->run($c['plan'], $c['fin']);
            foreach ($o['check'] as $i => $v) {
                $this->assertEqualsWithDelta(0.0, $v, 0.011, $c['name'] . " check[$i]");
            }
            $prev = $o['O']['cash'];
            foreach ($o['CF']['net'] as $i => $net) {
                $this->assertEqualsWithDelta($o['BS']['cash'][$i], $prev + $net, 0.02, $c['name'] . " cash tie[$i]");
                $prev = $o['BS']['cash'][$i];
            }
        }
    }

    // 📌 METHODOLOGY REFERENCE: RevenueByCattleType (#93)
    public function test_revenue_by_cattle_type_adds_up_to_revenue_every_month(): void
    {
        $eng = new FsStatementsEngine();
        foreach ($this->cases() as $c) {
            $o = $eng->run($c['plan'], $c['fin']);
            $this->assertIsArray($o['revTypes'], $c['name']);
            foreach ($o['IS']['rev'] as $i => $rev) {
                $sum = 0.0;
                foreach ($o['revTypes'] as $m) {
                    $sum += (float) $m[$i];
                }
                if ($o['revTypes']) {
                    $this->assertEqualsWithDelta((float) $rev, $sum, 0.05, $c['name'] . " revenue by type [$i]");
                }
            }
        }
    }

    private function find(string $name): array
    {
        foreach ($this->cases() as $c) {
            if ($c['name'] === $name) {
                return $c;
            }
        }
        $this->fail("no case $name");
    }

    public function test_facility_keeps_minimum_cash_within_its_limit(): void
    {
        $c = $this->find('facilityEquityAssetLoans');
        $o = (new FsStatementsEngine())->run($c['plan'], $c['fin']);
        $limit = (float) $c['fin']['fac']['limit'];
        $min = (float) $c['fin']['fac']['minCash'];
        foreach ($o['fac'] as $i => $f) {
            $this->assertLessThanOrEqual($limit + 0.01, $f);
            if ($f > 0.01 && $f < $limit - 0.01) {
                $this->assertGreaterThanOrEqual($min - 0.02, $o['BS']['cash'][$i]);
            }
        }
        $this->assertGreaterThan(0.0, max($o['fac']));
    }

    public function test_no_facility_shows_the_shortfall_as_funding_need(): void
    {
        $c = $this->find('noFacilityShortfall');
        $o = (new FsStatementsEngine())->run($c['plan'], $c['fin']);
        $this->assertSame(array_fill(0, $o['N'], 0.0), array_map('floatval', $o['fac']));
        $this->assertGreaterThan(0.0, $o['peakNeed']);
        $this->assertSame($o['gap'], $o['need']);
    }

    public function test_tax_is_zero_when_loss_making_and_paid_the_following_year(): void
    {
        $c = $this->find('taxProfitable');
        $o = (new FsStatementsEngine())->run($c['plan'], $c['fin']);
        $this->assertGreaterThan(0.0, array_sum($o['IS']['tax']));
        $first = substr($o['ms'][0], 0, 4);
        foreach ($o['ms'] as $i => $ym) {
            if (substr($ym, 0, 4) === $first) {
                $this->assertEqualsWithDelta(0.0, $o['CF']['taxp'][$i], 0.011, "no tax cash in first year $ym");
            }
        }
        $L = $this->find('taxWithLossesAndPayMonth');
        $o2 = (new FsStatementsEngine())->run($L['plan'], $L['fin']);
        $yr = null;
        $cumTax = 0.0;
        foreach ($o2['IS']['tax'] as $i => $t) {
            if (substr($o2['ms'][$i], 0, 4) !== $yr) {
                $yr = substr($o2['ms'][$i], 0, 4);
                $cumTax = 0.0;
            }
            $cumTax += $t;
            $this->assertGreaterThanOrEqual(-0.011, $cumTax, 'year-to-date tax is never negative');
        }
    }

    public function test_settlement_modes_by_hand(): void
    {
        $e = new FsStatementsEngine();
        $ms = ['2026-01', '2026-02', '2026-03', '2026-04'];
        $this->assertSame([0.0, 100.0, 0.0, 0.0], array_map('floatval', $e->dist($ms, ['mode' => 'one', 'm' => '2026-02'], '100')));
        $eq = $e->dist($ms, ['mode' => 'equal', 'm' => '2026-03', 'n' => 4], '100');
        $this->assertEquals([0, 0, 25, 25], array_map('floatval', $eq));
        $past = $e->dist($ms, ['mode' => 'equal', 'm' => '2025-06', 'n' => 2], '100');
        $this->assertEquals([50, 50, 0, 0], array_map('floatval', $past));
        $pct = $e->dist($ms, ['mode' => 'pct', 'rows' => [['p' => 0.5, 'd' => 30], ['p' => 0.5, 'd' => 100]]], '200');
        $this->assertEquals([100, 0, 0, 100], array_map('floatval', $pct));
        $months = $e->dist($ms, ['mode' => 'months', 'a' => ['2026-01' => 30, '2026-04' => 70]], '100');
        $this->assertEquals([30, 0, 0, 70], array_map('floatval', $months));
        $this->assertEquals([0, 0, 0, 0], array_map('floatval', $e->dist($ms, ['mode' => 'one', 'm' => '2026-02'], '0')));
        $this->assertEquals([0, 0, 0, 0], array_map('floatval', $e->dist($ms, ['mode' => 'one', 'm' => '2030-01'], '100')));
    }

    public function test_new_loans_without_bullet_still_balance(): void
    {
        $eng = new FsStatementsEngine();
        $c = $this->find('newLoans');
        $F = $c['fin'];
        // the removed "bullet" method is read as equal principal, never as a one-payment loan
        $this->assertSame('equal', FsFinModel::loanDefaults(['method' => 'bullet'])['method']);
        $o = $eng->run($c['plan'], $F);
        foreach ($o['check'] as $j => $v) {
            $this->assertEqualsWithDelta(0.0, (float) $v, 0.011, "balance sheet check month {$j}");
        }
    }

    public function test_bad_input_does_not_crash_and_inputs_are_not_changed(): void
    {
        $eng = new FsStatementsEngine();
        $c = $this->find('openingBalance');
        $P = $c['plan'];
        $F = $c['fin'];
        $F['loans'][] = ['name' => 'x', 'start' => 'bad', 'amount' => 'abc', 'rate' => null, 'months' => -4, 'grace' => 'q', 'method' => 'weird'];
        $F['eq'][] = ['ym' => 'nope', 'amt' => 'z'];
        $F['ob']['loans'][] = ['id' => 9, 'name' => '', 'bal' => 'x', 'rate' => 'y', 'inst' => null, 'iv' => 'zz', 'next' => 'bad', 'incl' => 1, 'acc' => 'q'];
        $before = json_encode([$P, $F]);
        $o = $eng->run($P, $F);
        $this->assertSame($before, json_encode([$P, $F]));
        $this->assertCount($o['N'], $o['check']);
        $e = $eng->run($P, []);
        $this->assertCount($e['N'], $e['IS']['rev']);
        $codes = array_column($eng->problems(FsFinModel::fill($F), FsPlanModel::months(FsPlanModel::fill($P)['start'], FsPlanModel::fill($P)['n'])), 'code');
        $this->assertContains('loanName', $codes);
    }
}
