<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Manpower;

use App\Http\Controllers\Controller;
use App\Http\Requests\Manpower\ZoneRequest;
use App\Http\Resources\Manpower\ZoneResource;
use App\Models\ProjectZone;
use App\Models\User;
use App\Services\Manpower\ManpowerAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Zones of the projects the user may set up (manpower.manage on the project). */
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
                ->whereIn('project_id', $this->access->projects($user)->select('id'))
                ->with('project')->get()
                ->sortBy(static fn (ProjectZone $z): string => $z->project->code.'|'.$z->name, SORT_NATURAL | SORT_FLAG_CASE)
                ->values()
        );
    }

    public function store(ZoneRequest $request): JsonResponse
    {
        $zone = ProjectZone::query()->create($request->attributesToSave());

        return (new ZoneResource($zone))->response()->setStatusCode(201);
    }

    public function update(ZoneRequest $request, ProjectZone $zone): ZoneResource
    {
        $zone->update($request->attributesToSave());

        return new ZoneResource($zone);
    }

    public function destroy(Request $request, ProjectZone $zone): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($this->access->canManage($user, $zone->project_id), 403);
        $zone->delete();

        return response()->noContent();
    }
}
