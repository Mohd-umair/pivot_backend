<?php

declare(strict_types=1);

use App\Contracts\Erp\EmployeeSource;
use App\Enums\EmployeeStatus;
use App\Exports\ErpSyncErrorsExport;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\ErpSyncError;
use App\Models\ErpSyncRun;
use App\Models\HelmetTag;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;
use Maatwebsite\Excel\Facades\Excel;

/*
| The ERP is replaced by an in-memory source with the same row shape as the
| AXOLON view (app field names, dates as "Y-m-d").
*/

final class FakeErpSource implements EmployeeSource
{
    /** @param list<array<string, mixed>> $rows @param array<string, array{to_project_code: string, date: string}> $transfers */
    public function __construct(public array $rows = [], public array $transfers = []) {}

    public function ping(): void {}

    public function chunks(int $size): iterable
    {
        foreach (array_chunk($this->rows, $size) as $chunk) {
            yield $chunk;
        }
    }

    public function duplicateEmployeeNumbers(): array
    {
        $counts = array_count_values(array_map(fn (array $r): string => mb_strtoupper((string) $r['employee_no']), $this->rows));

        return array_keys(array_filter($counts, fn (int $n): bool => $n > 1));
    }

    public function latestTransfers(): array
    {
        return $this->transfers;
    }
}

/** @return array<string, mixed> */
function erpRow(string $no, array $overrides = []): array
{
    return [
        'employee_no' => $no,
        'full_name' => "Worker {$no}",
        'status' => 'Active',
        'contract_type' => 'Labour',
        'project_code' => 'P172C',
        'project_name' => 'Saadiyat Villas',
        'position' => 'Mason',
        'department' => null,
        'nationality' => null,
        'date_of_birth' => '1990-05-01',
        'joining_date' => '2024-01-15',
        'passport_no' => null,
        'passport_expiry' => null,
        'emirates_id_no' => null,
        ...$overrides,
    ];
}

function fakeErp(array $rows, array $transfers = []): FakeErpSource
{
    $source = new FakeErpSource($rows, $transfers);
    app()->instance(EmployeeSource::class, $source);

    return $source;
}

beforeEach(function () {
    pivotCompany();
    $this->p172 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C', 'name' => 'Saadiyat Villas']);
    Position::query()->create(['title' => 'Mason']);
});

it('adds new ERP employees with an assignment and a helmet tag', function () {
    fakeErp([erpRow('70001'), erpRow('70002', ['contract_type' => 'Staff'])]);

    $this->artisan('erp:sync')->assertSuccessful();

    $run = ErpSyncRun::query()->sole();
    expect($run->status->value)->toBe('completed')
        ->and($run->counts)->toMatchArray(['read' => 2, 'created' => 2, 'failed' => 0])
        ->and(Employee::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and(EmployeeAssignment::query()->whereNull('end_date')->count())->toBe(2)
        ->and(HelmetTag::query()->active()->count())->toBe(2)
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '70001')->value('erp_row_hash'))->not->toBeNull();
});

it('skips unchanged employees on the next run', function () {
    fakeErp([erpRow('70001')]);
    $this->artisan('erp:sync')->assertSuccessful();
    $this->artisan('erp:sync')->assertSuccessful();

    expect(ErpSyncRun::query()->latest('id')->first()->counts)->toMatchArray(['unchanged' => 1, 'updated' => 0, 'created' => 0]);
});

it('lets the ERP win for its fields but never wipes a value with an empty one', function () {
    $employee = Employee::factory()->create([
        'company_id' => pivotCompany()->id, 'employee_no' => '70001', 'full_name' => 'Old Name',
        'current_project_id' => $this->p172->id, 'blood_group' => 'O+', 'date_of_birth' => '1980-01-01',
    ]);
    fakeErp([erpRow('70001', ['full_name' => 'New Name', 'date_of_birth' => null])]);

    $this->artisan('erp:sync')->assertSuccessful();

    $employee->refresh();
    expect($employee->full_name)->toBe('New Name')
        ->and($employee->date_of_birth?->toDateString())->toBe('1980-01-01')
        ->and($employee->blood_group?->value)->toBe('O+');
});

