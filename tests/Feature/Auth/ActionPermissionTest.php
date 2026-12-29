<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\CertificateType;
use App\Models\DiseaseType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeEmergencyContact;
use App\Models\EmployeeIdentityDocument;
use App\Models\Incident;
use App\Models\IncidentType;
use App\Models\Induction;
use App\Models\MedicalScreening;
use App\Models\Project;
use App\Models\ViolationType;
use Database\Seeders\LookupSeeder;

/*
| One permission per action, on the API: with only that permission (and the
| employee list) the action is not refused; with every other permission of the
| catalog it is. "Not refused" may still be a validation error: only 403 counts.
*/

beforeEach(function () {
    $this->seed(LookupSeeder::class);
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $worker = $this->worker = Employee::factory()->onProject($this->p1)->create();
    $on = ['employee_id' => $worker->id, 'project_id' => $this->p1->id];

    $this->ids = [
        '{e}' => $worker->public_id,
        '{document}' => EmployeeIdentityDocument::factory()->create(['employee_id' => $worker->id])->public_id,
        '{contact}' => EmployeeEmergencyContact::factory()->create(['employee_id' => $worker->id])->public_id,
        '{induction}' => Induction::factory()->create($on)->public_id,
        '{certificate}' => EmployeeCertificate::factory()->create(['employee_id' => $worker->id, 'certificate_type_id' => CertificateType::query()->value('id')])->public_id,
        '{screening}' => MedicalScreening::factory()->create($on)->public_id,
        '{violation}' => $worker->violations()->create(['project_id' => $this->p1->id, 'violation_type_id' => ViolationType::query()->value('id'), 'occurred_on' => '2026-01-01', 'warning_level' => 'verbal'])->public_id,
        '{disease}' => $worker->diseases()->create(['disease_type_id' => DiseaseType::query()->value('id'), 'is_active' => true])->public_id,
        '{incident}' => Incident::query()->create(['project_id' => $this->p1->id, 'report_no' => 'T-1', 'occurred_at' => now()->subDay(), 'incident_type_id' => IncidentType::query()->value('id')])->public_id,
    ];
});

