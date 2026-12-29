<?php

declare(strict_types=1);

use App\Imports\Employees\ImportField;
use App\Imports\Employees\LookupIndex;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;

function projectForm(array $overrides = []): array
{
    return ['code' => 'P165', 'name' => 'Reem Tower', 'group' => 'project', 'status' => 'active',
        'client' => null, 'location_city' => null, 'start_date' => null, 'end_date' => null, ...$overrides];
}

beforeEach(function () {
    $this->admin = userWith([...ADMIN_SETTINGS, ...EMPLOYEES_VIEW]);
});

it('needs admin.settings.view company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->actingAs(userWith([...ADMIN_SETTINGS], $project))->getJson('/api/v1/admin/projects')->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW))->postJson('/api/v1/admin/projects', projectForm())->assertForbidden();
    $this->putJson("/api/v1/admin/projects/{$project->public_id}", projectForm())->assertForbidden();
});

it('adds a project that shows in the list and the top bar', function () {
    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/admin/projects', projectForm(['code' => ' p165 ', 'name' => 'Reem   Tower', 'client' => 'Aldar', 'location_city' => 'Abu Dhabi', 'start_date' => '2026-12-01', 'end_date' => '2028-06-30']))
        ->assertCreated()
        ->assertJsonPath('data.code', 'P165')
        ->assertJsonPath('data.name', 'Reem Tower')
        ->assertJsonPath('data.start_date', '2026-12-01')
        ->assertJsonPath('data.end_date', '2028-06-30')
        ->assertJsonPath('data.employees_count', 0)
        ->json('data.id');

    $project = Project::query()->where('public_id', $id)->firstOrFail();
    expect($project->company_id)->toBe($this->admin->company_id)
        ->and($project->created_by)->toBe($this->admin->id);

    $this->getJson('/api/v1/admin/projects')->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/v1/projects')->assertOk()->assertJsonPath('data.0.id', $id);
});

it('keeps the chosen type, whatever the name says', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/admin/projects', projectForm(['code' => 'QLTY', 'name' => 'Quality', 'group' => 'department']))
        ->assertCreated()->assertJsonPath('data.group', 'department');
    $this->postJson('/api/v1/admin/projects', projectForm(['code' => 'NHO', 'name' => 'Reem Office', 'group' => 'project']))
        ->assertCreated()->assertJsonPath('data.group', 'project');

    expect(collect($this->getJson('/api/v1/projects')->json('data'))->pluck('group', 'code')->all())
        ->toBe(['NHO' => 'project', 'QLTY' => 'department']);
});

it('is found by the ERP sync and the HR import, by code or name', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/projects', projectForm())->assertCreated();
    $project = Project::query()->where('code', 'P165')->firstOrFail();
    $lookups = new LookupIndex(pivotCompany()->id);

    expect($lookups->resolve(ImportField::Project, 'P165'))->toBe($project->id)
        ->and($lookups->resolve(ImportField::Project, 'REEM TOWER'))->toBe($project->id);
});

it('rejects a used code or name, a bad type and an end before the start', function () {
    Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165', 'name' => 'Reem Tower']);

    $this->actingAs($this->admin)
        ->postJson('/api/v1/admin/projects', projectForm(['code' => 'p165', 'name' => 'REEM TOWER', 'group' => 'camp', 'start_date' => '2026-12-10', 'end_date' => '2026-12-09']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'code' => 'This code is already used by another project.',
            'name' => 'A project with this name already exists (code P165).',
            'group', 'end_date',
        ]);
});

it('changes a project, counts its current employees and logs the change', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P1', 'name' => 'Old name']);
    Employee::factory()->count(2)->create(['company_id' => pivotCompany()->id, 'current_project_id' => $project->id]);
    Employee::factory()->create(['company_id' => pivotCompany()->id, 'current_project_id' => $project->id, 'status' => 'left']);

    // The count does not depend on which employees the admin may see.
    $this->actingAs(userWith([...ADMIN_SETTINGS]))
        ->putJson("/api/v1/admin/projects/{$project->public_id}", projectForm(['status' => 'closed']))
        ->assertOk()
        ->assertJsonPath('data.code', 'P165')
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.employees_count', 2);

    $this->assertDatabaseHas('activity_log', ['subject_type' => Project::class, 'subject_id' => $project->id, 'event' => 'updated']);
});

it('lets two imported projects that share a name be edited', function () {
    [$a] = Project::factory()->count(2)->sequence(['code' => 'A'], ['code' => 'B'])
        ->create(['company_id' => pivotCompany()->id, 'name' => 'Same']);

    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/projects/{$a->public_id}", projectForm(['code' => 'A', 'name' => 'Same', 'client' => 'Emaar']))
        ->assertOk()->assertJsonPath('data.client', 'Emaar');
});

it('keeps Head Office a department', function () {
    $ho = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'HO', 'name' => 'Head Office', 'is_head_office' => true]);

    $this->actingAs($this->admin)
        ->putJson("/api/v1/admin/projects/{$ho->public_id}", projectForm(['code' => 'HO', 'name' => 'Head Office']))
        ->assertJsonValidationErrors(['group' => 'Head Office is always a department.']);
});

it('keeps other companies out', function () {
    $other = Project::factory()->create(['company_id' => Company::factory()->create()->id]);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/projects')->assertOk()->assertJsonCount(0, 'data');
    $this->putJson("/api/v1/admin/projects/{$other->public_id}", projectForm())->assertForbidden();
});
