<?php

declare(strict_types=1);

use App\Contracts\Attendance\PunchSource;
use App\Contracts\Attendance\TimekeeperTimes;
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
    return collect(test()->actingAs($user ?? userWith([...MANPOWER_VIEW]))->getJson("/api/v1/attendance/daily{$query}")->assertOk()->json('data'))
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
        ->and(array_keys(dayRows('?date=2026-12-22&show=incomplete')))->toBe([2, 1]); // latest punch first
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
        ->and(array_keys(dayRows("?date=2026-12-22&project={$this->p166->public_id}")))->toBe([3, 2]);
});

it('includes numbers that are not in the employee list', function () {
    ($this->worker)('1')->forceFill(['full_name' => 'Ali Khan'])->save();
    ($this->worker)('2', contract: 'STAFF');
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'A', '2026-12-22 06:00'], ['285056', 'A', '2026-12-22 06:00']]);

    $user = userWith([...MANPOWER_VIEW]);
    expect(dayRows('?date=2026-12-22', $user)['285056']['employee'])->toBeNull()
        ->and(array_keys(dayRows('?date=2026-12-22&who=unknown', $user)))->toBe([285056])
        ->and(array_keys(dayRows('?date=2026-12-22&who=staff', $user)))->toBe([2])
        ->and(array_keys(dayRows('?date=2026-12-22&search=ali', $user)))->toBe([1])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22&show=night')->json('totals'))
        ->toBe(['present' => 3, 'labour' => 1, 'staff' => 1, 'supplier' => 0, 'unknown' => 1, 'night' => 0, 'incomplete' => 3, 'out_differs' => 0])
        ->and($this->getJson('/api/v1/attendance/daily')->json('first_day'))->toBe('2026-12-22');
});

it('shows only the projects the user has the permission for', function () {
    ($this->worker)('1');
    ($this->worker)('2', $this->p172);
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'B', '2026-12-22 06:00']]);

    $site = userWith([...MANPOWER_VIEW], $this->p172);

    expect(array_keys(dayRows('?date=2026-12-22', $site)))->toBe([2])
        ->and(dayRows("?date=2026-12-22&project={$this->p165->public_id}", $site))->toBe([])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22')->json('totals.present'))->toBe(1);
    $this->actingAs(userWith(EMPLOYEES_VIEW))->getJson('/api/v1/attendance/daily')->assertForbidden();
});

it('refuses a day in the future', function () {
    $this->actingAs(userWith([...MANPOWER_VIEW]))->getJson('/api/v1/attendance/daily?date=2026-12-24')
        ->assertUnprocessable()->assertJsonValidationErrors('date');
});

it('does not raise transfer requests unless they are switched on', function () {
    ($this->worker)('1');
    dayPunches([['1', 'B', '2026-12-21 06:00'], ['1', 'B', '2026-12-22 06:00']]);

    expect(SiteTransferRequest::query()->count())->toBe(0);
});

/** @param list<array{string, string, string|null, string|null}> $lines [number, day, in, out] */
function erpTimes(array $lines, bool $down = false): void
{
    config(['attendance.erp_times' => true]);
    app()->instance(TimekeeperTimes::class, new class($lines, $down) implements TimekeeperTimes
    {
        /** @param list<array{string, string, string|null, string|null}> $lines */
        public function __construct(private readonly array $lines, private readonly bool $down) {}

        public function between(string $from, string $to): iterable
        {
            if ($this->down) {
                throw new RuntimeException('Login failed for user secret_login');
            }
            foreach ($this->lines as [$no, $day, $in, $out]) {
                if ($day >= $from && $day <= $to) {
                    yield ['employee_no' => $no, 'day' => $day, 'in' => $in, 'out' => $out];
                }
            }
        }
    });
}

it('takes only the missing time from the ERP and keeps the punch', function () {
    foreach (['1', '2', '3', '4', '5'] as $no) {
        ($this->worker)($no);
    }
    erpTimes([
        ['1', '2026-12-22', '06:00', '17:30'], // punched in only
        ['2', '2026-12-22', '06:00', '17:30'], // punched out only
        ['3', '2026-12-22', '06:00', null], // the ERP has no out either
        ['4', '2026-12-22', '06:00', '17:30'], // both punches are there
        ['5', '2026-12-22', null, '17:30'],
    ]);
    dayPunches([
        ['1', 'A', '2026-12-22 05:50'], ['2', 'A', '2026-12-22 17:20'], ['3', 'A', '2026-12-22 05:50'],
        ['4', 'A', '2026-12-22 05:50'], ['4', 'A', '2026-12-22 14:00'], ['5', 'A', '2026-12-22 05:50'],
    ]);

    $user = userWith([...MANPOWER_VIEW]);
    $rows = dayRows('?date=2026-12-22', $user);
    expect($rows['1'])->toMatchArray(['in_at' => '2026-12-22T01:50:00+00:00', 'out_at' => '2026-12-22T13:30:00+00:00', 'minutes' => 700, 'from_erp' => 'out', 'incomplete' => false, 'waiting_for_erp' => false])
        ->and($rows['2'])->toMatchArray(['in_at' => '2026-12-22T02:00:00+00:00', 'out_at' => '2026-12-22T13:20:00+00:00', 'minutes' => 680, 'from_erp' => 'in', 'incomplete' => false])
        ->and($rows['3'])->toMatchArray(['out_at' => null, 'minutes' => null, 'from_erp' => null, 'incomplete' => true, 'waiting_for_erp' => true])
        ->and($rows['4'])->toMatchArray(['minutes' => 700, 'from_erp' => 'out', 'other_out' => ['from' => 'punch', 'out_at' => '2026-12-22T10:00:00+00:00', 'minutes' => 490]])
        ->and($rows['5'])->toMatchArray(['minutes' => 700, 'from_erp' => 'out'])
        ->and(array_keys(dayRows('?date=2026-12-22&show=erp', $user)))->toBe([2, 5, 1])
        ->and(array_keys(dayRows('?date=2026-12-22&show=incomplete', $user)))->toBe([3])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22')->json('totals.incomplete'))->toBe(1);
});

