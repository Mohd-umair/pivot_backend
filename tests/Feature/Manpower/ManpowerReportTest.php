<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\LabourTrade;
use App\Models\AbsentConfirmation;
use App\Models\Employee;
use App\Models\LabourSupplier;
use App\Models\Position;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->travelTo('2026-12-29 06:00:00'); // 10:00 in Dubai
    $company = pivotCompany()->id;
    $this->site = Project::factory()->create(['company_id' => $company, 'code' => 'P164']);
    $this->other = Project::factory()->create(['company_id' => $company, 'code' => 'P165']);
    $this->foreman = userWith([...MANPOWER_TEAM], $this->site);
    $this->timekeeper = userWith([...MANPOWER_VIEW], $this->site);
    $this->head = userWith([...MANPOWER_ABSENT], $this->site);
    $this->zone = ProjectZone::query()->create(['project_id' => $this->site->id, 'name' => 'Zone A']);
    $this->supplier = LabourSupplier::query()->create(['company_id' => $company, 'name' => '=Demo Supplier']);

    foreach (['101' => 'MASON (BLOCK)-B', '102' => 'STEEL FIXER-A', '103' => 'CHARGE HAND (MASON)', '104' => 'LABOUR'] as $no => $title) {
        $this->{"r{$no}"} = Employee::factory()->create([
            'company_id' => $company, 'employee_no' => (string) $no, 'full_name' => "Worker {$no}", 'contract_type' => ContractType::Labour,
            'current_project_id' => $this->site->id, 'joining_date' => '2026-01-01',
            'position_id' => Position::query()->firstOrCreate(['title' => $title])->id,
        ]);
    }
    $this->hired = SupplierWorker::query()->create([
        'company_id' => $company, 'labour_supplier_id' => $this->supplier->id, 'project_id' => $this->site->id, 'punch_no' => '285001', 'name' => 'Hired One', 'trade' => 'Block Mason',
    ]);
});

/** @param array<string, mixed> $over */
function reportDay(Employee|SupplierWorker $who, array $over = []): void
{
    $employee = $who instanceof Employee;
    DB::table('attendance_work_days')->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => $who->company_id, 'punch_no' => $employee ? $who->employee_no : $who->punch_no,
        'employee_id' => $employee ? $who->id : null, 'supplier_worker_id' => $employee ? null : $who->id, 'project_id' => test()->site->id,
        'work_date' => '2026-12-28', 'shift' => 'day', 'in_at' => '2026-12-28 02:00:00', 'out_at' => '2026-12-28 12:00:00', 'minutes' => 600,
        'punches' => 2, 'is_incomplete' => false, ...$over,
    ]);
}

/**
 * @param  array<string, mixed>  $data
 * @return TestResponse<Response>
 */
function askReport(string $method, string $path, User $user, array $data = []): TestResponse
{
    $data = ['project' => test()->site->public_id, 'date' => '2026-12-28', ...$data];

    return test()->actingAs($user)->json($method, "/api/v1/manpower/report{$path}".($method === 'GET' ? '?'.http_build_query($data) : ''), $method === 'GET' ? [] : $data);
}

it('makes the report from the punches and the teams', function () {
    reportDay($this->r101);
    reportDay($this->r102);
    reportDay($this->r103, ['out_at' => null, 'minutes' => null, 'is_incomplete' => true]);
    reportDay($this->hired);
    reportDay($this->r101, ['work_date' => '2026-12-02', 'minutes' => 540]);
    reportDay($this->r101, ['work_date' => '2026-11-30']); // another month
    reportDay($this->r102, ['work_date' => '2026-12-27', 'project_id' => $this->other->id]);
    $this->actingAs($this->foreman)->postJson('/api/v1/manpower/team', [
        'project' => $this->site->public_id, 'date' => '2026-12-28', 'until' => '2026-12-28', 'people' => ['101', '285001'], 'zone' => $this->zone->public_id, 'category' => 'rework',
    ])->assertOk();
    $this->actingAs($this->foreman)->postJson('/api/v1/manpower/team/send', ['project' => $this->site->public_id, 'date' => '2026-12-28'])->assertNoContent();

    $data = askReport('GET', '', $this->timekeeper)->assertOk()->json('data');

    expect($data['own'])->toBe(['people' => 3, 'minutes' => 1200])
        ->and($data['supplier'])->toBe(['people' => 1, 'minutes' => 600])
        ->and($data['no_hours'])->toBe(1)
        ->and($data['teams'])->toBe(['approved' => 0, 'sent' => 1, 'returned' => 0, 'not_sent' => 0])
        ->and($data['trades']['mason'])->toBe(['people' => 2, 'minutes' => 1200])
        ->and($data['trades']['other'])->toBe(['people' => 1, 'minutes' => 0]) // the charge hand
        ->and($data)->not->toHaveKey('people')
        ->and(collect($data['rows'])->map(fn (array $r) => [$r['foreman'], $r['status'], $r['supplier'], $r['zone'], $r['category'], $r['total']['people']])->all())->toBe([
            [$this->foreman->name, 'sent', null, 'Zone A', 'Rework', 1],
            [$this->foreman->name, 'sent', '=Demo Supplier', 'Zone A', 'Rework', 1],
            [null, null, null, null, null, 2],
        ])
        ->and(array_column($data['categories'], 'category'))->toBe(['Rework', null])
        ->and($data['month'])->toBe([
            ['date' => '2026-12-02', 'own' => ['people' => 1, 'minutes' => 540], 'supplier' => ['people' => 0, 'minutes' => 0]],
            ['date' => '2026-12-28', 'own' => ['people' => 3, 'minutes' => 1200], 'supplier' => ['people' => 1, 'minutes' => 600]],
        ]);
});

