<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\User;
use App\Support\Auth\EffectivePermissions;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user plus effective permissions per project. Angular uses
 * this to show or hide menus and buttons; the API re-checks every request.
 *
 * @property User $resource
 */
final class MeResource extends JsonResource
{
    public function __construct(User $user, private readonly EffectivePermissions $permissions)
    {
        parent::__construct($user);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            'id' => $user->public_id,
            'name' => $user->name,
            'email' => $user->email,
            'must_change_password' => $user->must_change_password,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
            'permissions' => [
                'all' => $this->permissions->all(),
                'company_wide' => $this->permissions->companyWide,
                'projects' => array_values(array_map(
                    fn (array $project): array => [
                        'id' => $project['public_id'],
                        'code' => $project['code'],
                        'name' => $project['name'],
                        'permissions' => $this->permissions->byProject[$project['id']] ?? [],
                    ],
                    $this->permissions->projects,
                )),
            ],
        ];
    }
}
