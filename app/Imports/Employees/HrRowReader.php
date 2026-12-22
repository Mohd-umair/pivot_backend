<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use Closure;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Events\AfterChunk;
use Maatwebsite\Excel\Row;

/**
 * Streams cell values (see HrCell) to a callback, chunk by chunk. Blank rows
 * are skipped.
 */
final readonly class HrRowReader implements OnEachRow, WithChunkReading, WithEvents, WithStartRow
{
    /**
     * @param  Closure(int, array<int, mixed>): void  $onRow
     * @param  Closure(): void  $onChunk
     */
    public function __construct(
        private int $startRow,
        private int $chunkSize,
        private Closure $onRow,
        private Closure $onChunk,
    ) {}

    public function onRow(Row $row): void
    {
        $cells = [];
        foreach ($row->getDelegate()->getCellIterator() as $cell) {
            $cells[] = HrCell::value($cell);
        }
        foreach ($cells as $value) {
            if ($value !== null && trim((string) $value) !== '') {
                ($this->onRow)($row->getIndex(), $cells);

                return;
            }
        }
    }

    public function startRow(): int
    {
        return $this->startRow;
    }

    public function chunkSize(): int
    {
        return $this->chunkSize;
    }

    /** @return array<class-string, Closure> */
    public function registerEvents(): array
    {
        return [AfterChunk::class => fn () => ($this->onChunk)()];
    }
}
