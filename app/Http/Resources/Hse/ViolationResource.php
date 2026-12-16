<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\HseViolation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property HseViolation $resource */
final class ViolationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $v = $this->resource;

        return [
            'id' => $v->public_id,
            'violation_type' => HseRefs::lookup($v->violationType),
            'occurred_on' => $v->occurred_on->toDateString(),
            'warning_level' => $v->warning_level->value,
            'description' => $v->description,
            'action_taken' => $v->action_taken,
            'reported_by' => $v->reported_by,
            'project' => HseRefs::project($v->project),
        ];
    }
}
