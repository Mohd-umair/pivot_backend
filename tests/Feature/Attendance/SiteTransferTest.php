<?php

declare(strict_types=1);

use App\Contracts\Attendance\PunchSource;
use App\Contracts\Erp\EmployeeSource;
use App\Contracts\Settings\SettingsRepository;
use App\Enums\EmployeeStatus;
use App\Enums\SiteTransferStatus;
use App\Models\AttendanceDevice;
use App\Models\AttendanceSync;
use App\Models\Employee;
use App\Models\EmployeeAssignment;
use App\Models\Project;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Services\Attendance\DeviceProjectSuggester;
use App\Services\Employees\EmployeeTransferService;
use App\Services\Erp\ApprovedTransferHold;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Schema;

/** BioTime with three devices: P165, P172, and a gate shared by P165 and P166. */
final class TransferPunches implements PunchSource
{
    /** @param list<array{string, string, string}> $punches [employee_no, serial, day] */
    public function __construct(public array $punches) {}

    public function today(): string
    {
        return now('Asia/Dubai')->toDateString();
    }

    public function devices(string $since): array
    {
        return array_map(
            static fn (string $serial, string $name): array => ['serial' => $serial, 'name' => $name, 'area' => 'Workers', 'last_punch_at' => null, 'clock_wrong' => false],
            ['A', 'B', 'AB'], ['P-165 - Face', 'P-172 - Face', 'P-165 to P-166 - Face'],
        );
    }

    public function day(string $day): array
    {
        return array_values(array_map(
            static fn (array $p): array => ['employee_no' => $p[0], 'serial' => $p[1], 'punches' => 1, 'last_punch_at' => "{$day} 07:00:00"],
            array_filter($this->punches, static fn (array $p): bool => $p[2] === $day),
        ));
    }

    public function punches(string $day): array
    {
        return [];
    }
}

/** One attendance update; the given days are December 2026, e.g. ['1', 'B', 22, 23]. */
function transferSync(array ...$stays): void
{
    $punches = [];
    foreach ($stays as $stay) {
        foreach (array_slice($stay, 2) as $day) {
            $punches[] = [$stay[0], $stay[1], sprintf('2026-12-%02d', $day)];
        }
    }
    app()->instance(PunchSource::class, new TransferPunches($punches));
    test()->artisan('attendance:sync')->assertSuccessful();
}

/** @return array<string, array<string, mixed>> rows by employee number */
function transferRows(User $user, string $query = ''): array
{
    return collect(test()->actingAs($user)->getJson("/api/v1/attendance/transfer-requests{$query}")->assertOk()->json('data'))
        ->keyBy('employee.employee_no')->all();
}

function onDay(int $day): void
{
    test()->travelTo(CarbonImmutable::parse(sprintf('2026-12-%02d 10:00', $day), 'Asia/Dubai'));
}

beforeEach(function () {
    config(['attendance.transfer_requests' => true]);
    onDay(23);
    [$this->p165, $this->p166, $this->p172] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P165', 'P166', 'P172'],
    );
    $this->worker = function (string $no, ?Project $project = null): Employee {
        $employee = Employee::factory()->create(['company_id' => pivotCompany()->id, 'employee_no' => $no, 'current_project_id' => ($project ?? $this->p165)->id]);
        app(EmployeeTransferService::class)->start($employee, $project ?? $this->p165, CarbonImmutable::parse('2026-01-01'));

        return $employee;
    };
    // The devices and their projects are set up before the first punches arrive.
    transferSync();
    $suggester = new DeviceProjectSuggester(Project::query()->get());
    AttendanceDevice::query()->get()->each(fn (AttendanceDevice $d) => $d->projects()->sync($suggester->suggest((string) $d->name)));
    AttendanceSync::query()->forceDelete();
});

