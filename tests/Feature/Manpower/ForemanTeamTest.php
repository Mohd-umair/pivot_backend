<?php

declare(strict_types=1);

use App\Enums\ContractType;
use App\Models\AttendanceWorkDay;
use App\Models\Employee;
use App\Models\LabourSupplier;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->travelTo('2026-12-29 06:00:00'); // 10:00 in Dubai
    [$this->p164, $this->p165] = array_map(
        fn (string $code): Project => Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => $code]),
        ['P164', 'P165'],
    );
    $this->zone = ProjectZone::query()->create(['project_id' => $this->p164->id, 'name' => 'Zone A']);
    $this->ali = userWith([...MANPOWER_TEAM], $this->p164);
    $this->omar = userWith([...MANPOWER_TEAM], $this->p164);
    foreach (['101' => ContractType::Labour, '102' => ContractType::Labour, '900' => ContractType::Staff] as $no => $type) {
        $e = Employee::factory()->create(['company_id' => pivotCompany()->id, 'employee_no' => (string) $no, 'full_name' => "Worker {$no}", 'contract_type' => $type, 'current_project_id' => $this->p164->id]);
        punchedDay((string) $no, $this->p164, ['employee_id' => $e->id]);
    }
    $w = SupplierWorker::query()->create(['company_id' => pivotCompany()->id, 'labour_supplier_id' => LabourSupplier::named(pivotCompany()->id, 'Al Noor')->id, 'project_id' => $this->p164->id, 'punch_no' => '285056', 'name' => 'Ravi', 'trade' => 'Mason']);
    punchedDay('285056', $this->p164, ['supplier_worker_id' => $w->id]);
    punchedDay('777', $this->p164); // nobody knows this number
});

/** @param array<string, mixed> $who */
function punchedDay(string $no, Project $project, array $who = [], string $date = '2026-12-29'): void
{
    AttendanceWorkDay::query()->toBase()->insert([
        'public_id' => (string) Str::ulid(), 'company_id' => pivotCompany()->id, 'punch_no' => $no, 'project_id' => $project->id, 'work_date' => $date,
        'shift' => 'day', 'in_at' => "{$date} 02:00:00", 'punches' => 1, 'is_incomplete' => false, ...$who,
    ]);
}

/** @return array<string, mixed> */
function team(User $user, string $date = '2026-12-29'): array
{
    return test()->actingAs($user)->getJson('/api/v1/manpower/team?project='.test()->p164->public_id."&date={$date}")->assertOk()->json('data');
}

/**
 * @param  list<string>  $people
 * @param  array<string, mixed>  $over
 * @return TestResponse<Response>
 */
function chooseTeam(User $user, array $people, array $over = []): TestResponse
{
    return test()->actingAs($user)->postJson('/api/v1/manpower/team', [
        'project' => test()->p164->public_id, 'date' => '2026-12-29', 'until' => '2026-12-29',
        'people' => $people, 'zone' => test()->zone->public_id, 'category' => 'direct', ...$over,
    ]);
}

it('lists the labour who punched at the project', function () {
    $data = team($this->ali);

    expect($data['team'])->toBe([])
        ->and(array_column($data['others'], 'name'))->toBe(['Worker 101', 'Worker 102', 'Ravi'])
        ->and($data['others'][2])->toMatchArray(['trade' => 'Mason', 'supplier' => 'Al Noor', 'foreman' => null])
        ->and($data['unknown'])->toBe(1)
        ->and($data['zones'][0]['name'])->toBe('Zone A')
        ->and($data['can_change'])->toBeTrue();

    $options = $this->getJson('/api/v1/manpower/team/options')->assertOk()->json('data');
    expect(array_column($options['projects'], 'code'))->toBe(['P164'])
        ->and(array_column($options['categories'], 'name'))->toBe(['Direct Labor', 'Indirect Labor', 'Rework', 'Missed Items', 'Work on Behalf of Others']);
});

