<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionResolver;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->admin = superAdmin(['name' => 'Admin One']);
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
});

it('lists users of the admin\'s company only, with search', function () {
    activeUser(['name' => 'Fatima HR', 'email' => 'fatima@pivot.test']);
    $other = Company::factory()->create();
    User::factory()->create(['company_id' => $other->id, 'name' => 'Outsider']);
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/admin/users')->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonMissing(['name' => 'Outsider'])
        ->assertJsonStructure(['data' => [['id', 'name', 'email', 'is_active', 'is_locked', 'assignments']], 'meta' => ['total']]);

    $this->getJson('/api/v1/admin/users?search=fatima')->assertOk()
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.email', 'fatima@pivot.test');

    // LIKE wildcards are escaped, not interpreted.
    $this->getJson('/api/v1/admin/users?search=%25')->assertOk()->assertJsonCount(0, 'data');
});

it('never exposes password hashes or internal ids', function () {
    Sanctum::actingAs($this->admin);

    $json = $this->getJson('/api/v1/admin/users')->assertOk()->json('data.0');

    expect($json)->not->toHaveKeys(['password', 'failed_login_attempts', 'last_login_ip', 'company_id'])
        ->and($json['id'])->toBe($this->admin->public_id);
});

it('forbids user management without admin.users.view (company-wide)', function () {
    $user = activeUser();
    assignRole($user, makeRole([...ADMIN_USERS], 'Project admin'), $this->project);
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/admin/users')->assertForbidden();
    $this->getJson('/api/v1/admin/access-options')->assertForbidden();
});

it('hides users of other companies behind 404', function () {
    $outsider = User::factory()->create(['company_id' => Company::factory()->create()->id]);
    Sanctum::actingAs($this->admin);

    $this->getJson("/api/v1/admin/users/{$outsider->public_id}")->assertNotFound();
    $this->postJson("/api/v1/admin/users/{$outsider->public_id}/password-reset")->assertNotFound();
    $this->getJson("/api/v1/admin/users/{$outsider->id}")->assertNotFound();
});

it('creates a user with a one-time password that must be changed', function () {
    Sanctum::actingAs($this->admin);

    $response = $this->postJson('/api/v1/admin/users', ['name' => ' New Nurse ', 'email' => 'Nurse@Pivot.TEST'])
        ->assertCreated()
        ->assertJsonPath('data.email', 'nurse@pivot.test')
        ->assertJsonPath('data.name', 'New Nurse')
        ->assertJsonPath('data.must_change_password', true);

    $password = $response->json('meta.temporary_password');
    $user = User::query()->where('email', 'nurse@pivot.test')->firstOrFail();

    expect($password)->toBeString()->toHaveLength(16)
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->company_id)->toBe($this->admin->company_id);

    $this->postJson('/api/v1/admin/users', ['name' => 'Dup', 'email' => 'nurse@pivot.test'])
        ->assertStatus(422)->assertJsonValidationErrors('email');
});

it('finds an employee by ID to fill in the Add user form', function () {
    $position = new Position;
    $position->forceFill(['title' => 'HSE Officer'])->save();
    Employee::factory()->onProject($this->project)->create([
        'employee_no' => '12345', 'full_name' => 'Sara Khan', 'position_id' => $position->id,
    ]);
    Employee::factory()->create(['company_id' => Company::factory()->create()->id, 'employee_no' => '777']);
    Sanctum::actingAs($this->admin);

    $json = $this->getJson('/api/v1/admin/employee-lookup?employee_no=12345')->assertOk()
        ->assertJsonPath('data.full_name', 'Sara Khan')
        ->assertJsonPath('data.position.title', 'HSE Officer')
        ->assertJsonPath('data.project.code', 'P172C')
        ->json('data');
    expect(array_keys($json))->toBe(['employee_no', 'full_name', 'contract_type', 'status', 'position', 'project']);

    // Only the exact ID, and never another company's employee.
    foreach (['1234', '777', '%25'] as $no) {
        $this->getJson("/api/v1/admin/employee-lookup?employee_no={$no}")
            ->assertStatus(422)->assertJsonValidationErrors('employee_no');
    }

    Sanctum::actingAs(userWith(EMPLOYEES_VIEW));
    $this->getJson('/api/v1/admin/employee-lookup?employee_no=12345')->assertForbidden();
});

