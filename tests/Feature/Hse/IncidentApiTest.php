<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\InjuryType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P191']);
    $this->crew = Employee::factory()->onProject($this->p1)->count(2)->create();
    $this->other = Employee::factory()->onProject($this->p2)->create();
    $this->hse = userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1);
    $this->type = IncidentType::query()->firstOrFail();
    $this->injury = InjuryType::query()->firstOrFail();
});

function incidentPayload(Project $project, array $workers, array $overrides = []): array
{
    return [
        'project' => $project->public_id,
        'incident_type' => IncidentType::query()->firstOrFail()->public_id,
        'occurred_at' => '2026-12-14T09:30',
        'description' => 'Fell from a ladder.',
        'employees' => $workers,
        ...$overrides,
    ];
}

it('records an incident with several workers in Dubai time', function () {
    $this->actingAs($this->hse)
        ->postJson('/api/v1/incidents', incidentPayload($this->p1, [
            ['employee' => $this->crew[0]->public_id, 'injury_type' => $this->injury->public_id, 'lost_days' => 3],
            ['employee' => $this->crew[1]->public_id],
        ]))
        ->assertCreated()
        ->assertJsonPath('data.report_no', 'INC-P172C-2026-0001')
        ->assertJsonPath('data.occurred_at', '2026-12-14T05:30:00Z')
        ->assertJsonPath('data.workers_count', 2)
        ->assertJsonPath('data.lost_days', 3)
        ->assertJsonPath('data.employees.0.injury_type.name', $this->injury->name)
        ->assertJsonPath('data.abilities', ['update' => true, 'delete' => true]);

    $this->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[0]->public_id]]))
        ->assertCreated()
        ->assertJsonPath('data.report_no', 'INC-P172C-2026-0002');
});

it('keeps report numbers unique, deleted ones included', function () {
    $this->actingAs($this->hse)
        ->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[0]->public_id]], ['report_no' => 'IR-77']))
        ->assertCreated();
    Incident::query()->where('report_no', 'IR-77')->firstOrFail()->delete();

    $this->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[1]->public_id]], ['report_no' => 'IR-77']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('report_no');
});

it('rejects workers the user cannot see and duplicates', function () {
    $this->actingAs($this->hse)
        ->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->other->public_id]]))
        ->assertUnprocessable();
    $this->postJson('/api/v1/incidents', incidentPayload($this->p1, [
        ['employee' => $this->crew[0]->public_id], ['employee' => $this->crew[0]->public_id],
    ]))->assertUnprocessable();

    expect(Incident::query()->count())->toBe(0);
});

it('needs the safety permissions on the incident project', function () {
    $this->actingAs($this->hse)
        ->postJson('/api/v1/incidents', incidentPayload($this->p2, [['employee' => $this->crew[0]->public_id]]))
        ->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[0]->public_id]]))
        ->assertForbidden();
});

it('updates workers and details, and deletes', function () {
    $id = $this->actingAs($this->hse)
        ->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[0]->public_id]]))
        ->json('data.id');

    $this->patchJson("/api/v1/incidents/{$id}", [
        'description' => 'Corrected',
        'employees' => [['employee' => $this->crew[1]->public_id, 'lost_days' => 1]],
    ])
        ->assertOk()
        ->assertJsonPath('data.description', 'Corrected')
        ->assertJsonPath('data.workers_count', 1)
        ->assertJsonPath('data.employees.0.id', $this->crew[1]->public_id);

    $this->patchJson("/api/v1/incidents/{$id}", ['project' => $this->p2->public_id])->assertUnprocessable();
    $this->deleteJson("/api/v1/incidents/{$id}")->assertNoContent();
    expect(Incident::query()->count())->toBe(0);
});

it('lists incidents on the user\'s projects only, with filters', function () {
    $this->actingAs(superAdmin());
    $this->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[0]->public_id]], ['occurred_at' => '2026-12-01T08:00', 'description' => 'Ladder']))->assertCreated();
    $this->postJson('/api/v1/incidents', incidentPayload($this->p1, [['employee' => $this->crew[1]->public_id]], ['occurred_at' => '2026-12-10T08:00', 'description' => 'Scaffold']))->assertCreated();
    $theirs = $this->postJson('/api/v1/incidents', incidentPayload($this->p2, [['employee' => $this->other->public_id]]))->assertCreated()->json('data.id');

    $viewer = userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW], $this->p1);
    $this->actingAs($viewer)->getJson('/api/v1/incidents')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.description', 'Scaffold')
        ->assertJsonPath('data.0.abilities', ['update' => false, 'delete' => false]);
    $this->getJson('/api/v1/incidents?search=ladd')->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/incidents?from=2026-12-05&to=2026-12-10')->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/incidents/{$theirs}")->assertForbidden();
    $this->getJson("/api/v1/employees/{$this->crew[0]->public_id}/incidents")->assertOk()->assertJsonCount(1, 'data');
});
