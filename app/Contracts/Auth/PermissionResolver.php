<?php

declare(strict_types=1);

namespace App\Contracts\Auth;

use App\Models\User;
use App\Support\Auth\EffectivePermissions;

/**
 * Answers "what may this user do, and on which projects?" from the user's
 * current (non-expired) role assignments.
 */
interface PermissionResolver
{
    public function for(User $user): EffectivePermissions;

    /** Drop one user's cached permissions (assignment granted / revoked). */
    public function forget(User|int $user): void;

    /** Drop everyone's cached permissions (a role's permissions changed). */
    public function forgetAll(): void;
}
