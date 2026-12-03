<?php

namespace App\Services;

// ══════════════════════════════════════════════════════════════════
//  ApDatasets — the five Analysis & Planning upload templates
//
//  Definitions only (no database, no files): column names, types,
//  accepted alternative headings, notes, example rows, name maps.
//  Ported from Financial Studio V8 so the rules stay identical.
//
//  Methodology #56 ApExcelUploadValidation
// ══════════════════════════════════════════════════════════════════

class ApDatasets
{
    public const SALES      = 'sales';
    public const PURCHASES  = 'purchases';
    public const MORTALITY  = 'mortality';
    public const EXPENSES   = 'expenses';
    public const STATEMENTS = 'statements';

    public const ORDER = [self::SALES, self::PURCHASES, self::MORTALITY, self::EXPENSES, self::STATEMENTS];

    /** Cattle types: Arabic name used in the original sales file → English name. */
    public const TYPE_LIST = [
        'عجول بقرى خليط'  => 'Mixed-breed bull calves',
        'عجلات بقرى خليط' => 'Mixed-breed heifers',
        'عجول جمسى'       => 'Gimmizi bull calves',
        'عجلات جمسى'      => 'Gimmizi heifers',
        'عجول براون'      => 'Brown Swiss bull calves',
        'عجول سمنتال'     => 'Simmental bull calves',
        'عجلات سمنتال'    => 'Simmental heifers',
        'بقر سمنتال'      => 'Simmental cows',
        'عجول هولشتاين'   => 'Holstein bull calves',
        'عجلات هولشتاين'  => 'Holstein heifers',
        'بقر هولشتاين'    => 'Holstein cows',
        'عجول اسبانى'     => 'Spanish bull calves',
        'بقر بلدى'        => 'Baladi cows',
    ];

    public const EXP_TYPES = [
        'cogs' => 'COGS', 'costofgoodssold' => 'COGS', 'costofsales' => 'COGS',
        'marketing' => 'Marketing', 'sales' => 'Sales', 'selling' => 'Sales',
        'general' => 'General', 'generalexpense' => 'General', 'generalexpenses' => 'General',
        'ga' => 'General', 'admin' => 'General', 'administrative' => 'General',
    ];

    public const STMT_NAMES = [
        'incomestatement' => 'Income Statement', 'is' => 'Income Statement', 'pl' => 'Income Statement',
        'pnl' => 'Income Statement', 'profitandloss' => 'Income Statement',
        'balancesheet' => 'Balance Sheet', 'bs' => 'Balance Sheet',
        'cashflow' => 'Cash Flow', 'cf' => 'Cash Flow', 'cashflowstatement' => 'Cash Flow',
    ];

    /** The statement lines a new company starts with (statement, section, line). */
    public const STMT_PRESET = [
        ['Income Statement', 'Revenue', 'Cattle sales'], ['Income Statement', 'Revenue', 'Other revenue'],
        ['Income Statement', 'Cost of sales', 'Cattle purchase cost'], ['Income Statement', 'Cost of sales', 'Feed'],
        ['Income Statement', 'Cost of sales', 'Medicine and vaccination'], ['Income Statement', 'Cost of sales', 'Direct labor'],
        ['Income Statement', 'Cost of sales', 'Mortality loss'],
        ['Income Statement', 'Selling and marketing expenses', 'Salaries'], ['Income Statement', 'Selling and marketing expenses', 'Marketing'],
        ['Income Statement', 'General and administrative expenses', 'Salaries'], ['Income Statement', 'General and administrative expenses', 'Utilities'],
        ['Income Statement', 'General and administrative expenses', 'Rent'],
        ['Income Statement', 'Depreciation', 'Depreciation'], ['Income Statement', 'Finance cost', 'Interest expense'],
        ['Income Statement', 'Other income / (expense)', 'Other'], ['Income Statement', 'Income tax', 'Income tax'],
        ['Balance Sheet', 'Current assets', 'Cash and banks'], ['Balance Sheet', 'Current assets', 'Accounts receivable'],
        ['Balance Sheet', 'Current assets', 'Livestock inventory (herd)'], ['Balance Sheet', 'Current assets', 'Feed and medicine inventory'],
        ['Balance Sheet', 'Current assets', 'Prepayments'],
        ['Balance Sheet', 'Non-current assets', 'Land'], ['Balance Sheet', 'Non-current assets', 'Buildings and pens'],
        ['Balance Sheet', 'Non-current assets', 'Machinery and vehicles'], ['Balance Sheet', 'Non-current assets', 'Accumulated depreciation'],
        ['Balance Sheet', 'Current liabilities', 'Accounts payable'], ['Balance Sheet', 'Current liabilities', 'Accrued expenses'],
        ['Balance Sheet', 'Current liabilities', 'Short-term loans'],
        ['Balance Sheet', 'Non-current liabilities', 'Long-term loans'],
        ['Balance Sheet', 'Equity', 'Paid-in capital'], ['Balance Sheet', 'Equity', 'Retained earnings'],
        ['Cash Flow', 'Operating', 'Cash received from customers'], ['Cash Flow', 'Operating', 'Cash paid to suppliers'],
        ['Cash Flow', 'Operating', 'Cash paid to employees'],
        ['Cash Flow', 'Investing', 'Purchase of fixed assets'], ['Cash Flow', 'Investing', 'Sale of fixed assets'],
        ['Cash Flow', 'Financing', 'Loan proceeds'], ['Cash Flow', 'Financing', 'Loan repayments'], ['Cash Flow', 'Financing', 'Capital contributions'],
    ];

