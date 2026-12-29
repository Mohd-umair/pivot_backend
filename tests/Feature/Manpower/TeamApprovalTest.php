<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\TeamDay;
use App\Models\User;
use App\Services\Attendance\WorkDayBuilder;
use Carbon\CarbonImmutable;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo('2026-12-29 06:00:00'); // 10:00 in Dubai
    $this->site = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P164']);
    $this->other = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P165']);
    $this->foreman = userWith([...MANPOWER_TEAM], $this->site);
    $this->engineer = userWith([...MANPOWER_APPROVE], $this->site);
    $this->timekeeper = userWith([...MANPOWER_CORRECT], $this->site);
    foreach (['101', '102', '103'] as $no) {
        $this->{"w{$no}"} = Employee::factory()->create(['company_id' => pivotCompany()->id, 'employee_no' => $no, 'full_name' => "Worker {$no}", 'contract_type' => ContractType::Labour, 'current_project_id' => $this->site->id]);
    }
    workedDay($this->w101, $this->site, ['out_at' => '2026-12-28 13:00:00', 'minutes' => 660]);
    workedDay($this->w102, $this->site, ['is_incomplete' => true]);
});

/** @param array<string, mixed> $over */
function workedDay(Employee $e, Project $project, array $over = []): void
{
    DB::table('attendance_work_days')->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => $e->company_id, 'punch_no' => $e->employee_no, 'employee_id' => $e->id, 'project_id' => $project->id,
        'work_date' => '2026-12-28', 'shift' => 'day', 'in_at' => '2026-12-28 02:00:00', 'punches' => 2, 'is_incomplete' => false, ...$over,
    ]);
}

/** @return TestResponse<Response> */
function send(string $method, string $path, User $user, array $data = []): TestResponse
{
    $data = ['project' => test()->site->public_id, 'date' => '2026-12-28', ...$data];

    return test()->actingAs($user)->json($method, "/api/v1/manpower/{$path}".($method === 'GET' ? '?'.http_build_query($data) : ''), $method === 'GET' ? [] : $data);
}

/** @param list<string> $people */
function pick(array $people, string $until = '2026-12-28'): TestResponse
{
    return send('POST', 'team', test()->foreman, ['people' => $people, 'until' => $until, 'category' => 'direct']);
}

function settle(string $no, string $kind, array $over = []): TestResponse
{
    return send('POST', 'problems', test()->timekeeper, ['punch_no' => $no, 'kind' => $kind, 'reason' => 'Asked the foreman', ...$over]);
}