it('asks the new site for an OK after two days in a row, once', function () {
    ($this->worker)('1');
    ($this->worker)('2');
    $manager = userWith([...TRANSFER_REQUESTS], $this->p172);
    $other = userWith([...TRANSFER_REQUESTS], $this->p165);
    $head = userWith([...TRANSFER_REQUESTS]);

    transferSync(['1', 'B', 22, 23], ['2', 'B', 23], ['2', 'A', 22]);
    transferSync(['1', 'B', 22, 23], ['2', 'B', 23], ['2', 'A', 22]);

    $rows = transferRows($manager);
    expect(array_keys($rows))->toBe([1])
        ->and($rows['1'])->toMatchArray(['days' => 2, 'since' => '2026-12-22', 'status' => 'pending'])
        ->and($rows['1']['from_project']['code'])->toBe('P165')
        ->and($rows['1']['employee']['can_open'])->toBeFalse()
        ->and(array_column($rows['1']['choices'], 'code'))->toBe(['P172'])
        ->and(transferRows($other))->toBe([])
        ->and(array_keys(transferRows($head)))->toBe([1])
        ->and($manager->notifications()->count())->toBe(1)
        ->and($manager->notifications()->first()->data['sections'][0]['items'][0])->toMatchArray(['employee_no' => '1', 'label' => 'Working at P172', 'path' => '/attendance/transfers?search=1'])
        ->and($other->notifications()->count())->toBe(0)
        ->and($head->notifications()->count())->toBe(0)
        // Nobody moved.
        ->and(Employee::query()->where('current_project_id', $this->p172->id)->count())->toBe(0);
});

it('tells company-wide approvers when the site has nobody of its own', function () {
    ($this->worker)('1');
    $head = userWith([...TRANSFER_REQUESTS]);
    $inactive = userWith([...TRANSFER_REQUESTS], $this->p172);
    $inactive->forceFill(['is_active' => false])->save();

    transferSync(['1', 'B', 22, 23]);

    expect($head->notifications()->count())->toBe(1)->and($inactive->notifications()->count())->toBe(0);
});

it('uses the number of days from Settings', function () {
    ($this->worker)('1');
    app(SettingsRepository::class)->set('transfer_request_days', 3);

    transferSync(['1', 'B', 22, 23]);
    expect(SiteTransferRequest::query()->count())->toBe(0);
    $this->actingAs(userWith([...OTHER_SITE, ...EMPLOYEES_VIEW]))->getJson('/api/v1/attendance/other-site')->assertOk()
        ->assertJsonPath('totals', ['away' => 1, 'request' => 0])->assertJsonPath('request_days', 3);
    app('auth')->forgetGuards();

    onDay(24);
    transferSync(['1', 'B', 22, 23, 24]);
    expect(SiteTransferRequest::query()->sole()->days)->toBe(3);
});

it('transfers the worker when the new site presses OK, only once', function () {
    $worker = ($this->worker)('1');
    $manager = userWith([...TRANSFER_REQUESTS], $this->p172);
    transferSync(['1', 'B', 22, 23]);
    $id = SiteTransferRequest::query()->sole()->public_id;

    $this->actingAs($manager)->postJson("/api/v1/attendance/transfer-requests/{$id}/approve")->assertOk()
        ->assertJsonPath('data.status', 'approved')->assertJsonPath('data.to_project.code', 'P172');
    $this->postJson("/api/v1/attendance/transfer-requests/{$id}/approve")->assertStatus(422);
    $this->postJson("/api/v1/attendance/transfer-requests/{$id}/reject")->assertStatus(422);

    $open = EmployeeAssignment::query()->where('employee_id', $worker->id)->whereNull('end_date')->sole();
    expect($open)->project_id->toBe($this->p172->id)
        ->start_date->toDateString()->toBe('2026-12-23')
        ->transfer_reason->toBe('Punches at P172 since 2026-12-22')
        ->created_by->toBe($manager->id)
        ->and(EmployeeAssignment::query()->where('employee_id', $worker->id)->count())->toBe(2)
        ->and(array_keys(transferRows($manager, '?list=decided')))->toBe([1])
        ->and(array_keys(transferRows($manager, '?list=erp')))->toBe([1]);

    // At home now: no new request.
    transferSync(['1', 'B', 22, 23]);
    expect(SiteTransferRequest::query()->count())->toBe(1);
});

