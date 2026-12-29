<?php

declare(strict_types=1);

use App\Contracts\Settings\SettingsRepository;
use App\Enums\IdentityDocumentType;
use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeIdentityDocument;
use App\Models\Induction;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;

/*
| Today is 15-Dec-2026 in Dubai and due_soon_days is 30, so the window is
| [15-Dec-2026, 14-Jan-2027]: day 29 and day 30 are "due soon", day 31 is valid.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P191']);

    $make = function (Project $p, ?string $due): Employee {
        $e = Employee::factory()->onProject($p)->create();
        if ($due !== null) {
            Induction::factory()->create(['employee_id' => $e->id, 'project_id' => $p->id, 'conducted_on' => CarbonImmutable::parse($due)->subMonths(6), 'next_refresher_due' => $due]);
        }

        return $e;
    };
    $this->overdue = $make($this->p1, '2026-12-14');
    $this->day29 = $make($this->p1, '2027-01-13');
    $this->day30 = $make($this->p1, '2027-01-14');
    $this->day31 = $make($this->p1, '2027-01-15');
    $this->missing = $make($this->p1, null);
    $this->elsewhere = $make($this->p2, '2026-01-01');

    $rigger = CertificateType::query()->where('name', 'Rigger')->firstOrFail();
    $welding = CertificateType::query()->where('name', 'Welding')->firstOrFail();
    $cert = fn (Employee $e, CertificateType $t, ?string $exp) => EmployeeCertificate::factory()->create(['employee_id' => $e->id, 'certificate_type_id' => $t->id, 'expires_on' => $exp]);
    $cert($this->overdue, $rigger, '2025-01-01'); // replaced by the renewal below
    $cert($this->overdue, $rigger, '2026-12-20');
    $cert($this->day29, $rigger, '2026-12-01');
    $cert($this->day30, $welding, null);
    $cert($this->elsewhere, $rigger, '2026-01-01');

    EmployeeIdentityDocument::factory()->create(['employee_id' => $this->day31->id, 'doc_type' => IdentityDocumentType::Passport, 'expiry_date' => '2027-01-10']);

    $this->viewer = userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], $this->p1);
});

it('counts the induction register by status on the user\'s projects', function () {
    $this->actingAs($this->viewer)
        ->getJson('/api/v1/inductions/register')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['valid' => 1, 'due_soon' => 2, 'overdue' => 1, 'missing' => 1])
        ->assertJsonPath('meta.total', 5)
        // Latest induction first, workers without one last.
        ->assertJsonPath('data.*.employee.id', array_map(
            fn (Employee $e) => $e->public_id,
            [$this->day31, $this->day30, $this->day29, $this->overdue, $this->missing],
        ));
});

it('puts day 29 and 30 in due soon and day 31 in valid', function () {
    $due = $this->actingAs($this->viewer)->getJson('/api/v1/inductions/register?status=due_soon')->assertOk()->json('data');
    $valid = $this->getJson('/api/v1/inductions/register?status=valid')->assertOk()->json('data');

    expect(array_column($due, 'next_refresher_due'))->toBe(['2027-01-14', '2027-01-13'])
        ->and(array_column($valid, 'next_refresher_due'))->toBe(['2027-01-15']);
});

it('moves the boundary with the due_soon_days setting', function () {
    app(SettingsRepository::class)->set('due_soon_days', 29);

    $this->actingAs($this->viewer)
        ->getJson('/api/v1/inductions/register')
        ->assertJsonPath('meta.counts', ['valid' => 2, 'due_soon' => 1, 'overdue' => 1, 'missing' => 1]);
});

it('searches the register', function () {
    $this->actingAs($this->viewer)
        ->getJson('/api/v1/inductions/register?search='.$this->day31->employee_no)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status', 'valid');
});

it('lists only the latest certificate per type in the expiry register', function () {
    $this->actingAs($this->viewer)
        ->getJson('/api/v1/certificates')
        ->assertOk()
        ->assertJsonPath('meta.counts', ['no_expiry' => 1, 'valid' => 0, 'due_soon' => 1, 'overdue' => 1])
        ->assertJsonCount(3, 'data');

    $this->getJson('/api/v1/certificates?status=overdue')
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.expires_on', '2026-12-01');
});

it('reports compliance figures on the dashboard', function () {
    $c = $this->actingAs($this->viewer)
        ->getJson('/api/v1/dashboard/summary')
        ->assertOk()
        ->json('data.compliance');

    expect($c['induction'])->toBe(['valid' => 1, 'due_soon' => 2, 'overdue' => 1, 'missing' => 1])
        ->and($c['induction_valid_percent'])->toEqual(60)
        ->and($c['refresher_overdue'])->toBe(1)
        ->and($c['certificates_expiring'])->toBe(1)
        ->and($c['certificates_expired'])->toBe(1)
        ->and($c['ids_expiring'])->toBe(1)
        ->and($c['ids_expired'])->toBe(0);
});

it('lists what needs action, scoped to the user\'s projects', function () {
    $a = $this->actingAs($this->viewer)->getJson('/api/v1/dashboard/alerts')->assertOk()->json('data');

    expect($a['refresher_overdue']['total'])->toBe(1)
        ->and($a['refresher_overdue']['items'][0]['employee']['id'])->toBe($this->overdue->public_id)
        ->and($a['refresher_due_soon']['total'])->toBe(2)
        ->and($a['certificates']['total'])->toBe(2)
        ->and($a['ids']['total'])->toBe(1)
        ->and($a['ids']['items'][0])->toMatchArray(['label' => 'Passport', 'due_on' => '2027-01-10', 'status' => 'due_soon']);

    $all = $this->actingAs(superAdmin())->getJson('/api/v1/dashboard/alerts')->json('data');
    expect($all['refresher_overdue']['total'])->toBe(2);
});

it('gives the HSE form options with the current settings', function () {
    $this->actingAs($this->viewer)
        ->getJson('/api/v1/hse/options')
        ->assertOk()
        ->assertJsonPath('data.refresher_months', 6)
        ->assertJsonPath('data.due_soon_days', 30)
        ->assertJsonStructure(['data' => ['certificate_types' => [['id', 'name', 'validity_months']], 'violation_types', 'incident_types', 'injury_types', 'ppe_items']]);
});

it('needs employees.list.view for the registers', function (string $url) {
    $this->actingAs(userWith(['qr.tags.scan'], $this->p1))->getJson($url)->assertForbidden();
})->with(['/api/v1/inductions/register', '/api/v1/certificates', '/api/v1/hse/options', '/api/v1/incidents']);
