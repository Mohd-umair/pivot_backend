<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\EmployeeStatus;
use App\Models\Position;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The standard structure as a chart of designations: who normally works under
 * whom, with how many people and posts each designation has. Nothing here can
 * be changed; the lines are set on the page Standard structure.
 *
 * @phpstan-type Box array{id: string, title: string, under: string|null, people: int, posts: int, filled: int, vacant: int}
 */
final readonly class StructureChart
{
    public function __construct(private StandardStructure $structure, private ChartPeople $people) {}

    /**
     * The designations a chart can have, in the order of the structure.
     *
     * @param  list<int>|null  $projectIds  the projects whose people and posts are counted; null = all of the company
     * @return list<Box>
     */
    public function boxes(int $companyId, ?array $projectIds): array
    {
        $positions = $this->structure->positions();
        $working = $this->people->working($companyId)->toBase()->whereNotNull('position_id')
            ->when($projectIds !== null, static fn ($q) => $q->whereIn('current_project_id', $projectIds ?? []))
            ->selectRaw('position_id, COUNT(*) AS n')->groupBy('position_id')->pluck('n', 'position_id')
            ->map(static fn (mixed $n): int => (int) $n)->all();
        // The same designations as the Staff requirement page lists: what a chart shows, whatever project asks.
        $onCharts = $this->people->chartable($this->people->working($companyId))->toBase()->whereNotNull('position_id')
            ->distinct()->pluck('position_id')->flip();
        $posts = $this->posts($companyId, $projectIds);
        // The chart has the same boxes for everybody; only the numbers follow what the user may see.
        $anywhere = $projectIds === null ? $posts : $this->posts($companyId, null);

        $shown = [];
        foreach ($positions as $id => $position) {
            if ($position->show_on_chart === true || $onCharts->has($id) || isset($anywhere[$id])) {
                // The designations above stay too, so that every line is whole.
                $shown += [$id => true] + array_fill_keys($this->structure->above($positions, $id), true);
            }
        }

        $boxes = [];
        foreach (array_keys($this->structure->tree($positions)) as $id) {
            /** @var Position $position */
            $position = $positions->get($id);
            if (! isset($shown[$id])) {
                continue;
            }
            $under = $position->works_under_id === null ? null : $positions->get($position->works_under_id);
            $boxes[] = [
                'id' => $position->public_id,
                'title' => $position->title,
                'under' => $under?->public_id,
                'people' => $working[$id] ?? 0,
                'posts' => $posts[$id]['posts'] ?? 0,
                'filled' => $posts[$id]['filled'] ?? 0,
                'vacant' => ($posts[$id]['posts'] ?? 0) - ($posts[$id]['filled'] ?? 0),
            ];
        }

        return $boxes;
    }

    /**
     * The posts on the charts, by designation.
     *
     * @param  list<int>|null  $projectIds
     * @return array<int, array{posts: int, filled: int}>
     */
    private function posts(int $companyId, ?array $projectIds): array
    {
        // Somebody is in a post by the same rule as OrgChartMember::isVacant().
        $held = 'CASE WHEN e.id IS NOT NULL AND e.status != ? AND (m.is_shared = 1 OR e.current_project_id = m.project_id) THEN 1 ELSE 0 END';

        return DB::table('org_chart_members as m')
            ->join('projects as p', static fn (JoinClause $join) => $join->on('p.id', '=', 'm.project_id')->whereNull('p.deleted_at'))
            ->leftJoin('employees as e', static fn (JoinClause $join) => $join->on('e.id', '=', 'm.employee_id')->whereNull('e.deleted_at'))
            ->whereNull('m.deleted_at')->whereNotNull('m.position_id')->where('p.company_id', $companyId)
            ->when($projectIds !== null, static fn ($q) => $q->whereIn('m.project_id', $projectIds ?? []))
            ->selectRaw("m.position_id AS position_id, COUNT(*) AS posts, SUM({$held}) AS filled", [EmployeeStatus::Left->value])
            ->groupBy('m.position_id')->get()
            ->mapWithKeys(static fn (stdClass $row): array => [
                (int) $row->position_id => ['posts' => (int) $row->posts, 'filled' => (int) $row->filled],
            ])->all();
    }
}