it('transfers to the ERP project on the ERP transfer date', function () {
    fakeErp([erpRow('70001')]);
    $this->artisan('erp:sync')->assertSuccessful();

    fakeErp(
        [erpRow('70001', ['project_code' => 'P200', 'project_name' => 'Corniche Tower'])],
        ['70001' => ['to_project_code' => 'P200', 'date' => '2025-02-10']],
    );
    $this->artisan('erp:sync')->assertSuccessful();

    $employee = Employee::query()->withoutGlobalScopes()->where('employee_no', '70001')->sole();
    $open = EmployeeAssignment::query()->where('employee_id', $employee->id)->whereNull('end_date')->sole();
    expect(Project::query()->where('code', 'P200')->value('name'))->toBe('Corniche Tower')
        ->and($open->project_id)->toBe($employee->current_project_id)
        ->and($open->start_date->toDateString())->toBe('2025-02-10')
        ->and(ErpSyncRun::query()->latest('id')->first()->counts['transferred'])->toBe(1);
});

it('marks leavers as left and stops their helmet tag', function () {
    fakeErp([erpRow('70001')]);
    $this->artisan('erp:sync')->assertSuccessful();

    fakeErp([erpRow('70001', ['status' => 'Terminated'])]);
    $this->artisan('erp:sync')->assertSuccessful();

    $employee = Employee::query()->withoutGlobalScopes()->where('employee_no', '70001')->sole();
    expect($employee->status)->toBe(EmployeeStatus::Left)
        ->and(HelmetTag::query()->active()->count())->toBe(0)
        ->and(ErpSyncRun::query()->latest('id')->first()->counts['left'])->toBe(1);
});

it('does not add people who already left or whose status is unknown, and reports duplicates', function () {
    fakeErp([
        erpRow('70001', ['status' => 'Resigned']),
        erpRow('70002'), erpRow('70002', ['full_name' => 'Twin']),
        erpRow('70003', ['status' => 'Mystery']),
    ]);

    $this->artisan('erp:sync')->assertSuccessful();

    $run = ErpSyncRun::query()->sole();
    expect($run->counts)->toMatchArray(['not_added_left' => 1, 'created' => 0, 'failed' => 3, 'incomplete' => 0])
        ->and(Employee::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(ErpSyncError::query()->where('employee_no', '70002')->count())->toBe(2)
        ->and(ErpSyncError::query()->where('employee_no', '70003')->value('message'))->toContain('"Mystery"')
        ->and(ErpSyncError::query()->where('employee_no', '70003')->value('row_skipped'))->toBeTrue();
});

it('understands nationality words like INDIAN and names the holder of a clashing passport', function () {
    $india = Nationality::query()->create(['iso2' => 'IN', 'name' => 'India']);
    fakeErp([
        erpRow('70001', ['nationality' => 'INDIAN', 'passport_no' => 'N1234567']),
        erpRow('70002', ['nationality' => 'Sri Lankan', 'passport_no' => 'N1234567']),
        erpRow('70003', ['nationality' => 'Kingdom of Saudi Arabia']),
        erpRow('70004', ['nationality' => 'BENINOISE']),
    ]);
    $saudi = Nationality::query()->create(['iso2' => 'SA', 'name' => 'Saudi Arabia']);
    $benin = Nationality::query()->create(['iso2' => 'BJ', 'name' => 'Benin']);

    $this->artisan('erp:sync')->assertSuccessful();

    expect(Employee::query()->withoutGlobalScopes()->where('employee_no', '70001')->value('nationality_id'))->toBe($india->id)
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '70003')->value('nationality_id'))->toBe($saudi->id)
        ->and(Employee::query()->withoutGlobalScopes()->where('employee_no', '70004')->value('nationality_id'))->toBe($benin->id)
        ->and(ErpSyncError::query()->where('employee_no', '70002')->pluck('message')->all())->toContain('This number is already registered to employee 70001.');
});

it('adds a worker with no project in the ERP without one, and places them once the ERP has one', function () {
    fakeErp([erpRow('70001', ['project_code' => null, 'project_name' => null])]);
    $this->artisan('erp:sync')->assertSuccessful();

    $employee = Employee::query()->withoutGlobalScopes()->where('employee_no', '70001')->sole();
    expect($employee->current_project_id)->toBeNull()
        ->and(EmployeeAssignment::query()->where('employee_id', $employee->id)->count())->toBe(0)
        ->and(HelmetTag::query()->active()->count())->toBe(1);

    fakeErp([erpRow('70001')]);
    $this->artisan('erp:sync')->assertSuccessful();

    expect($employee->refresh()->current_project_id)->toBe($this->p172->id);
});

