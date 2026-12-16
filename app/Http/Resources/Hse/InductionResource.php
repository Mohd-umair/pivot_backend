<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\Induction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Induction $resource */
final class InductionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $i = $this->resource;

        return [
            'id' => $i->public_id,
            'induction_type' => $i->induction_type->value,
            'conducted_on' => $i->conducted_on->toDateString(),
            'conducted_by' => $i->conducted_by,
            'next_refresher_due' => $i->next_refresher_due?->toDateString(),
            'project' => HseRefs::project($i->project),
            'created_at' => $i->created_at?->toIso8601String(),
        ];
    }
}
