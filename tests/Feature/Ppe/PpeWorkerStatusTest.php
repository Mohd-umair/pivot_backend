<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\Project;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->worker = Employee::factory()->onProject($this->project)->create();
    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->project);

    // Only these items, in this order.
    PpeItem::query()->update(['is_active' => false]);
    $this->shoes = PpeItem::query()->create(['name' => 'Status shoes', 'unit' => 'PAIR', 'validity_days' => 180, 'sort_order' => 1]);
    $this->vest = PpeItem::query()->create(['name' => 'Status vest', 'unit' => 'NOS', 'validity_days' => 100, 'sort_order' => 2]);
    $this->gloves = PpeItem::query()->create(['name' => 'Status gloves', 'unit' => 'PAIR', 'validity_days' => 30, 'sort_order' => 3]);
    $this->glasses = PpeItem::query()->create(['name' => 'Status glasses', 'unit' => 'NOS', 'sort_order' => 4]);
    $this->helmet = PpeItem::query()->create(['name' => 'Status helmet', 'unit' => 'NOS', 'validity_days' => 365, 'sort_order' => 5]);
});

function giveStatusPpe(string $date, array $items): void
{
    test()->actingAs(test()->officer)->postJson('/api/v1/employees/'.test()->worker->public_id.'/ppe-issues', [
        'issue_type' => 'new',
        'reason' => ppeReasonId(),
        'issued_on' => $date,
        'items' => array_map(fn (PpeItem $i) => ['item' => $i->public_id, 'qty' => 1], $items),
    ])->assertCreated();
}

it('shows each item\'s latest issue, expiry and status', function () {
    giveStatusPpe('2026-01-10', [$this->shoes]);                // old pair
    giveStatusPpe('2026-10-01', [$this->shoes, $this->glasses]); // shoes renewed: 2027-03-30
    giveStatusPpe('2026-09-20', [$this->vest]);                   // 2026-12-29: inside the 30-day window
    giveStatusPpe('2026-11-01', [$this->gloves]);                 // 2026-12-01: expired

    $rows = $this->actingAs($this->officer)
        ->getJson("/api/v1/employees/{$this->worker->public_id}/ppe-status")
        ->assertOk()
        ->json('data');

    expect(array_map(fn ($r) => [$r['item']['name'], $r['status'], $r['last']['expires_on'] ?? null, $r['times_given']], $rows))
        ->toBe([
            ['Status shoes', 'valid', '2027-03-30', 2],
            ['Status vest', 'due_soon', '2026-12-29', 1],
            ['Status gloves', 'overdue', '2026-12-01', 1],
            ['Status glasses', 'valid', null, 1],
            ['Status helmet', 'missing', null, 0],
        ])
        ->and($rows[0]['last']['issued_on'])->toBe('2026-10-01')
        ->and($rows[0]['last']['project']['id'])->toBe($this->project->public_id);
});

it('leaves out deleted issues', function () {
    giveStatusPpe('2026-11-01', [$this->gloves]);
    $id = $this->getJson("/api/v1/employees/{$this->worker->public_id}/ppe-issues")->json('data.0.id');
    $this->deleteJson("/api/v1/employees/{$this->worker->public_id}/ppe-issues/{$id}")->assertNoContent();

    $this->getJson("/api/v1/employees/{$this->worker->public_id}/ppe-status")
        ->assertJsonPath('data.2.status', 'missing')
        ->assertJsonPath('data.2.last', null);
});

it('needs ppe.given.view or safety.worker-ppe.view on the worker\'s project', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW], $this->project))
        ->getJson("/api/v1/employees/{$this->worker->public_id}/ppe-status")
        ->assertForbidden();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW], $this->project))
        ->getJson("/api/v1/employees/{$this->worker->public_id}/ppe-status")
        ->assertOk();
});
