<?php

declare(strict_types=1);

use App\Models\PpeItem;
use App\Models\PpeKit;
use App\Models\Project;

beforeEach(function () {
    $this->admin = userWith(['ppe.settings']);
    $this->helmet = PpeItem::query()->create(['name' => 'Kit helmet', 'unit' => 'NOS', 'sort_order' => 1]);
    $this->yellow = $this->helmet->variants()->create(['colour' => 'Yellow', 'category' => 'labour']);
    $this->vest = PpeItem::query()->create(['name' => 'Kit vest', 'unit' => 'NOS', 'validity_days' => 180, 'sort_order' => 2]);
    $this->shoes = PpeItem::query()->create(['name' => 'Kit shoes', 'unit' => 'PAIR', 'validity_days' => 180, 'sort_order' => 3]);
    $this->shoe42 = $this->shoes->variants()->create(['size' => '42', 'category' => 'labour']);
});

function newWorkerKit(array $extra = []): array
{
    return ['name' => 'New worker', 'items' => [
        ['item' => test()->helmet->public_id, 'variant' => test()->yellow->public_id, 'qty' => 1],
        ['item' => test()->vest->public_id, 'qty' => 1],
        ['item' => test()->shoes->public_id, 'variant' => null, 'qty' => 1],
        ['item' => test()->vest->public_id, 'qty' => 1],
    ], ...$extra];
}

it('needs ppe.settings company-wide to manage kits', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->actingAs(userWith(['ppe.settings'], $project))->getJson('/api/v1/ppe/kits')->assertForbidden();
    $this->actingAs(userWith(['ppe.issue']))->postJson('/api/v1/ppe/kits', newWorkerKit())->assertForbidden();
});

it('makes a kit, merging the same item twice, in the order sent', function () {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/ppe/kits', newWorkerKit())
        ->assertCreated()
        ->assertJsonPath('data.name', 'New worker')
        ->assertJsonPath('data.is_active', true)
        ->assertJsonCount(3, 'data.items')
        ->assertJsonPath('data.items.0.item.name', 'Kit helmet')
        ->assertJsonPath('data.items.0.variant.label', 'Yellow, Labour')
        ->assertJsonPath('data.items.1.item.name', 'Kit vest')
        ->assertJsonPath('data.items.1.qty', 2)
        ->assertJsonPath('data.items.2.variant', null)
        ->json('data.id');

    $kit = PpeKit::query()->where('public_id', $id)->firstOrFail();
    expect($kit->created_by)->toBe($this->admin->id);

    $this->getJson('/api/v1/ppe/kits')->assertOk()->assertJsonPath('data.0.id', $id);
});

it('changes the name and replaces the lines', function () {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/ppe/kits', newWorkerKit())->json('data.id');

    $this->patchJson("/api/v1/ppe/kits/{$id}", [
        'name' => 'Steel fixer',
        'items' => [['item' => $this->shoes->public_id, 'variant' => $this->shoe42->public_id, 'qty' => 2]],
    ])->assertOk()
        ->assertJsonPath('data.name', 'Steel fixer')
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.items.0.variant.label', 'Labour, 42')
        ->assertJsonPath('data.items.0.qty', 2);

    $this->patchJson("/api/v1/ppe/kits/{$id}", ['is_active' => false])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonCount(1, 'data.items');
});

it('rejects a duplicate name, no items, a bad quantity and a colour of another item', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/ppe/kits', newWorkerKit())->assertCreated();

    $this->postJson('/api/v1/ppe/kits', ['name' => 'New worker', 'items' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'items']);

    $this->postJson('/api/v1/ppe/kits', ['name' => 'Bad qty', 'items' => [['item' => $this->vest->public_id, 'qty' => 0]]])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.qty']);

    $this->postJson('/api/v1/ppe/kits', ['name' => 'Wrong colour', 'items' => [
        ['item' => $this->vest->public_id, 'variant' => $this->yellow->public_id, 'qty' => 1],
    ]])->assertUnprocessable();
    expect(PpeKit::query()->where('name', 'Wrong colour')->exists())->toBeFalse();
});

it('soft deletes a kit and lets the name be used again', function () {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/ppe/kits', newWorkerKit())->json('data.id');

    $this->deleteJson("/api/v1/ppe/kits/{$id}")->assertNoContent();

    expect(PpeKit::withTrashed()->where('public_id', $id)->firstOrFail()->trashed())->toBeTrue();
    $this->postJson('/api/v1/ppe/kits', newWorkerKit())->assertCreated();
});

it('offers active kits in the Issue PPE form, without lines that can no longer be given', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/ppe/kits', newWorkerKit())->assertCreated();
    $this->postJson('/api/v1/ppe/kits', newWorkerKit(['name' => 'Old kit', 'is_active' => false]))->assertCreated();
    $this->postJson('/api/v1/ppe/kits', ['name' => 'Shoes only', 'items' => [['item' => $this->shoes->public_id, 'qty' => 1]]])->assertCreated();

    // Shoes turned off, the yellow helmet colour turned off.
    $this->shoes->update(['is_active' => false]);
    $this->yellow->update(['is_active' => false]);

    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $kits = $this->actingAs(userWith([...EMPLOYEES_VIEW, 'ppe.issue'], $project))
        ->getJson('/api/v1/hse/options')->assertOk()->json('data.ppe_kits');

    expect(array_column($kits, 'name'))->toBe(['New worker'])
        ->and($kits[0]['items'])->toBe([
            ['item' => $this->helmet->public_id, 'variant' => null, 'qty' => 1],
            ['item' => $this->vest->public_id, 'variant' => null, 'qty' => 2],
        ]);
});
