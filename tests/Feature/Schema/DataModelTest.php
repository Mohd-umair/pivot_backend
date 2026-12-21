<?php

declare(strict_types=1);

use App\Enums\HelmetTagStatus;
use App\Enums\IdentityDocumentType;
use App\Models\AlertRule;
use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeCompliance;
use App\Models\EmployeeIdentityDocument;
use App\Models\HelmetTag;
use App\Models\Induction;
use App\Models\MedicalScreening;
use App\Models\Nationality;
use App\Models\Project;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->employee = Employee::factory()->onProject($this->project)->create();
});

it('seeds the starting lookups, nationalities and alert rules idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class); // second run adds nothing

    expect(CertificateType::query()->count())->toBe(21)
        ->and(CertificateType::query()->whereNull('validity_months')->count())->toBe(21)
        ->and(Nationality::query()->count())->toBe(249)
        ->and(Nationality::query()->where('iso2', 'AE')->value('name'))->toBe('United Arab Emirates')
        ->and(AlertRule::query()->count())->toBe(10); // one per AlertEvent and AlertChannel (email, in the app)
});

it('encrypts identity numbers at rest and finds them by blind index in any format', function () {
    $doc = EmployeeIdentityDocument::factory()->emiratesId()->create([
        'employee_id' => $this->employee->id,
        'doc_number' => '784-1990-1234567-1',
    ]);

    $raw = DB::table('employee_identity_documents')->where('id', $doc->id)->first();
    expect($raw->doc_number)->not->toContain('1234567')
        ->and($raw->doc_number_hash)->toHaveLength(64)
        ->and($doc->fresh()->doc_number)->toBe('784-1990-1234567-1');

    // Spaces / no dashes / lower case all find the same document.
    $found = EmployeeIdentityDocument::query()->whereDocNumber(IdentityDocumentType::EmiratesId, '784 1990 1234567 1')->first();
    expect($found?->is($doc))->toBeTrue()
        ->and(EmployeeIdentityDocument::query()->whereDocNumber(IdentityDocumentType::Passport, '784199012345671')->exists())->toBeFalse()
        ->and($doc->maskedNumber())->toBe('***********5671');
});

it('rejects the same document number twice for one document type', function () {
    EmployeeIdentityDocument::factory()->create(['employee_id' => $this->employee->id, 'doc_number' => 'N1234567']);

    expect(fn () => EmployeeIdentityDocument::factory()->create(['doc_number' => 'n-1234567']))
        ->toThrow(QueryException::class);
});

it('never writes encrypted values to the activity log', function () {
    EmployeeIdentityDocument::factory()->create(['employee_id' => $this->employee->id, 'doc_number' => 'Z9988776']);
    MedicalScreening::factory()->create([
        'employee_id' => $this->employee->id,
        'project_id' => $this->project->id,
        'observations' => 'Known asthma, carries inhaler',
    ]);

    $log = Activity::query()->get()->toJson();
    expect($log)->not->toContain('Z9988776')
        ->and($log)->not->toContain('asthma')
        ->and(DB::table('medical_screenings')->value('observations'))->not->toContain('asthma');
});

it('builds compliance dates from the latest records only', function () {
    Induction::factory()->conductedOn('2026-01-10')->create(['employee_id' => $this->employee->id, 'project_id' => $this->project->id]);
    Induction::factory()->conductedOn('2026-09-01')->create(['employee_id' => $this->employee->id, 'project_id' => $this->project->id]);

    $rigger = CertificateType::query()->create(['name' => 'Rigger']);
    // Expired certificate, renewed later: the renewal hides the expired one.
    EmployeeCertificate::factory()->create(['employee_id' => $this->employee->id, 'certificate_type_id' => $rigger->id, 'expires_on' => '2026-01-01']);
    EmployeeCertificate::factory()->create(['employee_id' => $this->employee->id, 'certificate_type_id' => $rigger->id, 'expires_on' => '2027-06-30']);

    $row = EmployeeCompliance::query()->findOrFail($this->employee->id);

    expect($row->last_induction_on?->toDateString())->toBe('2026-09-01')
        ->and($row->next_refresher_due?->toDateString())->toBe('2027-03-01')
        ->and($row->nearest_certificate_expiry?->toDateString())->toBe('2027-06-30')
        ->and($row->nearest_id_expiry)->toBeNull()
        ->and($row->missing_hse)->toBeFalse()
        ->and($row->missing_hr)->toBeTrue()
        ->and($row->missing_medical)->toBeTrue();
});

it('leaves inactive employees out of the compliance view and keeps it read-only', function () {
    $left = Employee::factory()->onProject($this->project)->create(['status' => 'left']);

    expect(EmployeeCompliance::query()->find($left->id))->toBeNull();

    $row = EmployeeCompliance::query()->findOrFail($this->employee->id);
    expect(fn () => $row->save())->toThrow(LogicException::class);
});

it('scopes the compliance view to the user\'s projects', function () {
    $other = Project::factory()->create(['company_id' => pivotCompany()->id]);
    Employee::factory()->onProject($other)->count(2)->create();
    $user = activeUser();
    assignRole($user, makeRole(['employees.view'], 'Viewer'), $this->project);

    Sanctum::actingAs($user);
    $this->app['auth']->guard('web')->setUser($user);

    expect(EmployeeCompliance::query()->pluck('employee_id')->all())->toBe([$this->employee->id]);
});

it('returns only the active helmet tag as the current one', function () {
    HelmetTag::factory()->create(['employee_id' => $this->employee->id, 'status' => HelmetTagStatus::Lost, 'issued_at' => now()->subMonth()]);
    $active = HelmetTag::factory()->create(['employee_id' => $this->employee->id, 'issued_at' => now()]);

    expect($this->employee->activeHelmetTag?->is($active))->toBeTrue()
        ->and(HelmetTag::query()->active()->count())->toBe(1);
});
