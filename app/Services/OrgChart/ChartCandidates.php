<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Who could take a vacant post: the people of the whole company with the
 * designation of the post, each with the project they are on now and the post
 * they hold on a chart. The app does not decide who is free; the user looks and chooses.
 *
 * @phpstan-type Held array{project: string, post: string, package: string|null}
 */
final readonly class ChartCandidates
{
    /** A longer list is cut: the search box finds the rest. */
    public const int MOST = 40;

    /** People of this project who wait for a post, people in no post on any chart, and people who hold a post elsewhere. */
    public const string HERE = 'here';

    public const string FREE = 'free';

    public const string PLACED = 'placed';

    public function __construct(private OrgChart $charts, private ChartPeople $people) {}

    /**
     * @param  string|null  $like  a LIKE pattern for the name or the employee number
     * @param  bool  $others  people of other designations too (somebody who acts in the post)
     * @return array{people: Collection<int, Employee>, groups: array<int, string>, holds: array<int, list<Held>>, total: int}
     */
    public function of(Project $project, OrgChartMember $post, ?string $like, bool $others): array
    {
        // Somebody in a post on this chart cannot take a second one here.
        $state = $this->charts->state($project);
        $taken = $state->placed->reject->isVacant()->pluck('employee_id')->values();

        $found = $this->people->chartable($this->people->working($project->company_id))
            ->whereNotIn('id', $taken)
            ->when(! $others && $post->position_id !== null, static fn (Builder $q) => $q->where('position_id', $post->position_id))
            ->when($like !== null, static fn (Builder $q) => $q->where(static fn (Builder $name) => $name
                ->where('employee_no', 'like', $like)->orWhere('full_name', 'like', $like)))
            ->toBase()->get(['id', 'current_project_id', 'position_id', 'full_name']);

        $holds = $this->holds($project->company_id);
        $group = static fn (stdClass $e): string => match (true) {
            (int) $e->current_project_id === $project->id => self::HERE,
            ! isset($holds[(int) $e->id]) => self::FREE,
            default => self::PLACED,
        };
        $order = [self::HERE => 0, self::FREE => 1, self::PLACED => 2];
        $first = $found->sortBy(static fn (stdClass $e): array => [
            $order[$group($e)], (int) $e->position_id === $post->position_id ? 0 : 1, (string) $e->full_name, (int) $e->id,
        ])->take(self::MOST)->values();

        $ids = $first->map(static fn (stdClass $e): int => (int) $e->id);
        $models = $this->people->working($project->company_id)->with(['position', 'currentProject'])->whereIn('id', $ids)->get()->keyBy('id');
        $people = $ids->map(static fn (int $id): ?Employee => $models->get($id))->filter()->values();

        return [
            'people' => $people,
            'groups' => $first->mapWithKeys(static fn (stdClass $e): array => [(int) $e->id => $group($e)])->all(),
            'holds' => array_intersect_key($holds, array_flip($ids->all())),
            'total' => $found->count(),
        ];
    }

    /**
     * The posts working people hold on the charts of the company, by employee.
     *
     * @return array<int, list<Held>>
     */
    private function holds(int $companyId): array
    {
        $rows = DB::table('org_chart_members as m')
            ->join('employees as e', static fn (JoinClause $join) => $join->on('e.id', '=', 'm.employee_id')->whereNull('e.deleted_at'))
            ->join('projects as p', 'p.id', '=', 'm.project_id')
            ->leftJoin('positions as d', 'd.id', '=', 'm.position_id')
            ->leftJoin('project_packages as k', static fn (JoinClause $join) => $join->on('k.id', '=', 'm.package_id')->whereNull('k.deleted_at'))
            ->whereNull('m.deleted_at')->where('e.company_id', $companyId)->where('e.status', '!=', EmployeeStatus::Left->value)
            // The same rule as OrgChartMember::isVacant().
            ->where(static fn ($holds) => $holds->where('m.is_shared', true)->orWhereColumn('e.current_project_id', 'm.project_id'))
            ->orderBy('p.code')->orderBy('m.id')
            ->get(['e.id as employee', 'p.code as project', 'm.post_title as name', 'd.title as designation', 'k.name as package']);

        $held = [];
        foreach ($rows as $row) {
            $held[(int) $row->employee][] = [
                'project' => (string) $row->project, 'post' => (string) ($row->name ?? $row->designation ?? 'Post'),
                'package' => $row->package === null ? null : (string) $row->package,
            ];
        }

        return $held;
    }
}
