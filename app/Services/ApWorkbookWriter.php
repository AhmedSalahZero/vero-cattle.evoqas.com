<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// ══════════════════════════════════════════════════════════════════
//  ApWorkbookWriter — builds the Excel files a user downloads
//
//  template()  an empty template: sheets Data, Example, Instructions
//  data()      the data already loaded, in the same layout, so it can
//              be edited and uploaded again
// ══════════════════════════════════════════════════════════════════

class ApWorkbookWriter
{
    /** Template for one data set. Returns the xlsx file content. */
    public function template(string $dataset): string
    {
        $S = ApDatasets::schema($dataset);

        if ($dataset === ApDatasets::STATEMENTS) {
            $months = array_map(fn ($i) => '2025-' . sprintf('%02d', $i), range(1, 12));
            $head   = array_merge(['Statement', 'Section', 'Line item'], $months);
            $data   = array_map(fn ($r) => $r, ApDatasets::STMT_PRESET);
            $example = [
                ['Statement', 'Section', 'Line item', '2025-01', '2025-02', '2025-03'],
                ['Income Statement', 'Revenue', 'Cattle sales', 4200000, 3900000, 4600000],
                ['Income Statement', 'Cost of sales', 'Feed', 1500000, 1480000, 1550000],
                ['Balance Sheet', 'Current assets', 'Cash and banks', 800000, 760000, 910000],
                ['Cash Flow', 'Operating', 'Cash received from customers', 4000000, 4100000, 4300000],
            ];
            $widths = array_merge([20, 34, 34], array_fill(0, 12, 12));
        } else {
            $head = array_column($S['cols'], 'l');
            $data = [];
            $n = count($S['cols'][0]['ex']);
            $example = [$head];
            for ($i = 0; $i < $n; $i++) {
                $example[] = array_map(fn ($c) => $c['ex'][$i] ?? '', $S['cols']);
            }
            $widths = array_map(fn ($c) => max(14, mb_strlen($c['l']) + 4), $S['cols']);
        }

        return $this->build([
            ['Data', array_merge([$head], $data), $widths],
            ['Example', $example, $widths],
            ['Instructions', $this->instructions($dataset), [34, 10, 90]],
        ]);
    }

    /** The loaded data (already shaped by ApDataStore::exportAoa). */
    public function data(string $dataset, array $aoa): string
    {
        $widths = array_map(fn ($h) => max(14, mb_strlen((string) $h) + 4), $aoa[0] ?? []);
        return $this->build([['Data', $aoa, $widths]]);
    }

    public function instructions(string $dataset): array
    {
        $S = ApDatasets::schema($dataset);
        $rows = [['How to fill the ' . $S['title'] . ' template'], [],
            ['1. Fill the sheet named Data. The sheet named Example shows how rows look.'],
            ['2. Keep the header names as they are. Do not delete or rename columns.'],
            ['3. Upload the file in the Data tab of Analysis & Planning. The system checks every row and tells you what to fix.'], []];

        if ($dataset === ApDatasets::STATEMENTS) {
            $rows[] = ['Each row is one line of a statement. Each month is a column. Add as many lines as you need under any section (copy a row and change the line item).'];
            $rows[] = ['Change the month headers (2025-01 ...) to your own months. Use the form 2025-03.'];
            $rows[] = ['Income statement: enter revenue and costs as positive numbers.'];
            $rows[] = ['Balance sheet: enter balances at month end. Enter accumulated depreciation as a negative number. Assets must equal liabilities plus equity.'];
            $rows[] = ['Cash flow: enter cash coming in as positive and cash going out as negative.'];
            $rows[] = ['Statement must be one of: Income Statement, Balance Sheet, Cash Flow.'];
        } else {
            $rows[] = ['Column', 'Required', 'What to enter'];
            foreach ($S['cols'] as $c) {
                $rows[] = [$c['l'], $c['req'] ? 'Yes' : 'No', $c['note']];
            }
        }
        if (! empty($S['extra'])) {
            $rows[] = [];
            foreach ($S['extra'] as $x) {
                $rows[] = [$x];
            }
        }
        return $rows;
    }

    /** Any sheets: [name, rows, widths] — used by the report export. */
    public function book(array $sheets): string
    {
        return $this->build($sheets);
    }

    /** @param array<int, array{0:string,1:array,2:array}> $sheets [name, rows, column widths] */
    private function build(array $sheets): string
    {
        $book = new Spreadsheet();
        $book->removeSheetByIndex(0);
        foreach ($sheets as [$name, $rows, $widths]) {
            $ws = $book->createSheet();
            $ws->setTitle($name);
            foreach ($rows as $r => $cells) {
                foreach (array_values($cells) as $c => $v) {
                    if ($v !== null && $v !== '') {
                        $ws->setCellValue([$c + 1, $r + 1], $v);
                    }
                }
            }
            foreach ($widths as $i => $w) {
                $ws->getColumnDimensionByColumn($i + 1)->setWidth($w);
            }
            if ($name !== 'Instructions' && count($widths)) {
                $last = $ws->getHighestColumn();
                $ws->getStyle("A1:{$last}1")->getFont()->setBold(true);
                $ws->getStyle("A1:{$last}1")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E3EEE0');
                $ws->freezePane('A2');
            }
        }
        $book->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'apw');
        (new Xlsx($book))->save($path);
        $bytes = file_get_contents($path);
        @unlink($path);
        return $bytes;
    }
}
