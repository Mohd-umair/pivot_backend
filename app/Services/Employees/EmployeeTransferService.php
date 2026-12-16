<?php

declare(strict_types=1);

namespace App\Services\Employees;

use App\Events\EmployeeTransferred;
use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Moves an employee to another project: closes the open assignment, opens a
 * new one and updates the denormalised employees.current_project_id, all in
 * one transaction so there is always exactly one open assignment.
 */
final class EmployeeTransferService
{
    public function transfer(Employee $employee, Project $to, CarbonImmutable $on, ?string $reason = null): EmployeeAssignment
    {
        if ($employee->current_project_id === $to->id) {
            throw new DomainRuleViolation("{$employee->full_name} is already on {$to->code}.");
        }
        if ($to->company_id !== $employee->company_id) {
            throw new DomainRuleViolation('The project belongs to another company.');
        }

        return DB::transaction(function () use ($employee, $to, $on, $reason): EmployeeAssignment {
            $open = $this->openAssignment($employee, lock: true);

            if ($open !== null) {
                // Compare calendar dates as strings: DATE columns carry no time zone.
                $start = $open->start_date->toDateString();
                if ($on->toDateString() < $start) {
                    throw new DomainRuleViolation("The transfer date cannot be before the current assignment started ({$start}).");
                }
                $end = $on->subDay()->toDateString();
                $open->update(['end_date' => max($end, $start)]);
            }

            $assignment = $this->open($employee, $to, $on, $reason);

            event(new EmployeeTransferred($employee, $open, $assignment));

            return $assignment;
        });
    }

    /** First assignment of a new employee (no transfer, no event). */
    public function start(Employee $employee, Project $project, CarbonImmutable $on): EmployeeAssignment
    {
        return $this->open($employee, $project, $on, null);
    }

    public function openAssignment(Employee $employee, bool $lock = false): ?EmployeeAssignment
    {
        $query = EmployeeAssignment::query()->where('employee_id', $employee->id)->whereNull('end_date');

        return ($lock ? $query->lockForUpdate() : $query)->latest('start_date')->first();
    }

    private function open(Employee $employee, Project $project, CarbonImmutable $on, ?string $reason): EmployeeAssignment
    {
        $assignment = EmployeeAssignment::query()->create([
            'employee_id' => $employee->id,
            'project_id' => $project->id,
            'start_date' => $on->toDateString(),
            'transfer_reason' => $reason,
        ]);

        $employee->update(['current_project_id' => $project->id]);

        return $assignment;
    }
}
