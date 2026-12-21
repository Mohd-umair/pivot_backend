<?php

declare(strict_types=1);

namespace App\Http\Resources\Ppe;

use App\Http\Resources\Hse\HseRefs;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One item (and colour / size) of a project's stock.
 *
 * @property array{item: PpeItem, variant: PpeItemVariant|null, allotted: int, given: int, balance: int} $resource
 */
final class PpeStockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        ['item' => $item, 'variant' => $variant] = $this->resource;

        return [
            'item' => [...(array) HseRefs::lookup($item), 'unit' => $item->unit],
            'variant' => $variant === null ? null : [
                'id' => $variant->public_id,
                'label' => $variant->label(),
                'erp_item_code' => $variant->erp_item_code,
            ],
            'allotted' => $this->resource['allotted'],
            'given' => $this->resource['given'],
            'balance' => $this->resource['balance'],
        ];
    }
}
