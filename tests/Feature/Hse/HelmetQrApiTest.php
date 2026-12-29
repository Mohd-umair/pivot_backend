<?php

declare(strict_types=1);

use App\Enums\HelmetTagStatus;
use App\Events\TagScanned;
use App\Models\CertificateType;
use App\Models\DiseaseType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\EmployeeDisease;
use App\Models\EmployeeEmergencyContact;
use App\Models\HelmetTag;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use App\Services\Hse\HelmetTagIssuer;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\Event;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    config(['induction.qr_base_url' => 'https://hse.example.test/s']);

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C', 'name' => 'Tower One']);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P200']);
    $this->worker = Employee::factory()->onProject($this->p1)->create([
        'full_name' => 'Ravi Kumar', 'employee_no' => 'PE-1001', 'blood_group' => 'O+',
    ]);
    $this->tag = app(HelmetTagIssuer::class)->ensureActiveTag($this->worker);
});

function scanUrl(string $code): string
{
    return "/api/v1/scan/{$code}";
}

/* ---------- issuing ---------- */

it('issues random 20-character url-safe codes', function () {
    expect($this->tag->tag_code)->toMatch('/^[a-z0-9]{20}$/')
        ->and(app(HelmetTagIssuer::class)->ensureActiveTag($this->worker)->id)->toBe($this->tag->id);
});

it('reissues a tag: new code, the old one becomes lost, one active per worker', function () {
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $code = $this->actingAs($manager)
        ->postJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")
        ->assertCreated()
        ->assertJsonPath('data.status', 'active')
        ->json('data.code');

    expect($code)->not->toBe($this->tag->tag_code)
        ->and($this->tag->fresh()->status)->toBe(HelmetTagStatus::Lost)
        ->and($this->tag->fresh()->revoked_at)->not->toBeNull()
        ->and(HelmetTag::query()->where('employee_id', $this->worker->id)->active()->count())->toBe(1);

    $this->getJson(scanUrl($this->tag->tag_code))->assertNotFound()->assertJsonPath('access', 'invalid');
});

it('reissues with the old tag marked revoked when asked', function () {
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)
        ->postJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag", ['old_tag' => 'revoked'])
        ->assertCreated();

    expect($this->tag->fresh()->status)->toBe(HelmetTagStatus::Revoked);
});

it('revokes a tag, after which a scan answers invalid', function () {
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->deleteJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")->assertNoContent();
    $this->actingAs($manager)->deleteJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")->assertUnprocessable();

    expect($this->tag->fresh()->status)->toBe(HelmetTagStatus::Revoked);

    $this->actingAs(superAdmin())->getJson(scanUrl($this->tag->tag_code))
        ->assertNotFound()
        ->assertJsonPath('access', 'invalid')
        ->assertJsonMissingPath('data');
});

it('needs the permission on the worker project to issue or revoke', function () {
    $viewer = userWith([...EMPLOYEES_VIEW, 'qr.tags.scan'], $this->p1);
    $this->actingAs($viewer)->postJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")->assertForbidden();
    $this->actingAs($viewer)->deleteJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")->assertForbidden();

    // The permission on another project only: the worker is out of reach.
    $other = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p2);
    $this->actingAs($other)->postJson("/api/v1/employees/{$this->worker->public_id}/helmet-tag")->assertNotFound();
});

it('shows the tag and what the user may do with it on the profile', function () {
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertOk()
        ->assertJsonPath('data.helmet_tag.code', $this->tag->tag_code)
        ->assertJsonPath('data.helmet_tag.scan_url', 'https://hse.example.test/s/'.$this->tag->tag_code)
        ->assertJsonPath('data.abilities.qr_add', true)
        ->assertJsonPath('data.abilities.qr_delete', true)
        ->assertJsonPath('data.abilities.qr_print', true);
});

it('filters the employee list by tag state', function () {
    $noTag = Employee::factory()->onProject($this->p1)->create();
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->getJson('/api/v1/employees?tag=none')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $noTag->public_id);
    $this->actingAs($manager)->getJson('/api/v1/employees?tag=unprinted')
        ->assertOk()->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->worker->public_id)
        ->assertJsonPath('data.0.helmet_tag.printed_at', null);
});

