<?php

declare(strict_types=1);

use App\Contracts\Attendance\PunchSource;
use App\Enums\EmployeeStatus;
use App\Exports\OtherSiteExport;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSync;
use App\Models\Employee;
use App\Models\Project;
use App\Services\Attendance\DeviceProjectSuggester;
use App\Services\Employees\EmployeeTransferService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

/** BioTime replaced by a list of [employee_no, serial, day, time]. Today is 2026-12-23. */
final class FakePunchSource implements PunchSource
{
    /** @var list<string> days asked for */
    public array $asked = [];

    /** @param list<array{string, string, string, 3?: string}> $punches @param list<array<string, mixed>> $devices */
    public function __construct(public array $punches, public array $devices, public ?string $failure = null) {}

    public function today(): string
    {
        return $this->failure === null ? '2026-12-23' : throw new RuntimeException($this->failure);
    }

    public function devices(string $since): array
    {
        return $this->devices;
    }

    public function day(string $day): array
    {
        $this->asked[] = $day;

        return array_values(array_map(
            fn (array $p): array => ['employee_no' => $p[0], 'serial' => $p[1], 'punches' => 1, 'last_punch_at' => "{$day} ".($p[3] ?? '07:00:00')],
            array_filter($this->punches, fn (array $p): bool => $p[2] === $day),
        ));
    }
}

/** @return array<string, mixed> */
function punchDevice(string $serial, ?string $name, string $area = 'Workers', bool $clockWrong = false): array
{
    return ['serial' => $serial, 'name' => $name, 'area' => $area, 'last_punch_at' => '2026-12-23 07:00:00', 'clock_wrong' => $clockWrong];
}

function fakePunches(array $punches, ?array $devices = null): FakePunchSource
{
    $source = new FakePunchSource($punches, $devices ?? [
        punchDevice('A', 'P-165 - Face L1'),
        punchDevice('B', 'P-172 - Face L1'),
        punchDevice('AB', 'P-165 to P-166 - Face'),
        punchDevice('HO', '8th Floor - 2', 'Head Office Staff'),
    ]);
    app()->instance(PunchSource::class, $source);

    return $source;
}

/** Copies the punches and confirms every suggested device project. */
function syncAndMap(): void
{
    test()->artisan('attendance:sync')->assertSuccessful();
    test()->actingAs(userWith(['attendance.devices']))->postJson('/api/v1/admin/attendance/devices/suggestions')->assertOk();
}

/** @return array<string, array<string, mixed>> report rows by employee number */
function awayRows(string $query = ''): array
{
    return collect(test()->actingAs(userWith(['attendance.view', 'employees.view']))
        ->getJson("/api/v1/attendance/other-site{$query}")->assertOk()->json('data'))
        ->keyBy('employee.employee_no')->all();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'Asia/Dubai'));
    [$this->p165, $this->p166, $this->p172] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P165', 'P166', 'P172'],
    );
    $this->worker = fn (string $no, ?Project $project = null): Employee => Employee::factory()->create([
        'company_id' => pivotCompany()->id, 'employee_no' => $no, 'current_project_id' => ($project ?? $this->p165)->id,
    ]);
});

it('reads project numbers from device names', function (string $name, array $codes) {
    $projects = collect(['P165', 'P-166', '167', 'P168', 'P172A', 'P172C', 'P156', 'P156A', 'M36'])
        ->map(fn (string $code, int $i): Project => (new Project)->forceFill(['id' => $i + 1, 'code' => $code, 'name' => 'Site']));
    $ids = (new DeviceProjectSuggester($projects))->suggest($name);

    expect($projects->whereIn('id', $ids)->pluck('code')->values()->all())->toBe($codes);
})->with([
    'plain' => ['P-165 - Face L1', ['P165']],
    'dash in the code' => ['P-166 - Face - L2', ['P-166']],
    'number-only code, range' => ['P-167 to P-170 - Face - 2', ['167', 'P168']],
    'no letter fits every letter' => ['P-172 - Face L5', ['P172A', 'P172C']],
    'letter' => ['P-156A - Face - L1', ['P156A']],
    'no letter, plain project exists' => ['P156 - L1', ['P156']],
    'other prefix' => ['M36 - Face', ['M36']],
    'office' => ['8th Floor - 2', []],
    'yard' => ['Scaffolding Yard - Face', []],
]);

