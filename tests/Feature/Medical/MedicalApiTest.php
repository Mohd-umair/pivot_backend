<?php

declare(strict_types=1);

use App\Enums\ScreeningType;
use App\Enums\SensitiveAction;
use App\Models\DiseaseType;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\MedicalScreening;
use App\Models\Position;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->worker = Employee::factory()->onProject($this->p1)->create(['full_name' => 'Ravi Kumar']);

    // The starting roles' permissions (database/seeders/data/default_roles.php).
    $this->nurse = userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT, 'qr.tags.scan'], $this->p1);
    $this->hseAdmin = userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal', ...SAFETY_EDIT, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan'], $this->p1);
    $this->hseManager = userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal', ...SAFETY_EDIT, 'medical.summary.view', 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print', 'qr.tags.scan'], $this->p1);
});

function medicalUrl(Employee $e, string $path = 'screenings'): string
{
    return "/api/v1/employees/{$e->public_id}/{$path}";
}

/* ---------- who may see it ---------- */

it('lets the nurse record and read screenings, with observations encrypted at rest', function () {
    $id = $this->actingAs($this->nurse)->postJson(medicalUrl($this->worker), [
        'screening_type' => 'pre_employment',
        'screened_on' => '2026-12-14',
        'result' => 'fit_with_restrictions',
        'observations' => 'Mild hypertension; no work at height for 3 months.',
        'screened_by' => 'Nurse Ali',
    ])->assertCreated()
        ->assertJsonPath('data.result', 'fit_with_restrictions')
        ->assertJsonPath('data.project.code', 'P172C')
        ->json('data.id');

    $raw = DB::table('medical_screenings')->where('public_id', $id)->value('observations');
    expect($raw)->not->toContain('hypertension');

    $this->actingAs($this->nurse)->getJson(medicalUrl($this->worker))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.observations', 'Mild hypertension; no work at height for 3 months.');
});

it('logs every read of medical data', function () {
    $this->actingAs($this->nurse)->getJson(medicalUrl($this->worker))->assertOk();
    $this->actingAs($this->nurse)->getJson(medicalUrl($this->worker, 'diseases'))->assertOk();
    $this->actingAs($this->nurse)->getJson(medicalUrl($this->worker, 'health-register'))->assertOk();

    $logs = SensitiveAccessLog::query()->where('action', SensitiveAction::ViewMedical)->get();
    expect($logs)->toHaveCount(3)
        ->and($logs->pluck('context.section')->all())->toBe(['screenings', 'diseases', 'health_register'])
        ->and($logs->every(fn ($l) => $l->user_id === $this->nurse->id && $l->employee_id === $this->worker->id))->toBeTrue();
});

it('hides the medical part from HSE Admin', function () {
    MedicalScreening::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);

    foreach (['screenings', 'diseases', 'health-register', 'medical-summary'] as $path) {
        $this->actingAs($this->hseAdmin)->getJson(medicalUrl($this->worker, $path))->assertForbidden();
    }
    $this->actingAs($this->hseAdmin)->postJson(medicalUrl($this->worker), [
        'screening_type' => 'pre_employment', 'screened_on' => '2026-12-14', 'result' => 'fit',
    ])->assertForbidden();
    $this->actingAs($this->hseAdmin)->getJson('/api/v1/medical/worklist')->assertForbidden();

    $this->actingAs($this->hseAdmin)->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertOk()
        ->assertJsonPath('data.permissions', fn (array $held): bool => array_filter($held, fn (string $key): bool => str_starts_with($key, 'medical.')) === []);

    expect(SensitiveAccessLog::query()->count())->toBe(0);
});

it('checks medical.screenings.view on the worker\'s own project', function () {
    $nurseElsewhere = activeUser();
    assignRole($nurseElsewhere, makeRole(EMPLOYEES_VIEW, 'Viewer all'));
    assignRole($nurseElsewhere, makeRole([...MEDICAL_VIEW, ...MEDICAL_EDIT], 'Nurse P200'), $this->p2);

    $this->actingAs($nurseElsewhere)->getJson(medicalUrl($this->worker))->assertForbidden();
    $this->actingAs($nurseElsewhere)->getJson(medicalUrl($this->worker, 'diseases'))->assertForbidden();
});

