<?php

declare(strict_types=1);

namespace App\Imports\Ppe;

use App\Exceptions\DomainRuleViolation;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;

/**
 * A PPE item list or an old site PPE register in .xlsx. A sheet is read whole
 * (at most maxRows rows); the header row is guessed and the user can change it.
 */
final readonly class PpeWorkbook
{
    /** @param int $maxRows an item list stays small; an old site register can be long */
    public function __construct(private string $absolutePath, private int $maxRows = 5000) {}

    /** @return list<string> */
    public function sheetNames(): array
    {
        $names = (new Xlsx)->listWorksheetNames($this->absolutePath);
        if ($names === []) {
            throw new DomainRuleViolation('The file has no worksheets.');
        }

        return array_values($names);
    }

    /**
     * Non-empty rows of one sheet: 1-based row number => 0-based cells (text, trimmed).
     *
     * @return array<int, list<string>>
     */
    public function rows(string $sheet): array
    {
        if (! in_array($sheet, $this->sheetNames(), true)) {
            throw new DomainRuleViolation("The file has no sheet called \"{$sheet}\".");
        }
        $reader = new Xlsx;
        $reader->setReadDataOnly(true);
        $reader->setLoadSheetsOnly([$sheet]);
        $data = $reader->load($this->absolutePath)->getActiveSheet()->toArray(null, true, false, false);

        $rows = [];
        foreach ($data as $i => $cells) {
            $clean = array_map(fn (mixed $c): string => trim(preg_replace('/\s+/u', ' ', (string) $c) ?? ''), $cells);
            if (implode('', $clean) === '') {
                continue;
            }
            if (count($rows) >= $this->maxRows) {
                throw new DomainRuleViolation("The sheet has more than {$this->maxRows} rows. Split it into smaller files.");
            }
            $rows[$i + 1] = array_values($clean);
        }

        return $rows;
    }

    /**
     * First row (of the first 15) with at least two text cells: titles above
     * a table usually fill only one cell.
     *
     * @param  array<int, list<string>>  $rows
     */
    public static function guessHeaderRow(array $rows): int
    {
        foreach (array_slice($rows, 0, 15, true) as $no => $cells) {
            $text = array_filter($cells, fn (string $c): bool => $c !== '' && ! is_numeric($c));
            if (count($text) >= 2) {
                return $no;
            }
        }

        return (int) (array_key_first($rows) ?? 1);
    }

    /**
     * @param  array<int, list<string>>  $rows
     * @return array<int, string> 0-based column => header text (empty headers left out)
     */
    public static function headers(array $rows, int $headerRow): array
    {
        return array_filter($rows[$headerRow] ?? [], fn (string $h): bool => $h !== '');
    }
}
