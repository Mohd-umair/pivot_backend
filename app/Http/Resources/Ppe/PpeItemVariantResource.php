<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Models\PpeItemVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property PpeItemVariant $resource */
final class PpeItemVariantResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'id' => $v->public_id,
            'colour' => $v->colour,
            'size' => $v->size,
            'category' => $v->category?->value,
            'label' => $v->label(),
            'erp_item_code' => $v->erp_item_code,
            'is_active' => $v->is_active,
        ];
    }
}