<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeAllotmentListRequest;
use App\Http\Requests\Ppe\PpeAllotmentRequest;
use App\Http\Resources\Ppe\PpeAllotmentResource;
use App\Http\Resources\Ppe\PpeStockResource;
use App\Models\PpeAllotment;
use App\Models\Project;
use App\Models\User;
use App\Services\Ppe\PpeAllotmentService;
use App\Services\Ppe\PpeStock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * PPE the central store sends to projects (writing: ppe.stock.add / edit / delete) and each
 * project's stock (reading: ppe.stock.view on the project).
 */
final class PpeAllotmentController extends Controller
{
    private const array WITH = ['project', 'items.item', 'items.variant'];

    public function __construct(
        private readonly PpeAllotmentService $allotments,
        private readonly PermissionResolver $permissions,
    ) {}

    public function index(PpeAllotmentListRequest $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();
        $projectIds = $this->permissions->for($user)->projectIdsWith('ppe.stock.view');

        return PpeAllotmentResource::collection(
            PpeAllotment::query()
                ->when($projectIds !== null, fn (Builder $q) => $q->whereIn('project_id', $projectIds))
                ->when($request->project(), fn (Builder $q, Project $p) => $q->where('project_id', $p->id))
                ->with(self::WITH)
                ->orderByDesc('allotted_on')->orderByDesc('id')
                ->paginate($request->perPage())->withQueryString()
        );
    }

    /** A project's stock: allotted - given = balance, per item and colour / size. */
    public function stock(PpeAllotmentListRequest $request, PpeStock $stock): AnonymousResourceCollection
    {
        /** @var Project $project authorize() made sure it exists */
        $project = $request->project();

        return PpeStockResource::collection($stock->for($project));
    }

    public function store(PpeAllotmentRequest $request): JsonResponse
    {
        $allotment = $this->allotments->create($request->payload());

        return (new PpeAllotmentResource($allotment->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function update(PpeAllotmentRequest $request, PpeAllotment $ppeAllotment): PpeAllotmentResource
    {
        $this->allotments->update($ppeAllotment, $request->payload());

        return new PpeAllotmentResource($ppeAllotment->refresh()->load(self::WITH));
    }

    /** Soft delete: the project's stock drops by what it brought. */
    public function destroy(PpeAllotment $ppeAllotment): Response
    {
        $this->allotments->delete($ppeAllotment);

        return response()->noContent();
    }
}
