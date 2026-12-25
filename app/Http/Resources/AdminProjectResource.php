<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Project;
use App\Support\ProjectGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of Admin > Projects; needs employees_count loaded.
 *
 * @property Project $resource
 */
final class AdminProjectResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->public_id,
            'code' => $this->resource->code,
            'name' => $this->resource->name,
            'status' => $this->resource->status->value,
            'is_head_office' => $this->resource->is_head_office,
            'group' => ProjectGroup::of($this->resource),
            'client' => $this->resource->client,
            'location_city' => $this->resource->location_city,
            'start_date' => $this->resource->start_date?->toDateString(),
            'end_date' => $this->resource->end_date?->toDateString(),
            'employees_count' => (int) $this->resource->getAttribute('employees_count'),
        ];
    }
}
