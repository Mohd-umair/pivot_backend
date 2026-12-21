<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Models\PpeItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property PpeItem $resource */
final class PpeItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        return [
            'id' => $item->public_id,
            'name' => $item->name,
            'validity_days' => $item->validity_days,
            'unit' => $item->unit,
            'sort_order' => $item->sort_order,
            'is_active' => $item->is_active,
            'variants' => PpeItemVariantResource::collection($this->whenLoaded('variants')),
        ];
    }
}