it('adds the people up by package when work areas are part of a package', function () {
    reportDay($this->r101);
    reportDay($this->r102);
    reportDay($this->hired);
    $choose = fn (array $people, ProjectZone $zone) => $this->actingAs($this->foreman)->postJson('/api/v1/manpower/team', [
        'project' => $this->site->public_id, 'date' => '2026-12-28', 'until' => '2026-12-28', 'people' => $people, 'zone' => $zone->public_id, 'category' => 'direct',
    ])->assertOk();
    $choose(['101', '285001'], $this->zone);

    // No work area is part of a package: nothing by package, on screen or in the Excel file.
    expect(askReport('GET', '', $this->timekeeper)->assertOk()->json('data.packages'))->toBe([]);

    $second = ProjectPackage::query()->create(['project_id' => $this->site->id, 'name' => 'Retail', 'sort_order' => 2]);
    $first = ProjectPackage::query()->create(['project_id' => $this->site->id, 'name' => 'Package T1', 'sort_order' => 1]);
    $this->zone->update(['package_id' => $first->id]);
    $podium = ProjectZone::query()->create(['project_id' => $this->site->id, 'name' => 'Podium', 'package_id' => $second->id]);

    $sum = fn (int $people): array => ['people' => $people, 'minutes' => $people * 600];
    expect(askReport('GET', '', $this->timekeeper)->assertOk()->json('data.packages'))->toBe([
        ['package' => 'Package T1', 'own' => $sum(1), 'supplier' => $sum(1)],
        ['package' => 'Retail', 'own' => $sum(0), 'supplier' => $sum(0)],
        ['package' => null, 'own' => $sum(1), 'supplier' => $sum(0)], // in no team
    ]);

    $choose(['102'], $podium);
    expect(askReport('GET', '', $this->timekeeper)->json('data.packages'))->toBe([
        ['package' => 'Package T1', 'own' => $sum(1), 'supplier' => $sum(1)],
        ['package' => 'Retail', 'own' => $sum(1), 'supplier' => $sum(0)],
        ['package' => null, 'own' => $sum(0), 'supplier' => $sum(0)],
    ]);

    $file = askReport('GET', '/export.xlsx', userWith(['manpower.report.view', 'manpower.report.export'], $this->site))->assertOk();
    $book = IOFactory::load($file->baseResponse->getFile()->getPathname());
    expect($book->getSheetNames())->toBe(['Daily manpower', 'By category', 'By package', 'Month so far', 'People'])
        ->and(array_values(array_intersect(array_column($book->getSheetByName('By package')?->toArray() ?? [], 0), ['Package T1', 'Retail', 'No package (or in no team)', 'Total'])))
        ->toBe(['Package T1', 'Retail', 'No package (or in no team)', 'Total']);
});

it('counts someone at a shared gate only where a foreman chose them', function () {
    reportDay($this->r101, ['project_id' => null]);

    expect(askReport('GET', '', $this->timekeeper)->json('data.own.people'))->toBe(0);

    DB::table('manpower_allocations')->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => $this->site->company_id, 'punch_no' => '101', 'employee_id' => $this->r101->id,
        'work_date' => '2026-12-28', 'foreman_id' => $this->foreman->id, 'project_id' => $this->site->id, 'category' => 'direct',
    ]);
    DB::table('manpower_allocations')->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => $this->site->company_id, 'punch_no' => '104', 'employee_id' => $this->r104->id,
        'work_date' => '2026-12-28', 'foreman_id' => $this->foreman->id, 'project_id' => $this->site->id, 'category' => 'direct',
    ]);
    $data = askReport('GET', '', $this->timekeeper)->json('data');
    expect($data['own']['people'])->toBe(1)->and($data['left_out']['no_punch'])->toBe(1)->and($data['month'][0]['own']['people'])->toBe(1);
});

