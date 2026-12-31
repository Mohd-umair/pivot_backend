<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\ZoneRequest;
use App\Http\Resources\Manpower\ZoneResource;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Work areas (zones) of the projects where the user holds manpower.zones. */
final class ZoneController extends Controller
{
    public function __construct(private readonly ManpowerAccess $access) {}

    /** Every zone at once: a project has a few, not thousands. */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return ZoneResource::collection(
            ProjectZone::query()
                ->whereIn('project_id', $this->access->projects($user, 'manpower.zones.view')->select('id'))
                ->with(['project', 'package', 'tower'])->orderByDesc('id')->get()
        );
    }

    /** The packages and towers a work area of this project can be part of (?project=). */
    public function places(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = $this->access->project($user, $request->string('project')->toString(), 'manpower.zones.view');
        abort_if($project === null, 404);
        $packages = ProjectPackage::query()->where('project_id', $project->id)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get();
        $towers = ProjectTower::query()->where('project_id', $project->id)->where('is_active', true)->with('package')->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => [
            'packages' => $packages->map(static fn (ProjectPackage $p): array => ['id' => $p->public_id, 'name' => $p->name])->all(),
            'towers' => $towers->map(static fn (ProjectTower $t): array => ['id' => $t->public_id, 'name' => $t->name, 'package' => $t->package?->public_id])->all(),
        ]]);
    }

    public function store(ZoneRequest $request): JsonResponse
    {
        $zone = ProjectZone::query()->create($request->attributesToSave());

        return (new ZoneResource($zone->load(['package', 'tower'])))->response()->setStatusCode(201);
    }

    public function update(ZoneRequest $request, ProjectZone $zone): ZoneResource
    {
        $zone->update($request->attributesToSave());

        return new ZoneResource($zone->load(['package', 'tower']));
    }

    public function destroy(Request $request, ProjectZone $zone): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->can($user, 'manpower.zones.delete', $zone->project_id), 403);
        $zone->delete();

        return response()->noContent();
    }
}
