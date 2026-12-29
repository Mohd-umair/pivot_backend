<?php

declare(strict_types=1);

use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165', 'name' => 'Reem Hills']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200', 'name' => 'Other Site']);
    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => '29193', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30039', 'full_name' => 'Amit Shah']);
    $this->other = Employee::factory()->onProject($this->p2)->create(['employee_no' => '99999', 'full_name' => 'Other Worker']);

    $this->helmet = PpeItem::query()->create(['name' => 'Monthly helmet', 'unit' => 'NOS', 'validity_days' => 365, 'sort_order' => 1]);
    $this->yellow = PpeItemVariant::query()->create(['ppe_item_id' => $this->helmet->id, 'colour' => 'Yellow', 'erp_item_code' => 'MH-Y']);
    $this->white = PpeItemVariant::query()->create(['ppe_item_id' => $this->helmet->id, 'colour' => 'White', 'erp_item_code' => 'MH-W']);
    $this->shoes = PpeItem::query()->create(['name' => 'Monthly shoes', 'unit' => 'PAIR', 'validity_days' => 180, 'sort_order' => 2]);

    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1);
    $this->admin = superAdmin();
});

/** Give PPE to an employee as the company-wide admin. */
function monthlyIssue(Employee $worker, string $date, array $items, array $extra = []): void
{
    test()->actingAs(test()->admin)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(), 'give_anyway' => true,
        'items' => $items, ...$extra,
    ])->assertCreated();
}

/** Give PPE to a subcontractor worker on P165 as the admin. */
function monthlySubIssue(string $date, array $items, array $extra = []): void
{
    test()->actingAs(test()->admin)->postJson('/api/v1/ppe/subcontractor-issues', [
        'project' => test()->p1->public_id, 'subcontractor' => 'Al Noor Scaffolding', 'worker_name' => 'Sunil Thapa',
        'worker_id_no' => 'ANS-114', 'issued_on' => $date, 'reason' => ppeReasonId('Issued to subcontractor'),
        'deduction_amount' => 30, 'items' => $items, ...$extra,
    ])->assertCreated();
}

/** December on P165: two employees, one subcontractor worker, one transfer; plus November and P200. */
function monthlyData(): void
{
    $t = test();
    monthlyIssue($t->ravi, '2026-12-02', [
        ['item' => $t->helmet->public_id, 'variant' => $t->yellow->public_id, 'qty' => 1],
        ['item' => $t->shoes->public_id, 'qty' => 1, 'size' => '44'],
    ], ['reason' => ppeReasonId('Missing'), 'deduction_amount' => 50]);
    monthlyIssue($t->amit, '2026-12-10', [['item' => $t->helmet->public_id, 'variant' => $t->yellow->public_id, 'qty' => 2]]);
    monthlyIssue($t->amit, '2026-12-11', [['item' => $t->helmet->public_id, 'variant' => $t->white->public_id, 'qty' => 1]], ['issue_type' => 'transferred']);
    monthlySubIssue('2026-12-12', [['item' => $t->helmet->public_id, 'variant' => $t->white->public_id, 'qty' => 3]]);
    monthlyIssue($t->ravi, '2026-11-20', [['item' => $t->shoes->public_id, 'qty' => 1]]);   // November
    monthlyIssue($t->other, '2026-12-05', [['item' => $t->shoes->public_id, 'qty' => 4]]);  // P200: not the officer's
}

it('counts the PPE given in the month per item and colour, leaving out transfers', function () {
    monthlyData();

    $data = $this->actingAs($this->officer)->getJson('/api/v1/ppe/monthly?month=2026-12')->assertOk()->json('data');

    expect([$data['month'], $data['from'], $data['to']])->toBe(['2026-12', '2026-12-01', '2026-12-31'])
        ->and(array_map(fn ($r) => [$r['item']['name'], $r['variant'], $r['employees'], $r['subcontractors'], $r['total']], $data['items']))
        ->toBe([
            ['Monthly helmet', 'White', 0, 3, 3],   // the transferred white helmet is not counted
            ['Monthly helmet', 'Yellow', 3, 0, 3],
            ['Monthly shoes', null, 1, 0, 1],
        ])
        ->and($data['totals'])->toEqual(['issues' => 3, 'workers' => 3, 'qty' => 7, 'deductions' => 80, 'deduction_count' => 2])
        ->and(array_map(fn ($r) => [$r['reason']['name'], $r['issues'], $r['qty'], $r['deductions']], $data['reasons']))
        ->toEqual([
            ['First issue', 1, 2, 0],
            ['Missing', 1, 2, 50],
            ['Issued to subcontractor', 1, 3, 30],
        ])
        ->and(array_map(fn ($r) => [$r['project']['code'], $r['issues'], $r['qty']], $data['projects']))->toBe([['P165', 3, 7]]);
});