it('lets go of the ERP time when the punch arrives late, and follows a correction', function () {
    ($this->worker)('1');
    ($this->worker)('2');
    erpTimes([['1', '2026-12-22', '06:00', '17:30'], ['2', '2026-12-22', '06:00', '17:30']]);
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['2', 'A', '2026-12-22 06:00']]);

    erpTimes([['1', '2026-12-22', '06:00', '17:30'], ['2', '2026-12-22', '06:00', '16:00']]);
    dayPunches([['1', 'A', '2026-12-22 06:00'], ['1', 'A', '2026-12-22 17:00'], ['2', 'A', '2026-12-22 06:00']]);

    $rows = dayRows('?date=2026-12-22');
    expect($rows['1'])->toMatchArray(['minutes' => 660, 'from_erp' => null])
        ->and($rows['2'])->toMatchArray(['minutes' => 600, 'from_erp' => 'out']);
});

it('stops waiting for the ERP after a week, and never waits for unknown numbers', function () {
    ($this->worker)('1');
    erpTimes([]);
    dayPunches([['1', 'A', '2026-12-15 06:00'], ['1', 'A', '2026-12-16 06:00'], ['285056', 'A', '2026-12-22 06:00']]);

    expect(dayRows('?date=2026-12-15')['1']['waiting_for_erp'])->toBeFalse()
        ->and(dayRows('?date=2026-12-16')['1']['waiting_for_erp'])->toBeTrue()
        ->and(dayRows('?date=2026-12-22')['285056'])->toMatchArray(['incomplete' => true, 'waiting_for_erp' => false]);
});

it('keeps the punches when the ERP cannot be read', function () {
    ($this->worker)('1');
    erpTimes([], down: true);
    dayPunches([['1', 'A', '2026-12-22 06:00']]);

    $answer = $this->actingAs(userWith([...MANPOWER_VIEW]))->getJson('/api/v1/attendance/daily?date=2026-12-22')->assertOk();
    expect($answer->json('sync.erp_failed'))->toBeTrue()
        ->and($answer->json('sync.failed_message'))->toBeNull()
        ->and($answer->json('data.0.waiting_for_erp'))->toBeTrue()
        ->and($answer->getContent())->not->toContain('secret_login');
});

it('counts the ERP out when it is far from the last punch, and shows the punch next to it', function () {
    foreach (['1', '2', '3', '4', '5'] as $no) {
        ($this->worker)($no);
    }
    erpTimes([
        ['1', '2026-12-22', '06:00', '17:30'],
        ['2', '2026-12-22', '06:00', '17:30'],
        ['3', '2026-12-22', '06:00', null],
        ['4', '2026-12-22', '04:00', '05:00'], // out before the first punch: not usable
        ['5', '2026-12-23', '06:00', '17:30'], // today: the last punch is not the out yet
    ]);
    $punches = [
        ['1', 'A', '2026-12-22 06:00'], ['1', 'A', '2026-12-22 14:00'],
        ['2', 'A', '2026-12-22 06:00'], ['2', 'A', '2026-12-22 16:30'], // exactly one hour
        ['3', 'A', '2026-12-22 06:00'], ['3', 'A', '2026-12-22 14:00'],
        ['4', 'A', '2026-12-22 06:00'], ['4', 'A', '2026-12-22 14:00'],
        ['5', 'A', '2026-12-23 05:00'], ['5', 'A', '2026-12-23 09:00'],
    ];
    dayPunches($punches);

    $user = userWith([...MANPOWER_VIEW]);
    $rows = dayRows('?date=2026-12-22', $user);
    expect($rows['1'])->toMatchArray(['out_at' => '2026-12-22T13:30:00+00:00', 'minutes' => 690, 'from_erp' => 'out', 'other_out' => ['from' => 'punch', 'out_at' => '2026-12-22T10:00:00+00:00', 'minutes' => 480]])
        ->and($rows['2'])->toMatchArray(['minutes' => 630, 'from_erp' => null, 'other_out' => null])
        ->and($rows['3']['other_out'])->toBeNull()
        ->and($rows['4']['other_out'])->toBeNull()
        ->and(dayRows('?date=2026-12-23', $user)['5']['other_out'])->toBeNull()
        ->and(array_keys(dayRows('?date=2026-12-22&show=out_differs', $user)))->toBe([1])
        ->and($this->getJson('/api/v1/attendance/daily?date=2026-12-22')->json('totals.out_differs'))->toBe(1);

    config(['attendance.out_from' => 'punch']);
    expect(dayRows('?date=2026-12-22', $user)['1'])->toMatchArray(['minutes' => 480, 'from_erp' => null, 'other_out' => ['from' => 'erp', 'out_at' => '2026-12-22T13:30:00+00:00', 'minutes' => 690]]);

    // The timekeeper corrects the ERP to the punch: nothing to compare any more.
    erpTimes([['1', '2026-12-22', '06:00', '14:00']]);
    dayPunches($punches);
    expect(dayRows('?date=2026-12-22', $user)['1']['other_out'])->toBeNull();
});
