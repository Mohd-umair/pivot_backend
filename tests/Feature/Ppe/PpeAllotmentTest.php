<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\Project;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->worker = Employee::factory()->onProject($this->p1)->create();

    $this->shoes = PpeItem::query()->create(['name' => 'Stock shoes', 'unit' => 'PAIR', 'validity_days' => 180, 'sort_order' => 1]);
    $this->shoe42 = $this->shoes->variants()->create(['size' => '42', 'category' => 'labour']);
    $this->shoe44 = $this->shoes->variants()->create(['size' => '44', 'category' => 'labour']);
    $this->vest = PpeItem::query()->create(['name' => 'Stock vest', 'unit' => 'NOS', 'validity_days' => 100, 'sort_order' => 2]);

    $this->store = userWith([...EMPLOYEES_VIEW, ...PPE_STORE]); // company-wide
    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1);
});

function allot(array $extra = []): array
{
    return [
        'project' => test()->p1->public_id,
        'allotted_on' => '2026-12-01',
        'reference' => 'DN-1001',
        'items' => [
            ['item' => test()->shoes->public_id, 'variant' => test()->shoe42->public_id, 'qty' => 60],
            ['item' => test()->shoes->public_id, 'variant' => test()->shoe44->public_id, 'qty' => 40],
            ['item' => test()->vest->public_id, 'qty' => 100],
        ],
        ...$extra,
    ];
}

it('lets the store send PPE to a project, merging repeated lines', function () {
    $body = allot();
    $body['items'][] = ['item' => $this->vest->public_id, 'qty' => 20];

    $this->actingAs($this->store)->postJson('/api/v1/ppe/allotments', $body)
        ->assertCreated()
        ->assertJsonPath('data.project.code', 'P165')
        ->assertJsonPath('data.reference', 'DN-1001')
        ->assertJsonPath('data.total_qty', 220)
        ->assertJsonCount(3, 'data.items');
});

it('needs ppe.stock.add company-wide to send PPE', function () {
    $this->actingAs($this->officer)->postJson('/api/v1/ppe/allotments', allot())->assertForbidden();
    // A project-level grant of a company-wide-only permission does not count.
    $this->actingAs(userWith([...PPE_STORE], $this->p1))->postJson('/api/v1/ppe/allotments', allot())->assertForbidden();
});

it('refuses a colour or size of another item', function () {
    $this->actingAs($this->store)->postJson('/api/v1/ppe/allotments', allot([
        'items' => [['item' => $this->vest->public_id, 'variant' => $this->shoe42->public_id, 'qty' => 5]],
    ]))->assertUnprocessable();
});

it('works out the stock: sent minus given, not counting PPE brought from another project', function () {
    $this->actingAs($this->store)->postJson('/api/v1/ppe/allotments', allot())->assertCreated();

    $give = fn (string $type, array $items) => $this->actingAs($this->officer)
        ->postJson("/api/v1/employees/{$this->worker->public_id}/ppe-issues", [
            'issue_type' => $type, 'issued_on' => '2026-12-10', 'reason' => ppeReasonId(), 'give_anyway' => true, 'items' => $items,
        ])->assertCreated();
    $give('new', [['item' => $this->shoes->public_id, 'variant' => $this->shoe42->public_id, 'qty' => 1], ['item' => $this->vest->public_id, 'qty' => 2]]);
    $give('transferred', [['item' => $this->vest->public_id, 'qty' => 1]]);

    $rows = $this->actingAs($this->officer)->getJson('/api/v1/ppe/stock?project='.$this->p1->public_id)->assertOk()->json('data');

    expect(array_map(fn ($r) => [$r['item']['name'], $r['variant']['label'] ?? null, $r['allotted'], $r['given'], $r['balance']], $rows))
        ->toBe([
            ['Stock shoes', 'Labour, 42', 60, 1, 59],
            ['Stock shoes', 'Labour, 44', 40, 0, 40],
            ['Stock vest', null, 100, 2, 98],
        ]);
});

it('shows each project only to those who may read its PPE', function () {
    $this->actingAs($this->store)->postJson('/api/v1/ppe/allotments', allot())->assertCreated();
    $this->postJson('/api/v1/ppe/allotments', allot(['project' => $this->p2->public_id]))->assertCreated();

    expect($this->actingAs($this->officer)->getJson('/api/v1/ppe/allotments')->assertOk()->json('data.*.project.code'))->toBe(['P165'])
        ->and($this->actingAs($this->store)->getJson('/api/v1/ppe/allotments')->json('data'))->toHaveCount(2);

    $this->actingAs($this->officer)->getJson('/api/v1/ppe/stock?project='.$this->p2->public_id)->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/ppe/allotments')->assertForbidden();
    $this->actingAs($this->officer)->getJson('/api/v1/ppe/stock')->assertUnprocessable();
});

it('changes the lines and deletes an allotment, and the stock follows', function () {
    $id = $this->actingAs($this->store)->postJson('/api/v1/ppe/allotments', allot())->json('data.id');

    $this->patchJson("/api/v1/ppe/allotments/{$id}", ['items' => [['item' => $this->vest->public_id, 'qty' => 10]]])
        ->assertOk()
        ->assertJsonPath('data.total_qty', 10)
        ->assertJsonPath('data.reference', 'DN-1001');
    expect($this->getJson('/api/v1/ppe/stock?project='.$this->p1->public_id)->json('data.*.balance'))->toBe([10]);

    $this->deleteJson("/api/v1/ppe/allotments/{$id}")->assertNoContent();
    expect($this->getJson('/api/v1/ppe/stock?project='.$this->p1->public_id)->json('data'))->toBe([]);
});
