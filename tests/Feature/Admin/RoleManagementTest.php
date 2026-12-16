<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Role;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = activeUser();
    assignRole($this->admin, makeRole(['roles.manage', 'employees.view', 'qr.scan', 'hse.edit'], 'Role Admin'));
});

it('blocks escalation: a role admin cannot add permissions they do not hold', function () {
    $role = makeRole(['employees.view'], 'Gatekeeper');
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', ['name' => 'Backdoor', 'permissions' => ['users.manage']])
        ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'users.manage'));
    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['employees.view', 'medical.view']])
        ->assertStatus(422);
    expect(Role::query()->where('name', 'Backdoor')->exists())->toBeFalse();
});

it('allows keeping permissions the editor does not hold while changing others', function () {
    $role = makeRole(['employees.view', 'medical.view'], 'Nurse');
    Sanctum::actingAs($this->admin);

    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['medical.view', 'qr.scan']])
        ->assertOk()->assertJsonPath('data.permissions', ['medical.view', 'qr.scan']);
});

it('refuses to delete a role that is still assigned', function () {
    $role = makeRole(['employees.view'], 'Viewer');
    assignRole(activeUser(), $role);
    Sanctum::actingAs($this->admin);

    $this->deleteJson("/api/v1/admin/roles/{$role->public_id}")
        ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'assigned to 1 user'));

    $unused = makeRole(['employees.view'], 'Unused');
    $this->deleteJson("/api/v1/admin/roles/{$unused->public_id}")->assertNoContent();
});

it('lets an admin create a role with permissions from the catalog', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', [
        'name' => 'Site Security',
        'colour' => '#123456',
        'permissions' => ['employees.view', 'qr.scan'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Site Security')
        ->assertJsonPath('data.permissions', ['employees.view', 'qr.scan']);

    expect(Activity::query()->where('event', 'permissions_changed')->exists())->toBeTrue();
});

it('rejects permissions that are not in the catalog', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', ['name' => 'Hacker', 'permissions' => ['everything.allowed']])
        ->assertStatus(422)->assertJsonValidationErrors('permissions.0');
});

it('forbids role management without roles.manage', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.view'], 'Viewer'));
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/roles')->assertForbidden();
});

it('forbids role management when roles.manage is held only on one project', function () {
    $user = activeUser();
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole(['roles.manage'], 'Project Admin'), $project);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/roles')->assertForbidden();
});

it('protects the system role from deletion and edits', function () {
    $system = makeRole(['employees.view'], 'Super Admin', system: true);
    Sanctum::actingAs($this->admin);

    $this->deleteJson("/api/v1/admin/roles/{$system->public_id}")->assertStatus(422);
    $this->patchJson("/api/v1/admin/roles/{$system->public_id}", ['is_active' => false])->assertStatus(422);
    expect(Role::query()->whereKey($system->id)->exists())->toBeTrue();
});

it('clones a role with the same permissions', function () {
    $source = makeRole(['employees.view', 'hse.edit'], 'HSE Admin');
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/admin/roles/{$source->public_id}/clone", ['name' => 'HSE Admin (night shift)'])
        ->assertCreated()
        ->assertJsonPath('data.permissions', ['employees.view', 'hse.edit']);
});

it('uses ULIDs, never numeric ids, in URLs', function () {
    $role = makeRole(['employees.view'], 'Some Role');
    Sanctum::actingAs($this->admin);

    $this->getJson("/api/v1/admin/roles/{$role->id}")->assertNotFound();
    $this->getJson("/api/v1/admin/roles/{$role->public_id}")->assertOk();
});