/* ---------- scanning ---------- */

it('gives an anonymous scanner only name, photo, project and a message', function () {
    EmployeeEmergencyContact::factory()->create(['employee_id' => $this->worker->id]);

    $response = $this->getJson(scanUrl($this->tag->tag_code))
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('data.access', 'limited')
        ->assertJsonPath('data.employee.full_name', 'Ravi Kumar')
        ->assertJsonPath('data.employee.project.code', 'P172C')
        ->assertJsonPath('data.employee.photo', null);

    expect(array_keys($response->json('data.employee')))->toEqualCanonicalizing(['full_name', 'photo', 'project'])
        ->and($response->json('data.message'))->toContain('Sign in');
});

it('gives a qr.tags.scan holder the full emergency card', function () {
    EmployeeEmergencyContact::factory()->create([
        'employee_id' => $this->worker->id, 'contact_name' => 'Anita', 'phone' => '+971500000001', 'is_primary' => true,
    ]);
    $type = CertificateType::query()->firstOrFail();
    EmployeeCertificate::factory()->create(['employee_id' => $this->worker->id, 'certificate_type_id' => $type->id, 'expires_on' => '2027-06-01']);
    $expired = CertificateType::query()->whereKeyNot($type->id)->firstOrFail();
    EmployeeCertificate::factory()->create(['employee_id' => $this->worker->id, 'certificate_type_id' => $expired->id, 'expires_on' => '2026-01-01']);

    $scanner = userWith(['qr.tags.scan'], $this->p1);

    $this->actingAs($scanner)->getJson(scanUrl($this->tag->tag_code))
        ->assertOk()
        ->assertJsonPath('data.access', 'full')
        ->assertJsonPath('data.employee.employee_no', 'PE-1001')
        ->assertJsonPath('data.employee.blood_group', 'O+')
        ->assertJsonPath('data.employee.project.name', 'Tower One')
        ->assertJsonPath('data.employee.primary_contact.contact_name', 'Anita')
        ->assertJsonPath('data.employee.primary_contact.phone', '+971500000001')
        ->assertJsonCount(1, 'data.employee.certificates')
        ->assertJsonPath('data.employee.certificates.0.type', $type->name)
        ->assertJsonPath('data.employee.medical_alert', null);
});

it('shows the medical-alert flag only to medical.diseases.view holders, never the diagnosis', function () {
    EmployeeDisease::query()->create([
        'employee_id' => $this->worker->id,
        'disease_type_id' => DiseaseType::query()->firstOrFail()->id,
        'notes' => 'Secret diagnosis note',
    ]);

    $medic = userWith(['qr.tags.scan', ...MEDICAL_VIEW], $this->p1);
    $response = $this->actingAs($medic)->getJson(scanUrl($this->tag->tag_code))
        ->assertOk()
        ->assertJsonPath('data.employee.medical_alert', true);
    expect($response->getContent())->not->toContain('Secret diagnosis');

    $plain = userWith(['qr.tags.scan'], $this->p1);
    auth()->forgetGuards(); // the sanctum guard caches its user between requests of one test
    $this->actingAs($plain)->getJson(scanUrl($this->tag->tag_code))->assertJsonPath('data.employee.medical_alert', null);
});

it('gives the limited view to a signed-in user without qr.tags.scan on that project', function () {
    $elsewhere = userWith([...EMPLOYEES_VIEW, 'qr.tags.scan'], $this->p2);

    $this->actingAs($elsewhere)->getJson(scanUrl($this->tag->tag_code))
        ->assertOk()
        ->assertJsonPath('data.access', 'limited')
        ->assertJsonMissingPath('data.employee.blood_group');
});

it('treats an inactive account as anonymous', function () {
    $scanner = userWith(['qr.tags.scan'], $this->p1);
    $scanner->forceFill(['is_active' => false])->save();

    $this->actingAs($scanner)->getJson(scanUrl($this->tag->tag_code))->assertJsonPath('data.access', 'limited');
});

