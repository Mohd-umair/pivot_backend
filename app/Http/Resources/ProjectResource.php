<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Project;
use App\Support\ProjectGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Project $resource */
final class ProjectResource extends JsonResource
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
        ];
    }
}
