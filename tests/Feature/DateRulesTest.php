<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\IncidentType;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Laravel\Sanctum\Sanctum;

/*
| Date limits shared by every form. The clock stands at 01:00 on 25 December
| in Dubai, which is still 24 December in UTC: "today" must be the Dubai day.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-25 01:00', 'Asia/Dubai'));
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->worker = Employee::factory()->onProject($this->project)->create();
    Sanctum::actingAs($this->admin = superAdmin());
});

it('refuses a role end date in the past or before the start', function (?string $from, ?string $to, bool $ok) {
    $user = activeUser();
    $role = makeRole(['employees.view'], 'Viewer');
    $body = ['valid_from' => $from, 'valid_to' => $to];

    $grant = $this->postJson("/api/v1/admin/users/{$user->public_id}/assignments", ['role' => $role->public_id, 'project' => null, ...$body]);
    $existing = assignRole($user, $role, $this->project);
    $change = $this->patchJson("/api/v1/admin/users/{$user->public_id}/assignments/{$existing->public_id}", $body);

    if ($ok) {
        $grant->assertCreated()->assertJsonPath('data.valid_to', $to);
        $change->assertOk()->assertJsonPath('data.valid_to', $to);
    } else {
        foreach ([$grant, $change] as $response) {
            $response->assertUnprocessable()
                ->assertJsonPath('errors.valid_to.0', 'The end date cannot be in the past or before the start date.');
        }
    }
})->with([
    'yesterday' => [null, '2026-12-24', false],
    'both in the past' => ['2026-01-01', '2026-06-30', false],
    'before the start' => ['2027-02-01', '2027-01-31', false],
    'today' => [null, '2026-12-25', true],
    'same day as the start' => ['2027-02-01', '2027-02-01', true],
    'started earlier, ends later' => ['2026-01-01', '2027-01-31', true],
    'no end' => ['2027-01-01', null, true],
]);

it('takes today and refuses tomorrow for an induction, alone and as a session', function () {
    $url = "/api/v1/employees/{$this->worker->public_id}/inductions";
    $session = fn (string $on): array => [
        'project' => $this->project->public_id, 'induction_type' => 'refresher',
        'conducted_on' => $on, 'employees' => [$this->worker->public_id],
    ];

    $this->postJson($url, ['induction_type' => 'initial', 'conducted_on' => '2026-12-26'])->assertJsonValidationErrors('conducted_on');
    $this->postJson('/api/v1/inductions/sessions', $session('2026-12-26'))->assertJsonValidationErrors('conducted_on');

    $this->postJson($url, ['induction_type' => 'initial', 'conducted_on' => '2026-12-25'])->assertCreated();
    $this->postJson('/api/v1/inductions/sessions', $session('2026-12-25'))->assertSuccessful();
});

it('refuses tomorrow on the other record forms', function (string $path, string $field) {
    $this->postJson(str_replace('{e}', $this->worker->public_id, $path), [$field => '2026-12-26'])->assertJsonValidationErrors($field);
    $today = $this->postJson(str_replace('{e}', $this->worker->public_id, $path), [$field => '2026-12-25']);
    expect($today->json("errors.{$field}"))->toBeNull();
})->with([
    ['/api/v1/employees/{e}/certificates', 'issued_on'],
    ['/api/v1/employees/{e}/violations', 'occurred_on'],
    ['/api/v1/employees/{e}/ppe-issues', 'issued_on'],
    ['/api/v1/employees/{e}/screenings', 'screened_on'],
    ['/api/v1/employees/{e}/diseases', 'diagnosed_on'],
    ['/api/v1/employees/{e}/documents', 'issue_date'],
    ['/api/v1/ppe/allotments', 'allotted_on'],
]);

it('refuses an incident later than now', function () {
    $body = fn (string $at): array => [
        'project' => $this->project->public_id,
        'incident_type' => IncidentType::query()->firstOrCreate(['name' => 'Near miss'])->public_id,
        'occurred_at' => $at,
        'employees' => [['employee' => $this->worker->public_id]],
    ];

    $this->postJson('/api/v1/incidents', $body('2026-12-25T02:00'))
        ->assertJsonPath('errors.occurred_at.0', 'The date and time cannot be in the future.');
    $this->postJson('/api/v1/incidents', $body('2026-12-25T00:55'))->assertCreated();
});

it('explains a From / To filter in the wrong order', function (string $path) {
    $this->getJson("{$path}?from=2026-12-10&to=2026-12-01")
        ->assertJsonPath('errors.to.0', 'The To date must be on or after the From date.');
})->with(['/api/v1/incidents', '/api/v1/ppe/register', '/api/v1/admin/audit-logs/activity']);
