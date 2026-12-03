<?php

namespace Tests\Unit\Services;

use App\Services\ApStatementsForm;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

// StatementsOnScreenEntry (#90) — typed statements are validated and shaped like an Excel read.
class ApStatementsFormTest extends TestCase
{
    private function line(string $st, string $sec, string $name, array $vals): array
    {
        return ['stmt' => $st, 'section' => $sec, 'line' => $name, 'vals' => $vals];
    }

    public function test_blank_form_has_preset_lines_and_requested_months(): void
    {
        $b = (new ApStatementsForm())->blank('2025-11', 4);
        $this->assertSame(['2025-11', '2025-12', '2026-01', '2026-02'], $b['months']);
        $this->assertNotEmpty($b['lines']);
        $this->assertFalse($b['saved']);
    }

    public function test_valid_lines_become_rows_and_blank_lines_are_ignored(): void
    {
        $r = (new ApStatementsForm())->normalize(['2025-01', '2025-02'], [
            $this->line('Income Statement', 'Revenue', 'Cattle sales', ['2025-01' => '1000', '2025-02' => '']),
            $this->line('Income Statement', 'Revenue', 'Other', []),
        ]);
        $this->assertCount(1, $r['rows']);
        $this->assertSame(['2025-01' => 1000.0], $r['rows'][0]['vals']);
        $this->assertSame(1, $r['blank']);
        $this->assertSame('form', $r['layout']);
    }

    public function test_amount_without_a_name_is_an_error(): void
    {
        $this->expectException(ValidationException::class);
        (new ApStatementsForm())->normalize(['2025-01'], [$this->line('Income Statement', 'Revenue', '', ['2025-01' => 5])]);
    }

    public function test_non_numeric_amount_is_an_error(): void
    {
        $this->expectException(ValidationException::class);
        (new ApStatementsForm())->normalize(['2025-01'], [$this->line('Income Statement', 'Revenue', 'Sales', ['2025-01' => 'abc'])]);
    }

    public function test_unbalanced_balance_sheet_is_a_warning_not_a_block(): void
    {
        $r = (new ApStatementsForm())->normalize(['2025-01'], [
            $this->line('Balance Sheet', 'Current assets', 'Cash', ['2025-01' => 500]),
            $this->line('Balance Sheet', 'Equity', 'Capital', ['2025-01' => 400]),
        ]);
        $this->assertCount(1, $r['rows'] ? $r['issues'] : []);
        $this->assertSame('warn', $r['issues'][0]['lvl']);
    }

    public function test_balanced_balance_sheet_has_no_warning(): void
    {
        $r = (new ApStatementsForm())->normalize(['2025-01'], [
            $this->line('Balance Sheet', 'Current assets', 'Cash', ['2025-01' => 500.004]),
            $this->line('Balance Sheet', 'Equity', 'Capital', ['2025-01' => 500]),
        ]);
        $this->assertSame([], $r['issues']);
    }

    public function test_no_valid_month_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        (new ApStatementsForm())->normalize(['bad'], []);
    }
}
