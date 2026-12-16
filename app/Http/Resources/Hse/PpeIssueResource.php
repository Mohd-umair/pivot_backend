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
            'items' => array_values($p->items->map(static fn (PpeIssueItem $line): array => [
                'item' => HseRefs::lookup($line->item),
                'qty' => $line->qty,
                'size' => $line->size,
            ])->all()),
        ];
    }
}
