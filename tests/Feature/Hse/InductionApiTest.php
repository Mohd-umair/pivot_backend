<?php

declare(strict_types=1);

use App\Contracts\Settings\SettingsRepository;
use App\Events\InductionRecorded;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Position;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P191']);
    $this->worker = Employee::factory()->onProject($this->p1)->create();
    $this->other = Employee::factory()->onProject($this->p2)->create();
    $this->hse = userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1);
});

function inductionUrl(Employee $e, ?Induction $i = null): string
{
    return "/api/v1/employees/{$e->public_id}/inductions".($i ? "/{$i->public_id}" : '');
}

/* ---------- refresher date maths ---------- */

it('sets the next refresher from the conducted date and the refresher setting', function (string $on, string $due) {
    $this->actingAs($this->hse)
        ->postJson(inductionUrl($this->worker), ['induction_type' => 'initial', 'conducted_on' => $on])
        ->assertCreated()
        ->assertJsonPath('data.conducted_on', $on)
        ->assertJsonPath('data.next_refresher_due', $due)
        ->assertJsonPath('data.project.code', 'P172C');
})->with([
    'plain' => ['2026-06-10', '2026-12-10'],
    'month end does not overflow' => ['2026-08-31', '2027-02-28'],
    'leap year' => ['2023-08-31', '2024-02-29'],
]);

it('follows a changed refresher_months setting', function () {
    app(SettingsRepository::class)->set('refresher_months', 3);

    $this->actingAs($this->hse)
        ->postJson(inductionUrl($this->worker), ['induction_type' => 'refresher', 'conducted_on' => '2026-11-30'])
        ->assertCreated()
        ->assertJsonPath('data.next_refresher_due', '2027-02-28');
});

it('recomputes the refresher when the conducted date is corrected', function () {
    $induction = Induction::factory()->conductedOn('2026-01-01')->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);

    $this->actingAs($this->hse)
        ->patchJson(inductionUrl($this->worker, $induction), ['conducted_on' => '2026-03-15'])
        ->assertOk()
        ->assertJsonPath('data.next_refresher_due', '2026-09-15');
});

it('never accepts a typed refresher date or a future induction', function () {
    $this->actingAs($this->hse)
        ->postJson(inductionUrl($this->worker), [
            'induction_type' => 'initial',
            'conducted_on' => '2027-03-01',
            'next_refresher_due' => '2030-01-01',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['conducted_on', 'next_refresher_due']);
});

it('fires InductionRecorded', function () {
    Event::fake([InductionRecorded::class]);

    $this->actingAs($this->hse)
        ->postJson(inductionUrl($this->worker), ['induction_type' => 'initial', 'conducted_on' => '2026-12-01'])
        ->assertCreated();

    Event::assertDispatched(InductionRecorded::class, fn (InductionRecorded $e) => $e->induction->employee_id === $this->worker->id);
});

it('refuses to record HSE data for a worker without a project', function () {
    $loose = Employee::factory()->create(['company_id' => pivotCompany()->id, 'current_project_id' => null]);

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT]))
        ->postJson(inductionUrl($loose), ['induction_type' => 'initial', 'conducted_on' => '2026-12-01'])
        ->assertUnprocessable()
        ->assertJsonPath('message', 'Assign the employee to a project before recording HSE data.');
});

/* ---------- list, delete, permissions ---------- */

it('lists a worker\'s inductions newest first for HSE viewers', function () {
    Induction::factory()->conductedOn('2026-01-05')->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);
    Induction::factory()->conductedOn('2026-07-05')->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW], $this->p1))
        ->getJson(inductionUrl($this->worker))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.conducted_on', '2026-07-05');
});

it('soft-deletes an induction and stamps who deleted it', function () {
    $induction = Induction::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);

    $this->actingAs($this->hse)->deleteJson(inductionUrl($this->worker, $induction))->assertNoContent();

    $trashed = Induction::withTrashed()->find($induction->id);
    expect($trashed->trashed())->toBeTrue()
        ->and($trashed->deleted_by)->toBe($this->hse->id);
});

it('needs safety.inductions.add to write', function () {
    $induction = Induction::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);
    $viewer = userWith(EMPLOYEES_VIEW, $this->p1);

    $this->actingAs($viewer)->postJson(inductionUrl($this->worker), ['induction_type' => 'initial', 'conducted_on' => '2026-12-01'])->assertForbidden();
    $this->actingAs($viewer)->patchJson(inductionUrl($this->worker, $induction), ['conducted_by' => 'X'])->assertForbidden();
    $this->actingAs($viewer)->deleteJson(inductionUrl($this->worker, $induction))->assertForbidden();
});

it('checks safety.inductions.edit on the worker\'s own project', function () {
    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer everywhere'));
    assignRole($user, makeRole(SAFETY_EDIT, 'HSE elsewhere'), $this->p2);

    $this->actingAs($user)
        ->postJson(inductionUrl($this->worker), ['induction_type' => 'initial', 'conducted_on' => '2026-12-01'])
        ->assertForbidden();
    $this->actingAs($user)
        ->postJson(inductionUrl($this->other), ['induction_type' => 'initial', 'conducted_on' => '2026-12-01'])
        ->assertCreated();
});

it('hides workers on other projects', function () {
    $this->actingAs($this->hse)->getJson(inductionUrl($this->other))->assertNotFound();
});

