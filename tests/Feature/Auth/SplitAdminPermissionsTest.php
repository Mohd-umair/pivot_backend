<?php

declare(strict_types=1);

use App\Models\Role;
use App\Services\Auth\PermissionSynchronizer;
use Database\Seeders\MenuSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/* Runs the migration on roles as they were before it. */

const OLD_ADMIN_KEYS = ['users.manage', 'roles.manage', 'settings.manage', 'menu.manage', 'audit.view', 'erp.sync'];

beforeEach(function () {
    $this->seed(MenuSeeder::class);
    DB::table('menu_items')->where('route', '/projects')->update(['route' => '/admin/projects']); // where the page was then
    $this->migration = require database_path('migrations/2026_12_29_233100_split_admin_permissions.php');
    $this->migration->down();
    foreach (OLD_ADMIN_KEYS as $old) {
        Permission::query()->create(['name' => $old, 'guard_name' => 'web', 'module' => explode('.', $old)[0]]);
    }
    $this->held = fn (Role $role): array => $role->fresh()->permissions->pluck('name')->sort()->values()->all();
    $this->menu = fn (): array => DB::table('menu_items')->where('route', 'like', '/admin/%')->where('route', '!=', '/admin/punch-devices')->orderBy('route')->pluck('permission_key', 'route')->all();
});

it('gives each role the new keys of what it held', function (array $old, array $new) {
    $role = makeRole($old, 'Before');
    $this->migration->up();
    $new = array_values(array_unique($new));
    sort($new);

    expect(($this->held)($role))->toBe($new)
        ->and(DB::table('permissions')->whereIn('name', OLD_ADMIN_KEYS)->exists())->toBeFalse();
})->with([
    'users' => [['users.manage'], ADMIN_USERS],
    'roles' => [['roles.manage'], ADMIN_ROLES],
    'settings' => [['settings.manage'], ADMIN_SETTINGS],
    'menu' => [['menu.manage'], ADMIN_MENU],
    'audit' => [['audit.view'], ['admin.audit.view']],
    'erp' => [['erp.sync'], ADMIN_ERP],
]);

it('uses only keys of the catalog', function () {
    $role = makeRole(OLD_ADMIN_KEYS, 'All');
    $this->migration->up();
    $before = ($this->held)($role);
    app(PermissionSynchronizer::class)->sync();

    expect(($this->held)($role))->toBe($before);
});

it('gives every link the permission of its own page, and puts it all back', function () {
    $role = makeRole(['audit.view', 'settings.manage'], 'Mixed');
    $before = ($this->menu)();
    expect(array_unique(array_values($before)))->each->toBeIn(OLD_ADMIN_KEYS);

    $this->migration->up();
    expect(($this->menu)())->toBe([
        '/admin/audit' => 'admin.audit.view',
        '/admin/erp-sync' => 'admin.erp.view',
        '/admin/projects' => 'admin.projects.view',
        '/admin/roles' => 'admin.roles.view',
        '/admin/settings/alert-rules' => 'admin.alert-rules.view',
        '/admin/settings/document-types' => 'admin.settings.view',
        '/admin/settings/menu' => 'admin.menu.view',
        '/admin/users' => 'admin.users.view',
    ]);

    $this->migration->down();
    expect(($this->menu)())->toBe($before)->and(($this->held)($role))->toBe(['audit.view', 'settings.manage']);
});