it('lists workers whose latest punches are at another site, with the days in a row', function () {
    ($this->worker)('1');                 // two days at P172
    ($this->worker)('2');                 // at home
    ($this->worker)('3');                 // home and away on the same day
    ($this->worker)('4');                 // one day away after days at home
    ($this->worker)('5');                 // was away, back home now
    ($this->worker)('6', $this->p166);    // shared gate covers their own project
    ($this->worker)('7', $this->p172);    // shared gate, own project is another
    ($this->worker)('8');                 // office device is not counted
    fakePunches([
        ['1', 'A', '2026-12-18'], ['1', 'B', '2026-12-20'], ['1', 'B', '2026-12-22'],
        ['2', 'A', '2026-12-23'],
        ['3', 'A', '2026-12-23'], ['3', 'B', '2026-12-23', '15:00:00'],
        ['4', 'A', '2026-12-22'], ['4', 'B', '2026-12-23'],
        ['5', 'B', '2026-12-22'], ['5', 'A', '2026-12-23'],
        ['6', 'AB', '2026-12-23'],
        ['7', 'AB', '2026-12-23'],
        ['8', 'HO', '2026-12-23'],
        ['999', 'B', '2026-12-23'],
    ]);
    syncAndMap();

    $rows = awayRows();

    expect(array_map(fn (array $r): int => $r['days'], $rows))->toBe([1 => 2, 4 => 1, 7 => 1])
        ->and($rows['1']['since'])->toBe('2026-12-20')
        ->and($rows['1']['project']['code'])->toBe('P165')
        ->and($rows['1']['site']['projects'][0]['code'])->toBe('P172')
        ->and($rows['1']['last_punch_at'])->toBe('2026-12-22T03:00:00+00:00') // 07:00 in Dubai
        ->and(array_column($rows['7']['site']['projects'], 'code'))->toBe(['P165', 'P166'])
        ->and(array_keys(awayRows('?min_days=2')))->toBe([1])
        ->and(array_keys(awayRows('?search=4')))->toBe([4])
        ->and(array_keys(awayRows("?project={$this->p172->public_id}")))->toBe([1, 4, 7])
        ->and(array_keys(awayRows("?project={$this->p166->public_id}")))->toBe([7])
        ->and(AttendanceSync::query()->sole()->counts)->toMatchArray(['people' => 8, 'unknown_people' => 1, 'new_devices' => 4]);
});

it('counts the days only at the latest site', function () {
    $p180 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P180']);
    ($this->worker)('1', $p180);
    fakePunches([['1', 'A', '2026-12-21'], ['1', 'B', '2026-12-22'], ['1', 'B', '2026-12-23']]);
    syncAndMap();

    expect(awayRows()['1']['days'])->toBe(2);
});

it('includes workers without a project and leaves out those who left', function () {
    ($this->worker)('1')->forceFill(['current_project_id' => null])->save();
    ($this->worker)('2')->forceFill(['status' => EmployeeStatus::Left])->save();
    fakePunches([['1', 'B', '2026-12-23'], ['2', 'B', '2026-12-23']]);
    syncAndMap();

    $rows = awayRows();
    expect(array_keys($rows))->toBe([1])->and($rows['1']['project'])->toBeNull();
});

it('drops a worker from the list once they are transferred, without a new update', function () {
    $worker = ($this->worker)('1');
    fakePunches([['1', 'B', '2026-12-23']]);
    syncAndMap();
    expect(awayRows())->toHaveCount(1);

    app(EmployeeTransferService::class)->transfer($worker, $this->p172, CarbonImmutable::parse('2026-12-23'));

    expect(awayRows())->toBe([]);
});

