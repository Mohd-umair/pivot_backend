<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** On which projects a user holds one of the manpower permissions. */
final readonly class ManpowerAccess
{
    public function __construct(private PermissionResolver $permissions) {}

    public function can(User $user, string $permission, int $projectId): bool
    {
        return $this->permissions->for($user)->has($permission, $projectId);
    }

    /** @return Builder<Project> the projects where the user holds at least one of these */
    public function projects(User $user, string ...$permissions): Builder
    {
        return Project::query()->where('company_id', $user->company_id)
            ->accessible($this->permissions->for($user)->projectIdsWithAny(...$permissions));
    }

    /**
     * The ids of the projects where the user holds at least one of these; null = every project.
     *
     * @return list<int>|null
     */
    public function projectIds(User $user, string ...$permissions): ?array
    {
        return $this->permissions->for($user)->projectIdsWithAny(...$permissions);
    }

    /** The project with this public id, or null when the user does not hold the permission there. */
    public function project(User $user, ?string $publicId, string $permission): ?Project
    {
        return $publicId === null ? null : $this->projects($user, $permission)->where('public_id', $publicId)->first();
    }
}
