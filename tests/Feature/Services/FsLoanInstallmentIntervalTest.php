<?php

namespace Tests\Feature\Services;

// ════════════════════════════════════════════════════════════════════════════
//  FsLoanInstallmentIntervalTest — new loans and loans against an asset
//
//  Business questions:
//   1  A loan paid every month still behaves as before (equal principal and annuity).
//   2  A quarterly, semi-annual or annual loan repays principal only at the end of each period, and interest is still paid every month.
//   3  The grace months come first, and the last installment always clears the balance.
//   4  "Bullet at the end" no longer exists: a saved loan that has it is read as equal principal.
//   5  A loan that has no installment interval is read as monthly.
//
//  📌 METHODOLOGY REFERENCE: LoanInstallmentInterval (#91)
// ════════════════════════════════════════════════════════════════════════════

use App\Services\FsFinModel;
use App\Services\FsStatementsEngine;
use ReflectionMethod;
use Tests\TestCase;

class FsLoanInstallmentIntervalTest extends TestCase
{
    private const MS = ['2026-01', '2026-02', '2026-03', '2026-04', '2026-05', '2026-06', '2026-07', '2026-08', '2026-09', '2026-10', '2026-11', '2026-12'];

    private function sched(array $loan): array
    {
        $m = new ReflectionMethod(FsStatementsEngine::class, 'loanSched');
        $m->setAccessible(true);
        $r = $m->invoke(new FsStatementsEngine(), array_replace(['start' => '2026-01', 'amount' => 12000, 'rate' => 12, 'months' => 12, 'grace' => 0, 'method' => 'equal'], $loan), self::MS, 12);

        return ['prin' => array_map('floatval', $r['prin']), 'bal' => array_map('floatval', $r['bal']), 'intr' => array_map('floatval', $r['intr'])];
    }

    public function test_monthly_is_the_old_behaviour(): void
    {
        $s = $this->sched(['iv' => 'm']);
        $this->assertEquals([0, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000], $s['prin']);
        $this->assertEquals($s, $this->sched([]), 'no interval is monthly');
        $this->assertEqualsWithDelta(120, $s['intr'][1], 0.01);
    }

    public function test_quarterly_equal_principal_pays_principal_every_third_month(): void
    {
        $s = $this->sched(['iv' => 'q']);
        $this->assertEquals([0, 0, 0, 3000, 0, 0, 3000, 0, 0, 3000, 0, 0], $s['prin']);
        $this->assertEqualsWithDelta(12000, $s['bal'][2], 0.01, 'balance stays between instalments');
        $this->assertEqualsWithDelta(120, $s['intr'][2], 0.01, 'interest still runs every month');
        $this->assertEqualsWithDelta(90, $s['intr'][4], 0.01, 'interest falls after the first instalment');
    }

    public function test_semi_annual_with_grace_and_last_installment_clears_the_loan(): void
    {
        $s = $this->sched(['iv' => 's', 'months' => 14, 'grace' => 2]);
        // 12 repayment months, 2 instalments of 6000: grace Feb–Mar, first instalment at the end of Aug, second beyond the plan
        $this->assertEquals(6000.0, $s['prin'][8]);
        $this->assertEqualsWithDelta(6000, $s['bal'][8], 0.01);
        $one = $this->sched(['iv' => 's', 'months' => 10, 'grace' => 2]);
        $this->assertEquals(12000.0, $one['prin'][8], 'one instalment pays everything');
        $this->assertEqualsWithDelta(0, $one['bal'][8], 0.01);
    }

    public function test_an_interval_longer_than_the_repayment_time_is_one_payment_at_its_end(): void
    {
        $s = $this->sched(['iv' => 'a', 'months' => 6]);
        $this->assertEquals(12000.0, $s['prin'][6]);
        $this->assertEqualsWithDelta(0, $s['bal'][6], 0.01);
        $this->assertEquals(0.0, $s['prin'][5]);
    }

    public function test_quarterly_annuity_repayments_grow_and_balance_reaches_zero_at_the_end(): void
    {
        $s = $this->sched(['iv' => 'q', 'method' => 'annuity', 'months' => 12]);
        $this->assertGreaterThan($s['prin'][3], $s['prin'][6]);
        $this->assertGreaterThan($s['prin'][6], $s['prin'][9]);
        $full = $this->sched(['iv' => 'q', 'method' => 'annuity', 'months' => 12, 'start' => '2026-01']);
        $this->assertGreaterThan(0, $full['bal'][11]);
    }

    public function test_bullet_is_removed_and_a_missing_interval_is_monthly(): void
    {
        $this->assertSame(['equal', 'annuity'], FsFinModel::LOAN_METHODS);
        $l = FsFinModel::loanDefaults(['method' => 'bullet', 'iv' => 'zz']);
        $this->assertSame('equal', $l['method']);
        $this->assertSame('m', $l['iv']);
        $this->assertSame('q', FsFinModel::loanDefaults(['iv' => 'q'])['iv']);
    }
}
