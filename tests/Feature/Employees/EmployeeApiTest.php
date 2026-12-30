<?php

declare(strict_types=1);

use App\Enums\IdentityDocumentType;
use App\Models\Employee;
use App\Models\EmployeeIdentityDocument;
use App\Models\HelmetTag;
use App\Models\Induction;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use App\Models\StoredFile;
use App\Services\Employees\EmployeeTransferService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P191']);
    $this->mine = Employee::factory()->onProject($this->p1)->count(3)->create();
    $this->theirs = Employee::factory()->onProject($this->p2)->count(2)->create();
});

function validEmployeePayload(Project $project, array $overrides = []): array
{
    return [
        'employee_no' => '70001',
        'full_name' => '  Ahmed   Khan  ',
        'contract_type' => 'LABOUR',
        'blood_group' => 'O+',
        'joining_date' => '2026-03-01',
        'project' => $project->public_id,
        'documents' => [
            ['doc_type' => 'passport', 'doc_number' => 'n1234567', 'expiry_date' => '2030-01-01'],
            ['doc_type' => 'emirates_id', 'doc_number' => '784-1990-1234567-1'],
        ],
        'contacts' => [
            ['contact_name' => 'Sara Khan', 'relationship' => 'Wife', 'phone' => '+971 50 123 4567'],
        ],
        ...$overrides,
    ];
}

/* ---------- list ---------- */

it('lists only employees on the user\'s projects', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->getJson('/api/v1/employees')
        ->assertOk()
        ->assertJsonCount(3, 'data')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonMissingPath('data.0.id_internal');
});

it('says whether the project of an employee is a department or a site (the default drawing depends on it)', function () {
    $office = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => '003', 'name' => 'Finance Department']);
    $clerk = Employee::factory()->onProject($office)->create();
    $this->actingAs(userWith(['employees.list.view']));

    $groups = collect($this->getJson('/api/v1/employees?per_page=50')->assertOk()->json('data'))->pluck('project.group', 'id');
    expect($groups[$clerk->public_id])->toBe('department')
        ->and($groups[$this->mine[0]->public_id])->toBe('project');
    $this->getJson("/api/v1/employees/{$clerk->public_id}")->assertOk()->assertJsonPath('data.project.group', 'department');
});

it('tells the grid which row actions the user may take, per project', function () {
    // HR editor on P1 only, viewer company-wide: edit/delete on P1 rows, view only on P2 rows.
    $user = activeUser();
    assignRole($user, makeRole([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], 'HR P1'), $this->p1);
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer all'));

    $rows = collect($this->actingAs($user)->getJson('/api/v1/employees?per_page=50')->assertOk()->json('data'))
        ->keyBy('id');

    foreach ($this->mine as $e) {
        expect($rows[$e->public_id]['abilities'])->toBe(['update' => true, 'delete' => true]);
    }
    foreach ($this->theirs as $e) {
        expect($rows[$e->public_id]['abilities'])->toBe(['update' => false, 'delete' => false]);
    }
});

it('gives small photos of the rows on the screen, only on the user\'s projects', function () {
    Storage::fake('local');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
    Storage::disk('local')->put('p.png', $png);
    $with = $this->mine[0];
    foreach ([$with, $this->theirs[0]] as $e) {
        $file = StoredFile::factory()->create(['company_id' => pivotCompany()->id, 'disk' => 'local', 'path' => 'p.png', 'mime' => 'image/png', 'size_bytes' => strlen($png)]);
        $e->forceFill(['photo_file_id' => $file->id])->save();
    }
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1));

    $rows = collect($this->getJson('/api/v1/employees')->assertOk()->json('data'))->pluck('has_photo', 'id');
    expect($rows[$with->public_id])->toBeTrue()->and($rows[$this->mine[1]->public_id])->toBeFalse();

    $ids = http_build_query(['people' => [$with->public_id, $this->mine[1]->public_id, $this->theirs[0]->public_id]]);
    $data = $this->getJson("/api/v1/employees/photos?{$ids}")->assertOk()->json('data');
    expect(array_keys($data))->toBe([$with->public_id])->and($data[$with->public_id])->toStartWith('data:image/');

    $this->actingAs(userWith(['ppe.items.view']))->getJson("/api/v1/employees/photos?{$ids}")->assertForbidden();
});

