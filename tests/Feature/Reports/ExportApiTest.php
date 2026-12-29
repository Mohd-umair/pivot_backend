<?php

declare(strict_types=1);

use App\Enums\EmployeeStatus;
use App\Enums\SensitiveAction;
use App\Exports\ComplianceExport;
use App\Exports\EmployeesExport;
use App\Exports\Sheets\ComplianceDetailSheet;
use App\Exports\Sheets\ComplianceSummarySheet;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Maatwebsite\Excel\Facades\Excel;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);

    $this->ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'E001', 'full_name' => 'Ravi Kumar']);
    $this->amit = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'E002', 'full_name' => 'Amit Shah']);
    $this->left = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'E003', 'full_name' => 'Old Hand', 'status' => EmployeeStatus::Left]);
    $this->other = Employee::factory()->onProject($this->p2)->create(['employee_no' => 'E100', 'full_name' => 'Other Site']);

    Induction::factory()->create(['employee_id' => $this->ravi->id, 'project_id' => $this->p1->id, 'next_refresher_due' => '2026-12-20']);
    Induction::factory()->create(['employee_id' => $this->other->id, 'project_id' => $this->p2->id, 'next_refresher_due' => '2026-12-01']);

    // Views both projects, may export only P172C.
    $this->exporter = userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.list.export', 'safety.compliance.export'], $this->p1);
    assignRole($this->exporter, makeRole(EMPLOYEES_VIEW, 'Viewer '.uniqid()), $this->p2);
});

/** Every row the export would write. */
function exportRows(object $export): array
{
    return iterator_to_array($export->generator(), false);
}

it('refuses exports without the export permissions', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->get('/api/v1/exports/employees.xlsx')
        ->assertForbidden();

    $this->get('/api/v1/exports/compliance.xlsx')->assertForbidden();
});

it('downloads a real xlsx file', function () {
    $response = $this->actingAs($this->exporter)->get('/api/v1/exports/employees.xlsx')->assertOk();

    expect($response->headers->get('content-type'))->toContain('spreadsheetml')
        ->and($response->headers->get('content-disposition'))->toContain('employees-2026-12-15.xlsx');
});

it('exports the employee list with the current filters, only from projects the user may export', function () {
    Excel::fake();

    $this->actingAs($this->exporter)->get('/api/v1/exports/employees.xlsx?sort=full_name')->assertOk();

    Excel::assertDownloaded('employees-2026-12-15.xlsx', function (EmployeesExport $export) {
        $rows = exportRows($export);
        // P200 is visible to the user but not exportable; sorted by name.
        expect(array_column($rows, 0))->toBe(['E002', 'E003', 'E001'])
            ->and($rows[2][1])->toBe('Ravi Kumar')
            ->and($rows[2][7])->toBe('P172C')
            ->and($rows[2][11])->toBe('Due soon')
            ->and($export->headings())->not->toContain('Passport');

        return true;
    });

    $this->get('/api/v1/exports/employees.xlsx?search=Ravi&status[]=active')->assertOk();
    Excel::assertDownloaded('employees-2026-12-15.xlsx', fn (EmployeesExport $export) => array_column(exportRows($export), 0) === ['E001']);
});

it('exports everything for a company-wide exporter', function () {
    Excel::fake();

    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'employees.list.export', 'safety.compliance.export']))->get('/api/v1/exports/employees.xlsx')->assertOk();

    Excel::assertDownloaded('employees-2026-12-15.xlsx', fn (EmployeesExport $export) => count(exportRows($export)) === 4);
});

it('logs every export with its filters and row count', function () {
    Excel::fake();

    $this->actingAs($this->exporter)->get('/api/v1/exports/employees.xlsx?search=Ravi')->assertOk();

    $log = SensitiveAccessLog::query()->sole();
    expect($log->action)->toBe(SensitiveAction::Export)
        ->and($log->user_id)->toBe($this->exporter->id)
        ->and($log->context)->toBe(['export' => 'employees', 'filters' => ['search' => 'Ravi'], 'rows' => 1]);
});

it('builds the compliance report: summary per project and one row per active employee', function () {
    Excel::fake();

    $this->actingAs($this->exporter)->get('/api/v1/exports/compliance.xlsx')->assertOk();

    Excel::assertDownloaded('compliance-2026-12-15.xlsx', function (ComplianceExport $export) {
        [$summary, $detail] = $export->sheets();
        expect($summary)->toBeInstanceOf(ComplianceSummarySheet::class)
            ->and($detail)->toBeInstanceOf(ComplianceDetailSheet::class);

        $rows = $summary->array();
        // P172C: 2 active (the leaver is not tracked), 1 due soon, 1 missing; then the total row.
        expect($rows)->toHaveCount(2)
            ->and(array_slice($rows[0], 0, 7))->toBe(['P172C', $this->p1->name, 2, 0, 1, 0, 1])
            ->and($rows[1][0])->toBe('Total');

        $employees = exportRows($detail);
        expect(array_column($employees, 1))->toEqualCanonicalizing(['E001', 'E002'])
            ->and(collect($employees)->firstWhere(1, 'E002')[4])->toBe('Missing');

        return true;
    });

    expect(SensitiveAccessLog::query()->sole()->context['export'])->toBe('compliance');
});

it('validates the filters', function () {
    $this->actingAs($this->exporter)
        ->getJson('/api/v1/exports/employees.xlsx?compliance=bogus')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('compliance');
});
