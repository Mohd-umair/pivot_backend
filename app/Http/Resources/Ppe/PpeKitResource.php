<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeKit;
use App\Models\PpeKitItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A standard PPE kit with its lines, for the Standard kits page.
 *
 * @property PpeKit $resource
 */
final class PpeKitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $kit = $this->resource;

        return [
            'id' => $kit->public_id,
            'name' => $kit->name,
            'sort_order' => $kit->sort_order,
            'is_active' => $kit->is_active,
            'items' => $kit->items->map(static fn (PpeKitItem $line): array => [
                'item' => HseRefs::lookup($line->item),
                'variant' => $line->variant === null ? null : [
                    'id' => $line->variant->public_id,
                    'label' => $line->variant->label(),
                ],
                'qty' => $line->qty,
            ])->values()->all(),
        ];
    }
}