it('lets only an approver of the new site decide', function () {
    ($this->worker)('1');
    transferSync(['1', 'B', 22, 23]);
    $url = '/api/v1/attendance/transfer-requests/'.SiteTransferRequest::query()->sole()->public_id;

    $this->actingAs(userWith([...TRANSFER_REQUESTS], $this->p165))->postJson("{$url}/approve")->assertNotFound();
    $this->postJson("{$url}/reject")->assertNotFound();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT, ...OTHER_SITE]))->postJson("{$url}/approve")->assertForbidden();
    $this->getJson('/api/v1/attendance/transfer-requests')->assertForbidden();

    expect(SiteTransferRequest::query()->sole()->status)->toBe(SiteTransferStatus::Pending);
});

it('does not ask again after Reject until the worker has been elsewhere', function () {
    ($this->worker)('1');
    $manager = userWith([...TRANSFER_REQUESTS], $this->p172);
    transferSync(['1', 'B', 22, 23]);
    $id = SiteTransferRequest::query()->sole()->public_id;
    $this->actingAs($manager)->postJson("/api/v1/attendance/transfer-requests/{$id}/reject", ['note' => ' Helping for a week '])->assertOk()
        ->assertJsonPath('data.note', 'Helping for a week');

    onDay(25);
    transferSync(['1', 'B', 22, 23, 24, 25]);
    expect(SiteTransferRequest::query()->count())->toBe(1);

    // Back home for a day, then two more days at the other site.
    onDay(28);
    transferSync(['1', 'B', 22, 23, 24, 25, 27, 28], ['1', 'A', 26]);
    expect(SiteTransferRequest::query()->pluck('status')->all())->toBe([SiteTransferStatus::Rejected, SiteTransferStatus::Pending]);
});

it('asks again after Reject when the worker goes to a third site', function () {
    ($this->worker)('1', $this->p172);
    transferSync(['1', 'A', 22, 23]);
    SiteTransferRequest::query()->sole()->update(['status' => SiteTransferStatus::Rejected]);
    Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P190']);
    $b = AttendanceDevice::query()->where('serial', 'B')->sole();
    $b->projects()->sync([Project::query()->where('code', 'P190')->value('id')]);

    onDay(25);
    transferSync(['1', 'A', 22, 23], ['1', 'B', 24, 25]);

    expect(SiteTransferRequest::query()->where('status', 'pending')->sole()->projects->pluck('code')->all())->toBe(['P190']);
});

it('withdraws a request when the worker goes home, is moved by hand or leaves', function (Closure $change, array $stays) {
    $worker = ($this->worker)('1');
    transferSync(['1', 'B', 21, 22]);
    $change->call($this, $worker);

    transferSync(...$stays);

    expect(SiteTransferRequest::query()->sole()->status)->toBe(SiteTransferStatus::Withdrawn);
})->with([
    'home' => [fn () => null, [['1', 'B', 21, 22], ['1', 'A', 23]]],
    'moved by hand' => [fn (Employee $e) => app(EmployeeTransferService::class)->transfer($e, $this->p172, CarbonImmutable::now()), [['1', 'B', 21, 22]]],
    'left' => [fn (Employee $e) => $e->update(['status' => EmployeeStatus::Left]), [['1', 'B', 21, 22]]],
]);

