<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

// ══════════════════════════════════════════════════════════════════
//  ApDataStore — saves and reads the uploaded Analysis & Planning data
//
//  Every method takes the company id; nothing is ever read or written
//  across companies. A confirmed upload REPLACES the data set (all
//  rows, in one transaction) — except Mortality, which is ADDED.
//
//  📌 METHODOLOGY REFERENCE: ApExcelUploadValidation (#56)
// ══════════════════════════════════════════════════════════════════

class ApDataStore
{
    private const TABLES = [
        ApDatasets::SALES      => 'ap_sales',
        ApDatasets::PURCHASES  => 'ap_purchases',
        ApDatasets::MORTALITY  => 'ap_mortality',
        ApDatasets::EXPENSES   => 'ap_expenses',
        ApDatasets::STATEMENTS => 'ap_statement_lines',
    ];

    /** The date column of each table (used for the period shown on the card). */
    private const DATE_COL = [
        ApDatasets::SALES      => 'sale_date',
        ApDatasets::PURCHASES  => 'purchase_date',
        ApDatasets::MORTALITY  => 'month',
        ApDatasets::EXPENSES   => 'expense_date',
        ApDatasets::STATEMENTS => 'month',
    ];

    // ── Saving ───────────────────────────────────────────────────────

    /**
     * Save the confirmed rows of one upload.
     *
     * @param  array $read   the result of ApWorkbookReader::read()
     * @return array{loaded:int,mode:string}
     */
    public function save(int $companyId, ?int $userId, string $dataset, array $read, ?string $fileName): array
    {
        abort_unless(ApDatasets::isDataset($dataset), 422, 'Unknown data set.');

        $rows = $read['rows'] ?? [];
        if (! $rows) {
            throw ValidationException::withMessages(['file' => 'There are no valid rows to load.']);
        }

        $append = (bool) (ApDatasets::schema($dataset)['append'] ?? false);
        $now    = now();

        DB::transaction(function () use ($companyId, $dataset, $rows, $append, $now) {
            if (! $append) {
                DB::table(self::TABLES[$dataset])->where('company_id', $companyId)->delete();
            }
            $records = $dataset === ApDatasets::STATEMENTS
                ? $this->statementRecords($companyId, $rows, $now)
                : array_map(fn ($r) => $this->record($companyId, $dataset, $r, $now), $rows);

            foreach (array_chunk($records, 500) as $chunk) {
                DB::table(self::TABLES[$dataset])->insert($chunk);
            }
        });

        $errorRows = collect($read['issues'] ?? [])->where('lvl', 'error')->pluck('row')->filter()->unique()->count();
        DB::table('ap_uploads')->insert([
            'company_id'    => $companyId,
            'user_id'       => $userId,
            'dataset'       => $dataset,
            'file_name'     => $fileName ? mb_substr($fileName, 0, 250) : null,
            'layout'        => $read['layout'] ?? 'template',
            'mode'          => $append ? 'append' : 'replace',
            'rows_read'     => (int) ($read['read'] ?? count($rows)),
            'rows_loaded'   => count($rows),
            'rows_rejected' => $errorRows,
            'warnings'      => collect($read['issues'] ?? [])->where('lvl', 'warn')->count(),
            'created_at'    => $now,
            'updated_at'    => $now,
        ]);

        return ['loaded' => count($rows), 'mode' => $append ? 'append' : 'replace'];
    }

    public function clear(int $companyId, string $dataset): void
    {
        abort_unless(ApDatasets::isDataset($dataset), 422, 'Unknown data set.');
        DB::table(self::TABLES[$dataset])->where('company_id', $companyId)->delete();
    }

