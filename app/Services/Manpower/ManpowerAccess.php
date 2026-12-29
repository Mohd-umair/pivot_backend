<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** On which projects a user may set up zones and supplier workers. */
final readonly class ManpowerAccess
{
    public const string PERMISSION = 'manpower.manage';

    public function __construct(private PermissionResolver $permissions) {}

    /** @return list<int>|null null = every project */
    public function projectIds(User $user): ?array
    {
        return $this->permissions->for($user)->projectIdsWith(self::PERMISSION);
    }

    public function canManage(User $user, int $projectId): bool
    {
        return $this->permissions->for($user)->has(self::PERMISSION, $projectId);
    }

    /** @return Builder<Project> */
    public function projects(User $user): Builder
    {
        return Project::query()->where('company_id', $user->company_id)->accessible($this->projectIds($user));
    }

    /** The project with this public id, or null when the user may not manage it. */
    public function project(User $user, ?string $publicId): ?Project
    {
        return $publicId === null ? null : $this->projects($user)->where('public_id', $publicId)->first();
    }
}
