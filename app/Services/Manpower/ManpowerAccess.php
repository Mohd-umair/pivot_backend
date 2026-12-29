<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** On which projects a user may set up zones and supplier workers, or has a team. */
final readonly class ManpowerAccess
{
    public const string PERMISSION = 'manpower.manage';

    /** A foreman choosing their own team. */
    public const string TEAM = 'manpower.team';

    /** An engineer checking the foremen's days. */
    public const string APPROVE = 'manpower.approve';

    /** A timekeeper settling attendance problems. */
    public const string CORRECT = 'manpower.correct';

    /** Confirming the absent list. */
    public const string ABSENT = 'manpower.absent';

    /** Confirming a month, and opening it again. */
    public const string MONTH = 'manpower.month';

    /** Seeing daily attendance and the manpower report. */
    public const string VIEW = 'manpower.view';

    public function __construct(private PermissionResolver $permissions) {}

    /** @return list<int>|null null = every project */
    public function projectIds(User $user, string $permission = self::PERMISSION): ?array
    {
        return $this->permissions->for($user)->projectIdsWith($permission);
    }

    public function canManage(User $user, int $projectId): bool
    {
        return $this->permissions->for($user)->has(self::PERMISSION, $projectId);
    }

    /** @return Builder<Project> */
    public function projects(User $user, string $permission = self::PERMISSION): Builder
    {
        return Project::query()->where('company_id', $user->company_id)->accessible($this->projectIds($user, $permission));
    }

    /** The project with this public id, or null when the user may not manage it. */
    public function project(User $user, ?string $publicId, string $permission = self::PERMISSION): ?Project
    {
        return $publicId === null ? null : $this->projects($user, $permission)->where('public_id', $publicId)->first();
    }
}
