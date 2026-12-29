<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\Subcontractor;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->helmet = PpeItem::query()->create(['name' => 'Sub helmet', 'unit' => 'NOS', 'validity_days' => 365]);
    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1);
});

function subIssue(array $extra = []): array
{
    return [
        'project' => test()->p1->public_id,
        'subcontractor' => 'Al Noor Scaffolding',
        'worker_name' => 'Sunil Thapa',
        'worker_id_no' => 'ANS-114',
        'issued_on' => '2026-12-14',
        'reason' => ppeReasonId(),
        'items' => [['item' => test()->helmet->public_id, 'qty' => 1]],
        ...$extra,
    ];
}

it('gives PPE to a subcontractor worker and adds the company once', function () {
    $this->actingAs($this->officer)->postJson('/api/v1/ppe/subcontractor-issues', subIssue())
        ->assertCreated()
        ->assertJsonPath('data.subcontractor.name', 'Al Noor Scaffolding')
        ->assertJsonPath('data.worker_name', 'Sunil Thapa')
        ->assertJsonPath('data.worker_id_no', 'ANS-114')
        ->assertJsonPath('data.project.code', 'P165')
        ->assertJsonPath('data.items.0.expires_on', '2027-12-14');

    // Same company in other letters: no second company.
    $this->postJson('/api/v1/ppe/subcontractor-issues', subIssue(['subcontractor' => '  al noor  SCAFFOLDING ', 'worker_name' => 'Ram']))
        ->assertCreated()
        ->assertJsonPath('data.subcontractor.name', 'Al Noor Scaffolding');

    expect(Subcontractor::query()->count())->toBe(1)
        ->and($this->getJson('/api/v1/ppe/subcontractors')->json('data.*.name'))->toBe(['Al Noor Scaffolding']);
});

it('needs the company, the worker and ppe.subcontractors.add on the project', function () {
    $this->actingAs($this->officer)->postJson('/api/v1/ppe/subcontractor-issues', subIssue(['subcontractor' => '', 'worker_name' => '']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['subcontractor', 'worker_name']);

    $this->postJson('/api/v1/ppe/subcontractor-issues', subIssue(['project' => $this->p2->public_id]))->assertForbidden();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_VIEW], $this->p1))
        ->postJson('/api/v1/ppe/subcontractor-issues', subIssue())->assertForbidden();
});

it('lists, changes and deletes subcontractor PPE on the user\'s projects', function () {
    $id = $this->actingAs($this->officer)->postJson('/api/v1/ppe/subcontractor-issues', subIssue())->json('data.id');
    $this->actingAs(superAdmin())->postJson('/api/v1/ppe/subcontractor-issues', subIssue(['project' => $this->p2->public_id, 'worker_name' => 'Other']))->assertCreated();

    $this->actingAs($this->officer);
    expect($this->getJson('/api/v1/ppe/subcontractor-issues')->json('data.*.worker_name'))->toBe(['Sunil Thapa'])
        ->and($this->getJson('/api/v1/ppe/subcontractor-issues?search=noor')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/ppe/subcontractor-issues?search=nobody')->json('data'))->toHaveCount(0);

    $this->patchJson("/api/v1/ppe/subcontractor-issues/{$id}", ['worker_name' => 'Sunil T.', 'subcontractor' => 'Gulf Builders'])
        ->assertOk()
        ->assertJsonPath('data.worker_name', 'Sunil T.')
        ->assertJsonPath('data.subcontractor.name', 'Gulf Builders');

    $this->deleteJson("/api/v1/ppe/subcontractor-issues/{$id}")->assertNoContent();
    expect($this->getJson('/api/v1/ppe/subcontractor-issues')->json('data'))->toBe([]);
});

it('does not reach an employee\'s PPE through the subcontractor routes', function () {
    $worker = Employee::factory()->onProject($this->p1)->create();
    $this->actingAs($this->officer)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => '2026-12-14', 'reason' => ppeReasonId(),
        'items' => [['item' => $this->helmet->public_id, 'qty' => 1]],
    ])->assertCreated();
    $id = $this->getJson("/api/v1/employees/{$worker->public_id}/ppe-issues")->json('data.0.id');

    $this->deleteJson("/api/v1/ppe/subcontractor-issues/{$id}")->assertNotFound();
    expect($this->getJson('/api/v1/ppe/subcontractor-issues')->json('data'))->toBe([]);
});

it('counts in the register and the project stock', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_STORE]))->postJson('/api/v1/ppe/allotments', [
        'project' => $this->p1->public_id, 'allotted_on' => '2026-12-01',
        'items' => [['item' => $this->helmet->public_id, 'qty' => 10]],
    ])->assertCreated();
    $this->actingAs($this->officer)->postJson('/api/v1/ppe/subcontractor-issues', subIssue())->assertCreated();

    $rows = $this->getJson('/api/v1/ppe/register?workers=subcontractors')->assertOk()->json('data');
    expect($rows)->toHaveCount(1)
        ->and($rows[0]['employee'])->toBeNull()
        ->and($rows[0]['subcontractor'])->toBe(['name' => 'Al Noor Scaffolding', 'worker_name' => 'Sunil Thapa', 'worker_id_no' => 'ANS-114'])
        ->and($this->getJson('/api/v1/ppe/register?workers=employees')->json('data'))->toBe([])
        ->and($this->getJson('/api/v1/ppe/register?search=sunil')->json('data'))->toHaveCount(1)
        ->and($this->getJson('/api/v1/ppe/stock?project='.$this->p1->public_id)->json('data.0.balance'))->toBe(9);
});