it('lets a company-wide user see every project, with server paging', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW))
        ->getJson('/api/v1/employees?per_page=2&page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.total', 5)
        ->assertJsonPath('meta.current_page', 2);
});

it('filters, searches and sorts', function () {
    $user = userWith(EMPLOYEES_VIEW);
    $target = $this->theirs->first();
    $target->update(['full_name' => 'Zakir Hussain', 'employee_no' => '99001']);

    $this->actingAs($user)->getJson('/api/v1/employees?project[]='.$this->p2->public_id)
        ->assertJsonPath('meta.total', 2);
    $this->actingAs($user)->getJson('/api/v1/employees?search=zakir')
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.employee_no', '99001');
    $this->actingAs($user)->getJson('/api/v1/employees?search=990')
        ->assertJsonPath('data.0.full_name', 'Zakir Hussain');
    $this->actingAs($user)->getJson('/api/v1/employees?sort=full_name&direction=desc')
        ->assertJsonPath('data.0.full_name', 'Zakir Hussain');
    $this->actingAs($user)->getJson('/api/v1/employees?contract_type[]=NOPE')
        ->assertUnprocessable();
});

it('finds an employee by helmet tag code (the top bar search)', function () {
    $employee = $this->mine->first();
    HelmetTag::factory()->create(['employee_id' => $employee->id, 'tag_code' => 'abcdefghjkmnpqrstuvw']);

    $this->actingAs(userWith(EMPLOYEES_VIEW))
        ->getJson('/api/v1/employees?search=ABCDEFGHJKMNPQRSTUVW')
        ->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $employee->public_id);
});

it('filters by induction compliance', function () {
    $user = userWith([...EMPLOYEES_VIEW, 'safety.inductions.view']);
    [$valid, $overdue] = [$this->mine[0], $this->mine[1]];
    Induction::factory()->conductedOn(now('Asia/Dubai')->subMonth()->toDateString())->create(['employee_id' => $valid->id, 'project_id' => $this->p1->id]);
    Induction::factory()->conductedOn(now('Asia/Dubai')->subYear()->toDateString())->create(['employee_id' => $overdue->id, 'project_id' => $this->p1->id]);

    $this->actingAs($user)->getJson('/api/v1/employees?compliance=valid')
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $valid->public_id)
        ->assertJsonPath('data.0.compliance.induction_status', 'valid');
    $this->actingAs($user)->getJson('/api/v1/employees?compliance=overdue')
        ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $overdue->public_id);
    $this->actingAs($user)->getJson('/api/v1/employees?compliance=missing')
        ->assertJsonPath('meta.total', 3);
});

it('counts the employees for the cards, with the same filters as the list', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW]);
    $this->mine[0]->update(['status' => 'left']);
    Induction::factory()->conductedOn(now('Asia/Dubai')->subYear()->toDateString())->create(['employee_id' => $this->mine[1]->id, 'project_id' => $this->p1->id]);

    $this->actingAs($user)->getJson('/api/v1/employees/summary?project[]='.$this->p1->public_id)
        ->assertOk()
        ->assertExactJson(['data' => [
            'total' => 3,
            'active' => 2,
            'id_missing' => 2,
            'induction_missing' => 1,
            'induction_overdue' => 1,
        ]]);
});

it('counts only the user\'s projects and hides induction numbers without safety.inductions.view', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->getJson('/api/v1/employees/summary')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.induction_missing', null)
        ->assertJsonPath('data.induction_overdue', null);
});

it('requires employees.list.view for the list', function () {
    $this->actingAs(userWith(['qr.tags.scan']))->getJson('/api/v1/employees')->assertForbidden();
});

it('rejects guests', function () {
    $this->getJson('/api/v1/employees')->assertUnauthorized();
});

/* ---------- profile ---------- */

