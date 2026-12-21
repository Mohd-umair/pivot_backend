<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeItemRequest;
use App\Http\Resources\Ppe\PpeItemResource;
use App\Models\PpeItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** PPE settings: the item list with its variants. Route group can:ppe.settings. */
final class PpeItemController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $items = PpeItem::query()
            ->with(['variants' => fn ($q) => $q->orderBy('category')->orderBy('colour')->orderBy('size')])
            ->orderBy('sort_order')->orderBy('name')
            ->get();

        return PpeItemResource::collection($items);
    }

    public function store(PpeItemRequest $request): JsonResponse
    {
        $item = PpeItem::query()->create($request->validated());

        return (new PpeItemResource($item->load('variants')))->response()->setStatusCode(201);
    }

    public function update(PpeItemRequest $request, PpeItem $ppeItem): PpeItemResource
    {
        $ppeItem->update($request->validated());

        return new PpeItemResource($ppeItem->load('variants'));
    }

    /** Soft delete: past issues keep pointing at it (their relation uses withTrashed). */
    public function destroy(PpeItem $ppeItem): Response
    {
        $ppeItem->delete();

        return response()->noContent();
    }
}