<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\PpeIssue;
use App\Models\PpeIssueItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property PpeIssue $resource */
final class PpeIssueResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->public_id,
            'issue_type' => $p->issue_type->value,
            'issued_on' => $p->issued_on->toDateString(),
            'project' => HseRefs::project($p->project),
            'reason' => HseRefs::lookup($p->reason),
            // AED the worker pays; null = nothing. "50.00" -> 50.0
            'deduction_amount' => $p->deduction_amount === null ? null : (float) $p->deduction_amount,
            'remarks' => $p->remarks,
            'items' => array_values($p->items->map(static fn (PpeIssueItem $line): array => [
                'item' => HseRefs::lookup($line->item),
                'variant' => $line->variant === null ? null : [
                    'id' => $line->variant->public_id,
                    'label' => $line->variant->label(),
                    'erp_item_code' => $line->variant->erp_item_code,
                ],
                'qty' => $line->qty,
                'size' => $line->size,
                'expires_on' => $line->expires_on?->toDateString(),
                'returned_on' => $line->returned_on?->toDateString(),
            ])->all()),
        ];
    }
}
