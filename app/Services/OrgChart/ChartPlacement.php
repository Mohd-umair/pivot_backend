<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\WorkShift;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Project;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Puts people on a chart, moves them and takes them off.
 *
 * @phpstan-type Place array{tower_id: int|null, section_id: int|null, shift: WorkShift}
 */
final readonly class ChartPlacement
{
    public function __construct(private OrgChart $charts) {}

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Employee|null  $manager  null = top of the chart
     * @param  Place  $place
     * @param  bool  $withTeam  give everybody under them the same tower, section and shift
     */
    public function place(Project $project, Collection $employees, ?Employee $manager, array $place, bool $withTeam = false): void
    {
        DB::transaction(function () use ($project, $employees, $manager, $place, $withTeam): void {
            // One change of a chart at a time: two at once could make a circle.
            Project::query()->whereKey($project->id)->lockForUpdate()->first();
            $state = $this->charts->state($project);
            $boss = $manager === null ? null : $this->boss($state, $manager, $employees);

            foreach ($employees as $employee) {
                $member = $this->save($project, $employee, ['reports_to_id' => $boss?->id, ...$place]);
                if ($withTeam) {
                    $state->below($member)->each(static fn (OrgChartMember $m) => $m->update($place));
                }
            }
        });
    }

    /** @param array{reports_to_id?: int|null, tower_id?: int|null, section_id?: int|null, shift?: WorkShift} $values */
    public function save(Project $project, Employee $employee, array $values): OrgChartMember
    {
        // Somebody who was on this chart before gets the old row back.
        $member = OrgChartMember::withTrashed()->firstOrNew(['project_id' => $project->id, 'employee_id' => $employee->id]);
        $member->fill([...$values, 'is_shared' => $employee->current_project_id !== $project->id]);
        if ($member->trashed()) {
            $member->restore(); // saves the new values too
        } else {
            $member->save();
        }

        return $member;
    }

    /** Off the chart. The people under them wait in "Not placed yet". */
    public function remove(OrgChartMember $member): void
    {
        $member->delete();
    }

    /** @param Collection<int, Employee> $employees */
    private function boss(ChartState $state, Employee $manager, Collection $employees): OrgChartMember
    {
        $boss = $state->placed->firstWhere('employee_id', $manager->id);
        if ($boss === null) {
            throw ValidationException::withMessages(['reports_to' => "{$manager->full_name} is not on the chart yet. Put them on it first."]);
        }

        $moving = $employees->pluck('full_name', 'id');
        for ($up = $boss; $up !== null; $up = $up->reports_to_id === null ? null : $state->people->get($up->reports_to_id)) {
            if ($moving->has($up->employee_id)) {
                throw ValidationException::withMessages(['reports_to' => $up->id === $boss->id
                    ? 'Nobody can work under themselves.'
                    : "{$manager->full_name} works under {$moving->get($up->employee_id)}. Choose somebody else."]);
            }
        }

        return $boss;
    }
}
