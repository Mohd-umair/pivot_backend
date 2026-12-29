<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionResolver;
use App\Services\Menu\MenuService;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Moves the roles and the sidebar from old permission keys to new ones, for a
 * migration that splits or renames permissions. Every role (deleted ones too,
 * they can be restored) that held an old key gets all its new keys, so nobody
 * gains or loses anything. What each role held is kept in
 * role_permission_backups, and restore() puts it back.
 *
 * On a new database there are no old keys and nothing happens.
 */
final readonly class PermissionReplacer
{
    private const string BACKUPS = 'role_permission_backups';

    public function __construct(
        private PermissionResolver $resolver,
        private PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  string  $batch  names this change in the backup table, e.g. the module
     * @param  array<string, list<string>>  $map  old key => the new keys that replace it
     * @param  array<string, string>  $menu  old key => the new key a menu link needs
     * @param  list<array{0: string, 1: string|null, 2: string}>  $links  [route, old key, new key] for links that
     *                                                                    need another key than $menu gives them
     */
    public function replace(string $batch, array $map, array $menu, array $links = []): void
    {
        DB::transaction(function () use ($batch, $map, $menu, $links): void {
            foreach ($map as $old => $new) {
                $permission = DB::table('permissions')->where('name', $old)->first(['id', 'guard_name']);
                if ($permission === null) {
                    continue;
                }

                $roleIds = DB::table('role_has_permissions')->where('permission_id', $permission->id)->pluck('role_id')->all();
                DB::table(self::BACKUPS)->insert(array_map(static fn (int $id): array => [
                    'batch' => $batch, 'role_id' => $id, 'permission' => $old, 'created_at' => now(),
                ], $roleIds));

                foreach ($new as $key) {
                    $this->grant($key, $permission->guard_name, $roleIds);
                }
                DB::table('permissions')->where('id', $permission->id)->delete(); // its grants go with it
            }

            foreach ($links as [$route, $old, $new]) {
                DB::table('menu_items')->where('route', $route)->where('permission_key', $old)->update(['permission_key' => $new]);
            }
            foreach ($menu as $old => $new) {
                DB::table('menu_items')->where('permission_key', $old)->update(['permission_key' => $new]);
            }
        });
        $this->forget();
    }

    /**
     * Undoes replace(): roles hold what the backup says. A role that got the
     * new keys only afterwards loses them, because no old key can be derived.
     *
     * @param  array<string, list<string>>  $map
     * @param  array<string, string>  $menu
     * @param  list<array{0: string, 1: string|null, 2: string}>  $links
     */
    public function restore(string $batch, array $map, array $menu, array $links = [], string $guard = 'web'): void
    {
        DB::transaction(function () use ($batch, $map, $menu, $links, $guard): void {
            DB::table('permissions')->whereIn('name', array_merge(...array_values($map)))->delete();

            foreach (array_keys($map) as $old) {
                $roleIds = DB::table(self::BACKUPS)
                    ->join('roles', 'roles.id', '=', self::BACKUPS.'.role_id') // the role may be gone for good
                    ->where('batch', $batch)->where('permission', $old)->pluck('role_id')->all();
                if ($roleIds !== []) {
                    $this->grant($old, $guard, $roleIds);
                }
            }
            foreach ($links as [$route, $old, $new]) {
                DB::table('menu_items')->where('route', $route)->where('permission_key', $new)->update(['permission_key' => $old]);
            }
            foreach ($menu as $old => $new) {
                DB::table('menu_items')->where('permission_key', $new)->update(['permission_key' => $old]);
            }
            DB::table(self::BACKUPS)->where('batch', $batch)->delete();
        });
        $this->forget();
    }

    /** @param array<array-key, mixed> $roleIds */
    private function grant(string $key, string $guard, array $roleIds): void
    {
        // Label and description come with `permissions:sync`, which runs on every deploy.
        DB::table('permissions')->insertOrIgnore([
            'name' => $key, 'guard_name' => $guard, 'module' => explode('.', $key)[0],
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('permissions')->where('name', $key)->where('guard_name', $guard)->value('id');

        DB::table('role_has_permissions')->insertOrIgnore(
            array_map(static fn (mixed $roleId): array => ['permission_id' => $id, 'role_id' => $roleId], array_values($roleIds)),
        );
    }

    private function forget(): void
    {
        $this->registrar->forgetCachedPermissions();
        $this->resolver->forgetAll();
        MenuService::clearCache();
    }
}
