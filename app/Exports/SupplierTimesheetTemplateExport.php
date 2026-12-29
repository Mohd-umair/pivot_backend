<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Exports\Support\WritesPlainText;
use App\Services\Manpower\SupplierTimesheetImport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** The timesheet a supplier fills in: one row per worker, the hours under each day of the month. */
final readonly class SupplierTimesheetTemplateExport implements FromArray, WithColumnWidths, WithCustomValueBinder, WithHeadings, WithTitle
{
    use WritesPlainText;

    /** @param list<array{string, string}> $workers punch number and name */
    public function __construct(private string $month, private array $workers) {}

    /** @return list<array{string, string}> */
    public function array(): array
    {
        return $this->workers;
    }

    /** @return list<string> */
    public function headings(): array
    {
        return SupplierTimesheetImport::headings($this->month);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([16, 34, ...array_fill(0, count($this->headings()) - 2, 5)]);
    }

    public function title(): string
    {
        return 'Timesheet '.$this->month;
    }
}