it('takes a team from the foreman to the engineer and back', function () {
    send('POST', 'team/send', $this->foreman)->assertJsonValidationErrors(['date' => 'Nobody is in your team on this day.']);
    pick(['101', '102'], '2026-12-30')->assertOk();

    // The engineer sees that it was not sent yet.
    send('GET', 'approvals', $this->engineer)->assertOk()->assertJsonPath('data.teams.0', [
        'id' => null, 'project' => 'P164', 'foreman' => $this->foreman->name, 'people' => 2, 'no_punch' => 0, 'status' => null,
        'sent_at' => null, 'reviewed_at' => null, 'reviewed_by' => null, 'note' => null,
    ])->assertJsonPath('data.waiting', []);

    send('POST', 'team/send', $this->foreman)->assertNoContent();
    $day = send('GET', 'team', $this->foreman)->json('data');
    expect($day['can_change'])->toBeFalse()->and($day['sent']['status'])->toBe('sent');

    // Locked: no changes to that day, also not by a choice that runs over it.
    pick(['101'])->assertJsonValidationErrors('date');
    send('DELETE', 'team', $this->foreman, ['people' => ['101'], 'later_too' => true])->assertJsonValidationErrors('date');

    $row = send('GET', 'approvals', $this->engineer)->assertJsonPath('data.waiting', [['date' => '2026-12-28', 'teams' => 1]])->json('data.teams.0');
    $open = send('GET', "approvals/{$row['id']}", $this->engineer)->assertOk()->json('data');
    expect($open['people'][0])->toMatchArray(['name' => 'Worker 101', 'minutes' => 660, 'missing_out' => false, 'category' => 'Direct Labor'])
        ->and($open['people'][1]['missing_out'])->toBeTrue()->and($open['own'])->toBeFalse();

    send('POST', "approvals/{$row['id']}", $this->engineer, ['decision' => 'return'])->assertJsonValidationErrors(['note' => 'Write what must be changed.']);
    $this->travelTo('2026-12-31 06:00:00'); // too late for the foreman, unless it is sent back
    send('POST', "approvals/{$row['id']}", $this->engineer, ['decision' => 'return', 'note' => '102 was with Bilal'])->assertOk()->assertJsonPath('data.status', 'returned');
    expect($this->foreman->notifications()->sole()->data['sections'][0]['items'][0]['label'])->toBe('102 was with Bilal')
        ->and(send('GET', 'team', $this->foreman)->json('data'))->toMatchArray(['can_change' => true, 'returned' => ['2026-12-28']]);

    send('DELETE', 'team', $this->foreman, ['people' => ['102'], 'later_too' => false])->assertOk();
    send('POST', 'team/send', $this->foreman)->assertNoContent();
    send('POST', "approvals/{$row['id']}", $this->engineer, ['decision' => 'approve'])->assertOk()->assertJsonPath('data.status', 'approved');
    send('POST', "approvals/{$row['id']}", $this->engineer, ['decision' => 'approve'])->assertJsonValidationErrors('decision');

    $steps = send('GET', "approvals/{$row['id']}", $this->engineer)->json('data.steps');
    expect(array_map(fn (array $s): array => [$s['step'], $s['people'], $s['note']], $steps))->toBe([
        ['approved', 1, null], ['sent', 1, null], ['returned', 2, '102 was with Bilal'], ['sent', 2, null],
    ])->and(ManpowerAllocation::query()->where('punch_no', '102')->count())->toBe(2); // 29 and 30 stay
});

it('keeps approval to engineers of the project, and never to the foreman themselves', function () {
    pick(['101'])->assertOk();
    send('POST', 'team/send', $this->foreman)->assertNoContent();
    $id = TeamDay::query()->sole()->public_id;

    send('GET', "approvals/{$id}", $this->foreman)->assertForbidden();
    send('POST', "approvals/{$id}", userWith([...MANPOWER_APPROVE], $this->other), ['decision' => 'approve'])->assertForbidden();
    assignRole($this->foreman, makeRole([...MANPOWER_APPROVE], 'Both'), $this->site);
    send('POST', "approvals/{$id}", $this->foreman->fresh(), ['decision' => 'approve'])->assertForbidden();
    expect(TeamDay::query()->sole()->status->value)->toBe('sent');
});

