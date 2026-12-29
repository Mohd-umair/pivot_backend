<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\Project;
use App\Services\Auth\RoleService;
use Laravel\Sanctum\Sanctum;

it('gives a role created at runtime exactly its ticked permissions', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.list.view', 'qr.tags.scan'], 'Camp Boss'));

    $permissions = app(PermissionResolver::class)->for($user);

    expect($permissions->all())->toBe(['employees.list.view', 'qr.tags.scan'])
        ->and($user->can('qr.tags.scan'))->toBeTrue()
        ->and($user->can('employees.list.edit'))->toBeFalse();
});

it('scopes permissions to the assigned project', function () {
    $user = activeUser();
    [$p1, $p2] = Project::factory()->count(2)->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole([...SAFETY_EDIT, 'employees.list.view']), $p1);

    expect($user->can('safety.inductions.edit', $p1))->toBeTrue()
        ->and($user->can('safety.inductions.edit', $p2))->toBeFalse()
        ->and($user->can('safety.inductions.edit'))->toBeTrue(); // "anywhere" (menus)
});

it('grants what a permission includes (safety.inductions.edit includes safety.inductions.view), on the same project only', function () {
    $user = activeUser();
    [$p1, $p2] = Project::factory()->count(2)->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole(['employees.list.view', ...SAFETY_EDIT]), $p1);

    expect($user->can('safety.inductions.view', $p1))->toBeTrue()
        ->and($user->can('safety.inductions.view', $p2))->toBeFalse();
});

it('stops granting access when an assignment expires', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.list.view']), null, '2020-01-01', now('Asia/Dubai')->subDay()->toDateString());

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('ignores assignments that have not started yet', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.list.view']), null, now('Asia/Dubai')->addDay()->toDateString());

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('ignores deactivated roles', function () {
    $user = activeUser();
    $role = makeRole(['employees.list.view']);
    assignRole($user, $role);
    $role->update(['is_active' => false]);

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('never grants admin permissions through a project-level assignment', function () {
    $user = activeUser();
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole([...ADMIN_ROLES, 'employees.list.view']), $project);

    expect($user->can('admin.roles.view'))->toBeFalse()
        ->and(app(PermissionResolver::class)->for($user)->all())->toBe(['employees.list.view']);
});

it('refreshes cached permissions when a role changes', function () {
    $user = activeUser();
    $role = makeRole(['employees.list.view']);
    assignRole($user, $role);
    expect(app(PermissionResolver::class)->for($user)->has('employees.list.edit'))->toBeFalse();

    app(RoleService::class)->update(superAdmin(), $role, [], ['employees.list.view', 'employees.list.edit']);

    expect(app(PermissionResolver::class)->for($user)->has('employees.list.edit'))->toBeTrue();
});

it('filters employee queries to the user\'s projects (ProjectScope)', function () {
    $company = pivotCompany();
    [$mine, $other] = Project::factory()->count(2)->create(['company_id' => $company->id]);
    Employee::factory()->count(3)->onProject($mine)->create();
    Employee::factory()->count(5)->onProject($other)->create();

    $siteUser = activeUser();
    assignRole($siteUser, makeRole(['employees.list.view'], 'Site'), $mine);
    Sanctum::actingAs($siteUser);
    expect(Employee::query()->count())->toBe(3);

    $hoUser = activeUser();
    assignRole($hoUser, makeRole(['employees.list.view'], 'HO'));
    Sanctum::actingAs($hoUser);
    expect(Employee::query()->count())->toBe(8);
});

it('shows a project-scoped user only their projects and figures on the dashboard', function () {
    $company = pivotCompany();
    [$mine, $other] = Project::factory()->count(2)->create(['company_id' => $company->id]);
    Employee::factory()->count(4)->onProject($mine)->create();
    Employee::factory()->count(6)->onProject($other)->create();

    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW), $mine);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->public_id);
    $this->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('data.active_employees', 4);
    $this->getJson('/api/v1/dashboard/summary?project='.$mine->public_id)->assertOk()->assertJsonPath('data.active_employees', 4);
    $this->getJson('/api/v1/dashboard/summary?project='.$other->public_id)->assertForbidden();
    $this->getJson('/api/v1/dashboard/summary?project=01JUNKNOWNPROJECT0000000000')->assertForbidden();
});