    /** Column definitions of the four row-based templates. t = text | etype | type | num | date | ym */
    public static function schema(string $id): array
    {
        return match ($id) {
            self::SALES => [
                'title' => 'Sales and herd data', 'file' => 'Vero_Template_Sales.xlsx',
                'cols' => [
                    ['k' => 'cust',  'l' => 'Customer',            't' => 'text', 'req' => true,  'al' => ['customername', 'buyer'],  'note' => 'Name of the buyer.', 'ex' => ['Customer A', 'Customer B']],
                    ['k' => 'sd',    'l' => 'Sale date',           't' => 'date', 'req' => true,  'al' => ['dateofsale', 'salesdate'], 'note' => 'Date the head was sold, for example 2025-06-15.', 'ex' => ['2025-06-15', '2025-06-20']],
                    ['k' => 'pd',    'l' => 'Purchase date',       't' => 'date', 'req' => true,  'al' => ['dateofpurchase'],         'note' => 'Date the head was bought.', 'ex' => ['2024-12-01', '2025-01-10']],
                    ['k' => 'type',  'l' => 'Cattle type',         't' => 'type', 'req' => true,  'al' => ['beeftype', 'type'],       'note' => 'For example Holstein bull calves, Baladi cows. Arabic names such as those in the original sales file are recognised.', 'ex' => ['Holstein bull calves', 'Mixed-breed bull calves']],
                    ['k' => 'head',  'l' => 'Head number',         't' => 'text', 'req' => false, 'al' => ['headno', 'tag', 'tagnumber', 'headid'], 'note' => 'Ear tag or farm number. Optional.', 'ex' => ['1001', '1002']],
                    ['k' => 'pw',    'l' => 'Purchase weight (kg)', 't' => 'num', 'req' => true,  'al' => ['purchaseweight'],        'note' => 'Weight when bought.', 'ex' => [220, 310]],
                    ['k' => 'sw',    'l' => 'Sale weight (kg)',    't' => 'num',  'req' => true,  'al' => ['saleweight'],             'note' => 'Weight when sold.', 'ex' => [520, 560]],
                    ['k' => 'sp',    'l' => 'Sale price (EGP)',    't' => 'num',  'req' => true,  'al' => ['saleprice', 'sellingprice'], 'note' => 'Total price received for the head.', 'ex' => [62400, 67200]],
                    ['k' => 'pp',    'l' => 'Purchase price (EGP)', 't' => 'num', 'req' => true,  'al' => ['purchaseprice', 'buyingprice'], 'note' => 'Total price paid for the head.', 'ex' => [28500, 36000]],
                    ['k' => 'med',   'l' => 'Medicine cost (EGP)', 't' => 'num',  'req' => false, 'al' => ['medicinecost', 'vaccinationcost'], 'note' => 'Medicine and vaccination cost of the head. Blank means zero.', 'ex' => [900, 1100]],
                    ['k' => 'feed',  'l' => 'Feed cost (EGP)',     't' => 'num',  'req' => false, 'al' => ['feedcost', 'feedingcost'], 'note' => 'Feed cost of the head. Blank means zero.', 'ex' => [15200, 14800]],
                ],
                'extra' => [
                    'Days fed, daily gain, margin and feeding months are calculated by the system. Do not enter them.',
                    'You can also upload your original sales Excel file (sheet Assumption_Sheet) exactly as it is.',
                ],
            ],
            self::PURCHASES => [
                'title' => 'Purchases', 'file' => 'Vero_Template_Purchases.xlsx',
                'cols' => [
                    ['k' => 'date',     'l' => 'Date',              't' => 'date', 'req' => true,  'al' => ['purchasedate'], 'note' => 'Purchase date.', 'ex' => ['2025-01-10', '2025-02-05']],
                    ['k' => 'supplier', 'l' => 'Supplier',          't' => 'text', 'req' => true,  'al' => ['suppliername', 'seller'], 'note' => 'Who sold you the cattle.', 'ex' => ['Supplier A', 'Supplier B']],
                    ['k' => 'type',     'l' => 'Cattle type',       't' => 'type', 'req' => true,  'al' => ['beeftype', 'type'], 'note' => 'For example Holstein bull calves.', 'ex' => ['Holstein bull calves', 'Baladi cows']],
                    ['k' => 'head',     'l' => 'Head count',        't' => 'num',  'req' => true,  'al' => ['heads', 'numberofheads', 'qty', 'quantity'], 'note' => 'Number of head in the batch (whole number).', 'ex' => [100, 60]],
                    ['k' => 'weight',   'l' => 'Total weight (kg)', 't' => 'num',  'req' => true,  'al' => ['totalweight', 'weight'], 'note' => 'Total weight of the whole batch. The average per head is calculated.', 'ex' => [22000, 16800]],
                    ['k' => 'price',    'l' => 'Total price (EGP)', 't' => 'num',  'req' => true,  'al' => ['totalprice', 'price', 'amount'], 'note' => 'Total price of the whole batch. Price per head and per kg are calculated.', 'ex' => [2850000, 2100000]],
                    ['k' => 'note',     'l' => 'Notes',             't' => 'text', 'req' => false, 'al' => ['note', 'remarks'], 'note' => 'Optional.', 'ex' => ['', '']],
                ],
                'extra' => ['One row per batch: same date, same supplier, same cattle type.'],
            ],
            self::MORTALITY => [
                'title' => 'Mortality', 'file' => 'Vero_Template_Mortality.xlsx', 'append' => true,
                'cols' => [
                    ['k' => 'ym',    'l' => 'Month',       't' => 'ym',   'req' => true,  'al' => ['monthyear', 'date'], 'note' => 'Month of the deaths, written as 2025-03.', 'ex' => ['2025-03', '2025-04']],
                    ['k' => 'type',  'l' => 'Cattle type', 't' => 'type', 'req' => true,  'al' => ['beeftype', 'type'], 'note' => 'For example Holstein bull calves.', 'ex' => ['Holstein bull calves', 'Baladi cows']],
                    ['k' => 'count', 'l' => 'Head died',   't' => 'num',  'req' => true,  'al' => ['count', 'heads', 'mortality'], 'note' => 'Number of head that died (whole number).', 'ex' => [2, 1]],
                    ['k' => 'note',  'l' => 'Notes',       't' => 'text', 'req' => false, 'al' => ['note', 'remarks'], 'note' => 'Optional, for example the cause.', 'ex' => ['', 'Bloat']],
                ],
                'extra' => ['Uploaded rows are added to the entries already on screen.'],
            ],
            self::EXPENSES => [
                'title' => 'Expenses', 'file' => 'Vero_Template_Expenses.xlsx',
                'cols' => [
                    ['k' => 'date',   'l' => 'Date',             't' => 'date',  'req' => true, 'al' => ['expensedate'], 'note' => 'Date of the expense.', 'ex' => ['2025-03-31', '2025-03-31', '2025-03-15', '2025-03-10']],
                    ['k' => 'etype',  'l' => 'Expense type',     't' => 'etype', 'req' => true, 'al' => ['type'], 'note' => 'One of: COGS, Marketing, Sales, General.', 'ex' => ['COGS', 'General', 'Marketing', 'Sales']],
                    ['k' => 'cat',    'l' => 'Expense category', 't' => 'text',  'req' => true, 'al' => ['category'], 'note' => 'Group of the expense, for example Feed, Utilities, Salaries.', 'ex' => ['Feed', 'Utilities', 'Advertising', 'Commission']],
                    ['k' => 'name',   'l' => 'Expense name',     't' => 'text',  'req' => true, 'al' => ['name', 'item', 'description'], 'note' => 'The specific item, for example Concentrate feed.', 'ex' => ['Concentrate feed', 'Electricity', 'Facebook campaign', 'Broker commission']],
                    ['k' => 'amount', 'l' => 'Amount (EGP)',     't' => 'num',   'req' => true, 'al' => ['amount', 'value'], 'note' => 'Amount in Egyptian pounds.', 'ex' => [185000, 12400, 5000, 8000]],
                    ['k' => 'note',   'l' => 'Notes',            't' => 'text',  'req' => false, 'al' => ['note', 'remarks'], 'note' => 'Optional.', 'ex' => ['', '', '', '']],
                ],
                'extra' => ['Do not include cattle purchases here. They come from the Purchases template.'],
            ],
            self::STATEMENTS => [
                'title' => 'Financial statements', 'file' => 'Vero_Template_Financial_Statements.xlsx', 'cols' => [],
            ],
            default => throw new \InvalidArgumentException("Unknown dataset: {$id}"),
        };
    }

    public static function isDataset(string $id): bool
    {
        return in_array($id, self::ORDER, true);
    }

    /** Arabic or English name → the English name; any other text is kept as typed. */
    public static function canonType(mixed $v): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) ($v ?? '')));
        if ($s === '') {
            return '';
        }
        if (isset(self::TYPE_LIST[$s])) {
            return self::TYPE_LIST[$s];
        }
        foreach (self::TYPE_LIST as $en) {
            if (mb_strtolower($en) === mb_strtolower($s)) {
                return $en;
            }
        }
        return $s;
    }

    /** Lower-case and keep only letters, digits and Arabic letters — used to match headings. */
    public static function norm(mixed $s): string
    {
        return preg_replace('/[^a-z0-9\x{0600}-\x{06FF}]/u', '', mb_strtolower((string) ($s ?? '')));
    }

    /** The headings a column answers to: its own label plus the accepted alternatives. */
    public static function colNames(array $col): array
    {
        return array_values(array_unique(array_merge([self::norm($col['l'])], array_map([self::class, 'norm'], $col['al'] ?? []))));
    }
}
