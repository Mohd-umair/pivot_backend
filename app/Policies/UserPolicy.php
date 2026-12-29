<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Tenant boundary for the user admin screens: the route already requires
 * an admin.users.* permission; this makes sure the target belongs to the admin's company.
 * Users of other companies answer 404 so their existence is not revealed.
 */
final class UserPolicy
{
    public function manage(User $actor, User $target): Response
    {
        return $actor->company_id === $target->company_id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