it('gives medical.summary.view the latest result per type and nothing else', function () {
    MedicalScreening::factory()->create([
        'employee_id' => $this->worker->id, 'project_id' => $this->p1->id,
        'screening_type' => ScreeningType::PreEmployment, 'screened_on' => '2026-01-10', 'result' => 'unfit',
    ]);
    MedicalScreening::factory()->create([
        'employee_id' => $this->worker->id, 'project_id' => $this->p1->id,
        'screening_type' => ScreeningType::PreEmployment, 'screened_on' => '2026-02-10', 'result' => 'fit',
        'observations' => 'Secret clinical note',
    ]);

    $response = $this->actingAs($this->hseManager)->getJson(medicalUrl($this->worker, 'medical-summary'))
        ->assertOk()
        ->assertJsonPath('data.pre_employment', ['screening_type' => 'pre_employment', 'screened_on' => '2026-02-10', 'result' => 'fit'])
        ->assertJsonPath('data.post_induction', null);
    expect($response->getContent())->not->toContain('Secret');

    $this->actingAs($this->hseManager)->getJson(medicalUrl($this->worker))->assertForbidden();
    expect(SensitiveAccessLog::query()->where('action', SensitiveAction::ViewMedical)->count())->toBe(1);
});

/* ---------- writing ---------- */

it('validates screenings and needs a project', function () {
    $this->actingAs($this->nurse)->postJson(medicalUrl($this->worker), [
        'screening_type' => 'annual', 'screened_on' => '2027-02-01', 'result' => 'maybe',
    ])->assertUnprocessable()->assertJsonValidationErrors(['screening_type', 'screened_on', 'result']);

    $nurseAll = userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW, ...MEDICAL_EDIT]);
    $noProject = Employee::factory()->create(['current_project_id' => null]);
    $this->actingAs($nurseAll)->postJson(medicalUrl($noProject), [
        'screening_type' => 'pre_employment', 'screened_on' => '2026-12-14', 'result' => 'fit',
    ])->assertUnprocessable()->assertJsonPath('message', 'Assign the employee to a project before recording a screening.');
});

it('updates and deletes a screening only under its own employee', function () {
    $screening = MedicalScreening::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id]);
    $other = Employee::factory()->onProject($this->p1)->create();

    $this->actingAs($this->nurse)->patchJson(medicalUrl($this->worker)."/{$screening->public_id}", ['result' => 'unfit'])
        ->assertOk()->assertJsonPath('data.result', 'unfit');
    $this->actingAs($this->nurse)->deleteJson(medicalUrl($other)."/{$screening->public_id}")->assertNotFound();
    $this->actingAs($this->nurse)->deleteJson(medicalUrl($this->worker)."/{$screening->public_id}")->assertNoContent();

    expect(MedicalScreening::query()->count())->toBe(0);
});

it('records diseases with encrypted notes', function () {
    $type = DiseaseType::query()->firstOrFail();

    $this->actingAs($this->nurse)->postJson(medicalUrl($this->worker, 'diseases'), [
        'disease_type' => $type->public_id, 'diagnosed_on' => '2025-05-01', 'notes' => 'On daily medication',
    ])->assertCreated()
        ->assertJsonPath('data.disease_type.name', $type->name)
        ->assertJsonPath('data.is_active', true)
        ->assertJsonPath('data.notes', 'On daily medication');

    expect(DB::table('employee_diseases')->value('notes'))->not->toContain('medication');

    $this->actingAs($this->nurse)->postJson(medicalUrl($this->worker, 'diseases'), ['disease_type' => 'nope'])
        ->assertUnprocessable()->assertJsonValidationErrors(['disease_type']);
});

