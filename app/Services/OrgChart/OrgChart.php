<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\OrgChartSection;
use App\Models\Project;
use App\Models\ProjectTower;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads the chart of a project. Nothing is copied from the employees: a
 * transfer, a leave or a leaver shows on the chart the next time it is opened.
 * A vacant post has no employee and is always there.
 */
final readonly class OrgChart
{
    public function __construct(private ChartPeople $people) {}

    public function state(Project $project): ChartState
    {
        $members = OrgChartMember::query()->where('project_id', $project->id)
            ->with(['employee.position', 'employee.currentProject', 'tower', 'section'])->orderBy('id')->get()
            ->filter(static fn (OrgChartMember $m): bool => $m->isVacant() || ($m->employee !== null
                && $m->employee->status !== EmployeeStatus::Left
                && ($m->is_shared || $m->employee->current_project_id === $project->id)));

        return new ChartState($members->toBase()->keyBy('id'));
    }

    /**
     * People of the project who belong on the chart but have no place yet.
     *
     * @return Collection<int, Employee>
     */
    public function newcomers(Project $project, ChartState $state): Collection
    {
        return $this->people->of($project)->with(['position', 'currentProject'])
            ->whereNotIn('id', $state->employeeIds())
            ->orderBy('full_name')->get();
    }

    /** @return Collection<int, ProjectTower> */
    public function towers(Project $project): Collection
    {
        return ProjectTower::query()->where('project_id', $project->id)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return Collection<int, OrgChartSection> */
    public function sections(Project $project): Collection
    {
        return OrgChartSection::query()->where('project_id', $project->id)->orderBy('sort_order')->orderBy('id')->get();
    }
}