it('saves the designation and links the employee, once', function () {
    $employee = Employee::factory()->onProject($this->project)->create(['employee_no' => '12345']);
    Sanctum::actingAs($this->admin);

    $id = $this->postJson('/api/v1/admin/users', [
        'name' => 'Sara', 'email' => 'sara@pivot.test', 'designation' => ' HSE Officer ', 'employee_no' => ' 12345 ',
    ])->assertCreated()
        ->assertJsonPath('data.designation', 'HSE Officer')
        ->assertJsonPath('data.employee_no', '12345')
        ->json('data.id');
    expect(User::query()->where('public_id', $id)->value('employee_id'))->toBe($employee->id);

    // One account per employee, and an unknown ID is refused.
    $this->getJson('/api/v1/admin/employee-lookup?employee_no=12345')->assertStatus(422)
        ->assertJsonPath('errors.employee_no.0', 'This employee already has a user account (sara@pivot.test).');
    foreach (['12345', '99'] as $no) {
        $this->postJson('/api/v1/admin/users', ['name' => 'Other', 'email' => 'other@pivot.test', 'employee_no' => $no])
            ->assertStatus(422)->assertJsonValidationErrors('employee_no');
    }

    // The designation can be changed or cleared later; other edits keep it.
    $this->patchJson("/api/v1/admin/users/{$id}", ['name' => 'Sara K'])->assertOk()->assertJsonPath('data.designation', 'HSE Officer');
    $this->patchJson("/api/v1/admin/users/{$id}", ['designation' => ''])->assertOk()->assertJsonPath('data.designation', null);
});

it('still creates a user without an employee ID or designation', function () {
    Sanctum::actingAs($this->admin);

    $this->postJson('/api/v1/admin/users', ['name' => 'Guest', 'email' => 'guest@pivot.test', 'employee_no' => '', 'designation' => ''])
        ->assertCreated()
        ->assertJsonPath('data.designation', null)
        ->assertJsonPath('data.employee_no', null);
});

it('grants a project role that takes effect immediately and is audited', function () {
    $user = activeUser();
    $role = makeRole([...EMPLOYEES_VIEW, ...SAFETY_EDIT], 'HSE Admin');
    Sanctum::actingAs($this->admin);
    expect(app(PermissionResolver::class)->for($user)->has('safety.inductions.edit'))->toBeFalse();

    $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", [
        'role' => $role->public_id, 'project' => $this->project->public_id, 'valid_from' => null, 'valid_to' => null,
    ])->assertCreated()
        ->assertJsonPath('data.role.name', 'HSE Admin')
        ->assertJsonPath('data.project.code', 'P172C')
        ->assertJsonPath('data.is_current', true);

    $permissions = app(PermissionResolver::class)->for($user->fresh());
    expect($permissions->has('safety.inductions.edit', $this->project->id))->toBeTrue()
        ->and($permissions->hasCompanyWide('safety.inductions.edit'))->toBeFalse()
        ->and(Activity::query()->where('subject_type', (new UserRoleAssignment)->getMorphClass())->exists())->toBeTrue();

    // Same role on the same scope twice is refused.
    $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", [
        'role' => $role->public_id, 'project' => $this->project->public_id, 'valid_from' => null, 'valid_to' => null,
    ])->assertStatus(422);
});

it('validates assignment dates', function () {
    $user = activeUser();
    $role = makeRole(EMPLOYEES_VIEW, 'Viewer');
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", [
        'role' => $role->public_id, 'project' => null, 'valid_from' => '2027-02-01', 'valid_to' => '2027-01-01',
    ])->assertStatus(422)->assertJsonValidationErrors('valid_to');
});