it('opens one health register per employee and changes it in place', function () {
    $this->actingAs($this->nurse)->getJson(medicalUrl($this->worker, 'health-register'))->assertOk()->assertJsonPath('data', null);

    $this->actingAs($this->nurse)->putJson(medicalUrl($this->worker, 'health-register'), ['opened_on' => '2026-03-01', 'kept_by' => 'Site clinic'])
        ->assertCreated()->assertJsonPath('data.kept_by', 'Site clinic')->assertJsonPath('data.file', null);
    $this->actingAs($this->nurse)->putJson(medicalUrl($this->worker, 'health-register'), ['opened_on' => '2026-03-02'])
        ->assertOk()->assertJsonPath('data.opened_on', '2026-03-02');

    expect(DB::table('health_registers')->count())->toBe(1);
});

/* ---------- worklist ---------- */

it('lists pending pre-employment and post-induction screenings by project', function () {
    $new = $this->worker; // no screening at all
    $screenedPre = Employee::factory()->onProject($this->p1)->create(['full_name' => 'Pre Done']);
    MedicalScreening::factory()->create(['employee_id' => $screenedPre->id, 'project_id' => $this->p1->id, 'screened_on' => '2026-11-01']);
    Induction::factory()->conductedOn('2026-12-01')->create(['employee_id' => $screenedPre->id, 'project_id' => $this->p1->id]);

    $postDone = Employee::factory()->onProject($this->p1)->create(['full_name' => 'Post Done']);
    MedicalScreening::factory()->create(['employee_id' => $postDone->id, 'project_id' => $this->p1->id]);
    Induction::factory()->conductedOn('2026-10-01')->create(['employee_id' => $postDone->id, 'project_id' => $this->p1->id]);
    MedicalScreening::factory()->create([
        'employee_id' => $postDone->id, 'project_id' => $this->p1->id,
        'screening_type' => ScreeningType::PostInduction, 'screened_on' => '2026-10-02',
    ]);
    Employee::factory()->onProject($this->p2)->create(); // not the nurse's project

    $this->actingAs($this->nurse)->getJson('/api/v1/medical/worklist')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['pre_employment' => 1, 'post_induction' => 1])
        ->assertJsonPath('data.0.id', $new->public_id);

    $this->actingAs($this->nurse)->getJson('/api/v1/medical/worklist?type=post_induction')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.full_name', 'Pre Done')
        ->assertJsonPath('data.0.last_induction_on', '2026-12-01');

    $this->actingAs($this->nurse)->getJson("/api/v1/medical/worklist?project={$this->p2->public_id}")->assertForbidden();
});

it('filters the worklist by employee no, name and position, counts included', function () {
    $foreman = Position::query()->create(['title' => 'Foreman Filter Test']);
    $omar = Employee::factory()->onProject($this->p1)->create([
        'employee_no' => 'ZQ-70022', 'full_name' => 'Omar Filterman', 'position_id' => $foreman->id,
    ]);

    foreach (['employee_no=70022', 'name=filterman', "position[]={$foreman->public_id}"] as $query) {
        $this->actingAs($this->nurse)->getJson("/api/v1/medical/worklist?{$query}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $omar->public_id)
            ->assertJsonPath('meta.counts.pre_employment', 1);
    }
    $this->getJson("/api/v1/medical/worklist?name=ravi&position[]={$foreman->public_id}")->assertOk()->assertJsonCount(0, 'data');
});

it('gives the worklist filter choices to medical users only', function () {
    $foreman = Position::query()->create(['title' => 'Foreman Filter Test']);
    Employee::factory()->onProject($this->p1)->create(['position_id' => $foreman->id]);

    $data = $this->actingAs($this->nurse)->getJson('/api/v1/medical/worklist/filters')->assertOk()->json('data');
    expect(array_column($data['projects'], 'code'))->toBe(['P172C'])
        ->and(array_column($data['positions'], 'id'))->toContain($foreman->public_id);

    $this->actingAs($this->hseAdmin)->getJson('/api/v1/medical/worklist/filters')->assertForbidden();
});

it('serves the disease list to medical users only', function () {
    $this->actingAs($this->nurse)->getJson('/api/v1/medical/options')
        ->assertOk()->assertJsonStructure(['data' => ['disease_types' => [['id', 'name', 'category']]]]);
    $this->actingAs($this->hseAdmin)->getJson('/api/v1/medical/options')->assertForbidden();
});
