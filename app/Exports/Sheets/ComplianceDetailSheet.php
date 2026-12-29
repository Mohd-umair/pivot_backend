<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Support\ComplianceColumns;
use App\Exports\Support\SheetLayout;
use App\Models\Employee;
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

/** One row per active employee: induction, certificate and ID status with their dates. */
final readonly class ComplianceDetailSheet implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    private const array HEADINGS = [
        'Project', 'Employee no', 'Full name', 'Position',
        'Induction status', 'Last induction', 'Next refresher due',
        'Certificate status', 'Nearest certificate expiry', 'ID status', 'Nearest ID expiry',
        'HR data missing', 'HSE data missing', 'Medical data missing',
    ];

    private ComplianceColumns $columns;

    /** @param Builder<Employee> $query */
    public function __construct(private Builder $query, private ComplianceWindow $window, ComplianceVisibility $visible)
    {
        $this->columns = new ComplianceColumns($visible, inductions: [4, 5, 6, 12], certificates: [7, 8], documents: [9, 10], medical: [13]);
    }

    public function generator(): Generator
    {
        $today = $this->window->today();
        $days = $this->window->dueSoonDays();

        foreach ((clone $this->query)->orderBy('employees.id')->lazy(1000) as $employee) {
            /** @var Employee $employee */
            $c = $employee->compliance;
            if ($c === null) {
                continue; // not active: no compliance tracking
            }

            yield $this->columns->row([
                $employee->currentProject?->code,
                $employee->employee_no,
                $employee->full_name,
                $employee->position?->title,
                SheetLayout::label($c->inductionStatus($today, $days)),
                SheetLayout::date($c->last_induction_on),
                SheetLayout::date($c->next_refresher_due),
                SheetLayout::label($c->certificateStatus($today, $days)) ?? 'None held',
                SheetLayout::date($c->nearest_certificate_expiry),
                SheetLayout::label($c->idStatus($today, $days)),
                SheetLayout::date($c->nearest_id_expiry),
                SheetLayout::yesNo($c->missing_hr),
                SheetLayout::yesNo($c->missing_hse),
                SheetLayout::yesNo($c->missing_medical),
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
        return SheetLayout::dateColumns($this->columns->positions([5, 6, 8, 10], count(self::HEADINGS)));
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths($this->columns->only([10, 14, 32, 26, 16, 15, 18, 17, 22, 12, 16, 15, 16, 19]));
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