    /** One mortality entry typed on screen. */
    public function addMortality(int $companyId, ?int $userId, string $month, string $type, int $count, ?string $note): void
    {
        $now = now();
        DB::table('ap_mortality')->insert([
            'company_id' => $companyId, 'month' => $month, 'cattle_type' => ApDatasets::canonType($type),
            'head_died' => $count, 'note' => $note !== null && trim($note) !== '' ? trim($note) : null,
            'created_at' => $now, 'updated_at' => $now,
        ]);
        DB::table('ap_uploads')->insert([
            'company_id' => $companyId, 'user_id' => $userId, 'dataset' => ApDatasets::MORTALITY, 'file_name' => null,
            'layout' => 'form', 'mode' => 'append', 'rows_read' => 1, 'rows_loaded' => 1, 'rows_rejected' => 0, 'warnings' => 0,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function deleteMortality(int $companyId, int $id): void
    {
        DB::table('ap_mortality')->where('company_id', $companyId)->where('id', $id)->delete();
    }

    // ── Reading ──────────────────────────────────────────────────────

    /** Cattle types this company already uses (so a new one can be flagged on upload). */
    public function knownTypes(int $companyId): array
    {
        $types = [];
        foreach (['ap_sales', 'ap_purchases', 'ap_mortality'] as $t) {
            $types = array_merge($types, DB::table($t)->where('company_id', $companyId)->distinct()->pluck('cattle_type')->all());
        }
        return array_values(array_unique(array_merge(array_values(ApDatasets::TYPE_LIST), array_filter($types))));
    }

    /** Rows, period and last upload of every data set (for the cards). */
    public function summary(int $companyId): array
    {
        $out = [];
        foreach (ApDatasets::ORDER as $id) {
            $table = self::TABLES[$id];
            $col   = self::DATE_COL[$id];
            $q     = DB::table($table)->where('company_id', $companyId);
            $count = $id === ApDatasets::STATEMENTS
                ? (clone $q)->select('statement', 'section', 'line')->distinct()->get()->count()   // lines, not line × month
                : (clone $q)->count();
            $period = $count ? (clone $q)->selectRaw("min({$col}) as a, max({$col}) as b")->first() : null;
            $last   = DB::table('ap_uploads')->where('company_id', $companyId)->where('dataset', $id)->latest('id')->first();

            $out[$id] = [
                'count'  => $count,
                'from'   => $period ? substr((string) $period->a, 0, $id === ApDatasets::MORTALITY || $id === ApDatasets::STATEMENTS ? 7 : 10) : null,
                'to'     => $period ? substr((string) $period->b, 0, $id === ApDatasets::MORTALITY || $id === ApDatasets::STATEMENTS ? 7 : 10) : null,
                'months' => $id === ApDatasets::STATEMENTS && $count ? (clone $q)->distinct()->count('month') : null,
                'last'   => $last ? [
                    'file' => $last->file_name, 'layout' => $last->layout, 'mode' => $last->mode,
                    'read' => (int) $last->rows_read, 'loaded' => (int) $last->rows_loaded,
                    'rejected' => (int) $last->rows_rejected, 'warnings' => (int) $last->warnings,
                    'at' => (string) $last->created_at,
                ] : null,
            ];
        }
        return $out;
    }

    /** Mortality entries typed or uploaded, newest month first. */
    public function mortality(int $companyId): array
    {
        return DB::table('ap_mortality')->where('company_id', $companyId)
            ->orderByDesc('month')->orderByDesc('id')->limit(500)->get()
            ->map(fn ($r) => ['id' => $r->id, 'month' => $r->month, 'type' => $r->cattle_type, 'count' => (int) $r->head_died, 'note' => $r->note])
            ->all();
    }

    /**
     * One page of a data set, with an optional search word (for "View the data").
     *
     * @return array{columns:array,rows:array,total:int,page:int,pages:int}
     */
    public function page(int $companyId, string $dataset, string $q, int $page, int $per = 15): array
    {
        $cols = $this->viewColumns($dataset);
        $query = DB::table(self::TABLES[$dataset])->where('company_id', $companyId);

        if ($q !== '') {
            $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            $query->where(function ($w) use ($cols, $like) {
                foreach ($cols as $c) {
                    $w->orWhere($c['db'], 'like', $like);
                }
            });
        }
        $total = (clone $query)->count();
        $pages = max(1, (int) ceil($total / $per));
        $page  = min(max(1, $page), $pages);
        $rows  = $query->orderBy('id')->offset(($page - 1) * $per)->limit($per)->get();

        return [
            'columns' => array_map(fn ($c) => ['k' => $c['db'], 'l' => $c['l'], 'num' => $c['num'] ?? false], $cols),
            'rows'    => $rows->map(fn ($r) => collect($cols)->mapWithKeys(fn ($c) => [$c['db'] => $r->{$c['db']}])->all())->all(),
            'total'   => $total, 'page' => $page, 'pages' => $pages,
        ];
    }

    private function viewColumns(string $dataset): array
    {
        return match ($dataset) {
            ApDatasets::SALES => [
                ['db' => 'row_no', 'l' => 'Row', 'num' => true], ['db' => 'customer', 'l' => 'Customer'], ['db' => 'sale_date', 'l' => 'Sale date'],
                ['db' => 'purchase_date', 'l' => 'Purchase date'], ['db' => 'cattle_type', 'l' => 'Cattle type'], ['db' => 'head_no', 'l' => 'Head'],
                ['db' => 'purchase_weight_kg', 'l' => 'Purchase kg', 'num' => true], ['db' => 'sale_weight_kg', 'l' => 'Sale kg', 'num' => true],
                ['db' => 'sale_price', 'l' => 'Sale price', 'num' => true], ['db' => 'purchase_price', 'l' => 'Purchase price', 'num' => true],
                ['db' => 'medicine_cost', 'l' => 'Medicine', 'num' => true], ['db' => 'feed_cost', 'l' => 'Feed', 'num' => true],
            ],
            ApDatasets::PURCHASES => [
                ['db' => 'purchase_date', 'l' => 'Date'], ['db' => 'supplier', 'l' => 'Supplier'], ['db' => 'cattle_type', 'l' => 'Cattle type'],
                ['db' => 'head_count', 'l' => 'Head', 'num' => true], ['db' => 'total_weight_kg', 'l' => 'Total kg', 'num' => true],
                ['db' => 'total_price', 'l' => 'Total price', 'num' => true], ['db' => 'note', 'l' => 'Notes'],
            ],
            ApDatasets::MORTALITY => [
                ['db' => 'month', 'l' => 'Month'], ['db' => 'cattle_type', 'l' => 'Cattle type'], ['db' => 'head_died', 'l' => 'Head died', 'num' => true], ['db' => 'note', 'l' => 'Notes'],
            ],
            ApDatasets::EXPENSES => [
                ['db' => 'expense_date', 'l' => 'Date'], ['db' => 'expense_type', 'l' => 'Type'], ['db' => 'category', 'l' => 'Category'],
                ['db' => 'name', 'l' => 'Name'], ['db' => 'amount', 'l' => 'Amount', 'num' => true], ['db' => 'note', 'l' => 'Notes'],
            ],
            ApDatasets::STATEMENTS => [
                ['db' => 'statement', 'l' => 'Statement'], ['db' => 'section', 'l' => 'Section'], ['db' => 'line', 'l' => 'Line item'],
                ['db' => 'month', 'l' => 'Month'], ['db' => 'amount', 'l' => 'Amount', 'num' => true],
            ],
            default => throw new \InvalidArgumentException("Unknown dataset: {$dataset}"),
        };
    }

    /**
     * The stored data as rows ready for an Excel file: first row = the template headings,
     * so the downloaded file can be edited and uploaded again.
     */
    public function exportAoa(int $companyId, string $dataset): array
    {
        $S = ApDatasets::schema($dataset);

        if ($dataset === ApDatasets::STATEMENTS) {
            $lines = DB::table('ap_statement_lines')->where('company_id', $companyId)->orderBy('sort_no')->orderBy('month')->get();
            $months = $lines->pluck('month')->unique()->sort()->values()->all();
            $byLine = [];
            foreach ($lines as $l) {
                $key = $l->sort_no;
                $byLine[$key] ??= ['head' => [$l->statement, $l->section, $l->line], 'vals' => []];
                $byLine[$key]['vals'][$l->month] = (float) $l->amount;
            }
            $out = [array_merge(['Statement', 'Section', 'Line item'], $months)];
            foreach ($byLine as $b) {
                $out[] = array_merge($b['head'], array_map(fn ($m) => $b['vals'][$m] ?? null, $months));
            }
            return $out;
        }

        $map = match ($dataset) {
            ApDatasets::SALES     => ['cust' => 'customer', 'sd' => 'sale_date', 'pd' => 'purchase_date', 'type' => 'cattle_type', 'head' => 'head_no', 'pw' => 'purchase_weight_kg', 'sw' => 'sale_weight_kg', 'sp' => 'sale_price', 'pp' => 'purchase_price', 'med' => 'medicine_cost', 'feed' => 'feed_cost'],
            ApDatasets::PURCHASES => ['date' => 'purchase_date', 'supplier' => 'supplier', 'type' => 'cattle_type', 'head' => 'head_count', 'weight' => 'total_weight_kg', 'price' => 'total_price', 'note' => 'note'],
            ApDatasets::MORTALITY => ['ym' => 'month', 'type' => 'cattle_type', 'count' => 'head_died', 'note' => 'note'],
            ApDatasets::EXPENSES  => ['date' => 'expense_date', 'etype' => 'expense_type', 'cat' => 'category', 'name' => 'name', 'amount' => 'amount', 'note' => 'note'],
        };
        $numeric = ['pw', 'sw', 'sp', 'pp', 'med', 'feed', 'head', 'weight', 'price', 'count', 'amount'];
        $out = [array_column($S['cols'], 'l')];
        foreach (DB::table(self::TABLES[$dataset])->where('company_id', $companyId)->orderBy('id')->cursor() as $r) {
            $out[] = array_map(function ($c) use ($map, $r, $numeric) {
                $v = $r->{$map[$c['k']]};
                return $v !== null && in_array($c['k'], $numeric, true) ? (float) $v : $v;
            }, $S['cols']);
        }
        return $out;
    }

    // ── Data checks on the sales file (11 checks, one pass) ──────────

    /**
     * @return array<int, array{key:string,label:string,detail:string,sev:string,n:int,rows:array}>
     */
    public function salesChecks(int $companyId): array
    {
        $def = [
            ['customer',  'Customer name is filled in', 'Rows with no customer name.', 'warn'],
            ['dates',     'Sale date is after the purchase date', 'Head that were sold before they were bought.', 'err'],
            ['days',      'Days fed match the dates', 'Days fed differs from sale date minus purchase date by more than 3 days.', 'warn'],
            ['pweight',   'Purchase weight is filled in', 'Rows with no purchase weight, so daily gain cannot be calculated.', 'warn'],
            ['lighter',   'Sale weight is above purchase weight', 'Head sold lighter than they were bought.', 'warn'],
            ['gain',      'Daily gain is realistic (up to 3.5 kg)', 'Weight gain per day above 3.5 kg, which is hard to reach in practice.', 'warn'],
            ['price',     'Sale price is above zero', 'Zero or negative sale price.', 'err'],
            ['sppk',      'Sale price per kg is between 30 and 300 EGP', 'Price per kg of live weight looks too low or too high.', 'warn'],
            ['pppk',      'Purchase price per kg is between 30 and 600 EGP', 'Price per kg of live weight looks too low or too high. Young calves cost more per kg than heavy cattle.', 'warn'],
            ['profit',    'Profit in the file matches the calculation', 'Profit differs from sale price minus purchase price, medicine and feed by more than 5 EGP.', 'warn'],
            ['dup',       'No head appears twice', 'The same head number bought on the same date appears more than once.', 'warn'],
        ];
        $hit = array_fill_keys(array_column($def, 0), []);

        $seen = [];
        $all  = [];
        foreach (DB::table('ap_sales')->where('company_id', $companyId)->orderBy('id')->cursor() as $r) {
            $all[] = $r;
            if ($r->head_no !== null && $r->head_no !== '') {
                $k = $r->head_no . '|' . $r->purchase_date;
                $seen[$k] = ($seen[$k] ?? 0) + 1;
            }
        }
        foreach ($all as $r) {
            $row   = $r->row_no ?? $r->id;
            $pw    = $r->purchase_weight_kg !== null ? (float) $r->purchase_weight_kg : null;
            $sw    = $r->sale_weight_kg !== null ? (float) $r->sale_weight_kg : null;
            $sp    = (float) $r->sale_price;
            $pp    = (float) $r->purchase_price;
            $days  = $r->days_fed;
            $dd    = (int) round((strtotime($r->sale_date . ' UTC') - strtotime($r->purchase_date . ' UTC')) / 86400);

            if (trim((string) $r->customer) === '')                                     { $hit['customer'][] = $row; }
            if ($r->sale_date < $r->purchase_date)                                      { $hit['dates'][] = $row; }
            if ($days !== null && abs((int) $days - $dd) > 3)                           { $hit['days'][] = $row; }
            if ($pw === null)                                                           { $hit['pweight'][] = $row; }
            if ($pw !== null && $sw !== null && $sw < $pw)                              { $hit['lighter'][] = $row; }
            if ($pw !== null && $sw !== null && $days > 0 && ($sw - $pw) / $days > 3.5) { $hit['gain'][] = $row; }
            if (! ($sp > 0))                                                            { $hit['price'][] = $row; }
            if ($sp > 0 && $sw > 0 && ($sp / $sw < 30 || $sp / $sw > 300))             { $hit['sppk'][] = $row; }
            if ($pp > 0 && $pw > 0 && ($pp / $pw < 30 || $pp / $pw > 600))             { $hit['pppk'][] = $row; }
            if ($r->profit_in_file !== null) {
                $margin = bcsub(bcsub(bcsub(sprintf('%.2F', $sp), sprintf('%.2F', $pp), 2), (string) $r->medicine_cost, 2), (string) $r->feed_cost, 2);
                $diff   = ltrim(bcsub($margin, (string) $r->profit_in_file, 2), '-');
                if (bccomp($diff, '5', 2) > 0)                                          { $hit['profit'][] = $row; }
            }
            if ($r->head_no !== null && $r->head_no !== '' && ($seen[$r->head_no . '|' . $r->purchase_date] ?? 0) > 1) { $hit['dup'][] = $row; }
        }

        return array_map(fn ($d) => [
            'key' => $d[0], 'label' => $d[1], 'detail' => $d[2], 'sev' => $d[3],
            'n' => count($hit[$d[0]]), 'rows' => array_slice($hit[$d[0]], 0, 8),
        ], $def);
    }

    /** Purchased − sold − died = on hand, by cattle type. Null until purchases are loaded. */
    public function herdRows(int $companyId): ?array
    {
        $bought = DB::table('ap_purchases')->where('company_id', $companyId)->groupBy('cattle_type')->selectRaw('cattle_type, sum(head_count) as n')->pluck('n', 'cattle_type');
        if ($bought->isEmpty()) {
            return null;
        }
        $sold = DB::table('ap_sales')->where('company_id', $companyId)->groupBy('cattle_type')->selectRaw('cattle_type, count(*) as n')->pluck('n', 'cattle_type');
        $died = DB::table('ap_mortality')->where('company_id', $companyId)->groupBy('cattle_type')->selectRaw('cattle_type, sum(head_died) as n')->pluck('n', 'cattle_type');

        $rows = [];
        foreach ($bought->keys()->merge($sold->keys())->unique() as $t) {
            $b = (int) ($bought[$t] ?? 0);
            $s = (int) ($sold[$t] ?? 0);
            $d = (int) ($died[$t] ?? 0);
            $rows[] = ['type' => $t, 'bought' => $b, 'sold' => $s, 'died' => $d, 'on' => $b - $s - $d];
        }
        usort($rows, fn ($a, $b) => $b['bought'] <=> $a['bought']);
        return $rows;
    }

    // ── Row mapping ──────────────────────────────────────────────────

    private function m(mixed $v): string
    {
        return sprintf('%.2F', (float) ($v ?? 0));
    }

    private function record(int $companyId, string $dataset, array $r, $now): array
    {
        $base = ['company_id' => $companyId, 'created_at' => $now, 'updated_at' => $now];
        return $base + match ($dataset) {
            ApDatasets::SALES => [
                'row_no' => $r['row'] ?? null, 'customer' => $r['cust'] !== '' ? $r['cust'] : null,
                'sale_date' => $r['sd'], 'purchase_date' => $r['pd'], 'cattle_type' => $r['type'],
                'head_no' => ($r['head'] ?? '') !== '' ? mb_substr((string) $r['head'], 0, 40) : null,
                'purchase_weight_kg' => $r['pw'] !== null ? $this->m($r['pw']) : null,
                'sale_weight_kg' => $r['sw'] !== null ? $this->m($r['sw']) : null,
                'days_fed' => $r['days'] !== null ? (int) round($r['days']) : null,
                'feed_range' => ($r['range'] ?? '') !== '' ? mb_substr($r['range'], 0, 20) : null,
                'sale_price' => $this->m($r['sp']), 'purchase_price' => $this->m($r['pp']),
                'medicine_cost' => $this->m($r['med'] ?? 0), 'feed_cost' => $this->m($r['feed'] ?? 0),
                'profit_in_file' => $r['profit'] !== null ? $this->m($r['profit']) : null,
            ],
            ApDatasets::PURCHASES => [
                'purchase_date' => $r['date'], 'supplier' => $r['supplier'], 'cattle_type' => $r['type'],
                'head_count' => (int) $r['head'], 'total_weight_kg' => $this->m($r['weight']), 'total_price' => $this->m($r['price']),
                'note' => ($r['note'] ?? '') !== '' ? $r['note'] : null,
            ],
            ApDatasets::MORTALITY => [
                'month' => $r['ym'], 'cattle_type' => $r['type'], 'head_died' => (int) $r['count'],
                'note' => ($r['note'] ?? '') !== '' ? $r['note'] : null,
            ],
            ApDatasets::EXPENSES => [
                'expense_date' => $r['date'], 'expense_type' => $r['etype'], 'category' => $r['cat'], 'name' => $r['name'],
                'amount' => $this->m($r['amount']), 'note' => ($r['note'] ?? '') !== '' ? $r['note'] : null,
            ],
        };
    }

    /**
     * The saved statement lines shaped for the on-screen form:
     * ['months'=>[…], 'lines'=>[{stmt,section,line,vals}], 'saved'=>bool]; null when nothing is saved.
     */
    public function statementForm(int $companyId): ?array
    {
        $rows = DB::table('ap_statement_lines')->where('company_id', $companyId)
            ->orderBy('sort_no')->orderBy('month')->get(['statement', 'section', 'line', 'sort_no', 'month', 'amount']);
        if ($rows->isEmpty()) {
            return null;
        }
        $lines = [];
        foreach ($rows as $r) {
            $k = $r->sort_no . '|' . $r->statement . '|' . $r->section . '|' . $r->line;
            $lines[$k] ??= ['stmt' => $r->statement, 'section' => $r->section, 'line' => $r->line, 'vals' => []];
            $lines[$k]['vals'][$r->month] = (float) $r->amount;
        }

        return ['months' => $rows->pluck('month')->unique()->sort()->values()->all(), 'lines' => array_values($lines), 'saved' => true];
    }

    private function statementRecords(int $companyId, array $rows, $now): array
    {
        $out = [];
        foreach ($rows as $i => $r) {
            foreach ($r['vals'] as $ym => $v) {
                $out[] = [
                    'company_id' => $companyId, 'statement' => $r['stmt'], 'section' => $r['section'], 'line' => $r['line'],
                    'sort_no' => $i, 'month' => $ym, 'amount' => $this->m($v), 'created_at' => $now, 'updated_at' => $now,
                ];
            }
        }
        return $out;
    }
}