it('shows only workers the user may see', function () {
    ($this->worker)('1');
    ($this->worker)('2', $this->p166);
    fakePunches([['1', 'B', '2026-12-23'], ['2', 'B', '2026-12-23']]);
    syncAndMap();

    $user = userWith(['attendance.view']);
    assignRole($user, makeRole(['employees.view'], 'Site'), $this->p166);

    expect($this->actingAs($user)->getJson('/api/v1/attendance/other-site')->assertOk()->json('data.*.employee.employee_no'))->toBe(['2']);
});

it('reads all kept days first, then only the last days, and does not double anything', function () {
    ($this->worker)('1');
    $source = fakePunches([['1', 'B', '2026-12-23']]);

    $this->artisan('attendance:sync')->assertSuccessful();
    expect($source->asked)->toHaveCount(14)->and($source->asked[0])->toBe('2026-12-10');

    $source->asked = [];
    $this->artisan('attendance:sync')->assertSuccessful();
    expect($source->asked)->toBe(['2026-12-21', '2026-12-22', '2026-12-23'])
        ->and(DB::table('attendance_days')->count())->toBe(1);
});

it('reads the days missed while no update ran', function () {
    AttendanceSync::query()->create(['company_id' => pivotCompany()->id, 'status' => 'completed', 'started_at' => '2026-12-18 08:00:00']);
    $source = fakePunches([]);

    $this->artisan('attendance:sync')->assertSuccessful();

    expect($source->asked[0])->toBe('2026-12-16');
});

it('hides server details when BioTime cannot be read', function () {
    app()->instance(PunchSource::class, new FakePunchSource([], [], 'Login failed for user secret_login at 10.1.1.1'));

    $this->artisan('attendance:sync')->assertFailed();

    $sync = $this->actingAs(userWith(['attendance.devices']))->getJson('/api/v1/admin/attendance/devices')->assertOk()->json('sync');
    expect($sync['failed_message'])->toContain('could not be read')->not->toContain('secret_login')
        ->and($sync['running'])->toBeFalse();
});

it('suggests projects, sets them, and keeps what an admin chose', function () {
    fakePunches([]);
    $this->artisan('attendance:sync')->assertSuccessful();
    $admin = userWith(['attendance.devices']);

    $devices = collect($this->actingAs($admin)->getJson('/api/v1/admin/attendance/devices')->assertOk()->json('data'))->keyBy('serial');
    expect($devices['A']['suggested'])->toBe([$this->p165->public_id])
        ->and($devices['A']['projects'])->toBe([])
        ->and($devices['A']['counted'])->toBeTrue()
        ->and($devices['HO']['counted'])->toBeFalse();

    $this->actingAs($admin)->patchJson("/api/v1/admin/attendance/devices/{$devices['A']['id']}", [
        'counted' => true, 'projects' => [$this->p172->public_id],
    ])->assertOk()->assertJsonPath('data.projects.0.code', 'P172');

    $this->actingAs($admin)->postJson('/api/v1/admin/attendance/devices/suggestions')->assertOk()->assertJsonPath('data.set', 2);

    $codes = AttendanceDevice::query()->with('projects')->get()->mapWithKeys(fn (AttendanceDevice $d) => [$d->serial => $d->projects->pluck('code')->all()])->all();
    expect($codes)->toEqual(['A' => ['P172'], 'B' => ['P172'], 'AB' => ['P165', 'P166'], 'HO' => []]);
});

it('flags a device renamed after its project was set, and one with a wrong clock', function () {
    fakePunches([], [punchDevice('A', 'P-165 - Face L1')]);
    syncAndMap();
    fakePunches([], [punchDevice('A', 'P-172 - Face L9', clockWrong: true)]);
    $this->artisan('attendance:sync')->assertSuccessful();

    $device = $this->actingAs(userWith(['attendance.devices']))->getJson('/api/v1/admin/attendance/devices')->json('data.0');

    expect($device['name_changed'])->toBeTrue()->and($device['clock_wrong'])->toBeTrue()
        ->and($device['projects'][0]['code'])->toBe('P165');
});

