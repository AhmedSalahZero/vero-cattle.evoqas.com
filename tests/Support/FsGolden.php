<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

// Helpers for the Financial Studies parity tests (phases F1 and later).
//
// The "golden" numbers in tests/fixtures/financial_studies/golden.json were produced by running the
// V8 prototype's OWN code (tests/fixtures/financial_studies/make_golden.cjs) on its real sample of
// 1,148 sales rows. A test loads the same rows into the database, runs the PHP service, and
// compares the result with the prototype's, number by number.
trait FsGolden
{
    private static ?array $goldenCache = null;

    protected function golden(): array
    {
        return self::$goldenCache ??= json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/golden.json')), true);
    }

    /** The prototype's sample sales as ap_sales rows of one company. Returns the number of rows loaded. */
    protected function loadSampleSales(int $companyId): int
    {
        $rows = json_decode(file_get_contents(base_path('tests/fixtures/financial_studies/sales.json')), true);
        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table('ap_sales')->insert(array_map(fn ($r) => [
                'company_id' => $companyId, 'customer' => $r['cust'] ?? null, 'sale_date' => $r['sd'], 'purchase_date' => $r['pd'],
                'cattle_type' => $r['type'], 'purchase_weight_kg' => $r['pw'], 'sale_weight_kg' => $r['sw'], 'days_fed' => $r['days'],
                'sale_price' => $r['sp'], 'purchase_price' => $r['pp'], 'medicine_cost' => $r['med'] ?? 0, 'feed_cost' => $r['feed'] ?? 0,
            ], $chunk));
        }

        return count($rows);
    }

    /** The two purchase batches and the deaths the golden "withMortality" case uses. */
    protected function loadSampleMortality(int $companyId): void
    {
        DB::table('ap_purchases')->insert([
            ['company_id' => $companyId, 'purchase_date' => '2022-03-01', 'supplier' => 'x', 'cattle_type' => 'Mixed-breed bull calves', 'head_count' => 400, 'total_weight_kg' => 140000, 'total_price' => 5000000],
            ['company_id' => $companyId, 'purchase_date' => '2022-06-01', 'supplier' => 'x', 'cattle_type' => 'Mixed-breed bull calves', 'head_count' => 300, 'total_weight_kg' => 105000, 'total_price' => 4000000],
        ]);
        DB::table('ap_mortality')->insert([
            ['company_id' => $companyId, 'month' => '2022-04', 'cattle_type' => 'Mixed-breed bull calves', 'head_died' => 20],
            ['company_id' => $companyId, 'month' => '2022-07', 'cattle_type' => 'Mixed-breed bull calves', 'head_died' => 15],
        ]);
    }

    /**
     * Deep comparison with a small tolerance for decimals. Lists must have the same length and order;
     * an empty list and an empty map are the same thing (JSON {} becomes [] in PHP).
     *
     * @param  string[]  $skip  keys (at any depth) that are not compared
     */
    protected function assertNear($expected, $actual, string $path = '$', array $skip = [], float $tol = 1e-9): void
    {
        if (is_array($expected)) {
            $this->assertIsArray($actual, "$path should be a list or map");
            $keys = array_unique(array_merge(array_keys($expected), array_keys($actual)));
            foreach ($keys as $k) {
                if (in_array((string) $k, $skip, true)) {
                    continue;
                }
                $this->assertArrayHasKey($k, $expected, "$path.$k is not in the prototype's result");
                $this->assertArrayHasKey($k, $actual, "$path.$k is missing");
                $this->assertNear($expected[$k], $actual[$k], "$path.$k", $skip, $tol);
            }

            return;
        }
        if ((is_int($expected) || is_float($expected)) && (is_int($actual) || is_float($actual))) {
            $this->assertEqualsWithDelta($expected, $actual, max($tol, abs($expected) * $tol), "$path: expected $expected, got $actual");

            return;
        }
        $this->assertSame($expected, $actual, $path);
    }
}
