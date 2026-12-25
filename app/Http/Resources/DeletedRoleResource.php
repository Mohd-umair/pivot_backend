<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * What an admin needs to decide whether to restore a deleted role.
 *
 * @property Role $resource
 */
final class DeletedRoleResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $role = $this->resource;

        return [
            'id' => $role->public_id,
            'name' => $role->name,
            'description' => $role->description,
            'permissions_count' => $role->permissions->count(),
            'deleted_at' => $role->deleted_at?->toIso8601String(),
        ];
    }
}
