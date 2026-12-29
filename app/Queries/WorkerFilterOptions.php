<?php

declare(strict_types=1);

namespace App\Queries;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Choices for the Project and Position filters of a worker list: the projects
 * where the user holds employees.list.view and the list's own permission (or one of
 * them, when it has several), and the positions of the active workers on those
 * projects. So every choice can return rows and none is refused.
 */
final readonly class WorkerFilterOptions
{
    public function __construct(private PermissionResolver $permissions) {}

    /**
     * @return array{projects: list<array{id: string, code: string, name: string}>, positions: list<array{id: string, title: string}>}
     */
    public function for(User $user, string ...$permissions): array
    {
        $granted = $this->permissions->for($user);
        $projectIds = $granted->projectIdsWithAny(...$permissions);

        $projects = Project::query()
            ->accessible($granted->projectIdsWith('employees.list.view'))
            ->accessible($projectIds)
            ->orderByDesc('is_head_office')->orderBy('code')
            ->get(['id', 'public_id', 'code', 'name']);

        // ProjectScope on Employee adds the employees.list.view limit.
        $held = Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->whereNotNull('position_id')
            ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('current_project_id', $projectIds ?? []))
            ->select('position_id');

        $positions = Position::query()
            ->whereIn('id', $held)
            ->orderBy('title')
            ->get(['id', 'public_id', 'title']);

        return [
            'projects' => array_values($projects->map(fn (Project $p): array => [
                'id' => $p->public_id,
                'code' => $p->code,
                'name' => $p->name,
            ])->all()),
            'positions' => array_values($positions->map(fn (Position $p): array => [
                'id' => $p->public_id,
                'title' => $p->title,
            ])->all()),
        ];
    }
}
