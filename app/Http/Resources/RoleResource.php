<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property Role $resource */
final class RoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $role = $this->resource;

        return [
            'id' => $role->public_id,
            'name' => $role->name,
            'description' => $role->description,
            'colour' => $role->colour,
            'is_system' => $role->is_system,
            'is_active' => $role->is_active,
            'permissions' => $this->whenLoaded('permissions', fn () => $role->permissions->pluck('name')->values()),
            'assignments_count' => $this->whenCounted('assignments'),
            // People, not grants: one user can hold the role on several projects.
            'users_count' => $this->whenCounted('assignments', fn (): int => $role->assignments()->distinct()->count('user_id')),
        ];
    }
}
