<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionResolver;
use App\Models\Role;
use App\Services\Auth\PermissionReplacer;
use App\Services\Auth\PermissionSynchronizer;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

/*
| Runs the helmet QR migration on a database as it was before it: roles that
| hold qr.manage and qr.scan, and the two sidebar links.
*/

beforeEach(function () {
    $this->migration = require database_path('migrations/2026_12_29_200000_split_helmet_qr_permissions.php');
    $this->migration->down(); // back to before: the table is empty of old keys, nothing to restore
    foreach (['qr.manage', 'qr.scan'] as $old) {
        Permission::query()->create(['name' => $old, 'guard_name' => 'web', 'module' => 'hse']);
    }
    $this->manager = makeRole(['employees.list.view', 'qr.manage', 'qr.scan'], 'Manager');
    $this->scanner = makeRole(['qr.scan'], 'Scanner');
    $this->other = makeRole(['employees.list.view'], 'Other');
    $this->deleted = makeRole(['qr.manage'], 'Deleted');
    $this->deleted->delete();
    foreach (['qr.manage' => '/qr-stickers', 'qr.scan' => '/scan'] as $key => $route) {
        DB::table('menu_items')->insert(['type' => 'link', 'label' => $route, 'route' => $route, 'permission_key' => $key, 'sort_order' => 1, 'is_active' => true]);
    }
    $this->held = fn (Role $role): array => DB::table('role_has_permissions')
        ->join('permissions', 'permissions.id', '=', 'permission_id')
        ->where('role_id', $role->id)->orderBy('name')->pluck('name')->all();
    $this->links = fn (): array => DB::table('menu_items')->whereIn('route', ['/qr-stickers', '/scan'])->orderBy('route')->pluck('permission_key')->all();
});

it('gives every role the new keys of what it held, deleted roles too', function () {
    $this->migration->up();

    expect(($this->held)($this->manager))->toBe(['employees.list.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan', 'qr.tags.view'])
        ->and(($this->held)($this->scanner))->toBe(['qr.tags.scan'])
        ->and(($this->held)($this->other))->toBe(['employees.list.view'])
        ->and(($this->held)($this->deleted))->toBe(['qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.view'])
        ->and(($this->links)())->toBe(['qr.tags.view', 'qr.tags.scan'])
        ->and(DB::table('permissions')->whereIn('name', ['qr.manage', 'qr.scan'])->exists())->toBeFalse()
        ->and(DB::table('role_permission_backups')->where('role_id', $this->manager->id)->orderBy('permission')->pluck('permission')->all())
        ->toBe(['qr.manage', 'qr.scan']);
});

it('changes nobody\'s access: a scan-only role still cannot open the stickers page', function () {
    $user = activeUser();
    assignRole($user, $this->scanner);
    app(PermissionResolver::class)->for($user); // cached before the change

    $this->migration->up();
    app(PermissionSynchronizer::class)->sync();

    $now = app(PermissionResolver::class)->for($user->fresh());
    expect($now->all())->toBe(['qr.tags.scan']);
});

it('puts everything back on rollback', function () {
    $this->migration->up();
    $this->migration->down();

    expect(($this->held)($this->manager))->toBe(['employees.list.view', 'qr.manage', 'qr.scan'])
        ->and(($this->held)($this->scanner))->toBe(['qr.scan'])
        ->and(($this->held)($this->deleted))->toBe(['qr.manage'])
        ->and(($this->links)())->toBe(['qr.manage', 'qr.scan'])
        ->and(DB::table('permissions')->where('name', 'like', 'qr.tags.%')->exists())->toBeFalse();

    $this->migration->up(); // and it can run again
    expect(($this->held)($this->scanner))->toBe(['qr.tags.scan']);
});

it('does nothing on a database without the old keys', function () {
    app(PermissionReplacer::class)->replace('x', ['nope.old' => ['nope.new']], []);

    expect(DB::table('permissions')->where('name', 'nope.new')->exists())->toBeFalse();
});
