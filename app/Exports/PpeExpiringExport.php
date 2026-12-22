<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Http\Resources\Ppe\PpeExpiringLineResource;
use App\Http\Resources\Ppe\PpeRegisterRow;
use App\Models\PpeIssueItem;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** The Expiring PPE list as an Excel sheet, soonest first, for the site to plan new issues. */
final readonly class PpeExpiringExport implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    /** @param Builder<PpeIssueItem> $query sorted rows (PpeExpiring::query) */
    public function __construct(private Builder $query) {}

    public function generator(): Generator
    {
        foreach ((clone $this->query)->lazy(1000) as $line) {
            /** @var PpeIssueItem $line */
            $employee = $line->issue->employee;
            $daysLeft = PpeExpiringLineResource::daysLeft($line);

            yield [
                $employee?->currentProject?->code,
                $employee?->currentProject?->name,
                $employee?->employee_no,
                $employee?->full_name,
                $employee?->position?->title,
                PpeRegisterRow::description($line),
                $line->size ?? $line->variant?->size,
                SheetLayout::date($line->issue->issued_on),
                SheetLayout::date($line->expires_on),
                $daysLeft,
                $daysLeft < 0 ? 'Expired' : 'Due soon',
            ];
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Project No', 'Project Name', 'Employee No', 'Name', 'Trade/ Position', 'PPE Description', 'Size', 'Date Issued', 'Valid until', 'Days left', 'Status'];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return SheetLayout::dateColumns([8, 9]);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([11, 22, 12, 28, 22, 34, 8, 13, 13, 10, 11]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Expiring PPE';
    }
}