it('answers 404 for an employee on another project', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->getJson('/api/v1/employees/'.$this->theirs->first()->public_id)
        ->assertNotFound();
});

it('shows the profile with abilities for the signed-in user', function () {
    $employee = $this->mine->first();

    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))
        ->getJson("/api/v1/employees/{$employee->public_id}")
        ->assertOk()
        ->assertJsonPath('data.id', $employee->public_id)
        ->assertJsonPath('data.project.code', 'P172C')
        ->assertJsonPath('data.abilities', ['update' => false, 'delete' => false,
            'ppe_view' => false, 'qr_add' => false, 'qr_delete' => false, 'qr_print' => false,
        ])
        ->assertJsonPath('data.permissions', EMPLOYEES_VIEW);
});

/* ---------- create ---------- */

it('creates an employee with first assignment, helmet tag, IDs and a primary contact', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1);

    $response = $this->actingAs($user)->postJson('/api/v1/employees', validEmployeePayload($this->p1))
        ->assertCreated()
        ->assertJsonPath('data.full_name', 'Ahmed Khan')
        ->assertJsonPath('data.project.code', 'P172C')
        ->assertJsonPath('data.primary_contact.contact_name', 'Sara Khan')
        ->assertJsonPath('data.counts.documents', 2);

    $employee = Employee::query()->where('public_id', $response->json('data.id'))->firstOrFail();
    expect($employee->assignments()->whereNull('end_date')->value('start_date')->toDateString())->toBe('2026-03-01')
        ->and($employee->helmetTags()->active()->count())->toBe(1)
        ->and($employee->created_by)->toBe($user->id)
        ->and(EmployeeIdentityDocument::query()->whereDocNumber(IdentityDocumentType::Passport, 'N1234567')->exists())->toBeTrue();
});

it('refuses to create on a project without employees.list.add there', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1);

    $this->actingAs($user)->postJson('/api/v1/employees', validEmployeePayload($this->p2))->assertForbidden();
    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->postJson('/api/v1/employees', validEmployeePayload($this->p1))->assertForbidden();
});

it('validates the create payload', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT]);
    Employee::factory()->onProject($this->p1)->create(['employee_no' => '70001']);
    EmployeeIdentityDocument::factory()->create(['employee_id' => $this->mine->first()->id, 'doc_type' => 'passport', 'doc_number' => 'N1234567']);

    $this->actingAs($user)->postJson('/api/v1/employees', validEmployeePayload($this->p1, ['contract_type' => 'X', 'blood_group' => 'Z+']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['employee_no', 'contract_type', 'blood_group', 'documents.0.doc_number']);

    $this->actingAs($user)->postJson('/api/v1/employees', validEmployeePayload($this->p1, [
        'employee_no' => '70002',
        'documents' => [['doc_type' => 'visa?', 'doc_number' => 'X1'], ['doc_type' => 'passport', 'doc_number' => 'P2', 'issue_date' => '2030-01-01', 'expiry_date' => '2029-01-01']],
        'contacts' => [['contact_name' => 'A', 'phone' => 'call me']],
    ]))->assertUnprocessable()->assertJsonValidationErrors([
        'documents.0.doc_type', 'documents.1.expiry_date', 'contacts.0.contact_name', 'contacts.0.phone',
    ]);
});

/* ---------- update / delete ---------- */

it('updates the HR part, mapping lookups by public id', function () {
    $employee = $this->mine->first();
    $position = Position::query()->create(['title' => 'Steel Fixer']);
    Nationality::query()->create(['iso2' => 'IN', 'name' => 'India']);

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1))
        ->patchJson("/api/v1/employees/{$employee->public_id}/hr", ['position' => $position->public_id, 'nationality' => 'in', 'status' => 'on_leave'])
        ->assertOk()
        ->assertJsonPath('data.position.title', 'Steel Fixer')
        ->assertJsonPath('data.nationality.code', 'IN')
        ->assertJsonPath('data.status', 'on_leave');
});

