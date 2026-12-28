<?php

declare(strict_types=1);

use App\Contracts\Attendance\PunchSource;
use App\Enums\WorkShift;
use App\Models\AttendanceDevice;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\Project;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Services\Attendance\ShiftGuesser;
use Carbon\CarbonImmutable;

/** BioTime with three machines: P165, P172, and a gate shared by P165 and P166. */
final class DayPunches implements PunchSource
{
    /** @param list<array{string, string, string}> $punches [number, serial, "Y-m-d H:i"] */
    public function __construct(public array $punches) {}

    public function today(): string
    {
        return now('Asia/Dubai')->toDateString();
    }

    public function devices(string $since): array
    {
        return array_map(
            static fn (string $serial): array => ['serial' => $serial, 'name' => "Gate {$serial}", 'area' => 'Workers', 'last_punch_at' => null, 'clock_wrong' => false],
            ['A', 'B', 'AB'],
        );
    }

    public function day(string $day): array
    {
        return [];
    }

    public function punches(string $day): array
    {
        return array_values(array_map(
            static fn (array $p): array => ['employee_no' => $p[0], 'serial' => $p[1], 'at' => "{$p[2]}:00"],
            array_filter($this->punches, static fn (array $p): bool => str_starts_with($p[2], $day)),
        ));
    }
}

/** @param list<array{string, string, string}> $punches */
function dayPunches(array $punches): void
{
    app()->instance(PunchSource::class, new DayPunches($punches));
    test()->artisan('attendance:sync')->assertSuccessful();
}

/** @return array<string, array<string, mixed>> rows by punch number */
function dayRows(string $query = '', ?User $user = null): array
{
    return collect(test()->actingAs($user ?? userWith(['manpower.view']))->getJson("/api/v1/attendance/daily{$query}")->assertOk()->json('data'))
        ->keyBy('punch_no')->all();
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-23 10:00', 'Asia/Dubai'));
    [$this->p165, $this->p166, $this->p172] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P165', 'P166', 'P172'],
    );
    foreach (['A' => [$this->p165], 'B' => [$this->p172], 'AB' => [$this->p165, $this->p166]] as $serial => $projects) {
        AttendanceDevice::query()->create(['company_id' => pivotCompany()->id, 'serial' => $serial, 'is_counted' => true])
            ->projects()->sync(array_map(fn (Project $p): int => $p->id, $projects));
    }
    $this->worker = fn (string $no, ?Project $project = null, string $contract = 'LABOUR'): Employee => Employee::factory()->create([
        'company_id' => pivotCompany()->id, 'employee_no' => $no, 'contract_type' => $contract, 'current_project_id' => ($project ?? $this->p165)->id,
    ]);
});

it('takes the first punch as in and the last as out', function () {
    ($this->worker)('1');
    dayPunches([
        ['1', 'A', '2026-12-22 05:40'], ['1', 'A', '2026-12-22 12:00'], ['1', 'B', '2026-12-22 16:10'],
    ]);

    $row = dayRows('?date=2026-12-22')['1'];

    expect($row)->toMatchArray(['shift' => 'day', 'minutes' => 630, 'punches' => 3, 'incomplete' => false, 'in_device' => 'Gate A', 'out_device' => 'Gate B'])
        ->and($row['in_at'])->toBe('2026-12-22T01:40:00+00:00') // 05:40 in Dubai
        ->and($row['project']['code'])->toBe('P165')
        ->and($row['own_project'])->toBeNull()
        ->and(dayRows())->toBe([]); // today: nobody punched yet
});

it('marks a day without an out punch only when the day is over', function () {
    dayPunches([
        ['1', 'A', '2026-12-22 06:00'],
        ['2', 'A', '2026-12-22 06:00'], ['2', 'A', '2026-12-22 06:20'],
        ['3', 'A', '2026-12-23 06:00'],
    ]);

    $yesterday = dayRows('?date=2026-12-22');
    expect($yesterday['1'])->toMatchArray(['incomplete' => true, 'minutes' => null, 'out_at' => null])
        ->and($yesterday['2'])->toMatchArray(['incomplete' => true, 'minutes' => null, 'punches' => 2])
        ->and(dayRows('?date=2026-12-23')['3'])->toMatchArray(['incomplete' => false, 'out_at' => null])
        ->and(array_keys(dayRows('?date=2026-12-22&show=incomplete')))->toBe([1, 2]);
});

it('keeps a late finish after midnight on the same day', function () {
    dayPunches([['1', 'A', '2026-12-21 06:00'], ['1', 'A', '2026-12-22 01:30'], ['1', 'A', '2026-12-22 06:10'], ['1', 'A', '2026-12-22 16:10']]);

    expect(dayRows('?date=2026-12-21')['1']['minutes'])->toBe(1170)
        ->and(dayRows('?date=2026-12-22')['1']['minutes'])->toBe(600);
});

