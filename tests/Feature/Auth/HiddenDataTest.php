<?php

declare(strict_types=1);

use App\Enums\AlertEvent;
use App\Exports\ComplianceExport;
use App\Exports\EmployeesExport;
use App\Models\AlertRule;
use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeIdentityDocument;
use App\Models\Induction;
use App\Models\Project;
use App\Models\StoredFile;
use App\Services\Alerts\AlertService;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

/*
| Data of one part of the app must not show through another part: the
| employee list, the profile, Excel files, a file link and the daily alerts
| follow the same permissions as the page the data belongs to.
*/

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P1']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P2']);
    $rigger = CertificateType::query()->where('name', 'Rigger')->value('id');
    foreach (['one' => $this->p1, 'two' => $this->p2] as $name => $project) {
        $e = $this->{$name} = Employee::factory()->onProject($project)->create(['employee_no' => $name]);
        Induction::factory()->create(['employee_id' => $e->id, 'project_id' => $project->id, 'next_refresher_due' => '2026-12-20']);
        EmployeeCertificate::factory()->create(['employee_id' => $e->id, 'certificate_type_id' => $rigger, 'expires_on' => '2026-12-22']);
        EmployeeIdentityDocument::factory()->create(['employee_id' => $e->id, 'expiry_date' => '2026-12-24']);
        EmployeeEmergencyContact::factory()->create(['employee_id' => $e->id, 'is_primary' => true]);
    }
    // Sees both projects, inductions and certificates only on P1.
    $this->mixed = userWith(EMPLOYEES_VIEW);
    assignRole($this->mixed, makeRole(['safety.inductions.view', 'safety.certificates.view'], 'Safety P1'), $this->p1);
});

/** @return array<string, array<string, mixed>> compliance by employee number */
function complianceInList(): array
{
    return collect(test()->getJson('/api/v1/employees')->assertOk()->json('data'))->pluck('compliance', 'employee_no')->all();
}

it('leaves induction and certificate status out of the list and the profile', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW));
    $hidden = ['induction_status' => null, 'last_induction_on' => null, 'next_refresher_due' => null, 'certificate_status' => null,
        'nearest_certificate_expiry' => null, 'missing_hse' => null, 'missing_medical' => null];

    expect(complianceInList()['one'])->toMatchArray($hidden)->toMatchArray(['id_status' => 'due_soon']);
    expect($this->getJson("/api/v1/employees/{$this->one->public_id}")->json('data.compliance'))->toMatchArray($hidden);
});

it('shows each status only on the projects where the user may see it', function () {
    $this->actingAs($this->mixed);

    expect(complianceInList()['one'])->toMatchArray(['induction_status' => 'due_soon', 'certificate_status' => 'due_soon'])
        ->and(complianceInList()['two'])->toMatchArray(['induction_status' => null, 'certificate_status' => null]);
});

it('does not tell the status through the filter or the number cards', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW))->getJson('/api/v1/employees?compliance=due_soon')->assertOk()->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/employees/summary')->assertJsonPath('data.induction_missing', null)->assertJsonPath('data.induction_overdue', null)->assertJsonPath('data.id_missing', 0);

    $this->actingAs($this->mixed)->getJson('/api/v1/employees?compliance=due_soon')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.employee_no', 'one');
    $this->actingAs(userWith(['employees.list.view']))->getJson('/api/v1/employees/summary')->assertJsonPath('data.id_missing', null);
});

it('leaves out the columns of the employee Excel file the user may not see', function () {
    Excel::fake();
    $columns = fn (EmployeesExport $e): array => array_map(fn (array $row): array => array_combine($e->headings(), $row), iterator_to_array($e->generator(), false));

    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'employees.list.export']))->get('/api/v1/exports/employees.xlsx')->assertOk();
    Excel::assertDownloaded('employees-2026-12-15.xlsx', function (EmployeesExport $e) use ($columns): bool {
        expect($e->headings())->not->toContain('Induction status')->not->toContain('Next refresher due')->not->toContain('Certificate status')->toContain('ID status')
            ->and($columns($e)[0]['ID status'])->toBe('Due soon')
            ->and($e->columnFormats())->toHaveKeys(['J', 'M'])->toHaveCount(2) // joining date and ID expiry
            ->and($e->columnWidths())->toHaveCount(13);

        return true;
    });

    assignRole($this->mixed, makeRole(['employees.list.export'], 'Exporter'));
    $this->actingAs($this->mixed)->get('/api/v1/exports/employees.xlsx?sort=employee_no')->assertOk();
    Excel::assertDownloaded('employees-2026-12-15.xlsx', function (EmployeesExport $e) use ($columns): bool {
        $rows = collect($columns($e))->keyBy('Employee no');
        expect($rows['one']['Induction status'])->toBe('Due soon')->and($rows['two']['Induction status'])->toBeNull()
            ->and($rows['two']['Nearest certificate expiry'])->toBeNull();

        return true;
    });
});