it('protects update and delete with their own permission on the employee\'s project', function () {
    $employee = $this->mine->first();
    $viewer = userWith(EMPLOYEES_VIEW, $this->p1);

    $this->actingAs($viewer)->patchJson("/api/v1/employees/{$employee->public_id}/hr", ['full_name' => 'X Y'])->assertForbidden();
    $this->actingAs($viewer)->deleteJson("/api/v1/employees/{$employee->public_id}")->assertForbidden();

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1))->deleteJson("/api/v1/employees/{$employee->public_id}")->assertNoContent();
    expect(Employee::withTrashed()->find($employee->id)?->trashed())->toBeTrue();
});

/* ---------- sensitive identity documents ---------- */

it('masks ID numbers in lists and reveals them only with employees.documents.reveal, logging each view', function () {
    $employee = $this->mine->first();
    $doc = EmployeeIdentityDocument::factory()->create(['employee_id' => $employee->id, 'doc_type' => 'emirates_id', 'doc_number' => '784-1990-1234567-1']);
    $url = "/api/v1/employees/{$employee->public_id}/documents";

    $viewer = userWith(EMPLOYEES_VIEW, $this->p1);
    $this->actingAs($viewer)->getJson($url)
        ->assertOk()
        ->assertJsonPath('data.0.number_masked', '***********5671')
        ->assertDontSee('1234567');
    $this->actingAs($viewer)->postJson("{$url}/{$doc->public_id}/reveal")->assertForbidden();
    expect(SensitiveAccessLog::query()->count())->toBe(0);

    $hr = userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal'], $this->p1);
    $this->actingAs($hr)->postJson("{$url}/{$doc->public_id}/reveal")
        ->assertOk()
        ->assertJsonPath('data.doc_number', '784-1990-1234567-1')
        ->assertHeader('Cache-Control', 'no-store, private');

    $log = SensitiveAccessLog::query()->sole();
    expect($log->user_id)->toBe($hr->id)
        ->and($log->employee_id)->toBe($employee->id)
        ->and($log->action->value)->toBe('view_sensitive');
});

it('does not resolve a document under another employee (no IDOR)', function () {
    $other = EmployeeIdentityDocument::factory()->create(['employee_id' => $this->mine[1]->id]);

    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'employees.documents.reveal']))
        ->postJson("/api/v1/employees/{$this->mine[0]->public_id}/documents/{$other->public_id}/reveal")
        ->assertNotFound();
});

it('adds, edits and deletes documents with their own permissions', function () {
    $employee = $this->mine->first();
    $hr = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1);
    $url = "/api/v1/employees/{$employee->public_id}/documents";

    $id = $this->actingAs($hr)->postJson($url, ['doc_type' => 'passport', 'doc_number' => 'A9988776', 'expiry_date' => '2031-05-01'])
        ->assertCreated()->assertJsonPath('data.number_masked', '****8776')->json('data.id');
    $this->actingAs($hr)->patchJson("{$url}/{$id}", ['expiry_date' => '2032-05-01'])
        ->assertOk()->assertJsonPath('data.expiry_date', '2032-05-01');
    $this->actingAs($hr)->postJson($url, ['doc_type' => 'passport', 'doc_number' => 'a 998 8776'])
        ->assertUnprocessable()->assertJsonValidationErrors('doc_number');
    $this->actingAs($hr)->deleteJson("{$url}/{$id}")->assertNoContent();

    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->postJson($url, ['doc_type' => 'passport', 'doc_number' => 'B1'])->assertForbidden();
});

/* ---------- emergency contacts ---------- */

it('keeps exactly one primary emergency contact', function () {
    $employee = $this->mine->first();
    $hr = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1);
    $url = "/api/v1/employees/{$employee->public_id}/emergency-contacts";

    $first = $this->actingAs($hr)->postJson($url, ['contact_name' => 'First', 'phone' => '0501234567'])->assertCreated()
        ->assertJsonPath('data.is_primary', true)->json('data.id');
    $second = $this->actingAs($hr)->postJson($url, ['contact_name' => 'Second', 'phone' => '0507654321', 'is_primary' => true])
        ->assertJsonPath('data.is_primary', true)->json('data.id');

    $this->actingAs($hr)->getJson($url)->assertJsonPath('data.0.id', $second)->assertJsonPath('data.1.is_primary', false);

    $this->actingAs($hr)->deleteJson("{$url}/{$second}")->assertNoContent();
    $this->actingAs($hr)->getJson($url)->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $first)->assertJsonPath('data.0.is_primary', true);
});