it('makes the manager choose the project at a shared gate', function () {
    $worker = ($this->worker)('1', $this->p172);
    ($this->worker)('2', $this->p166); // belongs to the gate: no request
    $manager = userWith([...TRANSFER_REQUESTS], $this->p166);
    transferSync(['1', 'AB', 22, 23], ['2', 'AB', 22, 23]);
    $url = '/api/v1/attendance/transfer-requests/'.SiteTransferRequest::query()->sole()->public_id.'/approve';

    expect(array_column(transferRows($manager)['1']['choices'], 'code'))->toBe(['P166']);
    $this->postJson($url)->assertStatus(422);
    $this->postJson($url, ['project' => $this->p165->public_id])->assertStatus(422);
    $this->postJson($url, ['project' => $this->p172->public_id])->assertStatus(422);
    $this->postJson($url, ['project' => $this->p166->public_id])->assertOk();

    expect($worker->refresh()->current_project_id)->toBe($this->p166->id);
});

it('keeps an approved transfer until the ERP project changes', function () {
    $worker = ($this->worker)('1');
    $erp = new class implements EmployeeSource
    {
        public string $project = 'P165';

        public string $name = 'Worker 1';

        public function ping(): void {}

        public function chunks(int $size): iterable
        {
            yield [['employee_no' => '1', 'full_name' => $this->name, 'status' => 'Active', 'contract_type' => 'Labour', 'project_code' => $this->project,
                'project_name' => null, 'position' => null, 'department' => null, 'nationality' => null, 'date_of_birth' => null, 'joining_date' => null,
                'passport_no' => null, 'passport_expiry' => null, 'emirates_id_no' => null]];
        }

        public function duplicateEmployeeNumbers(): array
        {
            return [];
        }

        public function latestTransfers(): array
        {
            return [];
        }
    };
    app()->instance(EmployeeSource::class, $erp);
    $this->artisan('erp:sync')->assertSuccessful();

    transferSync(['1', 'B', 22, 23]);
    $manager = userWith([...TRANSFER_REQUESTS], $this->p172);
    $this->actingAs($manager)->postJson('/api/v1/attendance/transfer-requests/'.SiteTransferRequest::query()->sole()->public_id.'/approve')->assertOk();
    app('auth')->forgetGuards();

    // Another field changes in the ERP; the project there is still the old one.
    $erp->name = 'Worker One';
    $this->artisan('erp:sync')->assertSuccessful();
    expect($worker->refresh())->full_name->toBe('Worker One')->current_project_id->toBe($this->p172->id)
        ->and(array_keys(transferRows($manager, '?list=erp')))->toBe([1]);
    app('auth')->forgetGuards();

    // The ERP catches up: off the list, no extra transfer.
    $erp->project = 'P172';
    $this->artisan('erp:sync')->assertSuccessful();
    expect($worker->refresh()->current_project_id)->toBe($this->p172->id)
        ->and($worker->assignments()->count())->toBe(2)
        ->and(transferRows($manager, '?list=erp'))->toBe([]);
    app('auth')->forgetGuards();

    // From here the ERP wins as always.
    $erp->project = 'P166';
    $this->artisan('erp:sync')->assertSuccessful();
    expect($worker->refresh()->current_project_id)->toBe($this->p166->id);
});

it('lets the ERP win when it names a third project after the OK', function () {
    $worker = ($this->worker)('1');
    $hold = fn () => tap(app(ApprovedTransferHold::class))->load(pivotCompany()->id);
    transferSync(['1', 'B', 22, 23]);
    $this->actingAs(userWith([...TRANSFER_REQUESTS]))->postJson('/api/v1/attendance/transfer-requests/'.SiteTransferRequest::query()->sole()->public_id.'/approve')->assertOk();
    $worker->refresh();

    expect($hold()->keeps($worker, $this->p165->id))->toBeTrue()
        ->and($hold()->keeps($worker, $this->p166->id))->toBeFalse()
        ->and(SiteTransferRequest::query()->sole()->erp_waiting)->toBeFalse();
});

it('keeps the punches when the requests fail', function () {
    ($this->worker)('1');
    Schema::drop('site_transfer_request_project');

    transferSync(['1', 'B', 22, 23]);

    expect(AttendanceSync::query()->latest('id')->first()->status->value)->toBe('completed');
});
