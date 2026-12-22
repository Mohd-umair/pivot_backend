<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeKitRequest;
use App\Http\Resources\Ppe\PpeKitResource;
use App\Models\PpeKit;
use App\Services\Ppe\PpeKitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** PPE settings: standard kits that fill the Issue PPE form. Route group can:ppe.settings. */
final class PpeKitController extends Controller
{
    private const array WITH = ['items.item', 'items.variant'];

    public function __construct(private readonly PpeKitService $kits) {}

    public function index(): AnonymousResourceCollection
    {
        return PpeKitResource::collection(
            PpeKit::query()->with(self::WITH)->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function store(PpeKitRequest $request): JsonResponse
    {
        $kit = $this->kits->create($request->payload());

        return (new PpeKitResource($kit->load(self::WITH)))->response()->setStatusCode(201);
    }

    public function update(PpeKitRequest $request, PpeKit $ppeKit): PpeKitResource
    {
        $this->kits->update($ppeKit, $request->payload());

        return new PpeKitResource($ppeKit->refresh()->load(self::WITH));
    }

    /** Soft delete: PPE already given is not linked to the kit, so nothing else changes. */
    public function destroy(PpeKit $ppeKit): Response
    {
        $ppeKit->delete();

        return response()->noContent();
    }
}
