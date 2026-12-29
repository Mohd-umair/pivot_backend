<?php

declare(strict_types=1);

use App\Models\Role;
use App\Services\Auth\PermissionSynchronizer;
use Database\Seeders\MenuSeeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/* Runs the migration on roles as they were before it. */

const OLD_ATTENDANCE_KEYS = ['manpower.view', 'manpower.manage', 'manpower.approve', 'manpower.correct', 'manpower.absent', 'manpower.month', 'manpower.team', 'attendance.view', 'attendance.devices', 'transfers.approve'];

beforeEach(function () {
    $this->seed(MenuSeeder::class);
    $this->migration = require database_path('migrations/2026_12_29_233000_split_attendance_manpower_permissions.php');
    $this->migration->down();
    foreach (OLD_ATTENDANCE_KEYS as $old) {
        Permission::query()->create(['name' => $old, 'guard_name' => 'web', 'module' => explode('.', $old)[0]]);
    }
    $this->held = fn (Role $role): array => $role->fresh()->permissions->pluck('name')->sort()->values()->all();
    $this->menu = fn (): array => DB::table('menu_items')
        ->where(fn ($q) => $q->where('route', 'like', '/attendance/%')->orWhere('route', 'like', '/manpower/%')->orWhere('route', '/admin/punch-devices'))
        ->orderBy('route')->pluck('permission_key', 'route')->all();
});

it('gives each role the new keys of what it held', function (array $old, array $new) {
    $role = makeRole($old, 'Before');
    $this->migration->up();
    $new = array_values(array_unique($new));
    sort($new);

    expect(($this->held)($role))->toBe($new)
        ->and(DB::table('permissions')->whereIn('name', OLD_ATTENDANCE_KEYS)->exists())->toBeFalse();
})->with([
    'foreman' => [['manpower.team'], MANPOWER_TEAM],
    'engineer' => [['manpower.approve'], MANPOWER_APPROVE],
    'timekeeper' => [['manpower.correct'], MANPOWER_CORRECT],
    'project head' => [['manpower.absent', 'manpower.month'], [...MANPOWER_ABSENT, ...MANPOWER_MONTH]],
    'reads' => [['manpower.view'], MANPOWER_VIEW],
    'site setup' => [['manpower.manage'], MANPOWER_SETUP],
    'other site' => [['attendance.view'], OTHER_SITE],
    'devices' => [['attendance.devices'], PUNCH_DEVICES],
    'transfer requests' => [['transfers.approve'], TRANSFER_REQUESTS],
]);

it('uses only keys of the catalog', function () {
    $role = makeRole(OLD_ATTENDANCE_KEYS, 'All');
    $this->migration->up();
    $before = ($this->held)($role);
    app(PermissionSynchronizer::class)->sync();

    expect(($this->held)($role))->toBe($before);
});

it('gives every link the permission of its own page, and puts it all back', function () {
    $role = makeRole(['manpower.correct', 'transfers.approve'], 'Mixed');
    $before = ($this->menu)();
    expect(array_unique(array_values($before)))->each->toBeIn(OLD_ATTENDANCE_KEYS);

    $this->migration->up();
    expect(($this->menu)())->toBe([
        '/admin/punch-devices' => 'attendance.devices.view',
        '/attendance/daily' => 'attendance.daily.view',
        '/attendance/other-site' => 'attendance.other-site.view',
        '/attendance/transfers' => 'attendance.transfer-requests.view',
        '/manpower/approvals' => 'manpower.approvals.view',
        '/manpower/month' => 'manpower.month.view',
        '/manpower/problems' => 'manpower.issues.view',
        '/manpower/report' => 'manpower.report.view',
        '/manpower/supplier-workers' => 'manpower.supplier-workers.view',
        '/manpower/team' => 'manpower.team.view',
        '/manpower/timesheets' => 'manpower.timesheets.view',
        '/manpower/zones' => 'manpower.zones.view',
    ]);

    $this->migration->down();
    expect(($this->menu)())->toBe($before)->and(($this->held)($role))->toBe(['manpower.correct', 'transfers.approve']);
});
