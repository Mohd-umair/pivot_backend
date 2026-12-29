<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;
use App\Contracts\Auth\PermissionResolver;
use App\Exceptions\DomainRuleViolation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Business rules for dynamic roles. Controllers stay thin and call this.
 *
 * - Permissions must exist in the catalog.
 * - A system role (Super Admin) always holds every permission and cannot be
 *   deleted, deactivated or edited, so admins can never lock themselves out.
 * - Only permissions the acting admin holds company-wide can be ADDED to a
 *   role (GrantGuard), so role editing is not a back door to escalation.
 * - A role still assigned to users cannot be deleted (deactivate it instead).
 * - A deleted role keeps its name and permissions and can be restored; restoring
 *   follows the same GrantGuard rule as creating it again would.
 * - Every change is audited and busts the permission cache.
 */
final readonly class RoleService
{
    public function __construct(
        private PermissionCatalog $catalog,
        private PermissionResolver $resolver,
        private PermissionRegistrar $registrar,
        private GrantGuard $grants,
    ) {}

    /**
     * @param  array{name: string, description?: string|null, colour?: string|null, is_active?: bool}  $data
     * @param  list<string>  $permissions
     */
    public function create(User $actor, array $data, array $permissions, ?int $companyId): Role
    {
        $this->grants->assertCanGrant($actor, $permissions);

        return DB::transaction(function () use ($data, $permissions, $companyId): Role {
            $role = new Role;
            $role->fill([...$data, 'guard_name' => $this->catalog->guard(), 'company_id' => $companyId]);
            $role->save();
            $this->syncPermissions($role, $permissions);

            return $role;
        });
    }

    /**
     * @param  array{name?: string, description?: string|null, colour?: string|null, is_active?: bool}  $data
     * @param  list<string>|null  $permissions  null = leave unchanged
     * @param  string|null  $reason  why, kept with the change in the audit log
     */
    public function update(User $actor, Role $role, array $data, ?array $permissions, ?string $reason = null): Role
    {
        $role->changeReason = $reason === null || trim($reason) === '' ? null : trim($reason);
        $this->guardSystemRole($role, 'edited');
        if ($permissions !== null) {
            /** @var list<string> $current */
            $current = $role->permissions()->pluck('name')->all();
            // What the role's permissions already include is not new to it (Add brings View).
            $has = array_merge($current, ...array_map($this->catalog->expand(...), $current));
            $this->grants->assertCanGrant($actor, array_values(array_diff($permissions, $has)));
        }

        return DB::transaction(function () use ($role, $data, $permissions): Role {
            $role->fill($data)->save();
            if ($permissions !== null) {
                $this->syncPermissions($role, $permissions);
            }
            $this->resolver->forgetAll();
            $role->changeReason = null;

            return $role;
        });
    }

    public function clone(User $actor, Role $source, string $newName): Role
    {
        /** @var list<string> $permissions */
        $permissions = $source->permissions->pluck('name')->all();

        return $this->create($actor, [
            'name' => $newName,
            'description' => $source->description,
            'colour' => $source->colour,
        ], $permissions, $source->getAttribute('company_id'));
    }

    public function delete(Role $role): void
    {
        $this->guardSystemRole($role, 'deleted');

        $assigned = $role->assignments()->distinct()->count('user_id');
        if ($assigned > 0) {
            $people = $assigned === 1 ? '1 user' : "{$assigned} users";
            throw new DomainRuleViolation("The role \"{$role->name}\" is assigned to {$people}. Remove those assignments or deactivate the role instead.");
        }

        DB::transaction(function () use ($role): void {
            activity('access')->performedOn($role)->event('deleted')
                ->withProperties(['name' => $role->name])->log('Role deleted');
            $role->delete();
        });

        $this->registrar->forgetCachedPermissions();
        $this->resolver->forgetAll();
    }

    /** Brings a deleted role back as it was: same permissions, and nobody assigned to it. */
    public function restore(User $actor, Role $role): Role
    {
        /** @var list<string> $permissions */
        $permissions = $role->permissions()->pluck('name')->all();
        $this->grants->assertCanGrant($actor, $permissions);

        DB::transaction(function () use ($role): void {
            $role->restore();
            activity('access')->performedOn($role)->event('restored')
                ->withProperties(['name' => $role->name])->log('Role restored');
        });

        $this->registrar->forgetCachedPermissions();
        $this->resolver->forgetAll();

        return $role;
    }

    /** @param list<string> $permissions */
    private function syncPermissions(Role $role, array $permissions): void
    {
        $unknown = array_diff($permissions, $this->catalog->keys());
        if ($unknown !== []) {
            throw new DomainRuleViolation('Unknown permissions: '.implode(', ', $unknown));
        }

        /** @var list<string> $before */
        $before = $role->permissions()->pluck('name')->all();
        $role->syncPermissions($permissions);

        $granted = array_values(array_diff($permissions, $before));
        $revoked = array_values(array_diff($before, $permissions));

        if ($granted !== [] || $revoked !== []) {
            activity('access')->performedOn($role)->event('permissions_changed')
                ->withProperties(['granted' => $granted, 'revoked' => $revoked])
                ->log('Role permissions changed');
        }

        $this->registrar->forgetCachedPermissions();
        $this->resolver->forgetAll();
    }

    private function guardSystemRole(Role $role, string $verb): void
    {
        if ($role->is_system) {
            throw new DomainRuleViolation("The system role \"{$role->name}\" cannot be {$verb}.");
        }
    }
}
