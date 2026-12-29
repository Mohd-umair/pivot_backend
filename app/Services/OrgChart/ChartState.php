<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\OrgChartMember;
use Illuminate\Support\Collection;

/**
 * The people of one chart as they stand now.
 *
 * `people` are the rows whose person still works here. One is ON the chart when
 * every manager above them is still here too; if a manager left or moved away,
 * their team waits in "Not placed yet" until it gets a new manager.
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
