<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Exports\Support\WritesPlainText;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Project;
use App\Services\OrgChart\OrgChart;
use App\Services\OrgChart\OrgChartImport;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The people of a project as the import reads them back: those on the chart
 * with their manager, package and tower, then those without a place, to be filled in.
 * A vacant post has no employee number, so it is not in the list; somebody who
 * works under one has an empty "Reports to", which the import leaves as it is.
 */
final class OrgChartExport implements FromArray, WithColumnWidths, WithCustomValueBinder, WithEvents, WithHeadings, WithStrictNullComparison, WithTitle
{
    use WritesPlainText;

    public function __construct(private readonly Project $project, private readonly OrgChart $charts) {}

    /** @return list<list<string|null>> */
    public function array(): array
    {
        $state = $this->charts->state($this->project);
        [$placed, $waiting] = $state->people->reject->isVacant()->partition(static fn (OrgChartMember $m): bool => $state->isPlaced($m));

        return [
            ...$placed->merge($waiting)->map(static function (OrgChartMember $m) use ($state): array {
                $manager = $m->reports_to_id === null ? OrgChartImport::TOP : $state->people->get($m->reports_to_id)?->holder()?->employee_no;

                return [...self::person($m->employee), $manager, $m->package?->name, $m->tower?->name, $m->section?->name, ucfirst($m->shift->value)];
            })->values()->all(),
            ...$this->charts->newcomers($this->project, $state)->map(static fn (Employee $e): array => [...self::person($e), null, null, null, null, null])->values()->all(),
        ];
    }

    /** @return list<string|null> */
    private static function person(?Employee $employee): array
    {
        return [$employee?->employee_no, $employee?->full_name, $employee?->position?->title];
    }

    /** @return list<string> */
    public function headings(): array
    {
        return array_keys(OrgChartImport::COLUMNS);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([14, 34, 34, 14, 24, 20, 24, 10]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Organisation chart';
    }
}
