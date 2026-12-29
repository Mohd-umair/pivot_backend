<?php

declare(strict_types=1);

namespace App\Queries;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Workers the user may give PPE to: on projects where they hold ppe.given.add,
 * and visible to them (ProjectScope: employees.list.view). Workers who
 * left are not offered.
 */
final readonly class PpeWorkerQuery
{
    public function __construct(private PermissionResolver $permissions) {}

    /** @return Builder<Employee> */
    public function base(User $user): Builder
    {
        $projectIds = $this->permissions->for($user)->projectIdsWith('ppe.given.add');

        return Employee::query()
            ->where('status', '!=', EmployeeStatus::Left)
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []));
    }

    /**
     * @param  array{project: string|null, contract_type: string|null}  $filters
     * @return Builder<Employee>
     */
    public function filtered(User $user, WorkerFilter $workers, array $filters): Builder
    {
        $query = $this->base($user)
            ->when($filters['project'] !== null, fn (Builder $q) => $q->whereIn(
                'current_project_id', Project::query()->where('public_id', $filters['project'])->select('id')
            ))
            ->when($filters['contract_type'] !== null, fn (Builder $q) => $q->where('contract_type', $filters['contract_type']));
        $workers->apply($query);

        return $query->orderByDesc('joining_date')->orderByDesc('employees.id'); // latest joiner first, no date last
    }
}
