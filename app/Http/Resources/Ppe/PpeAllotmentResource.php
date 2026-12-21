<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeAllotment;
use App\Models\PpeAllotmentItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * PPE sent to a project on one day.
 *
 * @property PpeAllotment $resource
 */
final class PpeAllotmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a = $this->resource;
        $items = $a->items;

        return [
            'id' => $a->public_id,
            'project' => HseRefs::project($a->project),
            'allotted_on' => $a->allotted_on->toDateString(),
            'reference' => $a->reference,
            'remarks' => $a->remarks,
            'total_qty' => (int) $items->sum('qty'),
            'items' => $items->map(static fn (PpeAllotmentItem $line): array => [
                'item' => HseRefs::lookup($line->item),
                'variant' => $line->variant === null ? null : [
                    'id' => $line->variant->public_id,
                    'label' => $line->variant->label(),
                    'erp_item_code' => $line->variant->erp_item_code,
                ],
                'qty' => $line->qty,
            ])->values()->all(),
            'created_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
