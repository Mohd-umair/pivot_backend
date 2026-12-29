<?php

declare(strict_types=1);

use App\Enums\AlertEvent;
use App\Enums\EmployeeStatus;
use App\Mail\ComplianceDigestMail;
use App\Models\AlertRule;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Support\Alerts\AlertDigest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;

/*
| Today is 15-Dec-2026 in Dubai. The PPE expiry rule looks 30 days ahead.
| A site officer holds the role on P165 only, the store keeper company-wide.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 06:00', 'Asia/Dubai'));
    Mail::fake();

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165', 'name' => 'Reem Hills']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200', 'name' => 'Tower']);

    $this->shoes = PpeItem::query()->create(['name' => 'Alert shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $this->vest = PpeItem::query()->create(['name' => 'Alert vest', 'unit' => 'NOS', 'validity_days' => 100]);
    $this->gloves = PpeItem::query()->create(['name' => 'Alert gloves', 'unit' => 'PAIR', 'validity_days' => 30]);
    $this->helmet = PpeItem::query()->create(['name' => 'Alert helmet', 'unit' => 'NOS']); // no validity

    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => '29193', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30039', 'full_name' => 'Amit Shah']);
    $this->leaver = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30500']);
    $this->tower = Employee::factory()->onProject($this->p2)->create(['employee_no' => '40001', 'full_name' => 'Tower Worker']);

    $this->officerRole = makeRole([...EMPLOYEES_VIEW, ...PPE_GIVE], 'Site PPE');
    $this->storeRole = makeRole([...EMPLOYEES_VIEW, ...PPE_STORE], 'Central store');
    $this->officer = activeUser(['email' => 'officer@example.test', 'name' => 'Site Officer']);
    assignRole($this->officer, $this->officerRole, $this->p1);
    $this->store = activeUser(['email' => 'store@example.test', 'name' => 'Store Keeper']);
    assignRole($this->store, $this->storeRole);

    AlertRule::query()->create([
        'company_id' => pivotCompany()->id,
        'event' => AlertEvent::PpeExpiry,
        'days_before' => 30,
        'channel' => 'mail',
        'recipient_role_ids' => array_map(fn (Role $r) => $r->id, [$this->officerRole, $this->storeRole]),
    ]);

    $this->admin = superAdmin();
});

/** Give PPE to an employee as the company-wide admin. */
function alertIssue(Employee $worker, string $date, array $items): void
{
    test()->actingAs(test()->admin)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(), 'give_anyway' => true, 'items' => $items,
    ])->assertCreated();
}

/** @return list<array<string, mixed>> the PPE section's rows in the digests queued to $user */
function ppeAlertRows(User $user): array
{
    $digests = Mail::queued(ComplianceDigestMail::class, fn (ComplianceDigestMail $m) => $m->hasTo($user->email))
        ->map(fn (ComplianceDigestMail $m): AlertDigest => $m->digest)->values()->all();

    $rows = [];
    foreach ($digests as $digest) {
        foreach ($digest->sections as $section) {
            expect($section['event'])->toBe('ppe_expiry');
            array_push($rows, ...$section['items']);
        }
    }

    return $rows;
}

it('lists PPE a worker holds that expires within the days, or has expired', function () {
    alertIssue($this->ravi, '2026-06-20', [['item' => $this->shoes->public_id, 'qty' => 1]]); // expires 17-Dec-2026
    alertIssue($this->amit, '2026-08-01', [['item' => $this->vest->public_id, 'qty' => 1]]);  // expired 09-Nov-2026
    alertIssue($this->amit, '2026-12-10', [['item' => $this->helmet->public_id, 'qty' => 1]]); // never expires
    alertIssue($this->ravi, '2026-12-01', [['item' => $this->gloves->public_id, 'qty' => 1]]); // 31-Dec: inside 30 days
    alertIssue($this->tower, '2026-06-25', [['item' => $this->shoes->public_id, 'qty' => 1]]); // other project

    $this->artisan('alerts:daily')->assertSuccessful();

    $site = ppeAlertRows($this->officer);
    expect(array_map(fn (array $r) => [$r['employee_no'], $r['label'], $r['due_on'], $r['status']], $site))
        ->toBe([
            ['30039', 'Alert vest', '2026-11-09', 'Expired'],
            ['29193', 'Alert shoes', '2026-12-17', 'Due soon'],
            ['29193', 'Alert gloves', '2026-12-31', 'Due soon'],
        ])
        ->and($site[0]['url'])->toEndWith('/employees/'.$this->amit->public_id.'?section=ppe');

    // The company-wide store keeper also sees the other project.
    expect(array_column(ppeAlertRows($this->store), 'employee_no'))->toBe(['30039', '29193', '40001', '29193'])
        ->and(ppeAlertRows($this->store)[2]['project'])->toBe('P200');
});

it('skips PPE given again, returned, of an inactive item, of a leaver, or to subcontractors', function () {
    alertIssue($this->ravi, '2026-06-01', [['item' => $this->vest->public_id, 'qty' => 1]]); // expired, but...
    alertIssue($this->ravi, '2026-12-01', [['item' => $this->vest->public_id, 'qty' => 1]]); // ...given again
    alertIssue($this->amit, '2026-06-20', [['item' => $this->shoes->public_id, 'qty' => 1]]);
    PpeIssueItem::query()->where('ppe_item_id', $this->shoes->id)->update(['returned_on' => '2026-12-01']);
    alertIssue($this->amit, '2026-11-20', [['item' => $this->gloves->public_id, 'qty' => 1]]);
    $this->gloves->update(['is_active' => false]);
    alertIssue($this->leaver, '2026-08-01', [['item' => $this->vest->public_id, 'qty' => 1]]);
    $this->leaver->forceFill(['status' => EmployeeStatus::Left])->save();

    $this->actingAs($this->admin)->postJson('/api/v1/ppe/subcontractor-issues', [
        'project' => $this->p1->public_id, 'subcontractor' => 'Al Noor Scaffolding', 'worker_name' => 'Sunil Thapa',
        'issued_on' => '2026-08-01', 'reason' => ppeReasonId(), 'items' => [['item' => $this->vest->public_id, 'qty' => 1]],
    ])->assertCreated();

    $this->artisan('alerts:daily')->assertSuccessful();

    expect(ppeAlertRows($this->officer))->toBe([])
        ->and(ppeAlertRows($this->store))->toBe([]);
    Mail::assertNothingQueued();
});

it('offers PPE expiry as an alert rule event', function () {
    $this->actingAs($this->admin)->getJson('/api/v1/admin/alert-rules')
        ->assertOk()
        ->assertJsonPath('meta.events.4.value', 'ppe_expiry')
        ->assertJsonPath('meta.events.4.label', 'PPE expiring or expired')
        ->assertJsonPath('meta.events.4.uses_days_before', true);
});
