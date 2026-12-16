<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;
use App\Contracts\Auth\PermissionResolver;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Pushes config/permissions.php into the permissions table.
 * Adds and updates always; deletes only when asked (--prune).
 */
final readonly class PermissionSynchronizer
{
    public function __construct(
        private PermissionCatalog $catalog,
        private PermissionResolver $resolver,
        private PermissionRegistrar $registrar,
    ) {}

    /**
     * @return array{created: list<string>, updated: list<string>, orphaned: list<string>, pruned: bool}
     */
    public function sync(bool $prune = false): array
    {
        $guard = $this->catalog->guard();
        $created = [];
        $updated = [];

        DB::transaction(function () use ($guard, &$created, &$updated): void {
            foreach ($this->catalog->grouped() as $group) {
                foreach ($group['permissions'] as $meta) {
                    $permission = Permission::query()->firstOrNew(['name' => $meta['key'], 'guard_name' => $guard]);
                    $permission->fill([
                        'module' => $group['module'],
                        'label' => $meta['label'],
                        'description' => $meta['description'],
                    ]);

                    if (! $permission->exists) {
                        $created[] = $meta['key'];
                    } elseif ($permission->isDirty()) {
                        $updated[] = $meta['key'];
                    }
                    $permission->save();
                }
            }
        });

        /** @var list<string> $orphaned */
        $orphaned = Permission::query()
            ->where('guard_name', $guard)
            ->whereNotIn('name', $this->catalog->keys())
            ->pluck('name')
            ->all();

        if ($prune && $orphaned !== []) {
            Permission::query()->where('guard_name', $guard)->whereIn('name', $orphaned)->delete();
        }

        // System roles (Super Admin) always hold the full catalog.
        Role::query()->where('is_system', true)->each(
            fn (Role $role) => $role->syncPermissions($this->catalog->keys())
        );

        $this->registrar->forgetCachedPermissions();
        $this->resolver->forgetAll();

        return ['created' => $created, 'updated' => $updated, 'orphaned' => $orphaned, 'pruned' => $prune];
    }
}