it('logs every scan, valid or not, and fires TagScanned', function () {
    Event::fake([TagScanned::class]);
    $scanner = userWith(['qr.tags.scan'], $this->p1);

    $this->getJson(scanUrl($this->tag->tag_code))->assertOk();
    $this->actingAs($scanner)->getJson(scanUrl($this->tag->tag_code))->assertOk();
    $this->getJson(scanUrl('unknowncode12345'))->assertNotFound();

    $logs = SensitiveAccessLog::query()->where('action', 'qr_scan')->orderBy('id')->get();
    expect($logs)->toHaveCount(3)
        ->and($logs[0]->user_id)->toBeNull()
        ->and($logs[0]->employee_id)->toBe($this->worker->id)
        ->and($logs[0]->context['result'])->toBe('limited')
        ->and($logs[1]->user_id)->toBe($scanner->id)
        ->and($logs[1]->context['result'])->toBe('full')
        ->and($logs[2]->employee_id)->toBeNull()
        ->and($logs[2]->context['result'])->toBe('invalid')
        ->and($logs[0]->ip_address)->not->toBeNull();

    Event::assertDispatchedTimes(TagScanned::class, 2);
});

it('rejects malformed codes without touching the database', function () {
    $this->getJson(scanUrl('ab'))->assertNotFound();
    $this->getJson('/api/v1/scan/'.str_repeat('a', 41))->assertNotFound();
    expect(SensitiveAccessLog::query()->count())->toBe(0);
});

it('rate limits scanning', function () {
    config(['induction.rate_limits.scan_per_minute' => 2]);

    $this->getJson(scanUrl($this->tag->tag_code))->assertOk();
    $this->getJson(scanUrl($this->tag->tag_code))->assertOk();
    $this->getJson(scanUrl($this->tag->tag_code))->assertTooManyRequests();
});

/* ---------- printing ---------- */