it('does not add a worker with no project when that is switched off', function () {
    config(['erp.add_without_project' => false]);
    fakeErp([erpRow('70001', ['project_code' => null, 'project_name' => null])]);

    $this->artisan('erp:sync')->assertSuccessful();

    expect(Employee::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(ErpSyncError::query()->value('message'))->toContain('Project (work location) is empty');
});

it('saves nothing on a dry run', function () {
    fakeErp([erpRow('70001', ['project_code' => 'P300', 'project_name' => 'New Site'])]);

    $this->artisan('erp:sync', ['--dry-run' => true])->assertSuccessful();

    expect(ErpSyncRun::query()->sole()->counts['created'])->toBe(1)
        ->and(Employee::query()->withoutGlobalScopes()->count())->toBe(0)
        ->and(Project::query()->where('code', 'P300')->exists())->toBeFalse();
});

it('lists runs and their problems for erp.sync holders only, and starts a sync', function () {
    fakeErp([erpRow('70001', ['contract_type' => 'Temporary'])]);
    $admin = userWith(['erp.sync']);

    $this->actingAs(userWith(['employees.view']))->getJson('/api/v1/admin/erp-sync/runs')->assertForbidden();

    $id = $this->actingAs($admin)->postJson('/api/v1/admin/erp-sync/runs')->assertAccepted()->json('data.id');

    $runs = $this->actingAs($admin)->getJson('/api/v1/admin/erp-sync/runs')->assertOk();
    expect($runs->json('data.0.id'))->toBe($id)
        ->and($runs->json('data.0.status'))->toBe('completed')
        ->and($runs->json('data.0.errors_count'))->toBe(1)
        ->and($runs->json('meta.every_minutes'))->toBe(30);

    $this->actingAs($admin)->getJson("/api/v1/admin/erp-sync/runs/{$id}/errors")
        ->assertOk()
        ->assertJsonPath('data.0.employee_no', '70001')
        ->assertJsonPath('data.0.row_skipped', true);
});

it('refuses a second sync while one is running', function () {
    ErpSyncRun::query()->create(['company_id' => pivotCompany()->id, 'trigger' => 'manual', 'status' => 'running']);

    $this->actingAs(userWith(['erp.sync']))->postJson('/api/v1/admin/erp-sync/runs')
        ->assertUnprocessable()
        ->assertJsonPath('message', 'An ERP sync is already running. Wait for it to finish.');
});

it('exports every problem matching the search to Excel, for erp.sync holders only', function () {
    $run = ErpSyncRun::query()->create([
        'company_id' => pivotCompany()->id, 'trigger' => 'manual', 'status' => 'completed',
        'started_at' => '2026-12-22 10:00:00',
    ]);
    $run->errors()->createMany([
        ['employee_no' => '70001', 'field' => 'nationality', 'message' => 'Unknown nationality "X".', 'row_skipped' => false],
        ['employee_no' => '70002', 'field' => 'status', 'message' => 'Unknown status.', 'row_skipped' => true],
        ['employee_no' => '80003', 'field' => 'nationality', 'message' => 'Unknown nationality "Y".', 'row_skipped' => false],
    ]);

    $this->actingAs(userWith(['employees.view']))->get("/api/v1/admin/erp-sync/runs/{$run->public_id}/errors.xlsx")->assertForbidden();

    Excel::fake();
    $this->actingAs(userWith(['erp.sync']))->get("/api/v1/admin/erp-sync/runs/{$run->public_id}/errors.xlsx?search=nationality")->assertOk();

    Excel::assertDownloaded('erp-sync-problems-2026-12-22.xlsx', fn (ErpSyncErrorsExport $export) => iterator_to_array($export->generator(), false) === [
        ['70001', 'nationality', 'Unknown nationality "X".', 'Saved without this value'],
        ['80003', 'nationality', 'Unknown nationality "Y".', 'Saved without this value'],
    ]);
});
