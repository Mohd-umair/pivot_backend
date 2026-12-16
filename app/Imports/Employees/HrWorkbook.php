<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Exceptions\DomainRuleViolation;
use Closure;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * The HR xlsx: finds the sheet ("Proposed Database of Induction", else the
 * first sheet), reads the header row, and streams data rows in chunks so the
 * 12k-row file never has to fit in memory at once.
 */
final readonly class HrWorkbook
{
    public function __construct(private string $absolutePath) {}

    public function sheetName(): string
    {
        $names = $this->reader()->listWorksheetNames($this->absolutePath);
        if ($names === []) {
            throw new DomainRuleViolation('The file has no worksheets.');
        }
        $wanted = (string) config('induction.imports.sheet');

        foreach ($names as $name) {
            if (strcasecmp(trim($name), $wanted) === 0) {
                return $name;
            }
        }

        return $names[0];
    }

    /** @return array<int, string> 0-based column index => header text (empty headers skipped) */
    public function headers(): array
    {
        $row = (int) config('induction.imports.header_row', 4);
        $reader = $this->reader();
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$this->sheetName()]);
        $reader->setReadFilter(new class($row) implements IReadFilter
        {
            public function __construct(private readonly int $row) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row === $this->row;
            }
        });

        $sheet = $reader->load($this->absolutePath)->getActiveSheet();
        $headers = [];
        $index = 0;
        foreach ($sheet->getRowIterator($row, $row)->current()->getCellIterator() as $cell) {
            $value = trim(preg_replace('/\s+/u', ' ', (string) $cell->getValue()) ?? '');
            if ($value !== '') {
                $headers[$index] = $value;
            }
            $index++;
        }

        if ($headers === []) {
            throw new DomainRuleViolation("Row {$row} of sheet \"{$this->sheetName()}\" has no headers. Is this the HR list?");
        }

        return $headers;
    }

    /**
     * Calls $onRow(rowNumber, cells) for every non-empty data row, and
     * $onChunk() after each chunk (and once at the end) so callers can flush.
     *
     * @param  Closure(int, array<int, mixed>): void  $onRow
     * @param  Closure(): void  $onChunk
     */
    public function eachRow(Closure $onRow, Closure $onChunk): void
    {
        $sheet = $this->sheetName();
        $first = (int) config('induction.imports.first_data_row', 5);
        $chunk = (int) config('induction.imports.chunk_size', 500);

        Excel::import(new HrSheetSelection($sheet, new HrRowReader($first, $chunk, $onRow, $onChunk)), $this->absolutePath);
        $onChunk();
    }

    /** Only .xlsx is accepted at upload, so the reader is fixed (no format guessing). */
    private function reader(): Xlsx
    {
        return new Xlsx;
    }
}
