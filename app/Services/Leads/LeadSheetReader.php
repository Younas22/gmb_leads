<?php

namespace App\Services\Leads;

use App\Support\LeadImportColumns;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\Csv;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\RichText\RichText;

/** Reads the first sheet of an uploaded leads file into rows keyed by import column. */
class LeadSheetReader
{
    public const MAX_ROWS = 1000;
    private const MAX_COLUMNS = 60;
    private const MAX_UNZIPPED_BYTES = 100 * 1024 * 1024;

    /**
     * @return array{found: array<string, string>, unknown: list<string>, rows: array<int, array<string, string>>}
     *         found: column key => header as written in the file; rows: sheet row number => values
     */
    public function read(UploadedFile $file): array
    {
        $type = ['xlsx' => 'Xlsx', 'xls' => 'Xls', 'csv' => 'Csv'][strtolower($file->getClientOriginalExtension())] ?? null;
        if ($type === null) {
            throw new LeadImportException('Please upload an Excel (.xlsx, .xls) or CSV file.');
        }

        $path = $file->getRealPath();
        if ($type === 'Xlsx') {
            $this->guardArchive($path);
        }

        $binder = Cell::getValueBinder();
        try {
            $reader = IOFactory::createReader($type);
            if ($type !== 'Csv' && !$reader->canRead($path)) {
                throw new LeadImportException('This file is not a valid Excel file. Save it again as .xlsx and retry.');
            }

            $reader->setReadDataOnly(true);
            $reader->setReadFilter(new class(self::MAX_ROWS + 2, self::MAX_COLUMNS) implements IReadFilter {
                public function __construct(private int $rows, private int $columns) {}

                public function readCell($columnAddress, $row, $worksheetName = ''): bool
                {
                    return $row <= $this->rows && Coordinate::columnIndexFromString($columnAddress) <= $this->columns;
                }
            });

            if ($reader instanceof Csv) {
                // Keep phone numbers such as +92300… and 0300… exactly as written
                Cell::setValueBinder(new StringValueBinder());
                $reader->setInputEncoding(Csv::guessEncoding($path));
                $reader->setDelimiter($this->delimiter($path));
            } else {
                $reader->setLoadSheetsOnly([$reader->listWorksheetNames($path)[0]]);
            }

            $book = $reader->load($path);
            $sheet = $book->getSheet(0);
            $lastColumn = min(self::MAX_COLUMNS, Coordinate::columnIndexFromString($sheet->getHighestDataColumn()));
            $lastRow = $sheet->getHighestDataRow();

            $grid = [];
            for ($r = 1; $r <= $lastRow; $r++) {
                for ($c = 1; $c <= $lastColumn; $c++) {
                    $address = [$c, $r];
                    if ($sheet->cellExists($address)) {
                        $value = $this->text($sheet->getCell($address));
                        if ($value !== '') {
                            $grid[$r][$c] = $value;
                        }
                    }
                }
            }
            $book->disconnectWorksheets();
        } catch (LeadImportException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new LeadImportException('This file could not be read. Save it again as .xlsx and retry.');
        } finally {
            Cell::setValueBinder($binder);
        }

        $found = $positions = $unknown = [];
        foreach ($grid[1] ?? [] as $c => $header) {
            $key = LeadImportColumns::keyFor($header);
            if ($key === null) {
                $unknown[] = mb_substr($header, 0, 60);
            } elseif (!isset($found[$key])) {
                $found[$key] = mb_substr($header, 0, 60);
                $positions[$key] = $c;
            }
        }
        if ($found === []) {
            throw new LeadImportException('No known column names were found in the first row. Download the sample file and keep its first row.');
        }

        unset($grid[1]);
        $rows = [];
        foreach ($grid as $r => $cells) {
            $row = [];
            foreach ($positions as $key => $c) {
                $row[$key] = $cells[$c] ?? '';
            }
            if (implode('', $row) !== '') {
                $rows[$r] = $row;
            }
        }
        if ($lastRow > self::MAX_ROWS + 1) {
            throw new LeadImportException('A file can have up to ' . number_format(self::MAX_ROWS) . ' rows. Split it into smaller files.');
        }

        return ['found' => $found, 'unknown' => $unknown, 'rows' => $rows];
    }

    /** The separator used most in the header line (the library's own guess can pick the space in "Company Name"). */
    private function delimiter(string $path): string
    {
        $handle = fopen($path, 'r');
        $header = str_replace("\0", '', (string) fgets($handle, 8192));
        fclose($handle);

        $counts = [];
        foreach ([',', ';', "\t", '|'] as $delimiter) {
            $counts[$delimiter] = substr_count($header, $delimiter);
        }
        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function text(Cell $cell): string
    {
        // Formulas are never calculated here; the result Excel saved in the file is used
        $value = $cell->getDataType() === DataType::TYPE_FORMULA ? $cell->getOldCalculatedValue() : $cell->getValue();

        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        } elseif (is_float($value) && floor($value) === $value && abs($value) < 1e15) {
            $value = number_format($value, 0, '', ''); // a phone number, not 9.23E+11
        }

        return trim(mb_scrub((string) $value, 'UTF-8'));
    }

    /** An .xlsx is a zip: refuse one that would unpack to an unreasonable size. */
    private function guardArchive(string $path): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            throw new LeadImportException('This file is not a valid Excel file. Save it again as .xlsx and retry.');
        }
        $size = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $size += $zip->statIndex($i)['size'] ?? 0;
        }
        $zip->close();

        if ($size > self::MAX_UNZIPPED_BYTES) {
            throw new LeadImportException('This file is too large to import. Split it into smaller files.');
        }
    }
}
