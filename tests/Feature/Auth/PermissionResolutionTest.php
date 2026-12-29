<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\Project;
use App\Services\Auth\RoleService;
use Laravel\Sanctum\Sanctum;

it('gives a role created at runtime exactly its ticked permissions', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.view', 'qr.tags.scan'], 'Camp Boss'));

    $permissions = app(PermissionResolver::class)->for($user);

    expect($permissions->all())->toBe(['employees.view', 'qr.tags.scan'])
        ->and($user->can('qr.tags.scan'))->toBeTrue()
        ->and($user->can('hr.edit'))->toBeFalse();
});

it('scopes permissions to the assigned project', function () {
    $user = activeUser();
    [$p1, $p2] = Project::factory()->count(2)->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole(['hse.edit', 'employees.view']), $p1);

    expect($user->can('hse.edit', $p1))->toBeTrue()
        ->and($user->can('hse.edit', $p2))->toBeFalse()
        ->and($user->can('hse.edit'))->toBeTrue(); // "anywhere" (menus)
});

it('grants what a permission includes (hse.edit includes hse.view), on the same project only', function () {
    $user = activeUser();
    [$p1, $p2] = Project::factory()->count(2)->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole(['employees.view', 'hse.edit']), $p1);

    expect($user->can('hse.view', $p1))->toBeTrue()
        ->and($user->can('hse.view', $p2))->toBeFalse();
});

it('stops granting access when an assignment expires', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.view']), null, '2020-01-01', now('Asia/Dubai')->subDay()->toDateString());

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('ignores assignments that have not started yet', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.view']), null, now('Asia/Dubai')->addDay()->toDateString());

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('ignores deactivated roles', function () {
    $user = activeUser();
    $role = makeRole(['employees.view']);
    assignRole($user, $role);
    $role->update(['is_active' => false]);

    expect(app(PermissionResolver::class)->for($user)->all())->toBe([]);
});

it('never grants admin permissions through a project-level assignment', function () {
    $user = activeUser();
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole(['roles.manage', 'employees.view']), $project);

    expect($user->can('roles.manage'))->toBeFalse()
        ->and(app(PermissionResolver::class)->for($user)->all())->toBe(['employees.view']);
});

it('refreshes cached permissions when a role changes', function () {
    $user = activeUser();
    $role = makeRole(['employees.view']);
    assignRole($user, $role);
    expect(app(PermissionResolver::class)->for($user)->has('hr.edit'))->toBeFalse();

    app(RoleService::class)->update(superAdmin(), $role, [], ['employees.view', 'hr.edit']);

    expect(app(PermissionResolver::class)->for($user)->has('hr.edit'))->toBeTrue();
});

it('filters employee queries to the user\'s projects (ProjectScope)', function () {
    $company = pivotCompany();
    [$mine, $other] = Project::factory()->count(2)->create(['company_id' => $company->id]);
    Employee::factory()->count(3)->onProject($mine)->create();
    Employee::factory()->count(5)->onProject($other)->create();

    $siteUser = activeUser();
    assignRole($siteUser, makeRole(['employees.view'], 'Site'), $mine);
    Sanctum::actingAs($siteUser);
    expect(Employee::query()->count())->toBe(3);

    $hoUser = activeUser();
    assignRole($hoUser, makeRole(['employees.view'], 'HO'));
    Sanctum::actingAs($hoUser);
    expect(Employee::query()->count())->toBe(8);
});

it('shows a project-scoped user only their projects and figures on the dashboard', function () {
    $company = pivotCompany();
    [$mine, $other] = Project::factory()->count(2)->create(['company_id' => $company->id]);
    Employee::factory()->count(4)->onProject($mine)->create();
    Employee::factory()->count(6)->onProject($other)->create();

    $user = activeUser();
    assignRole($user, makeRole(['employees.view']), $mine);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/projects')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $mine->public_id);
    $this->getJson('/api/v1/dashboard/summary')->assertOk()->assertJsonPath('data.active_employees', 4);
    $this->getJson('/api/v1/dashboard/summary?project='.$mine->public_id)->assertOk()->assertJsonPath('data.active_employees', 4);
    $this->getJson('/api/v1/dashboard/summary?project='.$other->public_id)->assertForbidden();
    $this->getJson('/api/v1/dashboard/summary?project=01JUNKNOWNPROJECT0000000000')->assertForbidden();
});