it('does not reach an induction through another worker', function () {
    $sibling = Employee::factory()->onProject($this->p1)->create();
    $induction = Induction::factory()->create(['employee_id' => $sibling->id, 'project_id' => $this->p1->id]);

    $this->actingAs($this->hse)->deleteJson(inductionUrl($this->worker, $induction))->assertNotFound();
    expect(Induction::query()->whereKey($induction->id)->exists())->toBeTrue();
});

/* ---------- bulk session ---------- */

it('records one session for many workers', function () {
    $crew = Employee::factory()->onProject($this->p1)->count(3)->create();

    $this->actingAs($this->hse)
        ->postJson('/api/v1/inductions/sessions', [
            'project' => $this->p1->public_id,
            'induction_type' => 'refresher',
            'conducted_on' => '2026-12-14',
            'conducted_by' => 'HSE Officer',
            'employees' => $crew->pluck('public_id')->all(),
        ])
        ->assertCreated()
        ->assertJsonPath('data.recorded', 3);

    expect(Induction::query()->whereIn('employee_id', $crew->pluck('id'))->count())->toBe(3)
        ->and(Induction::query()->where('employee_id', $crew[0]->id)->value('next_refresher_due')->toDateString())->toBe('2027-06-14');
});

it('rejects a session that lists a worker from another project', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT]))
        ->postJson('/api/v1/inductions/sessions', [
            'project' => $this->p1->public_id,
            'induction_type' => 'initial',
            'conducted_on' => '2026-12-14',
            'employees' => [$this->worker->public_id, $this->other->public_id],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('employees');

    expect(Induction::query()->count())->toBe(0);
});

it('needs safety.inductions.add on the session project', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->postJson('/api/v1/inductions/sessions', [
            'project' => $this->p1->public_id,
            'induction_type' => 'initial',
            'conducted_on' => '2026-12-14',
            'employees' => [$this->worker->public_id],
        ])
        ->assertForbidden();
});

it('hides the HSE part from users without safety.inductions.view (e.g. the medical team)', function () {
    $nurse = userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT], $this->p1);

    $this->actingAs($nurse)->getJson(inductionUrl($this->worker))->assertForbidden();
    $this->actingAs($nurse)->getJson('/api/v1/inductions/register')->assertForbidden();
    $this->actingAs($nurse)->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertOk()
        ->assertJsonPath('data.permissions', fn (array $held): bool => ! in_array('safety.inductions.view', $held, true));
});

it('lets safety.inductions.edit read inductions without a separate view permission', function () {
    $this->actingAs($this->hse)->getJson(inductionUrl($this->worker))->assertOk();
    $this->actingAs($this->hse)->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertJsonPath('data.permissions', fn (array $held): bool => in_array('safety.inductions.view', $held, true));
});

it('limits the induction register to projects with safety.inductions.view', function () {
    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer everywhere'));
    assignRole($user, makeRole(SAFETY_VIEW, 'HSE reader'), $this->p1);

    $ids = collect($this->actingAs($user)->getJson('/api/v1/inductions/register')->assertOk()->json('data'))
        ->pluck('employee.id')->all();

    expect($ids)->toContain($this->worker->public_id)
        ->not->toContain($this->other->public_id);
});

/* ---------- worker filters ---------- */

it('filters the induction register by employee no, name and position, counts included', function () {
    $foreman = Position::query()->create(['title' => 'Foreman Filter Test']);
    $mason = Position::query()->create(['title' => 'Mason Filter Test']);
    $ravi = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'ZQ-70011', 'full_name' => 'Ravi Filterman', 'position_id' => $foreman->id]);
    $omar = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'ZQ-70022', 'full_name' => 'Omar Filterman', 'position_id' => $mason->id]);

    $ids = fn (array $query): array => collect($this->actingAs($this->hse)
        ->getJson('/api/v1/inductions/register?'.http_build_query($query))->assertOk()->json('data'))
        ->pluck('employee.id')->sort()->values()->all();
    $both = collect([$ravi->public_id, $omar->public_id])->sort()->values()->all();

    expect($ids(['employee_no' => '70011']))->toBe([$ravi->public_id])
        ->and($ids(['name' => 'filterman']))->toBe($both)
        ->and($ids(['position' => [$mason->public_id]]))->toBe([$omar->public_id])
        ->and($ids(['position' => [$mason->public_id, $foreman->public_id]]))->toBe($both)
        ->and($ids(['name' => 'filterman', 'position' => [$foreman->public_id]]))->toBe([$ravi->public_id])
        ->and($ids(['name' => '%']))->toBe([]); // wildcards are plain text

    $this->getJson('/api/v1/inductions/register?name=filterman')->assertJsonPath('meta.counts.missing', 2);
    $this->getJson('/api/v1/inductions/register?position[]=nope')->assertUnprocessable();
});

it('offers only projects and positions the user can filter by', function () {
    $here = Position::query()->create(['title' => 'Position Here']);
    $elsewhere = Position::query()->create(['title' => 'Position Elsewhere']);
    Employee::factory()->onProject($this->p1)->create(['position_id' => $here->id]);
    Employee::factory()->onProject($this->p2)->create(['position_id' => $elsewhere->id]);

    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer of all projects'));
    assignRole($user, makeRole(SAFETY_VIEW, 'Reader of one project'), $this->p1);

    $data = $this->actingAs($user)->getJson('/api/v1/inductions/register/filters')->assertOk()->json('data');

    expect(array_column($data['projects'], 'code'))->toBe(['P172C'])
        ->and(array_column($data['positions'], 'title'))->toContain('Position Here')->not->toContain('Position Elsewhere');

    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/inductions/register/filters')->assertForbidden();
});
