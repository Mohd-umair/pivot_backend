<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Services\Manpower\SupplierWorkerImport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** The empty file for supplier workers: only the headings. */
final readonly class SupplierWorkerTemplateExport implements FromArray, WithColumnWidths, WithHeadings, WithTitle
{
    /** @return array<int, array<int, string>> */
    public function array(): array
    {
        return [];
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_keys(SupplierWorkerImport::COLUMNS);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([16, 34, 34, 24]);
    }

    public function title(): string
    {
        return 'Supplier workers';
    }
}