it('prints an A4 sticker pdf, issuing missing tags and stamping printed_at', function () {
    $noTag = Employee::factory()->onProject($this->p1)->create();
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $response = $this->actingAs($manager)->post('/api/v1/helmet-tags/print', [
        'employee_ids' => [$this->worker->public_id, $noTag->public_id],
        'mode' => 'print',
    ], spaHeaders())->assertOk()->assertHeader('Content-Type', 'application/pdf');

    expect(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-')
        ->and($response->headers->get('Content-Disposition'))->toStartWith('attachment')
        ->and($this->tag->fresh()->printed_at)->not->toBeNull()
        ->and(HelmetTag::query()->where('employee_id', $noTag->id)->active()->first()?->printed_at)->not->toBeNull()
        ->and(SensitiveAccessLog::query()->where('action', 'export')->first()?->context)
        ->toMatchArray(['kind' => 'helmet_stickers', 'mode' => 'print', 'count' => 2]);
});

it('does not stamp printed_at on a preview', function () {
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->postJson('/api/v1/helmet-tags/print', [
        'employee_ids' => [$this->worker->public_id], 'mode' => 'preview',
    ])->assertOk();

    expect($this->tag->fresh()->printed_at)->toBeNull();
});

it('refuses to print workers outside the projects where the user may print', function () {
    $other = Employee::factory()->onProject($this->p2)->create();
    // employees.list.view on both projects, printing only on p1.
    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer'));
    assignRole($user, makeRole(['qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], 'Qr'), $this->p1);

    $this->actingAs($user)->postJson('/api/v1/helmet-tags/print', [
        'employee_ids' => [$this->worker->public_id, $other->public_id], 'mode' => 'print',
    ])->assertForbidden();

    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->postJson('/api/v1/helmet-tags/print', [
        'employee_ids' => [$this->worker->public_id], 'mode' => 'print',
    ])->assertForbidden();

    $this->actingAs(userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1))->postJson('/api/v1/helmet-tags/print', [
        'employee_ids' => ['01ARZ3NDEKTSV4RRFFQ69G5FAV'], 'mode' => 'print',
    ])->assertUnprocessable()->assertJsonValidationErrors('employee_ids');
});

/* ---------- QR & Stickers page ---------- */

it('lists only workers on projects where the user may see tags, each with the active tag', function () {
    Employee::factory()->onProject($this->p2)->create();
    $user = activeUser();
    assignRole($user, makeRole(EMPLOYEES_VIEW, 'Viewer'));
    assignRole($user, makeRole(['qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], 'Qr'), $this->p1);

    $this->actingAs($user)->getJson('/api/v1/helmet-tags')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $this->worker->public_id)
        ->assertJsonPath('data.0.helmet_tag.printed_at', null);

    $this->actingAs(userWith(EMPLOYEES_VIEW, $this->p1))->getJson('/api/v1/helmet-tags')->assertForbidden();
});

it('counts workers per tag state, ignoring the tag filter', function () {
    Employee::factory()->onProject($this->p1)->create(); // no tag
    $printed = Employee::factory()->onProject($this->p1)->create();
    app(HelmetTagIssuer::class)->ensureActiveTag($printed)->update(['printed_at' => CarbonImmutable::now()]);
    Employee::factory()->onProject($this->p1)->create(['status' => 'left']); // no tag, left
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->getJson('/api/v1/helmet-tags/summary?tag=printed')
        ->assertOk()
        ->assertExactJson(['data' => ['total' => 4, 'none' => 2, 'unprinted' => 1, 'printed' => 1]]);

    $this->actingAs($manager)->getJson('/api/v1/helmet-tags/summary?status[]=active&status[]=on_leave')
        ->assertOk()
        ->assertJsonPath('data.total', 3)
        ->assertJsonPath('data.none', 1);
});

it('gives the ids of every matching worker for select all, capped at one print run', function () {
    $this->worker->update(['joining_date' => '2024-01-01']);
    $noTag = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'PE-1002', 'joining_date' => '2026-12-01']);
    $manager = userWith([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], $this->p1);

    $this->actingAs($manager)->getJson('/api/v1/helmet-tags/ids?tag=none')
        ->assertOk()
        ->assertExactJson(['data' => ['ids' => [$noTag->public_id], 'total' => 1, 'limit' => 180]]);

    $this->actingAs($manager)->getJson('/api/v1/helmet-tags/ids')
        ->assertOk()
        ->assertJsonPath('data.ids', [$noTag->public_id, $this->worker->public_id]);

    $this->actingAs($manager)->getJson('/api/v1/helmet-tags/ids?tag=lost')->assertUnprocessable();
});

/* ---------- one permission per action ---------- */

it('lets each permission do its own action and no other', function (string $permission, array $allowed) {
    $user = userWith([...EMPLOYEES_VIEW, $permission], $this->p1);
    $tag = "/api/v1/employees/{$this->worker->public_id}/helmet-tag";
    $status = [
        'list' => $this->actingAs($user)->getJson('/api/v1/helmet-tags')->status(),
        'select all' => $this->getJson('/api/v1/helmet-tags/ids')->status(),
        // An empty body is refused as invalid (422) only once the permission is there.
        'print' => $this->postJson('/api/v1/helmet-tags/print')->status(),
        'issue' => $this->postJson($tag)->status(),
        'revoke' => $this->deleteJson($tag)->status(),
    ];

    expect(array_keys(array_filter($status, fn (int $code): bool => $code !== 403)))->toBe($allowed);
})->with([
    'view' => ['qr.tags.view', ['list']],
    'add' => ['qr.tags.add', ['list', 'issue']],
    'delete' => ['qr.tags.delete', ['list', 'revoke']],
    'print' => ['qr.tags.print', ['list', 'select all', 'print']],
    'scan' => ['qr.tags.scan', []],
]);

it('tells per worker what the user may do, and selects only workers whose sticker they may print', function () {
    $elsewhere = Employee::factory()->onProject($this->p2)->create();
    $user = activeUser();
    assignRole($user, makeRole([...EMPLOYEES_VIEW, 'qr.tags.view'], 'Sees tags'));
    assignRole($user, makeRole(['qr.tags.print'], 'Prints'), $this->p1);

    $rows = collect($this->actingAs($user)->getJson('/api/v1/helmet-tags')->assertOk()->json('data'))->keyBy('id');
    expect($rows)->toHaveCount(2)
        ->and($rows[$this->worker->public_id]['abilities'])->toMatchArray(['qr_print' => true, 'qr_add' => false, 'qr_delete' => false])
        ->and($rows[$elsewhere->public_id]['abilities']['qr_print'])->toBeFalse();

    $this->getJson('/api/v1/helmet-tags/ids')->assertOk()
        ->assertExactJson(['data' => ['ids' => [$this->worker->public_id], 'total' => 1, 'limit' => 180]]);
});