/* ---------- transfers ---------- */

it('transfers: closes the open assignment, opens a new one and moves the employee', function () {
    $employee = $this->mine->first();
    app(EmployeeTransferService::class)->start($employee, $this->p1, CarbonImmutable::parse('2026-01-01'));
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT]);

    $this->actingAs($user)->postJson("/api/v1/employees/{$employee->public_id}/assignments", [
        'project' => $this->p2->public_id, 'date' => '2026-06-15', 'reason' => 'Site handover',
    ])->assertCreated()->assertJsonPath('data.project.code', 'P191')->assertJsonPath('data.is_current', true);

    $this->actingAs($user)->getJson("/api/v1/employees/{$employee->public_id}/assignments")
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.start_date', '2026-06-15')
        ->assertJsonPath('data.1.end_date', '2026-06-14');

    expect($employee->fresh()->current_project_id)->toBe($this->p2->id);

    $this->actingAs($user)->postJson("/api/v1/employees/{$employee->public_id}/assignments", ['project' => $this->p2->public_id, 'date' => '2026-07-01'])
        ->assertUnprocessable()->assertJsonPath('message', fn (string $m) => str_contains($m, 'already on P191'));
});

it('needs employees.transfers.add on both the current and the destination project to transfer', function () {
    $employee = $this->mine->first();

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1))
        ->postJson("/api/v1/employees/{$employee->public_id}/assignments", ['project' => $this->p2->public_id, 'date' => '2026-06-15'])
        ->assertForbidden();
});

it('bulk-transfers selected employees all or nothing', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT]);
    $ids = $this->mine->pluck('public_id')->all();

    $this->actingAs($user)->postJson('/api/v1/employees/transfers', ['employees' => $ids, 'project' => $this->p2->public_id, 'date' => '2026-06-15'])
        ->assertOk()->assertJsonPath('data.transferred', 3);
    expect(Employee::query()->where('current_project_id', $this->p2->id)->count())->toBe(5);

    $scoped = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p2);
    $this->actingAs($scoped)->postJson('/api/v1/employees/transfers', ['employees' => [...$ids, $this->theirs->first()->public_id, 'NOPE'], 'project' => $this->p2->public_id, 'date' => '2026-06-16'])
        ->assertNotFound();
});

/* ---------- options and history ---------- */

it('returns form options with the projects to add and transfer to flagged', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], $this->p1))
        ->getJson('/api/v1/employees/options')
        ->assertOk()
        ->assertJsonPath('data.contract_types', ['LABOUR', 'STAFF'])
        ->assertJsonCount(1, 'data.projects')
        ->assertJsonPath('data.projects.0.can_add', true)
        ->assertJsonPath('data.projects.0.can_transfer_to', true);
});

it('shows a history without internal ids or ID numbers', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT]);
    $id = $this->actingAs($user)->postJson('/api/v1/employees', validEmployeePayload($this->p1))->json('data.id');
    $position = Position::query()->create(['title' => 'Rigger']);
    $this->actingAs($user)->patchJson("/api/v1/employees/{$id}/hr", ['position' => $position->public_id]);

    $response = $this->actingAs($user)->getJson("/api/v1/employees/{$id}/history")->assertOk();

    expect($response->json('meta.total'))->toBeGreaterThanOrEqual(5)
        ->and($response->json('data.0.changes'))->toContain(['field' => 'position', 'old' => null, 'new' => 'Rigger'])
        ->and($response->json('data.0.by'))->toBe($user->name)
        ->and($response->getContent())->not->toContain('1234567')->not->toContain('N1234567');
});
