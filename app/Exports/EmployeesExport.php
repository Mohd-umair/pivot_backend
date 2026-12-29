<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\ComplianceColumns;
use App\Exports\Support\SheetLayout;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;
use App\Support\Auth\ComplianceVisibility;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * The employee list as the grid shows it (same filters and sort), with the
 * compliance columns the user may see (ComplianceColumns). No sensitive data: ID numbers and medical details are
 * never exported.
 */
final readonly class EmployeesExport implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    private const array HEADINGS = [
        'Employee no', 'Full name', 'Contract type', 'Status', 'Position', 'Department', 'Nationality',
        'Project code', 'Project name', 'Joining date', 'Blood group',
        'Induction status', 'Last induction', 'Next refresher due',
        'Certificate status', 'Nearest certificate expiry', 'ID status', 'Nearest ID expiry',
    ];

    private ComplianceColumns $columns;

    /** @param Builder<Employee> $query */
    public function __construct(private Builder $query, private ComplianceWindow $window, ComplianceVisibility $visible)
    {
        $this->columns = new ComplianceColumns($visible, inductions: [11, 12, 13], certificates: [14, 15], documents: [16, 17]);
    }

    public function generator(): Generator
    {
        $today = $this->window->today();
        $days = $this->window->dueSoonDays();

        $rows = (clone $this->query)
            ->with(['department:id,name', 'nationality:id,name'])
            ->orderBy('employees.id') // stable paging under any sort
            ->lazy(1000);

        foreach ($rows as $employee) {
            /** @var Employee $employee */
            /** @var EmployeeCompliance|null $c */
            $c = $employee->compliance;

            yield $this->columns->row([
                $employee->employee_no,
                $employee->full_name,
                SheetLayout::label($employee->contract_type),
                SheetLayout::label($employee->status),
                $employee->position?->title,
                $employee->department?->name,
                $employee->nationality?->name,
                $employee->currentProject?->code,
                $employee->currentProject?->name,
                SheetLayout::date($employee->joining_date),
                $employee->blood_group?->value,
                SheetLayout::label($c?->inductionStatus($today, $days)),
                SheetLayout::date($c?->last_induction_on),
                SheetLayout::date($c?->next_refresher_due),
                SheetLayout::label($c?->certificateStatus($today, $days)),
                SheetLayout::date($c?->nearest_certificate_expiry),
                SheetLayout::label($c?->idStatus($today, $days)),
                SheetLayout::date($c?->nearest_id_expiry),
            ], $employee->current_project_id);
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return $this->columns->only(self::HEADINGS);
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return SheetLayout::dateColumns($this->columns->positions([9, 12, 13, 15, 17], count(self::HEADINGS)));
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths($this->columns->only([14, 32, 14, 12, 26, 20, 16, 12, 28, 14, 10, 16, 15, 18, 17, 22, 12, 16]));
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Employees';
    }
}
