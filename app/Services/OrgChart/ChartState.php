<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\OrgChartMember;
use Illuminate\Support\Collection;

/**
 * The boxes of one chart as they stand now.
 *
 * `people` are all the posts, filled or vacant. One is ON the chart when every
 * post above it is still there too; if the post above was removed, it waits
 * with its team in "Not placed yet" until it gets a new manager.
 */
final readonly class ChartState
{
    /** @var Collection<int, OrgChartMember> by id: the people on the chart */
    public Collection $placed;

    /** @param Collection<int, OrgChartMember> $people by id */
    public function __construct(public Collection $people)
    {
        $this->placed = $people->filter(fn (OrgChartMember $m): bool => $this->reachesTop($m));
    }

    public function isPlaced(OrgChartMember $member): bool
    {
        return $this->placed->has($member->id);
    }

    /**
     * Ids of the employees in a post here. Never a null: `whereNotIn` with a null finds nobody.
     *
     * @return Collection<int, int>
     */
    public function employeeIds(): Collection
    {
        return $this->people->reject->isVacant()->pluck('employee_id')->values();
    }

    /**
     * Who this one leads a team together with: both on the chart, under the same person.
     * The other one is the main one of the group and leads with nobody else.
     */
    public function leader(OrgChartMember $member): ?OrgChartMember
    {
        $main = $member->leads_with_id === null ? null : $this->placed->get($member->leads_with_id);

        return $main !== null && $main->id !== $member->id && $main->leads_with_id === null
            && $main->reports_to_id === $member->reports_to_id && $this->isPlaced($member) ? $main : null;
    }

    /** The second person of the dashed line, while they are on the chart. */
    public function coordinator(OrgChartMember $member): ?OrgChartMember
    {
        return $member->coordinates_with_id === null || $member->coordinates_with_id === $member->id
            ? null : $this->placed->get($member->coordinates_with_id);
    }

    /**
     * The people whose own manager is gone; the rest of a waiting team comes back with them.
     *
     * @return Collection<int, OrgChartMember>
     */
    public function waiting(): Collection
    {
        return $this->people->filter(fn (OrgChartMember $m): bool => $m->reports_to_id !== null && ! $this->people->has($m->reports_to_id));
    }

    /**
     * Everybody under this person, however deep.
     *
     * @return Collection<int, OrgChartMember>
     */
    public function below(OrgChartMember $member): Collection
    {
        $children = $this->people->groupBy('reports_to_id');
        $found = [];
        $todo = [$member->id];
        while ($todo !== []) {
            foreach ($children->get((string) array_pop($todo), []) as $child) {
                if ($child->id !== $member->id && ! isset($found[$child->id])) {
                    $found[$child->id] = $child;
                    $todo[] = $child->id;
                }
            }
        }

        return new Collection($found);
    }

    private function reachesTop(OrgChartMember $member): bool
    {
        $seen = [];
        while ($member->reports_to_id !== null) {
            $seen[$member->id] = true;
            $member = $this->people->get($member->reports_to_id);
            if ($member === null || isset($seen[$member->id])) {
                return false;
            }
        }

        return true;
    }
}
