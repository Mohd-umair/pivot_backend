<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Ppe;

use App\Http\Controllers\Controller;
use App\Http\Requests\Ppe\PpeReasonRequest;
use App\Http\Resources\Ppe\PpeReasonResource;
use App\Models\PpeReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** PPE settings: why PPE is given and whether the worker pays. Route group can:ppe.settings. */
final class PpeReasonController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return PpeReasonResource::collection(
            PpeReason::query()->orderBy('sort_order')->orderBy('name')->get()
        );
    }

    public function store(PpeReasonRequest $request): JsonResponse
    {
        $values = $request->values();
        $values['sort_order'] ??= ((int) PpeReason::withTrashed()->max('sort_order')) + 10;
        $reason = PpeReason::query()->create($values);

        return (new PpeReasonResource($reason))->response()->setStatusCode(201);
    }

    public function update(PpeReasonRequest $request, PpeReason $ppeReason): PpeReasonResource
    {
        $ppeReason->update($request->values());

        return new PpeReasonResource($ppeReason);
    }

    /** Soft delete: past issues keep their reason. */
    public function destroy(PpeReason $ppeReason): Response
    {
        $ppeReason->delete();

        return response()->noContent();
    }
}