it('lists who was absent and keeps the list that was confirmed', function () {
    reportDay($this->r101);
    reportDay($this->r102, ['project_id' => $this->other->id]); // worked elsewhere
    $this->r103->update(['status' => EmployeeStatus::OnLeave]);

    $list = askReport('GET', '/absent', $this->head)->assertOk()->json('data');
    expect(array_column($list['people'], 'punch_no'))->toBe(['104', '285001'])
        ->and([$list['on_leave'], $list['elsewhere'], $list['present'], $list['confirmation']])->toBe([1, 1, 1, null]);

    askReport('POST', '/absent', $this->head, ['people' => 5])->assertJsonValidationErrors('people');
    askReport('POST', '/absent', $this->head, ['people' => 2, 'date' => '2026-12-29'])->assertJsonValidationErrors('date');
    askReport('POST', '/absent', $this->head, ['people' => 2])->assertOk()
        ->assertJsonPath('data.confirmation.by', $this->head->name)->assertJsonPath('data.confirmation.added', []);

    // A punch that arrives later takes a person off the list; the confirmed one stays.
    reportDay($this->r104);
    askReport('GET', '/absent', $this->head)->assertJsonPath('data.confirmation.removed', ['Worker 104'])->assertJsonPath('data.confirmation.people', 2);
    askReport('POST', '/absent', $this->head, ['people' => 1])->assertOk()->assertJsonPath('data.confirmation.removed', []);
    expect(AbsentConfirmation::query()->count())->toBe(2);
});

it('keeps the report and the confirmation to the right people and projects', function () {
    askReport('GET', '', userWith([...MANPOWER_TEAM], $this->site))->assertForbidden();
    askReport('GET', '', $this->timekeeper, ['project' => $this->other->public_id])->assertJsonValidationErrors('project');
    askReport('POST', '/absent', $this->timekeeper, ['people' => 5])->assertForbidden();
    askReport('GET', '/options', $this->timekeeper)->assertJsonCount(1, 'data.projects');
});

it('gives the report as Excel with the trade columns of the form', function () {
    reportDay($this->r101);
    reportDay($this->hired);

    $file = askReport('GET', '/export.xlsx', $this->timekeeper)->assertOk()->assertDownload('daily-manpower-p164-2026-12-28.xlsx');
    $book = IOFactory::load($file->baseResponse->getFile()->getPathname());
    expect($book->getSheetNames())->toBe(['Daily manpower', 'By category', 'Month so far', 'People', 'Absent']);

    $rows = $book->getSheet(0)->toArray();
    $head = array_search('S.No', array_column($rows, 0), true);
    expect(array_values(array_filter($rows[$head])))->toBe(['S.No', 'Labour', 'Foreman', 'Team', 'Work area', 'Category', 'Carpenter', 'Steel Fixer', 'Scaffolder', 'Mason', 'Helper', 'Other', 'Total'])
        ->and($rows[$head + 2][1])->toBe('Pivot')
        ->and($rows[$head + 3][1])->toBe('=Demo Supplier') // text, not a formula
        ->and((float) $rows[$head + 4][12])->toBe(2.0)->and((float) $rows[$head + 4][13])->toBe(20.0);
});

it('finds the trade column from a position or trade', function (string $title, LabourTrade $trade) {
    expect(LabourTrade::fromTitle($title))->toBe($trade);
})->with([
    ['MASON (PLASTER)-B', LabourTrade::Mason], ['Block mason', LabourTrade::Mason], ['Steelfixer', LabourTrade::SteelFixer],
    ['WELDER (SCAFFOLDING)-A', LabourTrade::Other], ['CHARGE HAND (CARPENTER)', LabourTrade::Other], ['CHARGE HAND (LABOUR)', LabourTrade::Other],
    ['HSE HELPER', LabourTrade::Helper], ['LABOUR', LabourTrade::Helper], ['ELECTRICIAN-B', LabourTrade::Other], ['', LabourTrade::Other],
]);

it('leaves the absent list out of the Excel file of someone who may not see it', function () {
    reportDay($this->r101);
    $sheets = function (array $permissions): array {
        $file = askReport('GET', '/export.xlsx', userWith($permissions, $this->site))->assertOk()->baseResponse->getFile();

        return IOFactory::load($file->getPathname())->getSheetNames();
    };

    expect($sheets(['manpower.report.export']))->toHaveCount(4)->not->toContain('Absent')
        ->and($sheets(['manpower.report.export', 'manpower.absent.view']))->toHaveCount(5)->toContain('Absent');
});