it('shows this month by default, and filters by project and workers', function () {
    monthlyData();
    $this->actingAs($this->admin);

    expect($this->getJson('/api/v1/ppe/monthly')->json('data.month'))->toBe('2026-12')
        ->and($this->getJson('/api/v1/ppe/monthly')->json('data.totals.qty'))->toBe(11)
        ->and($this->getJson('/api/v1/ppe/monthly?project='.$this->p2->public_id)->json('data.totals.qty'))->toBe(4)
        ->and($this->getJson('/api/v1/ppe/monthly?workers=subcontractors')->json('data.totals.qty'))->toBe(3)
        ->and($this->getJson('/api/v1/ppe/monthly?workers=employees&project='.$this->p1->public_id)->json('data.totals.qty'))->toBe(4)
        ->and($this->getJson('/api/v1/ppe/monthly?month=2026-11')->json('data.totals'))->toEqual(['issues' => 1, 'workers' => 1, 'qty' => 1, 'deductions' => 0, 'deduction_count' => 0])
        ->and(array_column($this->getJson('/api/v1/ppe/monthly')->json('data.projects'), 'qty'))->toBe([7, 4]);

    $this->getJson('/api/v1/ppe/monthly?month=2026-13')->assertUnprocessable()->assertJsonValidationErrors('month');
});

it('lists the month\'s deductions with who pays and what was given', function () {
    monthlyData();

    $response = $this->actingAs($this->officer)->getJson('/api/v1/ppe/monthly/deductions?month=2026-12')->assertOk();

    expect($response->json('totals'))->toEqual(['count' => 2, 'amount' => 80])
        ->and(array_map(fn ($r) => [$r['issued_on'], $r['employee']['employee_no'] ?? null, $r['subcontractor']['name'] ?? null, $r['reason']['name'], $r['amount']], $response->json('data')))
        ->toEqual([
            ['2026-12-12', null, 'Al Noor Scaffolding', 'Issued to subcontractor', 30],
            ['2026-12-02', '29193', null, 'Missing', 50],
        ])
        ->and($response->json('data.1.items_text'))->toBe('Monthly helmet (Yellow), Monthly shoes (44)')
        ->and($response->json('data.0.items_text'))->toBe('Monthly helmet (White) x3')
        ->and($response->json('data.0.subcontractor.worker_name'))->toBe('Sunil Thapa');

    expect($this->getJson('/api/v1/ppe/monthly/deductions?month=2026-12&workers=employees')->json('totals.count'))->toBe(1);
});

it('needs its own permission on the project; the HSE permissions do not open it', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1))->getJson('/api/v1/ppe/monthly')->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/ppe/monthly')->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/ppe/monthly/deductions')->assertForbidden();
    $this->actingAs($this->officer)->getJson('/api/v1/ppe/monthly?project='.$this->p2->public_id)->assertForbidden();
});

it('downloads the month as one Excel file and logs it', function () {
    monthlyData();

    $response = $this->actingAs($this->officer)->get('/api/v1/ppe/monthly.xlsx?month=2026-12')->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('ppe-monthly-2026-12.xlsx');

    $book = IOFactory::load($response->getFile()->getPathname());
    expect($book->getSheetNames())->toBe(['PPE given', 'By reason', 'By project', 'Deductions']);

    $given = $book->getSheetByName('PPE given');
    expect($given->rangeToArray('A1:F5', null, false, false))->toEqual([
        ['PPE Description', 'ERP code', 'Unit', 'Our employees', 'Subcontractors', 'Total'],
        ['Monthly helmet (White)', 'MH-W', 'NOS', 0, 3, 3],
        ['Monthly helmet (Yellow)', 'MH-Y', 'NOS', 3, 0, 3],
        ['Monthly shoes', null, 'PAIR', 1, 0, 1],
        ['Total', null, null, 4, 3, 7],
    ]);

    $deductions = $book->getSheetByName('Deductions');
    expect([$deductions->getCell('A3')->getValue(), $deductions->getCell('C3')->getValue(), $deductions->getCell('F3')->getValue(), $deductions->getCell('J3')->getValue()])
        ->toEqual(['P165', '29193', 'Worker', 50])
        ->and([$deductions->getCell('C2')->getValue(), $deductions->getCell('D2')->getValue(), $deductions->getCell('F2')->getValue()])
        ->toEqual(['ANS-114', 'Sunil Thapa', 'Al Noor Scaffolding'])
        ->and($deductions->getCell('A4')->getValue())->toBeNull();

    // One project chosen: no By project sheet.
    $one = $this->get('/api/v1/ppe/monthly.xlsx?month=2026-12&project='.$this->p1->public_id)->assertOk();
    expect(IOFactory::load($one->getFile()->getPathname())->getSheetNames())->toBe(['PPE given', 'By reason', 'Deductions']);

    expect(SensitiveAccessLog::query()->where('action', SensitiveAction::Export->value)->latest('id')->first()?->context['export'] ?? null)
        ->toBe('ppe_monthly');
});
