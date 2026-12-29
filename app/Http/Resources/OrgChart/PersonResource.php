<?php

declare(strict_types=1);

namespace App\Http\Resources\OrgChart;

use App\Http\Resources\ProjectResource;
use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One person as a box of the chart needs them. The photo comes later (org-chart/photos).
 *
 * @mixin Employee
 */
final class PersonResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->public_id,
            'employee_no' => $this->employee_no,
            'full_name' => $this->full_name,
            'contract_type' => $this->contract_type->value,
            'position' => $this->position === null ? null : ['title' => $this->position->title],
            'status' => $this->status->value,
            'project' => $this->whenLoaded('currentProject', fn () => $this->currentProject === null ? null : new ProjectResource($this->currentProject)),
            'has_photo' => $this->getAttribute('photo_file_id') !== null,
        ];
    }
}
