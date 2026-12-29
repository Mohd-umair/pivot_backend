<?php

declare(strict_types=1);

use App\Models\Role;
use App\Services\Auth\PermissionSynchronizer;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/* Runs the PPE migration on roles as they were before it. */

const OLD_PPE_KEYS = ['ppe.view', 'ppe.issue', 'ppe.allot', 'ppe.settings'];

beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_29_230000_split_ppe_permissions.php');
    $this->migration->down();
    foreach (OLD_PPE_KEYS as $old) {
        Permission::query()->create(['name' => $old, 'guard_name' => 'web', 'module' => 'ppe']);
    }
    $this->held = fn (Role $role): array => $role->fresh()->permissions->pluck('name')->sort()->values()->all();
    $this->menu = fn (): array => DB::table('menu_items')->where('route', 'like', '/ppe/%')->orderBy('route')->pluck('permission_key', 'route')->all();
});

it('gives each role the new keys of what it held', function (array $old, array $new) {
    $role = makeRole($old, 'Before');
    $this->migration->up();
    sort($new);

    expect(($this->held)($role))->toBe($new)
        ->and(DB::table('permissions')->whereIn('name', OLD_PPE_KEYS)->exists())->toBeFalse();
})->with([
    'reads' => [['ppe.view'], PPE_VIEW],
    'site storekeeper' => [['ppe.issue'], PPE_GIVE],
    'central store' => [['ppe.allot'], PPE_STORE],
    'item list' => [['ppe.settings'], PPE_SETUP],
    'the profile only' => [['safety.worker-ppe.view'], ['safety.worker-ppe.view']],
]);

it('uses only keys of the catalog', function () {
    $role = makeRole(OLD_PPE_KEYS, 'All');
    $this->migration->up();
    $before = ($this->held)($role);
    app(PermissionSynchronizer::class)->sync();

    expect(($this->held)($role))->toBe($before);
});

it('gives every PPE link the permission of its own page, and puts it all back', function () {
    $role = makeRole(['ppe.issue', 'ppe.settings'], 'Mixed');
    $before = ($this->menu)();
    expect(array_unique(array_values($before)))->each->toBeIn(OLD_PPE_KEYS);

    $this->migration->up();
    expect(($this->menu)())->toBe([
        '/ppe/allotments' => 'ppe.stock.view', '/ppe/expiring' => 'ppe.reports.view', '/ppe/issue' => 'ppe.given.add',
        '/ppe/kits' => 'ppe.kits.view', '/ppe/monthly' => 'ppe.reports.view', '/ppe/reasons' => 'ppe.reasons.view',
        '/ppe/register' => 'ppe.given.view', '/ppe/settings' => 'ppe.items.view', '/ppe/subcontractors' => 'ppe.subcontractors.view',
    ]);

    $this->migration->down();
    expect(($this->menu)())->toBe($before)->and(($this->held)($role))->toBe(['ppe.issue', 'ppe.settings']);
});
