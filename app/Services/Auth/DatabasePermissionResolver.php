<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;
use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Support\Auth\EffectivePermissions;

/**
 * Computes permissions from current role assignments. No caching here
 * (single responsibility); CachedPermissionResolver decorates this class.
 */
final readonly class DatabasePermissionResolver implements PermissionResolver
{
    public function __construct(private PermissionCatalog $catalog) {}

    public function for(User $user): EffectivePermissions
    {
        if (! $user->is_active) {
            return EffectivePermissions::none();
        }

        $assignments = UserRoleAssignment::query()
            ->current()
            ->where('user_id', $user->id)
            ->with('role.permissions:id,name')
            ->get();

        $companyWide = [];
        $byProject = [];

        foreach ($assignments as $assignment) {
            // The role relation includes deleted roles (so history still names
            // them); a deleted role never grants anything.
            if ($assignment->role->trashed()) {
                continue;
            }

            /** @var list<string> $names */
            $names = $assignment->role->permissions->pluck('name')->all();
            $names = $this->withIncluded($names);

            if ($assignment->project_id === null) {
                $companyWide = [...$companyWide, ...$names];
            } else {
                // System-wide (admin) permissions never count at project level.
                $names = array_filter($names, fn (string $n): bool => ! $this->catalog->requiresCompanyWide($n));
                $byProject[$assignment->project_id] = [...($byProject[$assignment->project_id] ?? []), ...$names];
            }
        }

        $companyWide = array_values(array_unique($companyWide));
        $byProject = array_map(static fn (array $p): array => array_values(array_unique($p)), $byProject);

        $projects = Project::query()
            ->whereIn('id', array_keys($byProject))
            ->get(['id', 'public_id', 'code', 'name'])
            ->mapWithKeys(static fn (Project $p): array => [$p->id => [
                'id' => $p->id,
                'public_id' => $p->public_id,
                'code' => $p->code,
                'name' => $p->name,
            ]])
            ->all();

        return new EffectivePermissions($companyWide, $byProject, $projects);
    }

    /**
     * A permission brings the ones it includes (employees.contacts.edit -> employees.contacts.view).
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function withIncluded(array $names): array
    {
        $out = [];
        foreach ($names as $name) {
            foreach ($this->catalog->expand($name) as $included) {
                $out[] = $included;
            }
        }

        return $out;
    }

    public function forget(User|int $user): void {}

    public function forgetAll(): void {}
}
