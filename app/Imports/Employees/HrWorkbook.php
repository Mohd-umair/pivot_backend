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
 * first sheet) and its header row, and streams data rows in chunks so the
 * 12k-row file never has to fit in memory at once.
 */
final readonly class HrWorkbook
{
    /** HR sends the list with or without title rows, so the headings are looked for in the first rows. */
    private const int HEADER_SEARCH_ROWS = 15;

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

    /**
     * The row (of the first 15) whose cells look most like the HR headings;
     * the configured row when none does, so the user can map it by hand.
     */
    public function headerRow(): int
    {
        return $this->locateHeaders()[0];
    }

    /** @return array<int, string> 0-based column index => header text (empty headers skipped) */
    public function headers(): array
    {
        return $this->locateHeaders()[1];
    }

    /** @return array{0: int, 1: array<int, string>} row number, headers */
    private function locateHeaders(): array
    {
        $fallback = (int) config('induction.imports.header_row', 4);
        $last = max(self::HEADER_SEARCH_ROWS, $fallback);
        $reader = $this->reader();
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$this->sheetName()]);
        $reader->setReadFilter(new class($last) implements IReadFilter
        {
            public function __construct(private readonly int $last) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->last;
            }
        });

        $sheet = $reader->load($this->absolutePath)->getActiveSheet();
        $best = $fallback;
        $bestCount = 1; // at least two known columns
        $rows = [];
        foreach ($sheet->getRowIterator(1, min($last, $sheet->getHighestRow())) as $row) {
            $headers = [];
            $index = 0;
            foreach ($row->getCellIterator() as $cell) {
                $value = trim(preg_replace('/\s+/u', ' ', (string) HrCell::value($cell)) ?? '');
                if ($value !== '') {
                    $headers[$index] = $value;
                }
                $index++;
            }
            $rows[$row->getRowIndex()] = $headers;

            $count = count(array_filter(ImportField::suggest($headers), fn (?int $column): bool => $column !== null));
            if ($count > $bestCount) {
                $best = $row->getRowIndex();
                $bestCount = $count;
            }
        }

        if (($rows[$best] ?? []) === []) {
            throw new DomainRuleViolation("Row {$best} of sheet \"{$this->sheetName()}\" has no headers. Is this the HR list?");
        }

        return [$best, $rows[$best]];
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
        $first = $this->headerRow() + 1;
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
