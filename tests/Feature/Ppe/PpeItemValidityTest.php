<?php

declare(strict_types=1);

use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Spatie\Activitylog\Models\Activity;

/*
| Today is 15-Dec-2026 in Dubai; the due-soon window is the default 30 days.
| Shoes last 180 days when given, then the validity becomes 90 days.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->shoes = PpeItem::query()->create(['name' => 'Validity shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $this->vest = PpeItem::query()->create(['name' => 'Validity vest', 'unit' => 'NOS', 'validity_days' => 180]);
    $this->ravi = Employee::factory()->onProject($project)->create(['employee_no' => '29193']);
    $this->amit = Employee::factory()->onProject($project)->create(['employee_no' => '30039']);
    $this->admin = superAdmin();
    $this->actingAs($this->admin);

    foreach ([[$this->ravi, '2026-08-01'], [$this->amit, '2026-09-25']] as [$worker, $date]) {
        $this->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
            'issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(),
            'items' => [['item' => $this->shoes->public_id, 'qty' => 1], ['item' => $this->vest->public_id, 'qty' => 1]],
        ])->assertCreated();
    }
});

/** @return list<array{string, string, string}> */
function validityExpiring(): array
{
    return array_map(
        fn ($r) => [$r['employee']['employee_no'], $r['expires_on'], $r['status']],
        test()->getJson('/api/v1/ppe/expiring')->assertOk()->json('data'),
    );
}

/** @return list<string|null> expiry dates of the item's lines, oldest line first */
function validityDates(PpeItem $item): array
{
    return PpeIssueItem::query()->where('ppe_item_id', $item->id)->orderBy('id')->get()
        ->map(fn (PpeIssueItem $l) => $l->expires_on?->toDateString())->all();
}

it('keeps the expiry of PPE already given when only the validity changes', function () {
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90])
        ->assertOk()->assertJsonPath('meta.given_updated', 0);

    expect(validityDates($this->shoes))->toBe(['2027-01-28', '2027-03-24'])
        ->and(validityExpiring())->toBe([]);
});

it('applies the new validity to PPE already given when asked', function () {
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90, 'apply_to_given' => true])
        ->assertOk()
        ->assertJsonPath('data.validity_days', 90)
        ->assertJsonPath('meta.given_updated', 2);

    expect(validityExpiring())->toBe([['29193', '2026-10-30', 'expired'], ['30039', '2026-12-24', 'due_soon']])
        ->and(validityDates($this->vest))->toBe(['2027-01-28', '2027-03-24'])
        ->and(Activity::query()->where('event', 'validity_applied')->count())->toBe(1);

    // Nothing left to change the second time.
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['apply_to_given' => true])
        ->assertOk()->assertJsonPath('meta.given_updated', 0);
});

it('can apply a validity that was changed earlier', function () {
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90])->assertOk();
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90, 'apply_to_given' => true])
        ->assertOk()->assertJsonPath('meta.given_updated', 2);

    expect(validityDates($this->shoes))->toBe(['2026-10-30', '2026-12-24']);
});

it('clears or sets the expiry when the validity is emptied or added', function () {
    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => null, 'apply_to_given' => true])
        ->assertOk()->assertJsonPath('meta.given_updated', 2);
    expect(validityDates($this->shoes))->toBe([null, null]);

    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90, 'apply_to_given' => true])
        ->assertOk()->assertJsonPath('meta.given_updated', 2);
    expect(validityDates($this->shoes))->toBe(['2026-10-30', '2026-12-24']);
});

it('leaves returned PPE alone', function () {
    PpeIssueItem::query()->where('ppe_item_id', $this->shoes->id)->orderBy('id')->firstOrFail()->update(['returned_on' => '2026-12-01']);

    $this->patchJson("/api/v1/ppe/items/{$this->shoes->public_id}", ['validity_days' => 90, 'apply_to_given' => true])
        ->assertOk()->assertJsonPath('meta.given_updated', 1);

    expect(validityDates($this->shoes))->toBe(['2027-01-28', '2026-12-24']);
});
