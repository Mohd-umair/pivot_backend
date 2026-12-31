<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Models\OrgChartMember;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\ProjectZone;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which tower is part of which package. A post or a work area in a tower is in the
 * package of that tower, so when the tower moves, they move with it.
 */
final readonly class ProjectPackages
{
    /** The tower goes into the package, or out of every package (null). */
    public function assign(ProjectTower $tower, ?ProjectPackage $package): void
    {
        if ($tower->package_id === $package?->id) {
            return;
        }
        DB::transaction(static function () use ($tower, $package): void {
            $tower->update(['package_id' => $package?->id]);
            // Follows the tower, so it is not a change of the post itself: no log line for each post.
            // A post that was taken off the chart too: it comes back in the right package.
            OrgChartMember::withTrashed()->where('tower_id', $tower->id)->toBase()->update(['package_id' => $package?->id]);
            ProjectZone::withTrashed()->where('tower_id', $tower->id)->toBase()->update(['package_id' => $package?->id]);
        });
        $tower->setRelation('package', $package);
    }

    /**
     * The towers of the package are exactly these: one that is left out goes out of it.
     *
     * @param  Collection<int, ProjectTower>  $towers
     */
    public function setTowers(ProjectPackage $package, Collection $towers): void
    {
        DB::transaction(function () use ($package, $towers): void {
            ProjectTower::query()->where('package_id', $package->id)->whereNotIn('id', $towers->pluck('id'))->get()
                ->each(fn (ProjectTower $tower) => $this->assign($tower, null));
            $towers->each(fn (ProjectTower $tower) => $this->assign($tower, $package));
        });
    }
}