it('counts a night shift on the day it started', function () {
    // One night, two days off, then five nights in a row.
    $punches = [['1', 'A', '2026-12-14 18:00'], ['1', 'A', '2026-12-15 05:00']];
    foreach (range(18, 22) as $d) {
        $punches[] = ['1', 'A', "2026-12-{$d} 18:00"];
        $punches[] = ['1', 'A', sprintf('2026-12-%02d 05:00', $d + 1)];
    }
    dayPunches($punches);

    expect(dayRows('?date=2026-12-22')['1'])->toMatchArray(['shift' => 'night', 'minutes' => 660])
        ->and(dayRows('?date=2026-12-23'))->toBe([])
        ->and(AttendanceWorkDay::query()->count())->toBe(6);

    // The next update keeps the rows and their ids.
    $ids = AttendanceWorkDay::query()->pluck('public_id')->all();
    $this->artisan('attendance:sync')->assertSuccessful();
    expect(AttendanceWorkDay::query()->pluck('public_id')->all())->toBe($ids);
});

it('tells day from night by the start after a rest and the length of the shift', function (array $times, WorkShift $shift) {
    $punches = array_map(fn (string $t): CarbonImmutable => CarbonImmutable::parse("2026-12-{$t}", 'Asia/Dubai'), $times);

    expect((new ShiftGuesser)->guess($punches))->toBe($shift);
})->with([
    'day' => [['14 05:30', '14 16:30', '15 05:30', '15 16:30', '17 05:30', '17 16:30'], WorkShift::Day],
    'night after a day off' => [['14 05:00', '15 18:00', '16 05:00', '16 18:00', '17 05:00'], WorkShift::Night],
    'day worker who forgot one morning punch' => [['14 05:30', '14 17:00', '15 17:00', '16 05:30', '16 17:00', '17 05:30', '17 17:00'], WorkShift::Day],
    'one punch' => [['14 18:00'], WorkShift::Day],
]);

it('takes the project from the machine, and from the employee at a shared gate', function () {
    ($this->worker)('1', $this->p172);
    ($this->worker)('2', $this->p166);
    ($this->worker)('3', $this->p172);
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'AB', '2026-12-22 06:00'], ['3', 'AB', '2026-12-22 06:00']]);

    $rows = dayRows('?date=2026-12-22');

    expect($rows['1']['project']['code'])->toBe('P165')->and($rows['1']['own_project']['code'])->toBe('P172')
        ->and($rows['2']['project']['code'])->toBe('P166')
        ->and($rows['3']['project'])->toBeNull()->and($rows['3']['own_project']['code'])->toBe('P172')
        ->and(array_keys(dayRows("?date=2026-12-22&project={$this->p166->public_id}")))->toBe([2, 3]);
});

it('includes numbers that are not in the employee list', function () {
    ($this->worker)('1')->forceFill(['full_name' => 'Ali Khan'])->save();
    ($this->worker)('2', contract: 'STAFF');
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'A', '2026-12-22 06:00'], ['285056', 'A', '2026-12-22 06:00']]);

    $user = userWith(['manpower.view']);
    expect(dayRows('?date=2026-12-22', $user)['285056']['employee'])->toBeNull()
        ->and(array_keys(dayRows('?date=2026-12-22&who=unknown', $user)))->toBe([285056])
        ->and(array_keys(dayRows('?date=2026-12-22&who=staff', $user)))->toBe([2])
        ->and(array_keys(dayRows('?date=2026-12-22&search=ali', $user)))->toBe([1])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22&show=night')->json('totals'))
        ->toBe(['present' => 3, 'labour' => 1, 'staff' => 1, 'unknown' => 1, 'night' => 0, 'incomplete' => 3])
        ->and($this->getJson('/api/v1/attendance/daily')->json('first_day'))->toBe('2026-12-22');
});

it('shows only the projects the user has the permission for', function () {
    ($this->worker)('1');
    ($this->worker)('2', $this->p172);
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'B', '2026-12-22 06:00']]);

    $site = userWith(['manpower.view'], $this->p172);

    expect(array_keys(dayRows('?date=2026-12-22', $site)))->toBe([2])
        ->and(dayRows("?date=2026-12-22&project={$this->p165->public_id}", $site))->toBe([])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22')->json('totals.present'))->toBe(1);
    $this->actingAs(userWith(['employees.view']))->getJson('/api/v1/attendance/daily')->assertForbidden();
});

it('refuses a day in the future', function () {
    $this->actingAs(userWith(['manpower.view']))->getJson('/api/v1/attendance/daily?date=2026-12-24')
        ->assertUnprocessable()->assertJsonValidationErrors('date');
});

it('does not raise transfer requests unless they are switched on', function () {
    ($this->worker)('1');
    dayPunches([['1', 'B', '2026-12-21 06:00'], ['1', 'B', '2026-12-22 06:00']]);

    expect(SiteTransferRequest::query()->count())->toBe(0);
});
