<?php

declare(strict_types=1);

use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\Project;

beforeEach(function () {
    $this->admin = userWith(['ppe.settings']);
});

it('needs ppe.settings company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->actingAs(userWith(['ppe.settings'], $project))->getJson('/api/v1/ppe/items')->assertForbidden();
    $this->actingAs(userWith(['hse.edit']))->postJson('/api/v1/ppe/items', ['name' => 'X', 'unit' => 'NOS'])->assertForbidden();
});

it('lists items with their variants', function () {
    $item = PpeItem::query()->create(['name' => 'Safety shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $item->variants()->create(['size' => '42', 'category' => 'labour', 'erp_item_code' => '010622010079']);

    $this->actingAs($this->admin)->getJson('/api/v1/ppe/items')
        ->assertOk()
        ->assertJsonPath('data.0.name', 'Safety shoes')
        ->assertJsonPath('data.0.validity_days', 180)
        ->assertJsonPath('data.0.variants.0.size', '42')
        ->assertJsonPath('data.0.variants.0.category', 'labour')
        ->assertJsonPath('data.0.variants.0.erp_item_code', '010622010079');
});

it('creates and updates an item', function () {
    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/ppe/items', ['name' => 'Face shield', 'unit' => 'NOS', 'validity_days' => 90])
        ->assertCreated()
        ->json('data.id');

    $this->patchJson("/api/v1/ppe/items/{$id}", ['validity_days' => 120])
        ->assertOk()
        ->assertJsonPath('data.validity_days', 120);

    expect(PpeItem::query()->where('public_id', $id)->value('created_by'))->toBe($this->admin->id);
});

it('rejects a duplicate name and an unknown unit', function () {
    PpeItem::query()->create(['name' => 'Coverall', 'unit' => 'NOS']);

    $this->actingAs($this->admin)->postJson('/api/v1/ppe/items', ['name' => 'Coverall', 'unit' => 'KG'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'unit']);
});

it('adds, changes and removes a variant', function () {
    $item = PpeItem::query()->create(['name' => 'Safety helmet', 'unit' => 'NOS']);

    $variantId = $this->actingAs($this->admin)
        ->postJson("/api/v1/ppe/items/{$item->public_id}/variants", ['colour' => 'Yellow', 'category' => 'labour'])
        ->assertCreated()
        ->assertJsonPath('data.label', 'Yellow, Labour')
        ->json('data.id');

    $this->patchJson("/api/v1/ppe/items/{$item->public_id}/variants/{$variantId}", ['erp_item_code' => '010622010050'])
        ->assertOk()
        ->assertJsonPath('data.erp_item_code', '010622010050');

    $this->deleteJson("/api/v1/ppe/items/{$item->public_id}/variants/{$variantId}")->assertNoContent();
    expect(PpeItemVariant::query()->count())->toBe(0)
        ->and(PpeItemVariant::withTrashed()->count())->toBe(1);
});

it('keeps a variant under its own item', function () {
    $helmet = PpeItem::query()->create(['name' => 'Safety helmet', 'unit' => 'NOS']);
    $vest = PpeItem::query()->create(['name' => 'Safety vest', 'unit' => 'NOS']);
    $variant = $vest->variants()->create(['category' => 'staff']);

    $this->actingAs($this->admin)
        ->patchJson("/api/v1/ppe/items/{$helmet->public_id}/variants/{$variant->public_id}", ['size' => 'L'])
        ->assertNotFound();
});

it('does not allow the same ERP code twice', function () {
    $item = PpeItem::query()->create(['name' => 'Safety vest', 'unit' => 'NOS']);
    $item->variants()->create(['category' => 'labour', 'erp_item_code' => '010622010051']);

    $this->actingAs($this->admin)
        ->postJson("/api/v1/ppe/items/{$item->public_id}/variants", ['category' => 'staff', 'erp_item_code' => '010622010051'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('erp_item_code');
});