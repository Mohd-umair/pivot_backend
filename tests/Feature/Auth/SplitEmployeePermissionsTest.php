<?php

declare(strict_types=1);

use App\Models\Role;
use App\Services\Auth\PermissionSynchronizer;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/* Runs the employees / safety / medical migration on roles as they were before it. */

const OLD_KEYS = ['employees.view', 'hr.edit', 'sensitive.view', 'import.run', 'hse.view', 'hse.edit', 'medical.view', 'medical.edit', 'medical.summary', 'reports.export'];

beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_29_210000_split_employee_safety_medical_permissions.php');
    $this->migration->down();
    foreach (OLD_KEYS as $old) {
        Permission::query()->create(['name' => $old, 'guard_name' => 'web', 'module' => 'old']);
    }
    $this->links = ['/dashboard' => null, '/employees' => 'employees.view', '/inductions' => 'hse.view', '/certificates' => 'hse.view', '/incidents' => 'hse.view', '/medical' => 'medical.view'];
    foreach ($this->links as $route => $key) {
        DB::table('menu_items')->insert(['type' => 'link', 'label' => $route, 'route' => $route, 'permission_key' => $key, 'sort_order' => 1, 'is_active' => true]);
    }
    $this->held = fn (Role $role): array => $role->fresh()->permissions->pluck('name')->sort()->values()->all();
    $this->menu = fn (): array => DB::table('menu_items')->whereIn('route', array_keys($this->links))->orderBy('id')->pluck('permission_key', 'route')->all();
});

it('gives each role the new keys of what it held', function () {
    $nurse = makeRole(['employees.view', 'medical.view', 'medical.edit', 'ppe.given.view'], 'Nurse');
    $safety = makeRole(['hse.view'], 'Safety');
    $this->migration->up();

    $sorted = function (array $keys): array {
        sort($keys);

        return $keys;
    };
    expect(($this->held)($nurse))->toBe($sorted([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT, 'ppe.given.view']))
        ->and(($this->held)($safety))->toBe($sorted(SAFETY_VIEW)); // no PPE page
    expect(DB::table('permissions')->whereIn('name', OLD_KEYS)->exists())->toBeFalse();
});

it('uses only keys of the catalog', function () {
    $role = makeRole(OLD_KEYS, 'All');
    $this->migration->up();
    $before = ($this->held)($role);
    app(PermissionSynchronizer::class)->sync();

    expect(($this->held)($role))->toBe($before);
});

it('gives every menu link the permission of its own page, and puts it all back', function () {
    $role = makeRole(['hse.view', 'hr.edit'], 'Mixed');
    $this->migration->up();
    expect(($this->menu)())->toBe([
        '/dashboard' => 'dashboard.overview.view', '/employees' => 'employees.list.view', '/inductions' => 'safety.inductions.view',
        '/certificates' => 'safety.certificates.view', '/incidents' => 'safety.incidents.view', '/medical' => 'medical.screenings.view',
    ]);

    $this->migration->down();
    expect(($this->menu)())->toBe($this->links)->and(($this->held)($role))->toBe(['hr.edit', 'hse.view']);
});
