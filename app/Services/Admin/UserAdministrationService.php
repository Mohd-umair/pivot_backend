<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Auth\GrantGuard;
use App\Services\Auth\TemporaryPasswordGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Business rules for the user admin screens. Controllers stay thin and call this.
 *
 * - Nobody changes their own status, password (here) or role assignments, so
 *   an admin can neither lock themselves out nor promote themselves.
 * - At least one active Super Admin always remains.
 * - Roles can only be granted by someone who holds all of the role's
 *   permissions company-wide (GrantGuard).
 * - The system role is company-wide only; roles granted must be active.
 * - A password reset or deactivation ends the user's API tokens and sessions.
 * - Every change is audited (activity log, "access" channel); permission
 *   caches are busted by the model hooks in DomainServiceProvider.
 */
final readonly class UserAdministrationService
{
    public function __construct(
        private GrantGuard $grants,
        private TemporaryPasswordGenerator $passwords,
    ) {}

    /**
     * @param  array{name: string, email: string, designation?: string|null}  $data
     * @return array{user: User, temporary_password: string}
     */
    public function create(User $actor, array $data, ?Employee $employee = null): array
    {
        $password = $this->passwords->generate();

        $user = new User;
        $user->fill([
            'company_id' => $actor->company_id,
            'name' => $data['name'],
            'email' => Str::lower($data['email']),
            'designation' => $data['designation'] ?? null,
            'employee_id' => $employee?->id,
            'password' => $password,
        ]);
        $user->forceFill(['must_change_password' => true])->save();

        return ['user' => $user, 'temporary_password' => $password];
    }

    /** The employee with exactly this ID, among those the admin may see (ProjectScope). */
    public function findEmployee(User $actor, string $employeeNo): ?Employee
    {
        return Employee::query()
            ->where('company_id', $actor->company_id)
            ->where('employee_no', trim($employeeNo))
            ->first();
    }

    /** Why this employee cannot get a user account, or null when they can. */
    public function employeeProblem(?Employee $employee): ?string
    {
        if ($employee === null) {
            return 'No employee has this ID. Check the number, or leave it empty.';
        }
        $user = User::query()->where('employee_id', $employee->id)->first();

        return $user === null ? null : "This employee already has a user account ({$user->email}).";
    }

    /** @param array{name?: string, email?: string, designation?: string|null} $data */
    public function update(User $user, array $data): User
    {
        if (isset($data['email'])) {
            $data['email'] = Str::lower($data['email']);
        }
        $user->fill($data)->save();

        return $user;
    }

    public function setActive(User $actor, User $user, bool $active): User
    {
        $this->guardNotSelf($actor, $user, 'change your own status');

        if ($active === $user->is_active) {
            return $user;
        }

        if (! $active && $this->isSuperAdmin($user)) {
            $this->assertAnotherSuperAdminRemains(excludeUser: $user);
        }

        DB::transaction(function () use ($user, $active): void {
            $user->forceFill(['is_active' => $active])->save();
            if (! $active) {
                $this->endSessions($user);
            }
        });

        return $user;
    }

    /** @return string the new one-time password, shown to the admin once */
    public function resetPassword(User $actor, User $user): string
    {
        $this->guardNotSelf($actor, $user, 'reset your own password here (use Change password)');

        $password = $this->passwords->generate();

        DB::transaction(function () use ($user, $password): void {
            $user->forceFill([
                'password' => $password,
                'must_change_password' => true,
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();
            $this->endSessions($user);

            activity('access')->performedOn($user)->event('password_reset')->log('Password reset by an administrator');
        });

        return $password;
    }

    public function unlock(User $user): User
    {
        $user->forceFill(['failed_login_attempts' => 0, 'locked_until' => null])->save();
        activity('access')->performedOn($user)->event('unlocked')->log('Sign-in lock cleared');

        return $user;
    }

    public function grant(
        User $actor,
        User $user,
        Role $role,
        ?Project $project,
        ?string $validFrom,
        ?string $validTo,
    ): UserRoleAssignment {
        $this->guardNotSelf($actor, $user, 'change your own roles');

        if (! $role->is_active) {
            throw new DomainRuleViolation("The role \"{$role->name}\" is inactive and cannot be assigned.");
        }
        if ($role->is_system && $project !== null) {
            throw new DomainRuleViolation("The role \"{$role->name}\" can only be granted on all projects.");
        }
        if ($project !== null && $project->company_id !== $user->company_id) {
            throw new DomainRuleViolation('The project does not belong to this user\'s company.');
        }
        $this->assertDates($validFrom, $validTo);
        $this->grants->assertCanGrant($actor, $this->permissionsOf($role));

        $duplicate = $user->roleAssignments()
            ->where('role_id', $role->id)
            ->where('project_id', $project?->id)
            ->where(fn (Builder $q) => $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $this->today()))
            ->exists();
        if ($duplicate) {
            throw new DomainRuleViolation('The user already holds this role on this scope. Edit the existing assignment instead.');
        }

        $assignment = new UserRoleAssignment;
        $assignment->fill([
            'user_id' => $user->id,
            'role_id' => $role->id,
            'project_id' => $project?->id,
            'valid_from' => $validFrom,
            'valid_to' => $validTo,
            'granted_by' => $actor->id,
        ])->save();

        return $assignment;
    }

    /** @param User $user the assignment's owner (route-bound, already scoped) */
    public function changeDates(User $actor, User $user, UserRoleAssignment $assignment, ?string $validFrom, ?string $validTo): UserRoleAssignment
    {
        $this->guardNotSelf($actor, $user, 'change your own roles');
        $this->assertDates($validFrom, $validTo);
        // Extending an assignment is a new grant in effect.
        $this->grants->assertCanGrant($actor, $this->permissionsOf($assignment->role));

        if ($assignment->grantsSuperAdmin()) {
            $today = $this->today();
            $stillCurrent = ($validFrom === null || $validFrom <= $today) && ($validTo === null || $validTo >= $today);
            if (! $stillCurrent) {
                $this->assertAnotherSuperAdminRemains(excludeAssignment: $assignment);
            }
        }

        $assignment->fill(['valid_from' => $validFrom, 'valid_to' => $validTo])->save();

        return $assignment;
    }

    /** @param User $user the assignment's owner (route-bound, already scoped) */
    public function revoke(User $actor, User $user, UserRoleAssignment $assignment): void
    {
        $this->guardNotSelf($actor, $user, 'change your own roles');

        if ($assignment->grantsSuperAdmin()) {
            $this->assertAnotherSuperAdminRemains(excludeAssignment: $assignment);
        }

        $assignment->delete();
    }

    public function isSuperAdmin(User $user): bool
    {
        return $this->superAdmins()->whereKey($user->id)->exists();
    }

    private function assertAnotherSuperAdminRemains(?User $excludeUser = null, ?UserRoleAssignment $excludeAssignment = null): void
    {
        $remaining = $this->superAdmins($excludeAssignment)
            ->when($excludeUser !== null, fn (Builder $q) => $q->whereKeyNot($excludeUser?->id))
            ->exists();

        if (! $remaining) {
            throw new DomainRuleViolation('At least one active Super Admin must remain.');
        }
    }

    /** @return Builder<User> active users holding the system role company-wide today */
    private function superAdmins(?UserRoleAssignment $ignoring = null): Builder
    {
        return User::query()
            ->where('is_active', true)
            ->whereHas('roleAssignments', function (Builder $q) use ($ignoring): void {
                /** @var Builder<UserRoleAssignment> $q */
                $q->current()
                    ->whereNull('project_id')
                    ->whereHas('role', fn (Builder $r) => $r->where('is_system', true))
                    ->when($ignoring !== null, fn (Builder $q2) => $q2->whereKeyNot($ignoring?->id));
            });
    }

    private function guardNotSelf(User $actor, User $user, string $action): void
    {
        if ($actor->is($user)) {
            throw new DomainRuleViolation("You cannot {$action}. Ask another administrator.");
        }
    }

    private function assertDates(?string $validFrom, ?string $validTo): void
    {
        if ($validFrom !== null && $validTo !== null && $validTo < $validFrom) {
            throw new DomainRuleViolation('The end date must be on or after the start date.');
        }
    }

    /** @return list<string> */
    private function permissionsOf(Role $role): array
    {
        /** @var list<string> $names */
        $names = $role->permissions()->pluck('name')->values()->all();

        return $names;
    }

    /** Ends API tokens and (database driver) server-side sessions; the active middleware covers the rest. */
    private function endSessions(User $user): void
    {
        $user->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
        }
    }

    private function today(): string
    {
        return CarbonImmutable::now((string) config('induction.timezone'))->toDateString();
    }
}
