<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeItemVariantRequest;
use App\Http\Resources\Ppe\PpeItemVariantResource;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

/** Colours, sizes and categories of one PPE item. Each route has its own ppe.items.* permission. */
final class PpeItemVariantController extends Controller
{
    public function store(PpeItemVariantRequest $request, PpeItem $ppeItem): JsonResponse
    {
        $variant = $ppeItem->variants()->create($request->validated());

        return (new PpeItemVariantResource($variant))->response()->setStatusCode(201);
    }

    public function update(PpeItemVariantRequest $request, PpeItem $ppeItem, PpeItemVariant $variant): PpeItemVariantResource
    {
        $variant->update($request->validated());

        return new PpeItemVariantResource($variant);
    }

    public function destroy(PpeItem $ppeItem, PpeItemVariant $variant): Response
    {
        $variant->delete();

        return response()->noContent();
    }
}
