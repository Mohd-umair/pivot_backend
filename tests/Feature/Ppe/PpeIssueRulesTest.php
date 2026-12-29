<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Models\Project;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->worker = Employee::factory()->onProject($this->project)->create();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'ppe.issue'], $this->project));
    $this->url = "/api/v1/employees/{$this->worker->public_id}/ppe-issues";
    $this->vest = PpeItem::query()->create(['name' => 'Rules vest', 'unit' => 'NOS', 'validity_days' => 180]);
});

function vestIssue(string $date, array $extra = []): array
{
    return ['issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(),
        'items' => [['item' => test()->vest->public_id, 'qty' => 1]], ...$extra];
}

it('needs a reason for new PPE', function () {
    $this->postJson($this->url, [...vestIssue('2026-12-10'), 'reason' => null])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['reason' => 'Choose why the PPE is given.']);
});

it('asks for the amount when the worker pays and the reason has none', function () {
    $missing = ppeReasonId('Missing'); // deducts, no usual amount

    $this->postJson($this->url, vestIssue('2026-12-10', ['reason' => $missing]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('deduction_amount');

    $this->postJson($this->url, vestIssue('2026-12-10', ['reason' => $missing, 'deduction_amount' => 25]))
        ->assertCreated()
        ->assertJsonPath('data.deduction_amount', 25);

    PpeReason::query()->where('name', 'Damaged')->update(['deduction_amount' => 40]);
    $this->postJson($this->url, vestIssue('2026-12-11', ['reason' => ppeReasonId('Damaged'), 'give_anyway' => true]))
        ->assertCreated()
        ->assertJsonPath('data.deduction_amount', 40);
});

it('warns before giving an item that is still valid, and gives it with give_anyway', function () {
    $this->postJson($this->url, vestIssue('2026-11-01'))->assertCreated(); // valid until 2027-04-30

    $this->postJson($this->url, vestIssue('2026-12-10'))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.item' => 'Still valid: given on 01 Nov 2026, valid until 30 Apr 2027.']);

    $this->postJson($this->url, vestIssue('2026-12-10', ['give_anyway' => true]))->assertCreated();
});

it('does not warn when the item is close to expiry', function () {
    $this->postJson($this->url, vestIssue('2026-06-20'))->assertCreated(); // valid until 2026-12-17

    $this->postJson($this->url, vestIssue('2026-12-10'))->assertCreated();
});

it('offers PPE items with variants and reasons in the form options', function () {
    $this->vest->variants()->create(['colour' => 'Orange', 'category' => 'labour', 'erp_item_code' => 'TEST-0001']);

    $options = $this->getJson('/api/v1/hse/options')->assertOk()->json('data');
    $vest = collect($options['ppe_items'])->firstWhere('name', 'Rules vest');

    expect($vest['validity_days'])->toBe(180)
        ->and($vest['variants'][0]['label'])->toBe('Orange, Labour')
        ->and($vest['variants'][0]['erp_item_code'])->toBe('TEST-0001')
        ->and(collect($options['ppe_reasons'])->firstWhere('name', 'Missing')['deducts'])->toBeTrue();
});

it('gives one item in two variants in the same issue', function () {
    $red = $this->vest->variants()->create(['colour' => 'Red', 'is_active' => true]);
    $blue = $this->vest->variants()->create(['colour' => 'Blue', 'is_active' => true]);
    $items = fn (): array => ['items' => [
        ['item' => $this->vest->public_id, 'variant' => $red->public_id, 'qty' => 1],
        ['item' => $this->vest->public_id, 'variant' => $blue->public_id, 'qty' => 2],
    ]];

    $lines = $this->postJson($this->url, vestIssue('2026-12-10', $items()))->assertCreated()->json('data.items');
    expect(collect($lines)->mapWithKeys(fn (array $l): array => [$l['variant']['id'] => $l['qty']])->all())
        ->toEqual([$red->public_id => 1, $blue->public_id => 2]);

    // Still valid is per item: both lines are flagged, and give_anyway accepts both.
    $this->postJson($this->url, vestIssue('2026-12-11', $items()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['items.0.item', 'items.1.item']);
    $this->postJson($this->url, vestIssue('2026-12-11', [...$items(), 'give_anyway' => true]))->assertCreated();
});