it('needs exactly its own permission', function (string $permission, string $method, string $url) {
    $url = '/api/v1/'.strtr($url, $this->ids);
    $body = $method !== 'GET' && in_array($url, ['/api/v1/employees', '/api/v1/inductions/sessions', '/api/v1/incidents', "/api/v1/employees/{$this->worker->public_id}/assignments"], true)
        ? ['project' => $this->p1->public_id] : [];

    $catalog = app(PermissionCatalog::class);
    $others = array_values(array_filter($catalog->keys(), fn (string $key): bool => ! in_array($permission, $catalog->expand($key), true)));
    $this->actingAs(userWith($others, $this->p1))->json($method, $url, $body)->assertForbidden();

    $status = $this->actingAs(userWith(['employees.list.view', $permission], $this->p1))->json($method, $url, $body)->baseResponse->getStatusCode();
    expect($status)->toBeIn([200, 201, 204, 422]);
})->with([
    ['dashboard.overview.view', 'GET', 'dashboard/summary'],
    ['dashboard.overview.view', 'GET', 'dashboard/alerts'],
    ['employees.list.add', 'POST', 'employees'],
    ['employees.list.edit', 'PATCH', 'employees/{e}/hr'],
    ['employees.list.delete', 'DELETE', 'employees/{e}'],
    ['employees.list.export', 'GET', 'exports/employees.xlsx'],
    ['employees.documents.view', 'GET', 'employees/{e}/documents'],
    ['employees.documents.add', 'POST', 'employees/{e}/documents'],
    ['employees.documents.edit', 'PATCH', 'employees/{e}/documents/{document}'],
    ['employees.documents.delete', 'DELETE', 'employees/{e}/documents/{document}'],
    ['employees.documents.reveal', 'POST', 'employees/{e}/documents/{document}/reveal'],
    ['employees.contacts.view', 'GET', 'employees/{e}/emergency-contacts'],
    ['employees.contacts.add', 'POST', 'employees/{e}/emergency-contacts'],
    ['employees.contacts.edit', 'PATCH', 'employees/{e}/emergency-contacts/{contact}'],
    ['employees.contacts.delete', 'DELETE', 'employees/{e}/emergency-contacts/{contact}'],
    ['employees.transfers.view', 'GET', 'employees/{e}/assignments'],
    ['employees.transfers.add', 'POST', 'employees/{e}/assignments'],
    ['safety.inductions.view', 'GET', 'employees/{e}/inductions'],
    ['safety.inductions.view', 'GET', 'inductions/register'],
    ['safety.inductions.view', 'GET', 'inductions/register/filters'],
    ['safety.inductions.add', 'POST', 'employees/{e}/inductions'],
    ['safety.inductions.add', 'POST', 'inductions/sessions'],
    ['safety.inductions.edit', 'PATCH', 'employees/{e}/inductions/{induction}'],
    ['safety.inductions.delete', 'DELETE', 'employees/{e}/inductions/{induction}'],
    ['safety.certificates.view', 'GET', 'employees/{e}/certificates'],
    ['safety.certificates.view', 'GET', 'certificates'],
    ['safety.certificates.add', 'POST', 'employees/{e}/certificates'],
    ['safety.certificates.edit', 'PATCH', 'employees/{e}/certificates/{certificate}'],
    ['safety.certificates.delete', 'DELETE', 'employees/{e}/certificates/{certificate}'],
    ['safety.violations.view', 'GET', 'employees/{e}/violations'],
    ['safety.violations.add', 'POST', 'employees/{e}/violations'],
    ['safety.violations.edit', 'PATCH', 'employees/{e}/violations/{violation}'],
    ['safety.violations.delete', 'DELETE', 'employees/{e}/violations/{violation}'],
    ['safety.incidents.view', 'GET', 'incidents'],
    ['safety.incidents.view', 'GET', 'incidents/{incident}'],
    ['safety.incidents.view', 'GET', 'employees/{e}/incidents'],
    ['safety.incidents.add', 'POST', 'incidents'],
    ['safety.incidents.edit', 'PATCH', 'incidents/{incident}'],
    ['safety.incidents.delete', 'DELETE', 'incidents/{incident}'],
    ['safety.compliance.export', 'GET', 'exports/compliance.xlsx'],
    ['medical.screenings.view', 'GET', 'employees/{e}/screenings'],
    ['medical.screenings.view', 'GET', 'medical/worklist'],
    ['medical.screenings.view', 'GET', 'medical/worklist/filters'],
    ['medical.screenings.add', 'POST', 'employees/{e}/screenings'],
    ['medical.screenings.edit', 'PATCH', 'employees/{e}/screenings/{screening}'],
    ['medical.screenings.delete', 'DELETE', 'employees/{e}/screenings/{screening}'],
    ['medical.diseases.view', 'GET', 'employees/{e}/diseases'],
    ['medical.diseases.add', 'POST', 'employees/{e}/diseases'],
    ['medical.diseases.edit', 'PATCH', 'employees/{e}/diseases/{disease}'],
    ['medical.diseases.delete', 'DELETE', 'employees/{e}/diseases/{disease}'],
    ['medical.register.view', 'GET', 'employees/{e}/health-register'],
    ['medical.register.edit', 'PUT', 'employees/{e}/health-register'],
    ['medical.summary.view', 'GET', 'employees/{e}/medical-summary'],
]);

it('adds documents and contacts with a new employee only with their own permission', function (string $part, string $permission) {
    $body = ['project' => $this->p1->public_id, $part => [['any' => 'thing']]];

    $this->actingAs(userWith(['employees.list.add'], $this->p1))->postJson('/api/v1/employees', $body)->assertForbidden();
    $this->actingAs(userWith(['employees.list.add', $permission], $this->p1))->postJson('/api/v1/employees', $body)->assertUnprocessable();
})->with([['documents', 'employees.documents.add'], ['contacts', 'employees.contacts.add']]);

it('checks a worker without a project only against company-wide permissions', function () {
    $this->worker->forceFill(['current_project_id' => null])->save();

    expect(userWith(['employees.contacts.add'], $this->p1)->can('employees.contacts.add', $this->worker))->toBeFalse()
        ->and(userWith(['employees.contacts.add'])->can('employees.contacts.add', $this->worker))->toBeTrue();
});
