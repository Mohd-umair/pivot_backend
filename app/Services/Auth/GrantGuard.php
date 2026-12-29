<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionResolver;
use App\Exceptions\DomainRuleViolation;
use App\Models\User;

/**
 * Anti-escalation rule: nobody can hand out a permission they do not hold
 * company-wide themselves, whether by putting it into a role or by
 * assigning a role that contains it. Without this, anyone with
 * admin.users.assign could make themselves (or a friend) Super Admin.
 */
final readonly class GrantGuard
{
    public function __construct(private PermissionResolver $resolver) {}

    /** @param list<string> $permissions */
    public function assertCanGrant(User $actor, array $permissions): void
    {
        $held = $this->resolver->for($actor);
        $missing = array_values(array_filter(
            $permissions,
            static fn (string $permission): bool => ! $held->hasCompanyWide($permission),
        ));

        if ($missing !== []) {
            sort($missing);
            throw new DomainRuleViolation(
                'You can only grant permissions you hold company-wide yourself. Not held: '.implode(', ', $missing).'.'
            );
        }
    }
}
