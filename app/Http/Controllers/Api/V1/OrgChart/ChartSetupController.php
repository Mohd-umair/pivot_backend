<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Exceptions\DomainRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrgChart\PackageRequest;
use App\Http\Requests\OrgChart\SectionRequest;
use App\Http\Requests\OrgChart\SetupRequest;
use App\Http\Requests\OrgChart\TowerRequest;
use App\Http\Resources\OrgChart\PackageResource;
use App\Http\Resources\OrgChart\SectionResource;
use App\Http\Resources\OrgChart\TowerResource;
use App\Models\OrgChartSection;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\OrgChart\OrgChart;
use App\Services\OrgChart\ProjectPackages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Packages, towers and departments of a project, on the projects where the user holds org-chart.towers. */
final class ChartSetupController extends Controller
{
    public function __construct(private readonly OrgChart $charts, private readonly ManpowerAccess $access, private readonly ProjectPackages $packages) {}

    /** The three lists at once, in the order the chart shows them, with how many people each has. */
    public function index(SetupRequest $request): JsonResponse
    {
        $project = $request->project();
        $people = $this->charts->state($project)->placed->reject->isVacant();
        $inPackage = $people->countBy('package_id');
        $inTower = $people->countBy('tower_id');
        $inSection = $people->countBy('section_id');
        $towers = $this->charts->towers($project);
        $towersIn = $towers->countBy('package_id');

        return response()->json(['data' => [
            'packages' => $this->charts->packages($project)->map(static fn (ProjectPackage $p): array => [
                ...(new PackageResource($p))->resolve(), 'towers' => $towersIn->get($p->id, 0), 'people' => $inPackage->get($p->id, 0),
            ]),
            'towers' => $towers->map(static fn (ProjectTower $t): array => [
                ...(new TowerResource($t))->resolve(), 'people' => $inTower->get($t->id, 0),
            ]),
            'sections' => $this->charts->sections($project)->map(static fn (OrgChartSection $s): array => [
                ...(new SectionResource($s))->resolve(), 'people' => $inSection->get($s->id, 0),
            ]),
        ]]);
    }

    public function storePackage(PackageRequest $request): JsonResponse
    {
        $package = ProjectPackage::query()->create($request->attributesToSave());

        return $this->withTowers($request, $package)->response()->setStatusCode(201);
    }

    public function updatePackage(PackageRequest $request, ProjectPackage $package): PackageResource
    {
        $package->update($request->attributesToSave());

        return $this->withTowers($request, $package);
    }

    public function destroyPackage(Request $request, ProjectPackage $package): Response
    {
        return $this->destroy($request, $package, 'package_id');
    }

    public function storeTower(TowerRequest $request): JsonResponse
    {
        return $this->inPackage($request, ProjectTower::query()->create($request->attributesToSave()))->response()->setStatusCode(201);
    }

    public function updateTower(TowerRequest $request, ProjectTower $tower): TowerResource
    {
        $tower->update($request->attributesToSave());

        return $this->inPackage($request, $tower);
    }

    public function destroyTower(Request $request, ProjectTower $tower): Response
    {
        return $this->destroy($request, $tower, 'tower_id');
    }

    public function storeSection(SectionRequest $request): JsonResponse
    {
        return (new SectionResource(OrgChartSection::query()->create($request->attributesToSave())))->response()->setStatusCode(201);
    }

    public function updateSection(SectionRequest $request, OrgChartSection $section): SectionResource
    {
        $section->update($request->attributesToSave());

        return new SectionResource($section);
    }

    public function destroySection(Request $request, OrgChartSection $section): Response
    {
        return $this->destroy($request, $section, 'section_id');
    }

    private function withTowers(PackageRequest $request, ProjectPackage $package): PackageResource
    {
        if (($towers = $request->towers()) !== null) {
            $this->packages->setTowers($package, $towers);
        }

        return new PackageResource($package);
    }

    private function inPackage(TowerRequest $request, ProjectTower $tower): TowerResource
    {
        if ($request->saysPackage()) {
            $this->packages->assign($tower, $request->package());
        }

        return new TowerResource($tower->loadMissing('package'));
    }

    private function destroy(Request $request, ProjectPackage|ProjectTower|OrgChartSection $part, string $column): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->can($user, 'org-chart.towers.delete', $part->project_id), 403);
        if ($part instanceof ProjectPackage && ($towers = $part->towers()->count()) > 0) {
            throw new DomainRuleViolation("{$part->name} still has {$towers} ".($towers === 1 ? 'tower' : 'towers').'. Take them out of the package first.');
        }
        [$posts, $people] = $this->charts->state($part->project)->people->where($column, $part->id)->partition->isVacant()->map->count();
        if ($people + $posts > 0) {
            $has = array_filter([
                $people > 0 ? $people.($people === 1 ? ' person' : ' people') : null,
                $posts > 0 ? $posts.($posts === 1 ? ' vacant post' : ' vacant posts') : null,
            ]);
            throw new DomainRuleViolation("{$part->name} still has ".implode(' and ', $has).'. Move them on the chart first.');
        }
        if (! $part instanceof OrgChartSection) {
            // A work area that was part of it stays, as an area of the rest of the project.
            ProjectZone::withTrashed()->where($column, $part->id)->toBase()->update([$column => null]);
        }
        $part->delete();

        return response()->noContent();
    }
}
