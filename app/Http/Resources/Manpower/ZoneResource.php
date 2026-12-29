<?php

declare(strict_types=1);

namespace App\Http\Resources\Manpower;

use App\Http\Resources\ProjectResource;
use App\Models\ProjectZone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProjectZone */
final class ZoneResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'project' => new ProjectResource($this->project),
            'name' => $this->name,
            'is_active' => $this->is_active,
        ];
    }
}
