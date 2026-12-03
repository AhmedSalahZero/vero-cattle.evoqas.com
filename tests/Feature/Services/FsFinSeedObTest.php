<?php

namespace Tests\Feature\Services;

// ══════════════════════════════════════════════════════════════════
//  FsFinSeedObTest — Financial Studies F5: the opening balance sheet taken from the uploaded statements
//
//  Business questions:
//   1  From the last month of the company's uploaded statements, does the starting opening balance equal what the prototype builds
//      (cash, receivables, payables less tax, assets split into land / buildings / machinery, loans, paid-in capital, the retained-earnings plug)?
//   2  Does a company with no statements keep an empty opening balance and a note saying so, and never see another company's statements?
//   3  Does the sheet balance after the plug, and is the user's typing replaced only when asked?
//
//  📌 METHODOLOGY REFERENCE: OpeningBalanceFromStatements (#83)
// ══════════════════════════════════════════════════════════════════

use App\Services\FsFinModel;
use App\Services\FsFinSeedService;
use App\Services\FsStatementsEngine;
use Illuminate\Support\Facades\DB;
use Tests\Support\ApSqliteScaffold;
use Tests\TestCase;

class FsFinSeedObTest extends TestCase
{
    use ApSqliteScaffold;

    private FsFinSeedService $svc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootFsTables();
        $this->svc = new FsFinSeedService();
    }

    private function cases(): array
    {
        return json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/obseed.json')), true);
    }

    private function load(int $co, array $c): void
    {
        $n = 0;
        foreach ($c['statements'] as $r) {
            foreach ($r['vals'] as $ym => $v) {
                DB::table('ap_statement_lines')->insert(['company_id' => $co, 'statement' => $r['statement'], 'section' => $r['section'], 'line' => $r['line'], 'sort_no' => $n++, 'month' => $ym, 'amount' => round($v, 2)]);
            }
        }
    }

    public function test_matches_the_prototype(): void
    {
        foreach ($this->cases() as $c) {
            $this->load(1, $c);
            $F = FsFinModel::newFinBase();
            $ok = $this->svc->obFromStatements(1, $c['plan'], $F);
            $this->assertSame($c['ok'], $ok, $c['name']);
            if (! $ok) {
                $this->assertSame(0.0, (float) $F['ob']['cash'], $c['name'] . ' stays empty');
                DB::table('ap_statement_lines')->delete();
                continue;
            }
            $E = $c['ob'];
            $A = $F['ob'];
            foreach (['cash', 'inv'] as $k) {
                $this->assertEqualsWithDelta((float) $E[$k], (float) $A[$k], 0.011, $c['name'] . ' ' . $k);
            }
            foreach ($E['items'] as $k => $it) {
                $this->assertEqualsWithDelta((float) $it['amt'], (float) $A['items'][$k]['amt'], 0.011, $c['name'] . ' item ' . $k);
            }
            $this->assertCount(count($E['fa']), $A['fa'], $c['name'] . ' fixed assets');
            foreach ($E['fa'] as $i => $f) {
                foreach (['name', 'cat'] as $k) {
                    $this->assertSame($f[$k], $A['fa'][$i][$k]);
                }
                foreach (['gross', 'acc', 'rem'] as $k) {
                    $this->assertEqualsWithDelta((float) $f[$k], (float) $A['fa'][$i][$k], 0.011, $c['name'] . " fa[$i].$k");
                }
            }
            $this->assertCount(count($E['loans']), $A['loans'], $c['name'] . ' loans');
            foreach ($E['loans'] as $i => $l) {
                $this->assertSame($l['name'], $A['loans'][$i]['name']);
                $this->assertSame($l['iv'], $A['loans'][$i]['iv']);
                foreach (['bal', 'rate', 'inst'] as $k) {
                    $this->assertEqualsWithDelta((float) $l[$k], (float) $A['loans'][$i][$k], 0.00011, $c['name'] . " loan[$i].$k");
                }
            }
            foreach (['paid', 'legal', 're'] as $k) {
                $this->assertEqualsWithDelta((float) $E['eq'][$k], (float) $A['eq'][$k], 1.01, $c['name'] . ' eq.' . $k);
            }
            $this->assertFalse($A['ok']);
            $this->assertSame(['en', 'ar'], array_keys(end($F['basis'])));
            $O = (new FsStatementsEngine())->openingBalance($c['plan'], FsFinModel::fill($F));
            $this->assertLessThan(1.0, abs((float) $O['diff']), $c['name'] . ' sheet balances after the plug');
            DB::table('ap_statement_lines')->delete();
        }
    }

    public function test_other_companys_statements_are_never_used_and_seed_reports_it(): void
    {
        $c = $this->cases()[0];
        $this->load(2, $c);
        $F = FsFinModel::newFinBase();
        $this->assertFalse($this->svc->obFromStatements(1, $c['plan'], $F));
        $seed = $this->svc->seed(1, $c['plan']);
        $this->assertSame(0.0, (float) $seed['ob']['cash']);
        $this->assertStringContainsString('No financial statements', $seed['basis'][count($seed['basis']) - 2]['en']);
        $this->assertSame('2025-12', $this->svc->lastStatementMonth(2));
        $this->assertNull($this->svc->lastStatementMonth(1));
    }

    public function test_seed_includes_the_opening_balance_when_statements_exist(): void
    {
        $c = $this->cases()[0];
        $this->load(1, $c);
        $seed = $this->svc->seed(1, $c['plan']);
        $this->assertEqualsWithDelta((float) $c['ob']['cash'], (float) $seed['ob']['cash'], 0.011);
        $this->assertCount(count($c['ob']['fa']), $seed['ob']['fa']);
    }
}
