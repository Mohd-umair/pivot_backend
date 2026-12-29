<?php

declare(strict_types=1);

use App\Models\Project;
use App\Models\Role;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = activeUser();
    assignRole($this->admin, makeRole([...ADMIN_ROLES, 'employees.list.view', 'qr.tags.scan', 'safety.inductions.edit'], 'Role Admin'));
});

it('blocks escalation: a role admin cannot add permissions they do not hold', function () {
    $role = makeRole(['employees.list.view'], 'Gatekeeper');
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', ['name' => 'Backdoor', 'permissions' => ['admin.users.view']])
        ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'admin.users.view'));
    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['employees.list.view', 'medical.screenings.view']])
        ->assertStatus(422);
    expect(Role::query()->where('name', 'Backdoor')->exists())->toBeFalse();
});

it('allows keeping permissions the editor does not hold while changing others', function () {
    $role = makeRole(['employees.list.view', 'medical.screenings.view'], 'Nurse');
    Sanctum::actingAs($this->admin);

    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['medical.screenings.view', 'qr.tags.scan']])
        ->assertOk()->assertJsonPath('data.permissions', ['medical.screenings.view', 'qr.tags.scan']);
});

it('accepts what a kept permission already includes, but nothing beyond it', function () {
    // The editor shows View ticked with Add and sends both; the role had it all along.
    $role = makeRole(['employees.list.view', 'qr.tags.add'], 'Tag Clerk');
    Sanctum::actingAs($this->admin);

    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['employees.list.view', 'qr.tags.add', 'qr.tags.view']])
        ->assertOk();
    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", ['permissions' => ['employees.list.view', 'qr.tags.add', 'qr.tags.delete']])
        ->assertStatus(422);
});

it('refuses to delete a role that is still assigned', function () {
    $role = makeRole(['employees.list.view'], 'Viewer');
    assignRole(activeUser(), $role);
    Sanctum::actingAs($this->admin);

    $this->deleteJson("/api/v1/admin/roles/{$role->public_id}")
        ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'assigned to 1 user'));

    $unused = makeRole(['employees.list.view'], 'Unused');
    $this->deleteJson("/api/v1/admin/roles/{$unused->public_id}")->assertNoContent();
});

it('lets an admin create a role with permissions from the catalog', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', [
        'name' => 'Site Security',
        'colour' => '#123456',
        'permissions' => ['employees.list.view', 'qr.tags.scan'],
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Site Security')
        ->assertJsonPath('data.permissions', ['employees.list.view', 'qr.tags.scan']);

    expect(Activity::query()->where('event', 'permissions_changed')->exists())->toBeTrue();
});

it('rejects permissions that are not in the catalog', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', ['name' => 'Hacker', 'permissions' => ['everything.allowed']])
        ->assertStatus(422)->assertJsonValidationErrors('permissions.0');
});

it('forbids role management without admin.roles.view', function () {
    $user = activeUser();
    assignRole($user, makeRole(['employees.list.view'], 'Viewer'));
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/roles')->assertForbidden();
});

it('forbids role management when admin.roles.view is held only on one project', function () {
    $user = activeUser();
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    assignRole($user, makeRole([...ADMIN_ROLES], 'Project Admin'), $project);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/roles')->assertForbidden();
});

it('protects the system role from deletion and edits', function () {
    $system = makeRole(['employees.list.view'], 'Super Admin', system: true);
    Sanctum::actingAs($this->admin);

    $this->deleteJson("/api/v1/admin/roles/{$system->public_id}")->assertStatus(422);
    $this->patchJson("/api/v1/admin/roles/{$system->public_id}", ['is_active' => false])->assertStatus(422);
    expect(Role::query()->whereKey($system->id)->exists())->toBeTrue();
});

it('clones a role with the same permissions', function () {
    $source = makeRole(['employees.list.view', 'safety.inductions.edit'], 'HSE Admin');
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/admin/roles/{$source->public_id}/clone", ['name' => 'HSE Admin (night shift)'])
        ->assertCreated()
        ->assertJsonPath('data.permissions', ['employees.list.view', 'safety.inductions.edit']);
});

it('uses ULIDs, never numeric ids, in URLs', function () {
    $role = makeRole(['employees.list.view'], 'Some Role');
    Sanctum::actingAs($this->admin);

    $this->getJson("/api/v1/admin/roles/{$role->id}")->assertNotFound();
    $this->getJson("/api/v1/admin/roles/{$role->public_id}")->assertOk();
});

it('offers the deleted role when its name is used again, on create, clone and rename', function () {
    $deleted = makeRole(['employees.list.view', 'qr.tags.scan'], 'Gate Guard');
    $other = makeRole(['employees.list.view'], 'Other');
    Sanctum::actingAs($this->admin);
    $this->deleteJson("/api/v1/admin/roles/{$deleted->public_id}")->assertNoContent();

    $responses = [
        $this->postJson('/api/v1/admin/roles', ['name' => 'Gate Guard', 'permissions' => []]),
        $this->postJson("/api/v1/admin/roles/{$other->public_id}/clone", ['name' => 'Gate Guard']),
        $this->patchJson("/api/v1/admin/roles/{$other->public_id}", ['name' => 'Gate Guard']),
    ];

    foreach ($responses as $response) {
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['name' => 'was deleted'])
            ->assertJsonPath('deleted_role.id', $deleted->public_id)
            ->assertJsonPath('deleted_role.name', 'Gate Guard')
            ->assertJsonPath('deleted_role.permissions_count', 2);
        expect($response->json('deleted_role.deleted_at'))->not->toBeNull();
    }
});