it('lists only the problems and settles each with a reason', function () {
    workedDay($this->w103, $this->other);
    DB::table('manpower_allocations')->insert(['public_id' => (string) Str::ulid(), 'company_id' => pivotCompany()->id, 'punch_no' => '103', 'employee_id' => $this->w103->id,
        'work_date' => '2026-12-28', 'foreman_id' => $this->foreman->id, 'project_id' => $this->site->id, 'category' => 'direct']);
    pick(['101'])->assertOk();

    $list = fn (): array => array_map(fn (array $p): array => [$p['punch_no'], $p['problem'], $p['elsewhere']], send('GET', 'problems', $this->timekeeper)->assertOk()->json('data.open'));
    expect($list())->toBe([['102', 'missing_out', null], ['102', 'no_foreman', null], ['103', 'no_punch', 'P165']]);

    settle('102', 'times', ['in' => '06:00', 'out' => '17:30', 'reason' => ''])->assertJsonValidationErrors(['reason' => 'Write the reason.']);
    settle('102', 'times', ['in' => '06:00'])->assertJsonValidationErrors(['out' => 'Enter the time out.']);
    settle('101', 'times', ['in' => '06:00', 'out' => '17:30'])->assertJsonValidationErrors('punch_no'); // nothing wrong with 101
    settle('103', 'times', ['in' => '06:00', 'out' => '17:30'])->assertJsonValidationErrors('punch_no'); // punched at P165
    settle('102', 'times', ['in' => '06:00', 'out' => '17:30'])->assertNoContent();
    settle('102', 'no_team')->assertNoContent();
    settle('103', 'absent')->assertNoContent();
    expect($list())->toBe([]);

    $row = collect($this->actingAs($this->timekeeper)->getJson('/api/v1/attendance/daily?date=2026-12-28&show=corrected')->assertOk()->json('data'))->sole();
    expect($row)->toMatchArray(['punch_no' => '102', 'minutes' => 690, 'incomplete' => false, 'correction' => ['reason' => 'Asked the foreman', 'by' => $this->timekeeper->name]]);

    $settled = send('GET', 'problems', $this->timekeeper)->json('data.settled');
    expect(array_column($settled, 'kind'))->toBe(['absent', 'no_team', 'times']);
    $this->actingAs($this->engineer)->deleteJson("/api/v1/manpower/problems/{$settled[2]['id']}")->assertForbidden();
    $this->actingAs($this->timekeeper)->deleteJson("/api/v1/manpower/problems/{$settled[2]['id']}")->assertNoContent();
    expect($list())->toBe([['102', 'missing_out', null]])->and(AttendanceCorrection::withTrashed()->count())->toBe(3);
});

it('makes a day for someone the machine missed, which the next update keeps, and asks the engineer again', function () {
    pick(['101'])->assertOk();
    DB::table('manpower_allocations')->insert(['public_id' => (string) Str::ulid(), 'company_id' => pivotCompany()->id, 'punch_no' => '103', 'employee_id' => $this->w103->id,
        'work_date' => '2026-12-28', 'foreman_id' => $this->foreman->id, 'project_id' => $this->site->id, 'category' => 'direct']);
    send('POST', 'team/send', $this->foreman)->assertNoContent();
    $id = TeamDay::query()->sole()->public_id;
    send('POST', "approvals/{$id}", $this->engineer, ['decision' => 'approve'])->assertOk();

    settle('103', 'times', ['in' => '19:00', 'out' => '05:00'])->assertNoContent();
    $day = AttendanceWorkDay::query()->with('correction')->where('punch_no', '103')->sole();
    expect($day->countedMinutes())->toBe(600)->and($day->countedOut()?->toDateTimeString())->toBe('2026-12-29 01:00:00')
        ->and(TeamDay::query()->sole()->status->value)->toBe('sent')
        ->and(send('GET', "approvals/{$id}", $this->engineer)->json('data.people.1.correction.by'))->toBe($this->timekeeper->name);

    DB::table('attendance_punches')->insert(['company_id' => pivotCompany()->id, 'punch_no' => '103', 'punched_at' => '2026-12-20 02:00:00',
        'attendance_device_id' => DB::table('attendance_devices')->insertGetId(['public_id' => (string) Str::ulid(), 'company_id' => pivotCompany()->id, 'serial' => 'X1', 'created_at' => now(), 'updated_at' => now()])]);
    app(WorkDayBuilder::class)->build(pivotCompany()->id, CarbonImmutable::parse('2026-12-27'), CarbonImmutable::parse('2026-12-29'));
    expect(AttendanceWorkDay::query()->where('punch_no', '103')->count())->toBe(1);

    $this->actingAs($this->timekeeper)->deleteJson('/api/v1/manpower/problems/'.AttendanceCorrection::query()->sole()->public_id)->assertNoContent();
    expect(AttendanceWorkDay::query()->where('punch_no', '103')->exists())->toBeFalse();
});

it('refuses times that have not come yet', function () {
    workedDay($this->w103, $this->site, ['work_date' => '2026-12-29', 'in_at' => '2026-12-29 02:00:00', 'is_incomplete' => true]);
    settle('103', 'times', ['date' => '2026-12-29', 'in' => '06:00', 'out' => '17:30'])->assertJsonValidationErrors(['out' => 'This time has not come yet.']);
});
