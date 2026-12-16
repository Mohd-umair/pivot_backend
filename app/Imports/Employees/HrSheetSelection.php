<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\SkipsUnknownSheets;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Reads only the HR sheet of the workbook (chunked: the workbook-level import decides that). */
final readonly class HrSheetSelection implements Import, SkipsUnknownSheets, WithChunkReading, WithMultipleSheets
{
    public function __construct(private string $sheet, private HrRowReader $reader) {}

    /** @return array<string, HrRowReader> */
    public function sheets(): array
    {
        return [$this->sheet => $this->reader];
    }

    public function chunkSize(): int
    {
        return $this->reader->chunkSize();
    }

    public function onUnknownSheet(string|int $sheetName): void
    {
        // Other sheets (selection lists etc.) are ignored on purpose.
    }
}
