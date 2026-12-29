<?php

declare(strict_types=1);

use App\Enums\EmployeeStatus;
use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

/*
| Today is 15-Dec-2026 in Dubai; the due-soon window is the default 30 days.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165', 'name' => 'Reem Hills']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200', 'name' => 'Tower']);

    $this->shoes = PpeItem::query()->create(['name' => 'Expiring shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $this->vest = PpeItem::query()->create(['name' => 'Expiring vest', 'unit' => 'NOS', 'validity_days' => 100]);
    $this->gloves = PpeItem::query()->create(['name' => 'Expiring gloves', 'unit' => 'PAIR', 'validity_days' => 30]);

    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => '29193', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30039', 'full_name' => 'Amit Shah']);
    $this->tower = Employee::factory()->onProject($this->p2)->create(['employee_no' => '40001', 'full_name' => 'Tower Worker']);

    $this->admin = superAdmin();
    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_VIEW], $this->p1);
});

function expiringIssue(Employee $worker, string $date, PpeItem $item): void
{
    test()->actingAs(test()->admin)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(), 'give_anyway' => true,
        'items' => [['item' => $item->public_id, 'qty' => 1]],
    ])->assertCreated();
}

/** The usual picture: two due soon and one expired on P165, one due soon on P200, one far away. */
function expiringSetUp(): void
{
    expiringIssue(test()->ravi, '2026-06-20', test()->shoes);  // 17-Dec-2026: 2 days left
    expiringIssue(test()->amit, '2026-08-01', test()->vest);   // 09-Nov-2026: expired 36 days ago
    expiringIssue(test()->ravi, '2026-12-01', test()->gloves); // 31-Dec-2026: 16 days left
    expiringIssue(test()->tower, '2026-06-25', test()->shoes); // 22-Dec-2026, P200
    expiringIssue(test()->amit, '2026-08-10', test()->shoes);  // 06-Feb-2027: 53 days left
}

it('lists PPE that has expired or expires within the window, latest given first', function () {
    expiringSetUp();

    $response = $this->actingAs($this->officer)->getJson('/api/v1/ppe/expiring')->assertOk();

    expect(array_map(fn ($r) => [$r['employee']['employee_no'], $r['item']['name'], $r['expires_on'], $r['days_left'], $r['status']], $response->json('data')))
        ->toBe([
            ['29193', 'Expiring gloves', '2026-12-31', 16, 'due_soon'],
            ['30039', 'Expiring vest', '2026-11-09', -36, 'expired'],
            ['29193', 'Expiring shoes', '2026-12-17', 2, 'due_soon'],
        ])
        ->and($response->json('data.0.project.code'))->toBe('P165')
        ->and($response->json('data.1.employee.id'))->toBe($this->amit->public_id)
        ->and($response->json('totals'))->toBe(['expired' => 1, 'due_soon' => 2])
        ->and($response->json('meta.days'))->toBe(30);
});

it('filters by days, status, item, search and project', function () {
    expiringSetUp();
    $this->actingAs($this->officer);
    $count = fn (array $query) => count($this->getJson('/api/v1/ppe/expiring?'.http_build_query($query))->assertOk()->json('data'));

    expect($count(['days' => 60]))->toBe(4)
        ->and($count(['status' => 'expired']))->toBe(1)
        ->and($count(['status' => 'due_soon']))->toBe(2)
        ->and($count(['item' => $this->shoes->public_id]))->toBe(1)
        ->and($count(['search' => 'amit']))->toBe(1)
        ->and($count(['search' => '2919']))->toBe(2);

    // Totals ignore the status picked.
    $this->getJson('/api/v1/ppe/expiring?status=expired')->assertJsonPath('totals.due_soon', 2);

    // Company-wide readers see every project, or one.
    $this->actingAs($this->admin);
    expect($count([]))->toBe(4)
        ->and($count(['project' => $this->p2->public_id]))->toBe(1);
});

it('leaves out PPE given again, returned, of inactive items, of leavers and of subcontractors', function () {
    expiringIssue($this->ravi, '2026-06-01', $this->vest);  // expired, but...
    expiringIssue($this->ravi, '2026-12-01', $this->vest);  // ...given again
    expiringIssue($this->amit, '2026-06-20', $this->shoes);
    PpeIssueItem::query()->where('ppe_item_id', $this->shoes->id)->update(['returned_on' => '2026-12-01']);
    expiringIssue($this->amit, '2026-11-20', $this->gloves);
    $this->gloves->update(['is_active' => false]);
    $leaver = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30500']);
    expiringIssue($leaver, '2026-08-01', $this->vest);
    $leaver->forceFill(['status' => EmployeeStatus::Left])->save();
    $this->actingAs($this->admin)->postJson('/api/v1/ppe/subcontractor-issues', [
        'project' => $this->p1->public_id, 'subcontractor' => 'Al Noor Scaffolding', 'worker_name' => 'Sunil Thapa',
        'issued_on' => '2026-08-01', 'reason' => ppeReasonId(), 'items' => [['item' => $this->vest->public_id, 'qty' => 1]],
    ])->assertCreated();

    $this->actingAs($this->officer)->getJson('/api/v1/ppe/expiring')->assertOk()
        ->assertJsonPath('data', [])
        ->assertJsonPath('totals', ['expired' => 0, 'due_soon' => 0]);
});

it('needs its own permission on the project; the HSE permissions do not open it', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1))->getJson('/api/v1/ppe/expiring')->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/ppe/expiring')->assertForbidden();
    $this->actingAs($this->officer)->getJson('/api/v1/ppe/expiring?project='.$this->p2->public_id)->assertForbidden();
    $this->getJson('/api/v1/ppe/expiring?status=lost&days=0')->assertUnprocessable()->assertJsonValidationErrors(['status', 'days']);
});

it('downloads the list as Excel and logs it', function () {
    expiringSetUp();

    $response = $this->actingAs($this->officer)->get('/api/v1/ppe/expiring.xlsx')->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('expiring-ppe-2026-12-15.xlsx');

    $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
    expect($sheet->getCell('A1')->getValue())->toBe('Project No')
        ->and([$sheet->getCell('A3')->getValue(), $sheet->getCell('C3')->getValue(), $sheet->getCell('F3')->getValue(), $sheet->getCell('J3')->getValue(), $sheet->getCell('K3')->getValue()])
        ->toEqual(['P165', '30039', 'Expiring vest', -36, 'Expired'])
        ->and($sheet->getCell('K4')->getValue())->toBe('Due soon')
        ->and($sheet->getCell('A5')->getValue())->toBeNull();

    expect(SensitiveAccessLog::query()->where('action', SensitiveAction::Export->value)->latest('id')->first()?->context['export'] ?? null)
        ->toBe('ppe_expiring');
});
