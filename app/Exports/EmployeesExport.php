<?php

declare(strict_types=1);

namespace App\Exports;

use App\Exports\Support\SheetLayout;
use App\Models\Employee;
use App\Models\EmployeeCompliance;
use App\Services\Compliance\ComplianceWindow;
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
 * compliance columns. No sensitive data: ID numbers and medical details are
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

    /** @param Builder<Employee> $query */
    public function __construct(private Builder $query, private ComplianceWindow $window) {}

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

            yield [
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
            ];
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return self::HEADINGS;
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return SheetLayout::dateColumns([10, 13, 14, 16, 18]);
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([14, 32, 14, 12, 26, 20, 16, 12, 28, 14, 10, 16, 15, 18, 17, 22, 12, 16]);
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
