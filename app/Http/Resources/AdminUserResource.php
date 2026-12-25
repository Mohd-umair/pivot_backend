<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user as the admin screens see it. Never includes the password hash,
 * internal ids, failed-attempt counters or sign-in IP addresses.
 *
 * @property User $resource
 */
final class AdminUserResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'designation' => $user->designation,
            // Null too when the admin may not see that employee (ProjectScope).
            'employee_no' => $this->whenLoaded('employee', fn (): ?string => $user->employee?->employee_no),
            'is_active' => $user->is_active,
            'is_locked' => $user->isLocked(),
            'must_change_password' => $user->must_change_password,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'created_at' => $user->created_at?->toIso8601String(),
            'is_self' => $request->user()?->is($user) ?? false,
            'assignments' => RoleAssignmentResource::collection($this->whenLoaded('roleAssignments')),
        ];
    }
}
