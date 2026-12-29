<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->worker = Employee::factory()->onProject($this->project)->create();
    $this->officer = userWith([...EMPLOYEES_VIEW, 'ppe.issue'], $this->project);
    $this->url = "/api/v1/employees/{$this->worker->public_id}/ppe-issues";

    $this->shoes = PpeItem::query()->create(['name' => 'Test shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $this->shoe42 = $this->shoes->variants()->create(['size' => '42', 'category' => 'labour']);
    $this->glasses = PpeItem::query()->create(['name' => 'Test glasses', 'unit' => 'NOS']); // never expires
});

function ppeIssue(array $extra = []): array
{
    return [
        'issue_type' => 'new',
        'reason' => ppeReasonId(),
        'issued_on' => '2026-12-10',
        'items' => [
            ['item' => test()->shoes->public_id, 'variant' => test()->shoe42->public_id, 'qty' => 1],
            ['item' => test()->glasses->public_id, 'qty' => 1],
        ],
        ...$extra,
    ];
}

it('sets each line\'s expiry from the item validity and takes the size from the variant', function () {
    $this->actingAs($this->officer)->postJson($this->url, ppeIssue())
        ->assertCreated()
        ->assertJsonPath('data.items.0.variant.label', 'Labour, 42')
        ->assertJsonPath('data.items.0.size', '42')
        ->assertJsonPath('data.items.0.expires_on', '2027-06-08')
        ->assertJsonPath('data.items.1.expires_on', null)
        ->assertJsonPath('data.items.1.returned_on', null);
});

it('moves the expiry when the issue date changes', function () {
    $id = $this->actingAs($this->officer)->postJson($this->url, ppeIssue())->json('data.id');

    $this->patchJson("{$this->url}/{$id}", ['issued_on' => '2026-12-01'])
        ->assertOk()
        ->assertJsonPath('data.items.0.expires_on', '2027-05-30');
});

it('refuses a variant of another item', function () {
    $payload = ppeIssue();
    $payload['items'][1]['variant'] = $this->shoe42->public_id; // a shoe size on the glasses line

    $this->actingAs($this->officer)->postJson($this->url, $payload)->assertUnprocessable();
});

it('copies the reason\'s deduction, or the amount typed', function () {
    $damaged = PpeReason::query()->where('name', 'Damaged')->firstOrFail();
    $damaged->update(['deduction_amount' => 50]);

    $this->actingAs($this->officer)->postJson($this->url, ppeIssue(['reason' => $damaged->public_id]))
        ->assertCreated()
        ->assertJsonPath('data.reason.name', 'Damaged')
        ->assertJsonPath('data.deduction_amount', 50); // JSON sends 50.0 as 50

    $id = $this->postJson($this->url, ppeIssue(['reason' => $damaged->public_id, 'deduction_amount' => 35.5, 'remarks' => 'Torn sole', 'give_anyway' => true]))
        ->assertCreated()
        ->assertJsonPath('data.deduction_amount', 35.5)
        ->assertJsonPath('data.remarks', 'Torn sole')
        ->json('data.id');

    // A later change to the reason leaves past issues alone.
    $damaged->update(['deduction_amount' => 80]);
    $this->getJson($this->url)->assertJsonPath('data.0.deduction_amount', 35.5);

    // A reason the worker does not pay for drops the amount.
    $first = PpeReason::query()->where('name', 'First issue')->firstOrFail();
    $this->patchJson("{$this->url}/{$id}", ['reason' => $first->public_id, 'deduction_amount' => 20])
        ->assertOk()
        ->assertJsonPath('data.deduction_amount', null);
});
