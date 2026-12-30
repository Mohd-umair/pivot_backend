<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\OrgChart;

use App\Exceptions\DomainRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\OrgChart\SectionRequest;
use App\Http\Requests\OrgChart\SetupRequest;
use App\Http\Requests\OrgChart\TowerRequest;
use App\Http\Resources\OrgChart\SectionResource;
use App\Http\Resources\OrgChart\TowerResource;
use App\Models\OrgChartSection;
use App\Models\ProjectTower;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use App\Services\OrgChart\OrgChart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Towers and sections of a project, on the projects where the user holds org-chart.towers. */
final class ChartSetupController extends Controller
{
    public function __construct(private readonly OrgChart $charts, private readonly ManpowerAccess $access) {}

    /** Both lists at once, in the order the chart shows them, with how many people each has. */
    public function index(SetupRequest $request): JsonResponse
    {
        $project = $request->project();
        $people = $this->charts->state($project)->placed->reject->isVacant();
        $inTower = $people->countBy('tower_id');
        $inSection = $people->countBy('section_id');

        return response()->json(['data' => [
            'towers' => $this->charts->towers($project)->map(static fn (ProjectTower $t): array => [
                ...(new TowerResource($t))->resolve(), 'people' => $inTower->get($t->id, 0),
            ]),
            'sections' => $this->charts->sections($project)->map(static fn (OrgChartSection $s): array => [
                ...(new SectionResource($s))->resolve(), 'people' => $inSection->get($s->id, 0),
            ]),
        ]]);
    }

    public function storeTower(TowerRequest $request): JsonResponse
    {
        return (new TowerResource(ProjectTower::query()->create($request->attributesToSave())))->response()->setStatusCode(201);
    }

    public function updateTower(TowerRequest $request, ProjectTower $tower): TowerResource
    {
        $tower->update($request->attributesToSave());

        return new TowerResource($tower);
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

    private function destroy(Request $request, ProjectTower|OrgChartSection $part, string $column): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->can($user, 'org-chart.towers.delete', $part->project_id), 403);
        [$posts, $people] = $this->charts->state($part->project)->people->where($column, $part->id)->partition->isVacant()->map->count();
        if ($people + $posts > 0) {
            $has = array_filter([
                $people > 0 ? $people.($people === 1 ? ' person' : ' people') : null,
                $posts > 0 ? $posts.($posts === 1 ? ' vacant post' : ' vacant posts') : null,
            ]);
            throw new DomainRuleViolation("{$part->name} still has ".implode(' and ', $has).'. Move them on the chart first.');
        }
        $part->delete();

        return response()->noContent();
    }
}