it('asks whether a device was moved when most workers there belong to other projects', function () {
    foreach (range(1, 12) as $no) {
        ($this->worker)((string) $no, $no <= 8 ? $this->p172 : $this->p165);
    }
    ($this->worker)('20', $this->p172);
    // A: 8 of 12 from P172. B: all from P172, its own project. AB: one stray worker says nothing.
    $punches = array_map(fn (int $no): array => [(string) $no, 'A', '2026-12-23'], range(1, 12));
    fakePunches([...$punches, ...array_map(fn (array $p): array => [$p[0], 'A', '2026-12-22'], $punches), ['20', 'B', '2026-12-23'], ['20', 'AB', '2026-12-23']]);
    syncAndMap();
    $admin = userWith(['attendance.devices']);
    $hints = fn () => collect($this->actingAs($admin)->getJson('/api/v1/admin/attendance/devices')->assertOk()->json('data'))->pluck('maybe_moved', 'serial');

    expect($hints()['A'])->toMatchArray(['workers' => 12, 'others' => 8])
        ->and(array_column($hints()['A']['projects'], 'code'))->toBe(['P172'])
        ->and($hints()['B'])->toBeNull()->and($hints()['AB'])->toBeNull()->and($hints()['HO'])->toBeNull();

    // Shared gate: both projects ticked, no question any more.
    AttendanceDevice::query()->where('serial', 'A')->sole()->projects()->sync([$this->p165->id, $this->p172->id]);
    expect($hints()['A'])->toBeNull();
});

it('refuses a project of another company', function () {
    fakePunches([]);
    $this->artisan('attendance:sync')->assertSuccessful();
    $device = AttendanceDevice::query()->firstOrFail();

    $this->actingAs(userWith(['attendance.devices']))->patchJson("/api/v1/admin/attendance/devices/{$device->public_id}", [
        'counted' => true, 'projects' => [Project::factory()->create()->public_id],
    ])->assertUnprocessable()->assertJsonValidationErrors('projects');
});

it('checks permissions, company-wide only', function () {
    $viewer = userWith(['attendance.view', 'employees.view']);
    $siteOnly = userWith(['attendance.devices'], $this->p165);

    $this->actingAs($viewer)->getJson('/api/v1/attendance/other-site')->assertOk();
    $this->actingAs($viewer)->getJson('/api/v1/admin/attendance/devices')->assertForbidden();
    $this->actingAs($viewer)->postJson('/api/v1/admin/attendance/sync')->assertForbidden();
    $this->actingAs($siteOnly)->getJson('/api/v1/attendance/other-site')->assertForbidden();
    $this->actingAs(userWith(['employees.view']))->getJson('/api/v1/attendance/other-site')->assertForbidden();
});

it('updates from the app and refuses a second update while one runs', function () {
    fakePunches([]);
    $admin = userWith(['attendance.devices']);

    $this->actingAs($admin)->postJson('/api/v1/admin/attendance/sync')->assertAccepted();
    expect(AttendanceSync::query()->sole()->status->value)->toBe('completed');

    AttendanceSync::query()->create(['company_id' => pivotCompany()->id, 'status' => 'running']);
    $this->actingAs($admin)->postJson('/api/v1/admin/attendance/sync')->assertUnprocessable();

    $this->travel(2)->hours(); // a crashed update does not block for ever
    $this->actingAs($admin)->postJson('/api/v1/admin/attendance/sync')->assertAccepted();
});

it('exports the same rows to Excel', function () {
    ($this->worker)('1')->forceFill(['full_name' => 'Ali Khan'])->save();
    fakePunches([['1', 'B', '2026-12-22'], ['1', 'B', '2026-12-23']]);
    syncAndMap();
    Excel::fake();

    $this->actingAs(userWith(['attendance.view', 'employees.view']))->get('/api/v1/attendance/other-site.xlsx?min_days=2')->assertOk();

    Excel::assertDownloaded('at-another-site-2026-12-23.xlsx', function (OtherSiteExport $export): bool {
        $rows = iterator_to_array($export->generator(), false);

        return count($rows) === 1 && array_slice($rows[0], 0, 2) === ['1', 'Ali Khan'] && $rows[0][5] === 'P172' && $rows[0][7] === 2;
    });
});