it('leaves the same data out of the compliance report and its totals', function () {
    Excel::fake();
    assignRole($this->mixed, makeRole(['safety.compliance.export'], 'Reporter'));
    $this->actingAs($this->mixed)->get('/api/v1/exports/compliance.xlsx')->assertOk();

    Excel::assertDownloaded('compliance-2026-12-15.xlsx', function (ComplianceExport $e): bool {
        [$summary, $detail] = $e->sheets();
        $rows = array_map(fn (array $r): array => array_combine($summary->headings(), $r), $summary->array());
        expect($rows[0]['Induction due soon (30 days)'])->toBe(1)->and($rows[1]['Induction due soon (30 days)'])->toBeNull()
            ->and($rows[2]['Induction due soon (30 days)'])->toBe(1)->and($rows[2]['Active employees'])->toBe(2)->and($rows[2]['IDs due soon'])->toBe(2)
            ->and($detail->headings())->toContain('Induction status')->not->toContain('Medical data missing');

        return true;
    });
});

it('opens the copy of a certificate only with the certificates permission', function () {
    Storage::fake('local');
    $file = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'category' => 'certificate', 'path' => 'certificate/a.pdf']);
    Storage::disk('local')->put('certificate/a.pdf', '%PDF-1.4');
    $this->one->certificates()->firstOrFail()->forceFill(['file_id' => $file->id])->save();

    $this->actingAs(userWith(EMPLOYEES_VIEW))->get("/api/v1/files/{$file->public_id}")->assertForbidden();
    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'safety.certificates.view']))->get("/api/v1/files/{$file->public_id}")->assertOk();
});

it('replaces an existing copy only with the edit permission', function () {
    Storage::fake('local');
    $certificate = $this->one->certificates()->firstOrFail();
    $upload = fn () => $this->post('/api/v1/files', [
        'file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\n%%EOF"),
        'category' => 'certificate', 'employee' => $this->one->public_id, 'record' => $certificate->public_id,
    ], ['Accept' => 'application/json']);

    $this->actingAs(userWith(['employees.list.view', 'safety.certificates.add']));
    $upload()->assertCreated();
    $upload()->assertForbidden();
    $this->actingAs(userWith(['employees.list.view', 'safety.certificates.edit']));
    $upload()->assertCreated();
});

it('hides contacts, document counts and their history from a user of the list only', function () {
    $this->actingAs(userWith(['employees.list.view']))->getJson("/api/v1/employees/{$this->one->public_id}")->assertOk()
        ->assertJsonPath('data.primary_contact', null)
        ->assertJsonPath('data.counts', ['documents' => null, 'contacts' => null])
        ->assertJsonPath('data.compliance.id_status', null);

    $subjects = fn (): array => array_unique(array_column($this->getJson("/api/v1/employees/{$this->one->public_id}/history?per_page=100")->assertOk()->json('data'), 'subject'));
    expect($subjects())->toBe(['employee']);

    $this->actingAs(userWith(EMPLOYEES_VIEW));
    expect($subjects())->toContain('identity_document', 'emergency_contact');
});

it('sends an alert only for what the recipient may see', function () {
    $role = makeRole(EMPLOYEES_VIEW, 'Recipients');
    $viewer = activeUser();
    assignRole($viewer, $role);
    assignRole($this->mixed, $role);
    foreach ([AlertEvent::RefresherDue, AlertEvent::CertificateExpiry, AlertEvent::IdExpiry] as $event) {
        AlertRule::query()->create(['company_id' => pivotCompany()->id, 'event' => $event, 'days_before' => 30, 'channel' => 'mail', 'recipient_role_ids' => [$role->id]]);
    }

    $planned = collect(app(AlertService::class)->plan(CarbonImmutable::parse('2026-12-15')))->mapWithKeys(fn (array $p): array => [$p['user']->id => $p['digest']->counts()]);

    // The first may see none of the three; the other inductions and certificates on P1.
    expect($planned->all())->toBe([$this->mixed->id => ['refresher_due' => 1, 'certificate_expiry' => 1]]);
});
