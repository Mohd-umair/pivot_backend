<?php

declare(strict_types=1);

namespace App\Exports\Sheets;

use App\Exports\Support\SheetLayout;
use App\Http\Resources\Ppe\PpeDeductionResource;
use App\Models\PpeIssue;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromGenerator;
use Maatwebsite\Excel\Concerns\WithColumnFormatting;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** The month's deductions, one row per time PPE was given, for payroll and subcontractor charges. */
final readonly class PpeDeductionsSheet implements FromGenerator, WithColumnFormatting, WithColumnWidths, WithEvents, WithHeadings, WithTitle
{
    /** @param Builder<PpeIssue> $query sorted (PpeMonthly::deductions) */
    public function __construct(private Builder $query) {}

    public function generator(): Generator
    {
        foreach ((clone $this->query)->lazy(500) as $issue) {
            /** @var PpeIssue $issue */
            $employee = $issue->employee;

            yield [
                $issue->project?->code,
                $issue->project?->name,
                $employee?->employee_no ?? $issue->worker_id_no,
                $employee?->full_name ?? $issue->worker_name,
                $employee?->position?->title,
                // Who pays: the worker (from salary) or the subcontractor.
                $issue->subcontractor?->name ?? 'Worker',
                SheetLayout::date($issue->issued_on),
                PpeDeductionResource::itemsText($issue),
                $issue->reason?->name,
                (float) $issue->deduction_amount,
                $issue->remarks,
            ];
        }
    }

    /** @return list<string> */
    public function headings(): array
    {
        return ['Project No', 'Project Name', 'Employee No / ID', 'Name', 'Trade/ Position', 'Charged to', 'Date Issued', 'PPE', 'Reason', 'Deduction (AED)', 'Remarks'];
    }

    /** @return array<string, string> */
    public function columnFormats(): array
    {
        return [...SheetLayout::dateColumns([7]), 'J' => '#,##0.00'];
    }

    /** @return array<string, int> */
    public function columnWidths(): array
    {
        return SheetLayout::widths([11, 22, 15, 28, 22, 24, 13, 44, 30, 15, 30]);
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return SheetLayout::events();
    }

    public function title(): string
    {
        return 'Deductions';
    }
}
