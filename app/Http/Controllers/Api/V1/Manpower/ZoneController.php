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

/** Zones of the projects where the user holds manpower.zones. */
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
                ->with('project')->orderByDesc('id')->get()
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
        abort_unless($this->access->can($user, 'manpower.zones.delete', $zone->project_id), 403);
        $zone->delete();

        return response()->noContent();
    }
}