it('puts a worker with one foreman only', function () {
    chooseTeam($this->ali, ['101', '285056'])->assertOk()->assertJsonPath('data', ['saved' => 2, 'taken' => []]);

    $omar = team($this->omar);
    expect($omar['others'][0]['foreman'])->toBe(['name' => $this->ali->name, 'project' => 'P164'])
        ->and($omar['others'][1]['foreman'])->toBeNull();

    // Omar gets the free one; 101 stays with Ali.
    chooseTeam($this->omar, ['101', '102'])->assertOk()->assertJsonPath('data.saved', 1)
        ->assertJsonPath('data.taken.0', ['punch_no' => '101', 'name' => 'Worker 101', 'foreman' => $this->ali->name, 'project' => 'P164', 'days' => 1]);
    expect(array_column(team($this->ali)['team'], 'punch_no'))->toBe(['101', '285056'])
        ->and(array_column(team($this->omar)['team'], 'punch_no'))->toBe(['102']);

    // Once Ali lets 101 go, Omar can have them.
    $this->actingAs($this->ali)->deleteJson('/api/v1/manpower/team', ['project' => $this->p164->public_id, 'date' => '2026-12-29', 'people' => ['101', '102'], 'later_too' => false])->assertOk();
    chooseTeam($this->omar, ['101'])->assertJsonPath('data.saved', 1);
    expect(array_column(team($this->omar)['team'], 'punch_no'))->toBe(['101', '102'])
        ->and(ManpowerAllocation::withTrashed()->count())->toBe(3);
});

it('covers a period, and skips days with another foreman', function () {
    chooseTeam($this->omar, ['101'], ['until' => '2026-12-30'])->assertOk();
    $this->travelTo('2026-12-30 06:00:00');
    punchedDay('102', $this->p164, ['employee_id' => Employee::query()->withoutGlobalScopes()->where('employee_no', '102')->value('id')], '2026-12-30');
    punchedDay('101', $this->p164, ['employee_id' => Employee::query()->withoutGlobalScopes()->where('employee_no', '101')->value('id')], '2026-12-30');
    chooseTeam($this->ali, ['101', '102'], ['date' => '2026-12-30', 'until' => '2027-01-02'])->assertOk()
        ->assertJsonPath('data.saved', 2)->assertJsonPath('data.taken.0.days', 1);

    expect(array_column(team($this->ali, '2026-12-30')['team'], 'until', 'punch_no'))->toBe(['102' => '2027-01-02']);

    $this->travelTo('2026-12-31 06:00:00');
    $day = team($this->ali, '2026-12-31')['team'];
    expect(array_column($day, 'punch_no'))->toBe(['101', '102'])->and($day[0]['in_at'])->toBeNull(); // chosen, no punch

    $this->actingAs($this->ali)->deleteJson('/api/v1/manpower/team', ['project' => $this->p164->public_id, 'date' => '2026-12-31', 'people' => ['101'], 'later_too' => true])->assertOk();
    expect(ManpowerAllocation::query()->where('punch_no', '101')->count())->toBe(2); // 29 and 30, with Omar

    // A changed category for someone who has not punched.
    chooseTeam($this->ali, ['102'], ['date' => '2026-12-31', 'until' => '2026-12-31', 'category' => 'rework'])->assertOk();
    expect(team($this->ali, '2026-12-31')['team'][0]['category'])->toBe('rework')
        ->and(ManpowerAllocation::query()->where('category', 'rework')->count())->toBe(1);
});

it('refuses other days, zones, projects and people', function () {
    chooseTeam($this->ali, ['101'], ['date' => '2026-12-27', 'until' => '2026-12-27'])->assertJsonValidationErrors(['date' => 'Only today and yesterday can be changed.']);
    chooseTeam($this->ali, ['101'], ['until' => '2027-01-29'])->assertJsonValidationErrors('until');
    chooseTeam($this->ali, ['101'], ['zone' => null])->assertJsonValidationErrors('zone');
    chooseTeam($this->ali, ['101'], ['project' => $this->p165->public_id])->assertJsonValidationErrors('project');
    chooseTeam($this->ali, ['101'], ['category' => 'carpenter'])->assertJsonValidationErrors('category');
    chooseTeam($this->ali, ['101', '900'])->assertJsonValidationErrors('people'); // staff
    chooseTeam($this->ali, ['777'])->assertJsonValidationErrors('people'); // unknown number
    expect(ManpowerAllocation::query()->count())->toBe(0)
        ->and(team($this->ali, '2026-12-20')['can_change'])->toBeFalse();

    $this->actingAs(userWith([...MANPOWER_SETUP]))->getJson('/api/v1/manpower/team/options')->assertForbidden();
});
