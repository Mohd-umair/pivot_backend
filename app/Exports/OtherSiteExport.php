<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Models\Project;
use App\Services\Attendance\OtherSiteReport;
use Carbon\CarbonImmutable;
use Generator;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The "At another site" list as an Excel sheet, same rows and order as the page.
 *
 * @phpstan-import-type Row from OtherSiteReport
 */
final readonly class OtherSiteExport implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    /** @param Collection<int, Row> $rows */
    public function __construct(private Collection $rows) {}

    public function generator(): Generator
    {
        foreach ($this->rows as $row) {
            yield [
                $row['employee']->employee_no,
                $row['employee']->full_name,
                $row['employee']->position?->title,
                $row['employee']->currentProject?->code,
                $row['employee']->currentProject?->name,
                $row['device']->projects->map(static fn (Project $p): string => $p->code)->implode(', '),
                $row['device']->name ?? $row['device']->serial,
                $row['days'],
                SheetLayout::date(CarbonImmutable::parse($row['since'])),
                SheetLayout::date(CarbonImmutable::parse($row['last_day'])),
            ];
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Employee No', 'Name', 'Trade/ Position', 'Project No', 'Project Name', 'Punched at', 'Device', 'Days in a row', 'Since', 'Last punch'];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return SheetLayout::dateColumns([9, 10]);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([12, 28, 22, 11, 24, 20, 28, 13, 13, 13]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'At another site';
    }
}
