<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Models\PpeReason;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property PpeReason $resource */
final class PpeReasonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reason = $this->resource;

        return [
            'id' => $reason->public_id,
            'name' => $reason->name,
            'deducts' => $reason->deducts,
            // string "50.00" -> 50.0; null = typed when giving the PPE
            'deduction_amount' => $reason->deduction_amount === null ? null : (float) $reason->deduction_amount,
            'sort_order' => $reason->sort_order,
            'is_active' => $reason->is_active,
        ];
    }
}
