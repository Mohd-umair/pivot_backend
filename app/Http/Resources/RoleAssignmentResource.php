<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\UserRoleAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Expects `role` and `project` to be loaded.
 *
 * @property UserRoleAssignment $resource
 */
final class RoleAssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->public_id,
            'role' => [
                'id' => $a->role->public_id,
                'name' => $a->role->name,
                'colour' => $a->role->colour,
                'is_system' => $a->role->is_system,
                'is_active' => $a->role->is_active,
            ],
            // null = all projects (company-wide)
            'project' => $a->project === null ? null : [
                'id' => $a->project->public_id,
                'code' => $a->project->code,
                'name' => $a->project->name,
            ],
            'valid_from' => $a->valid_from?->toDateString(),
            'valid_to' => $a->valid_to?->toDateString(),
            'is_current' => $a->isCurrent(),
            'granted_at' => $a->created_at?->toIso8601String(),
        ];
    }
}
