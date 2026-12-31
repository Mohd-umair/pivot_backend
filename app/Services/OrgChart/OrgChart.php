<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\OrgChartSection;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Database\Eloquent\Collection;

/**
 * Reads the chart of a project: its posts, and who is in each. Nothing is copied
 * from the employees: a leave shows the next time the chart is opened, and the
 * post of somebody who was transferred or left stands vacant from then on.
 */
final readonly class OrgChart
{
    public function __construct(private ChartPeople $people) {}

    public function state(Project $project): ChartState
    {
        $members = OrgChartMember::query()->where('project_id', $project->id)
            ->with(['employee.position', 'employee.currentProject', 'position', 'package', 'tower', 'section'])->orderBy('id')->get();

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

    /** @return Collection<int, ProjectPackage> */
    public function packages(Project $project): Collection
    {
        return ProjectPackage::query()->where('project_id', $project->id)->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return Collection<int, ProjectTower> */
    public function towers(Project $project): Collection
    {
        return ProjectTower::query()->where('project_id', $project->id)->with('package')->orderBy('sort_order')->orderBy('id')->get();
    }

    /** @return Collection<int, OrgChartSection> */
    public function sections(Project $project): Collection
    {
        return OrgChartSection::query()->where('project_id', $project->id)->orderBy('sort_order')->orderBy('id')->get();
    }
}