it('offers nothing to restore when a live role has the name', function () {
    makeRole(['employees.list.view'], 'Viewer');
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/roles', ['name' => 'Viewer', 'permissions' => []])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['name' => 'already exists'])
        ->assertJsonMissingPath('deleted_role');
});

it('restores a deleted role with its permissions and nobody assigned', function () {
    $role = makeRole(['employees.list.view', 'qr.tags.scan'], 'Gate Guard');
    $holder = activeUser();
    $assignment = assignRole($holder, $role);
    Sanctum::actingAs($this->admin);
    $assignment->delete();
    $this->deleteJson("/api/v1/admin/roles/{$role->public_id}")->assertNoContent();

    $this->postJson("/api/v1/admin/roles/{$role->public_id}/restore")
        ->assertOk()
        ->assertJsonPath('data.id', $role->public_id)
        ->assertJsonPath('data.permissions', ['employees.list.view', 'qr.tags.scan'])
        ->assertJsonPath('data.assignments_count', 0);

    $role->refresh();
    expect($role->trashed())->toBeFalse()
        ->and($role->getAttribute('deleted_by'))->toBeNull()
        ->and($holder->fresh()->can('employees.list.view'))->toBeFalse()
        ->and(Activity::query()->where('event', 'restored')->where('description', 'Role restored')->exists())->toBeTrue();
});

it('blocks escalation: a role admin cannot restore a role holding permissions they do not hold', function () {
    $role = makeRole(['medical.screenings.view'], 'Nurse');
    $role->delete();
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/admin/roles/{$role->public_id}/restore")
        ->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'medical.screenings.view'));
    expect($role->fresh()->trashed())->toBeTrue();
});

it('restores only deleted roles, and only for role admins', function () {
    $live = makeRole(['employees.list.view'], 'Live');
    $deleted = makeRole(['employees.list.view'], 'Gone');
    $deleted->delete();

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/roles/{$live->public_id}/restore")->assertNotFound();

    Sanctum::actingAs(userWith(['employees.list.view']));
    $this->postJson("/api/v1/admin/roles/{$deleted->public_id}/restore")->assertForbidden();
});

it('keeps the reason of a change and shows it in the history of the role', function () {
    $role = makeRole(['employees.list.view'], 'Site Viewer');
    Sanctum::actingAs($this->admin);

    $this->patchJson("/api/v1/admin/roles/{$role->public_id}", [
        'name' => 'Site Viewer 2',
        'permissions' => ['qr.tags.scan'],
        'reason' => 'Gate staff only scan helmets',
    ])->assertOk()->assertJsonPath('data.users_count', 0);

    $history = $this->getJson("/api/v1/admin/roles/{$role->public_id}/history")->assertOk()->json('data');
    $permissions = collect($history)->firstWhere('event', 'permissions_changed');
    $details = collect($history)->firstWhere('event', 'updated');

    expect($permissions['granted'])->toBe(['Helmet QR: Helmet tags: Scan'])
        ->and($permissions['revoked'])->toBe(['Employees: Employee list: View'])
        ->and($permissions['reason'])->toBe('Gate staff only scan helmets')
        ->and($permissions['by'])->toBe($this->admin->name)
        ->and($details['reason'])->toBe('Gate staff only scan helmets')
        ->and($details['changes'])->toContain(['field' => 'name', 'old' => 'Site Viewer', 'new' => 'Site Viewer 2']);
    expect(collect(Role::query()->find($role->id)->getAttributes())->has('changeReason'))->toBeFalse();
});

it('counts the people of a role once, however many projects they hold it on', function () {
    $role = makeRole(['employees.list.view'], 'Two Sites');
    $user = activeUser();
    assignRole($user, $role, Project::factory()->create());
    assignRole($user, $role, Project::factory()->create());
    Sanctum::actingAs($this->admin);

    $this->getJson("/api/v1/admin/roles/{$role->public_id}")->assertOk()
        ->assertJsonPath('data.assignments_count', 2)->assertJsonPath('data.users_count', 1);
});

it('tells the role editor what each feature is and what is sensitive', function () {
    Sanctum::actingAs($this->admin);

    $catalog = collect($this->getJson('/api/v1/admin/permissions')->assertOk()->json('data'));
    $employees = $catalog->firstWhere('module', 'employees');
    $reveal = collect($employees['permissions'])->firstWhere('key', 'employees.documents.reveal');

    expect($catalog->firstWhere('module', 'medical')['sensitive'])->toBe('sensitive health data')
        ->and($employees['sensitive'])->toBeNull()
        ->and($reveal['sensitive'])->toBeTrue()
        ->and($reveal['when_off'])->toBe('Document numbers stay masked.');
    foreach ($catalog as $module) {
        foreach ($module['features'] as $feature) {
            expect($feature['description'])->not->toBe('', "{$module['module']}.{$feature['key']} has no description");
        }
    }
});
