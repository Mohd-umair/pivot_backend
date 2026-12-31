<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\EmployeeStatus;
use App\Models\OrgChartMember;
use App\Models\Position;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * How many posts of each designation a project needs. The number of a
 * designation IS how many posts the chart has for it: nothing is stored twice.
 * A higher number adds vacant posts, each under a post of the designation it
 * normally works under (StandardStructure); a lower number takes vacant posts away.
 *
 * A project that is divided into packages has its numbers per package (and for
 * the posts that are in no package); the whole project is then the sum, which is only read.
 *
 * @phpstan-type Row array{id: string, title: string, level: int, under: string|null, in_structure: bool, people: int, free: int, posts: int, filled: int, vacant: int}
 */
final readonly class StaffRequirement
{
    /** More posts of one designation than this on one chart is a typing mistake. */
    public const int MOST = 200;

    public function __construct(
        private OrgChart $charts,
        private ChartPeople $people,
        private ChartPlacement $placement,
        private StandardStructure $structure,
    ) {}

    /**
     * The designations a chart can have, in the order of the standard structure.
     *
     * @return list<Row>
     */
    public function rows(Project $project, ?RequirementScope $scope = null): array
    {
        $scope ??= RequirementScope::whole();
        $positions = $this->structure->positions();
        $onChart = $this->charts->state($project)->people->whereNotNull('position_id');
        $listedHere = $onChart->pluck('position_id')->flip();
        $posts = $onChart->filter($scope->holds(...))->groupBy('position_id');
        $count = static fn (Builder $query): array => $query->toBase()->whereNotNull('position_id')
            ->selectRaw('position_id, COUNT(*) AS n')->groupBy('position_id')->pluck('n', 'position_id')->all();
        $all = $count($this->people->working($project->company_id));
        $onCharts = $count($this->people->chartable($this->people->working($project->company_id)));
        $inPost = $this->inPost($project->company_id);
        $parents = $positions->pluck('works_under_id')->filter()->flip();

        $rows = [];
        foreach ($this->structure->tree($positions) as $id => $level) {
            /** @var Position $position */
            $position = $positions->get($id);
            $mine = $posts->get($id) ?? new Collection;
            // What a chart shows: staff, foremen and charge hands, and what an admin switched on. A post that is there
            // always counts, in whatever package it is: the list is the same for every package of the project.
            $listed = $position->show_on_chart === true || isset($onCharts[$id]) || $listedHere->has($id);
            if (! $listed) {
                continue;
            }
            $filled = $mine->reject->isVacant()->count();
            $rows[] = [
                'id' => $position->public_id,
                'title' => $position->title,
                'level' => $level,
                'under' => $position->works_under_id === null ? null : $positions->get($position->works_under_id)?->title,
                'in_structure' => $position->works_under_id !== null || $parents->has($id),
                'people' => (int) ($all[$id] ?? 0),
                'free' => max(0, (int) ($all[$id] ?? 0) - (int) ($inPost[$id] ?? 0)),
                'posts' => $mine->count(),
                'filled' => $filled,
                'vacant' => $mine->count() - $filled,
            ];
        }

        return $rows;
    }

    /**
     * The packages the numbers can be typed for: those in use, and those that have posts.
     * None: the project is not divided, and its numbers are for the whole project.
     *
     * @return list<array{id: string, name: string, posts: int}>
     */
    public function packages(Project $project): array
    {
        $posts = $this->charts->state($project)->people->whereNotNull('position_id')->countBy(static fn (OrgChartMember $m): int => $m->package_id ?? 0);

        $packages = [];
        foreach ($this->charts->packages($project) as $package) {
            if ($package->is_active || $posts->has($package->id)) {
                $packages[] = ['id' => $package->public_id, 'name' => $package->name, 'posts' => (int) $posts->get($package->id, 0)];
            }
        }

        return $packages;
    }

    /** How many posts of the project are in no package. As in the rows, a box without a designation is not a post. */
    public function outside(Project $project): int
    {
        return $this->charts->state($project)->people->whereNotNull('position_id')->whereNull('package_id')->count();
    }

    /**
     * Makes the chart have this many posts of each designation, in the whole project or in one package.
     *
     * @param  array<int, int>  $needs  id of the designation => how many posts
     * @return array{added: int, removed: int}
     */
    public function save(Project $project, array $needs, ?RequirementScope $scope = null): array
    {
        $scope ??= RequirementScope::whole();
        if ($scope->whole && $this->packages($project) !== []) {
            throw ValidationException::withMessages(['package' => 'This project is divided into packages. Choose a package first, or No package: the numbers of the whole project are their sum.']);
        }

        return DB::transaction(function () use ($project, $needs, $scope): array {
            // One change of a chart at a time.
            Project::query()->whereKey($project->id)->lockForUpdate()->first();
            $positions = $this->structure->positions();

            $removed = $this->takeAway($project, $needs, $positions, $scope);
            $added = $this->add($project, $needs, $positions, $scope);
            $this->placement->tidy($project->id);

            return ['added' => $added, 'removed' => $removed];
        });
    }

    /**
     * A lower number: vacant posts go, those with nobody under them first. A post with a person is never taken away.
     * Whoever stood under a post that goes moves to another post of the same designation.
     *
     * @param  array<int, int>  $needs
     * @param  Collection<int, Position>  $positions
     */
    private function takeAway(Project $project, array $needs, Collection $positions, RequirementScope $scope): int
    {
        $state = $this->charts->state($project);
        $posts = $state->people->filter($scope->holds(...))->groupBy('position_id');
        $hasTeam = $state->people->pluck('reports_to_id')->filter()->flip();
        $errors = [];
        $go = new Collection;
        foreach ($needs as $id => $want) {
            $mine = $posts->get($id) ?? new Collection;
            $tooMany = $mine->count() - $want;
            if ($tooMany <= 0) {
                continue;
            }
            $vacant = $mine->filter->isVacant();
            if ($vacant->count() < $tooMany) {
                $filled = $mine->count() - $vacant->count();
                $errors[] = "{$positions->get($id)?->title}: {$filled} of its posts have a person in them. Type {$filled} or more, or take people out of their post on the chart first.";

                continue;
            }
            $go = $go->concat($vacant->sortBy(static fn (OrgChartMember $m): array => [
                $hasTeam->has($m->id) ? 1 : 0, $m->employee_id === null ? 0 : 1, -$m->id,
            ])->take($tooMany));
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['needs' => $errors]);
        }

        $gone = $go->keyBy('id');
        $load = $state->people->countBy('reports_to_id');
        foreach ($go as $post) {
            // Whoever stood under it goes to another post of the same designation, the one with the fewest
            // under it. When there is none, up to the post above: nobody drops off the chart.
            $above = $post->reports_to_id;
            while ($above !== null && $gone->has($above)) {
                $above = $gone->get($above)?->reports_to_id;
            }
            $others = $state->placed->filter(static fn (OrgChartMember $m): bool => $m->position_id === $post->position_id && ! $gone->has($m->id));
            foreach ($state->people->where('reports_to_id', $post->id)->reject(static fn (OrgChartMember $m): bool => $gone->has($m->id)) as $child) {
                $own = $state->below($child);
                // A post of the same package first.
                $next = $others->reject(static fn (OrgChartMember $m): bool => $m->id === $child->id || $own->has($m->id))
                    ->sortBy(static fn (OrgChartMember $m): array => [$m->package_id === $post->package_id ? 0 : 1, (int) $load->get($m->id, 0), $m->id])->first();
                $target = $next === null ? $above : $next->id;
                $child->update(['reports_to_id' => $target]);
                $load->put($target ?? '', (int) $load->get($target ?? '', 0) + 1);
            }
            $this->placement->remove($post);
        }

        return $go->count();
    }

    /**
     * A higher number: new vacant posts. The designations at the top come first, so
     * that the posts below find them; the posts are shared out evenly over the posts above.
     * In a package, the posts above are those of that package; when it has none, the posts
     * of the whole project (in no package), and only then those of another package.
     *
     * @param  array<int, int>  $needs
     * @param  Collection<int, Position>  $positions
     */
    private function add(Project $project, array $needs, Collection $positions, RequirementScope $scope): int
    {
        $state = $this->charts->state($project);
        /** @var array<int, list<OrgChartMember>> $onChart the posts on the chart, by designation */
        $onChart = [];
        foreach ($state->placed as $post) {
            if ($post->position_id !== null) {
                $onChart[$post->position_id][] = $post;
            }
        }
        $have = $state->people->filter($scope->holds(...))->countBy('position_id');
        $package = $scope->packageId();

        $added = 0;
        foreach (array_keys($this->structure->tree($positions)) as $id) {
            $new = ($needs[$id] ?? 0) - (int) $have->get($id, 0);
            if ($new <= 0) {
                continue;
            }
            // The nearest designation above that has a post on this chart. None: the top of the chart.
            $above = $this->postsAbove($onChart, $this->structure->above($positions, $id), $package);
            $load = [];
            foreach ($above as $post) {
                $load[$post->id] = count(array_filter($onChart[$id] ?? [], static fn (OrgChartMember $m): bool => $m->reports_to_id === $post->id));
            }
            for ($i = 0; $i < $new; $i++) {
                $under = null;
                if ($load !== []) {
                    $under = array_search(min($load), $load, true); // the first of those with the fewest
                    $load[$under]++;
                }
                $onChart[$id][] = OrgChartMember::query()->create([
                    'project_id' => $project->id, 'position_id' => $id, 'reports_to_id' => $under === false ? null : $under, 'package_id' => $package,
                ]);
                $added++;
            }
        }

        return $added;
    }

    /**
     * The posts a new post of a package can stand under: those of the nearest designation above
     * that has a post in the same package; else in no package; else in any package.
     *
     * @param  array<int, list<OrgChartMember>>  $onChart
     * @param  iterable<int>  $designations  the designations above, the nearest first
     * @return list<OrgChartMember>
     */
    private function postsAbove(array $onChart, iterable $designations, ?int $package): array
    {
        $anywhere = [];
        $outside = [];
        foreach ($designations as $upper) {
            $posts = $onChart[$upper] ?? [];
            $same = array_values(array_filter($posts, static fn (OrgChartMember $m): bool => $m->package_id === $package));
            if ($same !== []) {
                return $same;
            }
            if ($outside === []) {
                $outside = array_values(array_filter($posts, static fn (OrgChartMember $m): bool => $m->package_id === null));
            }
            if ($anywhere === []) {
                $anywhere = $posts;
            }
        }

        return $outside !== [] ? $outside : $anywhere;
    }

    /**
     * How many working people of each designation hold a post on a chart, whatever the project.
     *
     * @return array<int, int> id of the designation => people
     */
    private function inPost(int $companyId): array
    {
        return DB::table('org_chart_members as m')
            ->join('employees as e', static fn (JoinClause $join) => $join->on('e.id', '=', 'm.employee_id')->whereNull('e.deleted_at'))
            ->whereNull('m.deleted_at')->where('e.company_id', $companyId)->where('e.status', '!=', EmployeeStatus::Left->value)
            ->whereNotNull('e.position_id')
            // The same rule as OrgChartMember::isVacant().
            ->where(static fn ($holds) => $holds->where('m.is_shared', true)->orWhereColumn('e.current_project_id', 'm.project_id'))
            ->selectRaw('e.position_id AS position_id, COUNT(DISTINCT e.id) AS n')->groupBy('e.position_id')
            ->pluck('n', 'position_id')->map(static fn (mixed $n): int => (int) $n)->all();
    }
}