it('blocks privilege escalation: you cannot grant what you do not hold', function () {
    $userAdmin = activeUser();
    assignRole($userAdmin, makeRole([...ADMIN_USERS, ...EMPLOYEES_VIEW], 'User Admin'));
    $target = activeUser();
    $hse = makeRole([...EMPLOYEES_VIEW, ...SAFETY_EDIT], 'HSE Admin');
    $viewer = makeRole(EMPLOYEES_VIEW, 'Viewer');
    Sanctum::actingAs($userAdmin);

    $this->postJson("/api/v1/admin/users/{$target->public_id}/assignments", [
        'role' => $hse->public_id, 'project' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertStatus(422)->assertJsonPath('message', fn (string $m) => str_contains($m, 'safety.inductions.edit'));

    $this->postJson("/api/v1/admin/users/{$target->public_id}/assignments", [
        'role' => $viewer->public_id, 'project' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertCreated();
});

it('does not let admins change their own access', function () {
    $role = makeRole(EMPLOYEES_VIEW, 'Viewer');
    Sanctum::actingAs($this->admin);
    $assignment = $this->admin->roleAssignments()->firstOrFail();

    $this->postJson("/api/v1/admin/users/{$this->admin->public_id}/status", ['is_active' => false])->assertStatus(422);
    $this->postJson("/api/v1/admin/users/{$this->admin->public_id}/password-reset")->assertStatus(422);
    $this->postJson("/api/v1/admin/users/{$this->admin->public_id}/assignments", [
        'role' => $role->public_id, 'project' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertStatus(422);
    $this->deleteJson("/api/v1/admin/users/{$this->admin->public_id}/assignments/{$assignment->public_id}")->assertStatus(422);

    expect($this->admin->fresh()->is_active)->toBeTrue();
});

it('keeps at least one active Super Admin', function () {
    $userAdmin = activeUser();
    assignRole($userAdmin, makeRole([...ADMIN_USERS], 'User Admin'));
    Sanctum::actingAs($userAdmin);
    $assignment = $this->admin->roleAssignments()->firstOrFail();

    $this->postJson("/api/v1/admin/users/{$this->admin->public_id}/status", ['is_active' => false])
        ->assertStatus(422)->assertJsonPath('message', 'At least one active Super Admin must remain.');
    $this->deleteJson("/api/v1/admin/users/{$this->admin->public_id}/assignments/{$assignment->public_id}")->assertStatus(422);
    $this->patchJson("/api/v1/admin/users/{$this->admin->public_id}/assignments/{$assignment->public_id}", [
        'valid_from' => null, 'valid_to' => '2020-01-01',
    ])->assertStatus(422);

    // With a second Super Admin, the first one can be deactivated.
    superAdmin();
    $this->postJson("/api/v1/admin/users/{$this->admin->public_id}/status", ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);
});

it('only grants the system role company-wide', function () {
    $user = activeUser();
    $system = $this->admin->roleAssignments()->firstOrFail()->role;
    Sanctum::actingAs($this->admin);

    $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", [
        'role' => $system->public_id, 'project' => $this->project->public_id, 'valid_from' => null, 'valid_to' => null,
    ])->assertStatus(422);
});

it('resolves assignments only under their own user', function () {
    $alice = activeUser();
    $bob = activeUser();
    $bobs = assignRole($bob, makeRole(EMPLOYEES_VIEW, 'Viewer'));
    Sanctum::actingAs($this->admin);

    $this->deleteJson("/api/v1/admin/users/{$alice->public_id}/assignments/{$bobs->public_id}")->assertNotFound();
    $this->deleteJson("/api/v1/admin/users/{$bob->public_id}/assignments/{$bobs->public_id}")->assertNoContent();
});

it('signs a deactivated user out on their next request', function () {
    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer'));

    Sanctum::actingAs($this->admin);
    $this->postJson("/api/v1/admin/users/{$user->public_id}/status", ['is_active' => false])->assertOk();

    Sanctum::actingAs($user->fresh());
    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('resets a password: new one-time password, lock cleared', function () {
    $user = activeUser();
    $user->forceFill(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(10)])->save();
    Sanctum::actingAs($this->admin);

    $password = $this->postJson("/api/v1/admin/users/{$user->public_id}/password-reset")
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->json('data.temporary_password');

    $user->refresh();
    expect(Hash::check($password, $user->password))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue()
        ->and($user->isLocked())->toBeFalse()
        ->and(Activity::query()->where('event', 'password_reset')->exists())->toBeTrue();
});

it('unlocks a locked account', function () {
    $user = activeUser();
    $user->forceFill(['failed_login_attempts' => 5, 'locked_until' => now()->addMinutes(10)])->save();
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/admin/users?status=locked')->assertJsonCount(1, 'data');
    $this->postJson("/api/v1/admin/users/{$user->public_id}/unlock")->assertOk()->assertJsonPath('data.is_locked', false);
});

it('gives pick-lists of roles and projects', function () {
    Sanctum::actingAs($this->admin);

    $this->getJson('/api/v1/admin/access-options')->assertOk()
        ->assertJsonPath('data.projects.0.code', 'P172C')
        ->assertJsonPath('data.roles.0.is_system', true);
});
