<?php

declare(strict_types=1);

use App\Models\PpeReason;
use App\Models\Project;

beforeEach(function () {
    $this->admin = userWith(['ppe.settings']);
});

it('needs ppe.settings company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->actingAs(userWith(['ppe.settings'], $project))->getJson('/api/v1/ppe/reasons')->assertForbidden();
    $this->actingAs(userWith(['hse.edit']))->postJson('/api/v1/ppe/reasons', ['name' => 'X', 'deducts' => false])->assertForbidden();
});

it('lists the reasons with the newest first', function () {
    $new = PpeReason::query()->create(['name' => 'Lost on site', 'deducts' => true]);

    $this->actingAs($this->admin)->getJson('/api/v1/ppe/reasons')
        ->assertOk()
        ->assertJsonPath('data.0.id', $new->public_id)
        ->assertJsonPath('data.0.deducts', true)
        ->assertJsonPath('data.0.deduction_amount', null)
        ->assertJsonPath('data.*.name', PpeReason::query()->orderByDesc('id')->pluck('name')->all());
});

it('adds a reason at the end and changes its deduction', function () {
    $id = $this->actingAs($this->admin)
        ->postJson('/api/v1/ppe/reasons', ['name' => 'Lost on site', 'deducts' => true, 'deduction_amount' => 50])
        ->assertCreated()
        ->assertJsonPath('data.deduction_amount', 50) // JSON sends 50.0 as 50
        ->json('data.id');

    $reason = PpeReason::query()->where('public_id', $id)->firstOrFail();
    expect($reason->sort_order)->toBe((int) PpeReason::query()->max('sort_order'))
        ->and($reason->created_by)->toBe($this->admin->id);

    $this->patchJson("/api/v1/ppe/reasons/{$id}", ['deduction_amount' => 75.5])
        ->assertOk()
        ->assertJsonPath('data.deduction_amount', 75.5);
});

it('drops the amount when the worker does not pay', function () {
    $reason = PpeReason::query()->create(['name' => 'Broken strap', 'deducts' => true, 'deduction_amount' => 20]);

    $this->actingAs($this->admin)->patchJson("/api/v1/ppe/reasons/{$reason->public_id}", ['deducts' => false])
        ->assertOk()
        ->assertJsonPath('data.deducts', false)
        ->assertJsonPath('data.deduction_amount', null);

    $this->patchJson("/api/v1/ppe/reasons/{$reason->public_id}", ['deduction_amount' => 30])
        ->assertOk()
        ->assertJsonPath('data.deduction_amount', null);
});

it('rejects a duplicate name and a bad amount', function () {
    $this->actingAs($this->admin)
        ->postJson('/api/v1/ppe/reasons', ['name' => 'Damaged', 'deducts' => true, 'deduction_amount' => -5])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'deduction_amount']);
});

it('soft deletes a reason', function () {
    $reason = PpeReason::query()->where('name', 'Missing')->firstOrFail();

    $this->actingAs($this->admin)->deleteJson("/api/v1/ppe/reasons/{$reason->public_id}")->assertNoContent();

    expect(PpeReason::query()->where('name', 'Missing')->exists())->toBeFalse()
        ->and(PpeReason::withTrashed()->where('name', 'Missing')->exists())->toBeTrue();
});
