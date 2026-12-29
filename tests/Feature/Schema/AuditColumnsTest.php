<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionResolver;
use App\Imports\Employees\LookupIndex;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Project;
use App\Models\UserRoleAssignment;
use App\Support\Audit\ActingUser;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;

const AUDIT_COLUMNS = ['created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by', 'deleted_by'];

const AUDITED_TABLES = [
    'companies', 'projects', 'users', 'roles', 'user_role_assignments', 'settings', 'alert_rules',
    'custom_fields', 'custom_field_values', 'webhooks', 'files', 'import_batches',
    'employees', 'employee_assignments', 'employee_identity_documents', 'employee_emergency_contacts',
    'employee_certificates', 'employee_diseases', 'helmet_tags', 'health_registers', 'hse_violations',
    'incidents', 'incident_employees', 'inductions', 'medical_screenings', 'ppe_issues', 'ppe_issue_items',
    'certificate_types', 'departments', 'disease_types', 'incident_types', 'injury_types', 'nationalities',
    'positions', 'ppe_items', 'violation_types',
];

it('gives every business, admin and lookup table the full audit column set', function () {
    foreach (AUDITED_TABLES as $table) {
        $missing = array_values(array_diff(AUDIT_COLUMNS, Schema::getColumnListing($table)));
        expect($missing)->toBe([], "{$table} is missing ".implode(', ', $missing));
    }
});

it('records who created and who last updated a row', function () {
    $hr = activeUser();
    $editor = activeUser();

    $this->actingAs($hr);
    $department = Department::query()->create(['name' => 'Electrical']);
    expect($department->created_by)->toBe($hr->id)->and($department->updated_by)->toBe($hr->id);

    $this->actingAs($editor);
    $department->update(['name' => 'Electrical & MEP']);
    expect($department->fresh())
        ->created_by->toBe($hr->id)
        ->updated_by->toBe($editor->id);
});

it('records the user a queued job acts for', function () {
    $starter = activeUser();

    $position = ActingUser::run($starter, fn () => Position::query()->create(['title' => 'Rigger']));

    expect($position->created_by)->toBe($starter->id)->and($position->updated_by)->toBe($starter->id);
});

it('records who deleted a row, keeps the row, and clears it on restore', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $employee = Employee::factory()->onProject($project)->create();
    $hr = activeUser();
    assignRole($hr, makeRole([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], 'HR'), $project);

    $this->actingAs($hr)->deleteJson("/api/v1/employees/{$employee->public_id}")->assertNoContent();

    $row = Employee::withTrashed()->findOrFail($employee->id);
    expect($row->trashed())->toBeTrue()
        ->and($row->deleted_by)->toBe($hr->id)
        ->and($row->updated_by)->toBe($hr->id);

    $row->restore();
    expect($row->fresh())->deleted_at->toBeNull()->deleted_by->toBeNull();
});

it('soft-deletes a revoked role assignment, stops its access and allows granting it again', function () {
    $admin = superAdmin();
    $user = activeUser();
    $role = makeRole(EMPLOYEES_VIEW, 'Viewer');
    $assignment = assignRole($user, $role);
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/v1/admin/users/{$user->public_id}/assignments/{$assignment->public_id}")->assertNoContent();

    $revoked = UserRoleAssignment::withTrashed()->findOrFail($assignment->id);
    expect($revoked->deleted_by)->toBe($admin->id)
        ->and(app(PermissionResolver::class)->for($user->fresh())->hasCompanyWide('employees.list.view'))->toBeFalse();

    $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", [
        'role' => $role->public_id, 'project' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertCreated();
});

it('soft-deletes a role: it cannot be assigned, grants nothing, and its name stays taken', function () {
    $admin = superAdmin();
    $role = makeRole(EMPLOYEES_VIEW, 'Site Visitor');
    Sanctum::actingAs($admin);

    $this->deleteJson("/api/v1/admin/roles/{$role->public_id}")->assertNoContent();
    expect($role->fresh()?->trashed())->toBeTrue()->and($role->fresh()?->deleted_by)->toBe($admin->id);

    $this->postJson('/api/v1/admin/users/'.activeUser()->public_id.'/assignments', [
        'role' => $role->public_id, 'project' => null, 'valid_from' => null, 'valid_to' => null,
    ])->assertStatus(422)->assertJsonValidationErrors('role');

    $this->postJson('/api/v1/admin/roles', ['name' => 'Site Visitor', 'permissions' => []])
        ->assertStatus(422)
        ->assertJsonPath('errors.name.0', 'A role named "Site Visitor" was deleted. Restore it, or choose a different name.');
});

it('keeps deleted lookups readable on old records but refuses them on new input', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $position = Position::query()->create(['title' => 'Scaffolder']);
    $employee = Employee::factory()->onProject($project)->create(['position_id' => $position->id]);
    $hr = activeUser();
    assignRole($hr, makeRole([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], 'HR'), $project);

    $position->delete();

    expect($employee->fresh()?->position?->title)->toBe('Scaffolder');
    $this->actingAs($hr)->patchJson("/api/v1/employees/{$employee->public_id}/hr", ['position' => $position->public_id])
        ->assertStatus(422)->assertJsonValidationErrors('position');
});

it('brings back a deleted position when the import needs that title again', function () {
    $position = Position::query()->create(['title' => 'Steel Fixer']);
    $position->delete();

    $id = (new LookupIndex(pivotCompany()->id))->createPosition('Steel  Fixer');

    expect($id)->toBe($position->id)
        ->and(Position::query()->whereKey($id)->exists())->toBeTrue()
        ->and(Position::withTrashed()->where('title', 'Steel Fixer')->count())->toBe(1);
});
