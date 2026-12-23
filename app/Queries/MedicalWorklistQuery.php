<?php

declare(strict_types=1);

namespace App\Queries;

use App\Enums\EmployeeStatus;
use App\Enums\ScreeningType;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Who still needs a screening, among ACTIVE employees on the given projects:
 *  - pre-employment: never had a pre-employment screening;
 *  - post-induction: inducted, but no post-induction screening on or after
 *    the latest induction (so a refresher induction puts them back on the list).
 *
 * Employee's ProjectScope still applies on top of the project filter.
 */
final class MedicalWorklistQuery
{
    /**
     * @param  list<int>|null  $projectIds  null = every project the user can see
     * @return Builder<Employee>
     */
    public function pending(ScreeningType $type, ?array $projectIds, ?string $like, WorkerFilter $workers = new WorkerFilter): Builder
    {
        $query = Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []))
            ->when($like !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('full_name', 'like', $like)
                ->orWhere('employee_no', 'like', $like)));
        $workers->apply($query);

        return $type === ScreeningType::PostInduction
            ? $query
                ->whereExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('inductions as i')
                    ->whereColumn('i.employee_id', 'employees.id')->whereNull('i.deleted_at'))
                ->whereNotExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('medical_screenings as m')
                    ->whereColumn('m.employee_id', 'employees.id')
                    ->where('m.screening_type', ScreeningType::PostInduction->value)
                    ->whereNull('m.deleted_at')
                    ->whereRaw('m.screened_on >= (SELECT MAX(i2.conducted_on) FROM inductions i2 WHERE i2.employee_id = employees.id AND i2.deleted_at IS NULL)'))
            : $query
                ->whereNotExists(fn (QueryBuilder $s) => $s->selectRaw('1')->from('medical_screenings as m')
                    ->whereColumn('m.employee_id', 'employees.id')
                    ->where('m.screening_type', ScreeningType::PreEmployment->value)
                    ->whereNull('m.deleted_at'));
    }
}
