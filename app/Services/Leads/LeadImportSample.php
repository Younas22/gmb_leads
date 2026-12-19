<?php

namespace App\Services\Leads;

use App\Support\LeadImportColumns;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The downloadable sample: "Leads" is empty and ready to fill (only this sheet is
 * imported), "Example" shows one filled row and "Guide" explains each column.
 */
class LeadImportSample
{
    public const FILENAME = 'leads-import-sample.xlsx';

    public function save(string $target): void
    {
        $book = new Spreadsheet();

        $leads = $book->getActiveSheet()->setTitle('Leads');
        $this->headers($leads);

        $example = $book->createSheet()->setTitle('Example');
        $this->headers($example);

        $guide = $book->createSheet()->setTitle('Guide');
        $guide->fromArray([['Column', 'Required', 'How to fill it', 'Example']]);
        $this->styleHeader($guide, 'A1:D1');

        $i = 0;
        foreach (LeadImportColumns::COLUMNS as $key => [$label, $sample, $help]) {
            $i++;
            $example->setCellValueExplicit([$i, 2], $sample, DataType::TYPE_STRING);

            $required = in_array($key, LeadImportColumns::REQUIRED, true) ? 'Yes' : 'No';
            foreach ([$label, $required, $help, $sample] as $c => $text) {
                $guide->setCellValueExplicit([$c + 1, $i + 1], $text, DataType::TYPE_STRING);
            }
        }
        $guide->setCellValue([1, $i + 3], 'Fill the "Leads" sheet. Only that sheet is imported, up to ' . number_format(LeadSheetReader::MAX_ROWS) . ' rows per file.');
        foreach (['A' => 22, 'B' => 10, 'C' => 58, 'D' => 46] as $column => $width) {
            $guide->getColumnDimension($column)->setWidth($width);
        }

        $book->setActiveSheetIndex(0);
        (new Xlsx($book))->save($target);
        $book->disconnectWorksheets();
    }

    private function headers(Worksheet $sheet): void
    {
        $keys = LeadImportColumns::keys();
        $sheet->fromArray([array_map([LeadImportColumns::class, 'label'], $keys)]);
        $this->styleHeader($sheet, 'A1:' . Coordinate::stringFromColumnIndex(count($keys)) . '1');

        foreach ($keys as $i => $key) {
            $column = Coordinate::stringFromColumnIndex($i + 1);
            $sheet->getColumnDimension($column)->setWidth(in_array($key, ['name', 'address', 'opening_hours', 'notes'], true) ? 32 : 20);
            if (in_array($key, ['phone', 'postal_code', 'last_review_date'], true)) {
                // Text cells, so Excel keeps the + and leading zeros
                $sheet->getStyle("{$column}:{$column}")->getNumberFormat()->setFormatCode('@');
            }
        }
        $sheet->freezePane('B2');
    }

    private function styleHeader(Worksheet $sheet, string $range): void
    {
        $style = $sheet->getStyle($range);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F97316');
    }
}
