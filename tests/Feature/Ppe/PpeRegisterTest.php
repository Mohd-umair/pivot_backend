<?php

declare(strict_types=1);

use App\Enums\SensitiveAction;
use App\Exports\PpeRegisterExport;
use App\Models\Employee;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165', 'name' => 'Reem Hills']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => '29193', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['employee_no' => '30039', 'full_name' => 'Amit Shah']);
    $this->other = Employee::factory()->onProject($this->p2)->create(['employee_no' => '99999', 'full_name' => 'Other Site']);

    $this->shoes = PpeItem::query()->create(['name' => 'Register shoes', 'unit' => 'PAIR', 'validity_days' => 180]);
    $this->vest = PpeItem::query()->create(['name' => 'Register vest', 'unit' => 'NOS', 'validity_days' => 100]);

    $this->officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1);
    $this->admin = superAdmin();
});

/** Give PPE as the company-wide admin. */
function registerIssue(Employee $worker, string $date, array $items, array $extra = []): void
{
    test()->actingAs(test()->admin)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => $date, 'reason' => ppeReasonId(), 'give_anyway' => true,
        'items' => $items, ...$extra,
    ])->assertCreated();
}

it('lists every item given on the user\'s projects, newest first, with totals', function () {
    registerIssue($this->ravi, '2026-11-08', [['item' => $this->shoes->public_id, 'qty' => 1, 'size' => '44'], ['item' => $this->vest->public_id, 'qty' => 2]],
        ['reason' => ppeReasonId('Missing'), 'deduction_amount' => 50]);
    registerIssue($this->amit, '2026-12-01', [['item' => $this->vest->public_id, 'qty' => 1]]);
    registerIssue($this->other, '2026-12-02', [['item' => $this->vest->public_id, 'qty' => 1]]); // P200: not the officer's

    $response = $this->actingAs($this->officer)->getJson('/api/v1/ppe/register')->assertOk();

    expect(array_map(fn ($r) => [$r['employee']['employee_no'], $r['item']['name'], $r['qty'], $r['deduction_amount']], $response->json('data')))
        ->toBe([
            ['30039', 'Register vest', 1, null],
            ['29193', 'Register shoes', 1, 50],   // the deduction sits on the issue's first line only
            ['29193', 'Register vest', 2, null],
        ])
        ->and($response->json('data.1.size'))->toBe('44')
        ->and($response->json('data.1.expires_on'))->toBe('2027-05-07')
        ->and($response->json('data.1.reason.name'))->toBe('Missing')
        ->and($response->json('data.1.project.code'))->toBe('P165')
        ->and($response->json('totals'))->toEqual(['lines' => 3, 'qty' => 4, 'deductions' => 50]);
});

it('filters by worker, item, reason, dates and deductions', function () {
    registerIssue($this->ravi, '2026-11-08', [['item' => $this->shoes->public_id, 'qty' => 1]], ['reason' => ppeReasonId('Missing'), 'deduction_amount' => 50]);
    registerIssue($this->amit, '2026-12-01', [['item' => $this->vest->public_id, 'qty' => 1]]);
    $this->actingAs($this->officer);

    $count = fn (array $query) => count($this->getJson('/api/v1/ppe/register?'.http_build_query($query))->assertOk()->json('data'));

    expect($count(['search' => 'amit']))->toBe(1)
        ->and($count(['search' => '2919']))->toBe(1)
        ->and($count(['item' => $this->shoes->public_id]))->toBe(1)
        ->and($count(['reason' => ppeReasonId('Missing')]))->toBe(1)
        ->and($count(['from' => '2026-11-15', 'to' => '2026-12-31']))->toBe(1)
        ->and($count(['deductions_only' => 1]))->toBe(1)
        ->and($count(['project' => $this->p1->public_id]))->toBe(2);
});

it('needs its own permission on the project; the HSE permissions do not open it', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_VIEW], $this->p1))->getJson('/api/v1/ppe/register')->assertOk();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1))->getJson('/api/v1/ppe/register')->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/ppe/register')->assertForbidden();
    // A project the user cannot read.
    $this->actingAs($this->officer)->getJson('/api/v1/ppe/register?project='.$this->p2->public_id)->assertForbidden();
});

it('leaves out deleted issues', function () {
    registerIssue($this->ravi, '2026-11-08', [['item' => $this->shoes->public_id, 'qty' => 1]]);
    $id = $this->getJson("/api/v1/employees/{$this->ravi->public_id}/ppe-issues")->json('data.0.id');
    $this->deleteJson("/api/v1/employees/{$this->ravi->public_id}/ppe-issues/{$id}")->assertNoContent();

    expect($this->actingAs($this->officer)->getJson('/api/v1/ppe/register')->json('data'))->toBe([]);
});

it('exports the filtered rows in the site form layout and logs it', function () {
    registerIssue($this->ravi, '2026-11-08', [['item' => $this->shoes->public_id, 'qty' => 1, 'size' => '44']], ['reason' => ppeReasonId('Missing'), 'deduction_amount' => 50]);
    registerIssue($this->other, '2026-12-02', [['item' => $this->vest->public_id, 'qty' => 1]]);

    $response = $this->actingAs($this->officer)->get('/api/v1/ppe/register.xlsx')->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('ppe-register-2026-12-15.xlsx');

    $sheet = IOFactory::load($response->getFile()->getPathname())->getActiveSheet();
    expect($sheet->getCell('C1')->getValue())->toBe('Site PPE Register Summary')
        ->and($sheet->getCell('K1')->getValue())->toBe('PR-029-01-F02')
        ->and($sheet->getCell('A6')->getValue())->toBe('Project No')
        ->and($sheet->getCell('K6')->getValue())->toBe('Reason')
        ->and([$sheet->getCell('A7')->getValue(), $sheet->getCell('C7')->getValue(), $sheet->getCell('E7')->getValue(), $sheet->getCell('G7')->getValue(), $sheet->getCell('I7')->getValue(), $sheet->getCell('J7')->getValue()])
        ->toEqual(['P165', '29193', 'Ravi Kumar', 'Register shoes', '44', 50])
        ->and($sheet->getCell('A8')->getValue())->toBeNull(); // P200 left out

    expect(SensitiveAccessLog::query()->where('action', SensitiveAction::Export->value)->latest('id')->first()?->context['export'] ?? null)
        ->toBe('ppe_register');
});

it('passes the filters to the Excel file', function () {
    Excel::fake();
    registerIssue($this->ravi, '2026-11-08', [['item' => $this->shoes->public_id, 'qty' => 1]]);
    registerIssue($this->amit, '2026-12-01', [['item' => $this->vest->public_id, 'qty' => 1]]);

    $this->actingAs($this->officer)->get('/api/v1/ppe/register.xlsx?search=amit')->assertOk();

    Excel::assertDownloaded('ppe-register-2026-12-15.xlsx', fn (PpeRegisterExport $export) => array_column(iterator_to_array($export->generator(), false), 2) === ['30039']);
});
