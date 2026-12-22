<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Exceptions\DomainRuleViolation;
use App\Models\ImportLayout;
use Closure;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * An employee list in .xlsx, in any layout. The sheet and the heading row are
 * found by what the headings say; the user can choose others. Data rows are
 * streamed in chunks so the 12k-row file never has to fit in memory at once.
 */
final class HrWorkbook
{
    /** Heading row of a sheet that has none: every row is data, columns are named by their letter. */
    public const int NO_HEADINGS = 0;

    /** Headings are looked for in the first rows of each sheet; titles may stand above them. */
    private const int HEADER_SEARCH_ROWS = 15;

    /** The user can point at a heading row further down than we look by ourselves. */
    public const int MAX_HEADER_ROW = 100;

    /** @var array{sheet: string, header_row: int, headers: array<int, string>}|null */
    private ?array $located = null;

    /**
     * @param  string|null  $sheet  null = find it
     * @param  int|null  $headerRow  null = find it; NO_HEADINGS = the sheet has none
     * @param  list<string>  $knownLayouts  fingerprints of headings matched before
     */
    public function __construct(
        private readonly string $absolutePath,
        private readonly ?string $sheet = null,
        private readonly ?int $headerRow = null,
        private readonly array $knownLayouts = [],
    ) {}

    /** @return list<string> */
    public function sheetNames(): array
    {
        $names = array_values($this->reader()->listWorksheetNames($this->absolutePath));
        if ($names === []) {
            throw new DomainRuleViolation('The file has no worksheets.');
        }

        return $names;
    }

    public function sheetName(): string
    {
        return $this->locate()['sheet'];
    }

    public function headerRow(): int
    {
        return $this->locate()['header_row'];
    }

    /** @return array<int, string> 0-based column index => header text (empty headers skipped) */
    public function headers(): array
    {
        return $this->locate()['headers'];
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
        $chunk = (int) config('induction.imports.chunk_size', 2000);

        Excel::import(new HrSheetSelection($this->sheetName(), new HrRowReader($this->headerRow() + 1, $chunk, $onRow, $onChunk)), $this->absolutePath);
        $onChunk();
    }

    /** @return array{sheet: string, header_row: int, headers: array<int, string>} */
    private function locate(): array
    {
        return $this->located ??= $this->find();
    }

    /** @return array{sheet: string, header_row: int, headers: array<int, string>} */
    private function find(): array
    {
        $names = $this->sheetNames();
        if ($this->sheet !== null && ! in_array($this->sheet, $names, true)) {
            throw new DomainRuleViolation("The file has no sheet called \"{$this->sheet}\".");
        }
        $sheets = $this->topRows($this->sheet === null ? $names : [$this->sheet]);

        if ($this->headerRow === null) {
            return $this->guess($sheets);
        }

        $sheet = (string) array_key_first($sheets);
        $rows = $sheets[$sheet];
        $headers = $this->headerRow === self::NO_HEADINGS ? self::columnLetters($rows) : ($rows[$this->headerRow] ?? []);
        if ($headers === []) {
            throw new DomainRuleViolation($this->headerRow === self::NO_HEADINGS
                ? "Sheet \"{$sheet}\" is empty."
                : "Row {$this->headerRow} of sheet \"{$sheet}\" is empty. Choose the row that has the column names.");
        }

        return ['sheet' => $sheet, 'header_row' => $this->headerRow, 'headers' => $headers];
    }

    /**
     * Headings matched before win; then the row with the most headings we know
     * (at least two); then the fullest row of text of the first filled sheet.
     *
     * @param  array<string, array<int, array<int, string>>>  $sheets
     * @return array{sheet: string, header_row: int, headers: array<int, string>}
     */
    private function guess(array $sheets): array
    {
        $best = null;
        $bestCount = 1;
        $fallback = null;
        $fallbackCount = 0;
        $firstFilled = null;

        foreach ($sheets as $sheet => $rows) {
            foreach ($rows as $no => $headers) {
                if ($no > self::HEADER_SEARCH_ROWS || $headers === []) {
                    continue;
                }
                $found = ['sheet' => (string) $sheet, 'header_row' => $no, 'headers' => $headers];
                if ($this->knownLayouts !== [] && in_array(ImportLayout::fingerprint($headers), $this->knownLayouts, true)) {
                    return $found;
                }

                $count = count(array_filter(ImportField::suggest($headers), fn (?int $column): bool => $column !== null));
                if ($count > $bestCount) {
                    $best = $found;
                    $bestCount = $count;
                }

                $firstFilled ??= $sheet;
                $texts = count(array_filter($headers, fn (string $h): bool => ! is_numeric($h)));
                if ($sheet === $firstFilled && $texts > $fallbackCount) {
                    $fallback = $found;
                    $fallbackCount = $texts;
                }
            }
        }

        return $best ?? $fallback ?? throw new DomainRuleViolation('No column names were found in this file. Is it an employee list?');
    }

    /**
     * The first rows of the sheets as text.
     *
     * @param  list<string>  $names
     * @return array<string, array<int, array<int, string>>> sheet => row number => 0-based column => text (empty cells left out)
     */
    private function topRows(array $names): array
    {
        $last = max(self::HEADER_SEARCH_ROWS, $this->headerRow ?? 0);
        $reader = $this->reader();
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly($names);
        $reader->setReadFilter(new class($last) implements IReadFilter
        {
            public function __construct(private readonly int $last) {}

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row <= $this->last;
            }
        });
        $book = $reader->load($this->absolutePath);

        $sheets = [];
        foreach ($names as $name) {
            $sheet = $book->getSheetByName($name);
            $sheets[$name] = $sheet instanceof Worksheet ? $this->texts($sheet, $last) : [];
        }
        $book->disconnectWorksheets();

        return $sheets;
    }

    /** @return array<int, array<int, string>> */
    private function texts(Worksheet $sheet, int $last): array
    {
        $rows = [];
        foreach ($sheet->getRowIterator(1, min($last, $sheet->getHighestRow())) as $row) {
            $texts = [];
            $index = 0;
            foreach ($row->getCellIterator() as $cell) {
                $value = trim(preg_replace('/\s+/u', ' ', (string) HrCell::value($cell)) ?? '');
                if ($value !== '') {
                    $texts[$index] = $value;
                }
                $index++;
            }
            $rows[$row->getRowIndex()] = $texts;
        }

        return $rows;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array<int, string>
     */
    private static function columnLetters(array $rows): array
    {
        $columns = array_unique(array_merge(...array_map('array_keys', array_values($rows))));
        sort($columns);

        return array_combine($columns, array_map(fn (int $c): string => 'Column '.Coordinate::stringFromColumnIndex($c + 1), $columns));
    }

    /** Only .xlsx is accepted at upload, so the reader is fixed (no format guessing). */
    private function reader(): Xlsx
    {
        return new Xlsx;
    }
}
