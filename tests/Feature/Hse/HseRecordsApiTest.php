<?php

declare(strict_types=1);

use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\PpeIssueItem;
use App\Models\PpeItem;
use App\Models\Project;
use App\Models\ViolationType;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->worker = Employee::factory()->onProject($this->p1)->create();
    $this->hse = userWith([...EMPLOYEES_VIEW, ...SAFETY_EDIT], $this->p1);
    $this->rigger = CertificateType::query()->where('name', 'Rigger')->firstOrFail();
    $this->rigger->update(['validity_months' => 24]);
});

function hseUrl(Employee $e, string $kind, ?string $id = null): string
{
    return "/api/v1/employees/{$e->public_id}/{$kind}".($id ? "/{$id}" : '');
}

/* ---------- certificates ---------- */

it('derives a certificate expiry from the type validity', function () {
    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'certificates'), [
            'certificate_type' => $this->rigger->public_id,
            'certificate_no' => 'R-1',
            'issued_on' => '2025-01-31',
        ])
        ->assertCreated()
        ->assertJsonPath('data.expires_on', '2027-01-31')
        ->assertJsonPath('data.status', 'valid')
        ->assertJsonPath('data.certificate_type.name', 'Rigger');
});

it('keeps a typed expiry over the derived one', function () {
    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'certificates'), [
            'certificate_type' => $this->rigger->public_id,
            'issued_on' => '2025-01-31',
            'expires_on' => '2027-01-05',
        ])
        ->assertCreated()
        ->assertJsonPath('data.expires_on', '2027-01-05')
        ->assertJsonPath('data.status', 'due_soon');
});

it('re-derives the expiry when the issue date changes', function () {
    $cert = EmployeeCertificate::factory()->create([
        'employee_id' => $this->worker->id, 'certificate_type_id' => $this->rigger->id,
        'issued_on' => '2024-01-01', 'expires_on' => '2026-01-01',
    ]);

    $this->actingAs($this->hse)
        ->patchJson(hseUrl($this->worker, 'certificates', $cert->public_id), ['issued_on' => '2025-06-01'])
        ->assertOk()
        ->assertJsonPath('data.expires_on', '2027-06-01');
});

it('leaves the expiry empty for a type without validity', function () {
    $type = CertificateType::query()->where('name', 'Welding')->firstOrFail();

    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'certificates'), ['certificate_type' => $type->public_id, 'issued_on' => '2026-01-01'])
        ->assertCreated()
        ->assertJsonPath('data.expires_on', null)
        ->assertJsonPath('data.status', null);
});

it('rejects an expiry before the issue date and an inactive type', function () {
    $off = CertificateType::query()->create(['name' => 'Retired type', 'is_active' => false]);

    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'certificates'), ['certificate_type' => $this->rigger->public_id, 'issued_on' => '2026-05-01', 'expires_on' => '2026-04-01'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('expires_on');
    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'certificates'), ['certificate_type' => $off->public_id])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('certificate_type');
});

it('marks only the latest certificate of each type as current', function () {
    EmployeeCertificate::factory()->create(['employee_id' => $this->worker->id, 'certificate_type_id' => $this->rigger->id, 'expires_on' => '2025-03-01']);
    EmployeeCertificate::factory()->create(['employee_id' => $this->worker->id, 'certificate_type_id' => $this->rigger->id, 'expires_on' => '2027-03-01']);

    $rows = $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW], $this->p1))
        ->getJson(hseUrl($this->worker, 'certificates'))
        ->assertOk()
        ->json('data');

    expect(collect($rows)->map(fn ($r) => [$r['expires_on'], $r['is_current'], $r['status']])->all())
        ->toBe([['2027-03-01', true, 'valid'], ['2025-03-01', false, 'overdue']]);
});

/* ---------- PPE ---------- */

it('issues PPE and merges duplicate lines', function () {
    [$helmet, $boots] = [PpeItem::query()->firstOrFail(), PpeItem::query()->skip(1)->firstOrFail()];

    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1))
        ->postJson(hseUrl($this->worker, 'ppe-issues'), [
            'issue_type' => 'new', 'reason' => ppeReasonId(),
            'issued_on' => '2026-12-10',
            'items' => [
                ['item' => $helmet->public_id, 'qty' => 1],
                ['item' => $boots->public_id, 'qty' => 1, 'size' => '42'],
                ['item' => $helmet->public_id, 'qty' => 2],
            ],
        ])
        ->assertCreated()
        ->assertJsonCount(2, 'data.items')
        ->assertJsonPath('data.items.0.qty', 3);
});

it('removes and restores PPE lines on update', function () {
    [$helmet, $boots] = [PpeItem::query()->firstOrFail(), PpeItem::query()->skip(1)->firstOrFail()];
    $id = $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1))
        ->postJson(hseUrl($this->worker, 'ppe-issues'), [
            'issue_type' => 'new', 'reason' => ppeReasonId(), 'issued_on' => '2026-12-10',
            'items' => [['item' => $helmet->public_id, 'qty' => 1], ['item' => $boots->public_id, 'qty' => 1]],
        ])->json('data.id');

    $this->patchJson(hseUrl($this->worker, 'ppe-issues', $id), ['items' => [['item' => $helmet->public_id, 'qty' => 1]]])
        ->assertOk()->assertJsonCount(1, 'data.items');
    $this->patchJson(hseUrl($this->worker, 'ppe-issues', $id), ['items' => [['item' => $helmet->public_id, 'qty' => 1], ['item' => $boots->public_id, 'qty' => 2]]])
        ->assertOk()->assertJsonCount(2, 'data.items');

    // The boots line came back instead of a second row.
    expect(PpeIssueItem::withTrashed()->count())->toBe(2)
        ->and(PpeIssueItem::query()->count())->toBe(2);
});

it('needs at least one PPE line', function () {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1))
        ->postJson(hseUrl($this->worker, 'ppe-issues'), ['issue_type' => 'new', 'issued_on' => '2026-12-10', 'items' => []])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('items');
});

/* ---------- violations ---------- */

it('defaults the warning level from the violation type', function () {
    $type = ViolationType::query()->where('name', 'Working at height without harness')->firstOrFail();

    $this->actingAs($this->hse)
        ->postJson(hseUrl($this->worker, 'violations'), ['violation_type' => $type->public_id, 'occurred_on' => '2026-12-12'])
        ->assertCreated()
        ->assertJsonPath('data.warning_level', 'written');
    $this->postJson(hseUrl($this->worker, 'violations'), ['violation_type' => $type->public_id, 'occurred_on' => '2026-12-13', 'warning_level' => 'final'])
        ->assertCreated()
        ->assertJsonPath('data.warning_level', 'final');

    $this->getJson(hseUrl($this->worker, 'violations'))->assertOk()->assertJsonCount(2, 'data');
});

it('keeps HSE records read-only without an edit permission', function (string $kind) {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW], $this->p1))
        ->postJson(hseUrl($this->worker, $kind), [])
        ->assertForbidden();
    $this->getJson(hseUrl($this->worker, $kind))->assertOk();
})->with(['certificates', 'ppe-issues', 'violations']);

it('hides HSE records without the safety permissions', function (string $kind) {
    $this->actingAs(userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW], $this->p1))
        ->getJson(hseUrl($this->worker, $kind))
        ->assertForbidden();
})->with(['certificates', 'ppe-issues', 'violations', 'incidents']);

/* ---------- PPE role (ppe.given.view / ppe.given.add without the HSE part) ---------- */

it('lets the PPE role see and give PPE on its own project only', function () {
    $helmet = PpeItem::query()->firstOrFail();
    $officer = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1);
    $payload = ['issue_type' => 'new', 'reason' => ppeReasonId(), 'issued_on' => '2026-12-10', 'items' => [['item' => $helmet->public_id, 'qty' => 1]]];

    $this->actingAs($officer)->postJson(hseUrl($this->worker, 'ppe-issues'), $payload)->assertCreated();
    $this->getJson(hseUrl($this->worker, 'ppe-issues'))->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertJsonPath('data.abilities.ppe_view', true)
        ->assertJsonPath('data.permissions', fn (array $held): bool => in_array('ppe.given.add', $held, true))
        ->assertJsonPath('data.permissions', fn (array $held): bool => array_filter($held, fn (string $key): bool => str_starts_with($key, 'safety.')) === []);

    // The rest of the HSE part stays closed.
    $this->getJson(hseUrl($this->worker, 'certificates'))->assertForbidden();

    $p2 = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $elsewhere = userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $p2);
    // Another project's worker is hidden (404) or refused (403).
    expect($this->actingAs($elsewhere)->postJson(hseUrl($this->worker, 'ppe-issues'), $payload)->status())->toBeIn([403, 404]);
});

it('lets ppe.given.view and the profile permission read but not give PPE', function (string $permission) {
    $viewer = userWith([...EMPLOYEES_VIEW, $permission], $this->p1);

    $this->actingAs($viewer)->getJson(hseUrl($this->worker, 'ppe-issues'))->assertOk();
    $this->postJson(hseUrl($this->worker, 'ppe-issues'), ['issue_type' => 'new', 'issued_on' => '2026-12-10', 'items' => []])
        ->assertForbidden();
    $this->getJson("/api/v1/employees/{$this->worker->public_id}")
        ->assertJsonPath('data.abilities.ppe_view', true)
        ->assertJsonPath('data.permissions', fn (array $held): bool => ! in_array('ppe.given.add', $held, true));
})->with(['ppe.given.view', 'safety.worker-ppe.view']);

it('does not let the safety permissions change or delete PPE', function () {
    $id = $this->actingAs(userWith([...EMPLOYEES_VIEW, ...PPE_GIVE], $this->p1))
        ->postJson(hseUrl($this->worker, 'ppe-issues'), [
            'issue_type' => 'new', 'reason' => ppeReasonId(), 'issued_on' => '2026-12-10',
            'items' => [['item' => PpeItem::query()->firstOrFail()->public_id, 'qty' => 1]],
        ])->assertCreated()->json('data.id');

    $this->actingAs($this->hse)->patchJson(hseUrl($this->worker, 'ppe-issues', $id), ['remarks' => 'x'])->assertForbidden();
    $this->deleteJson(hseUrl($this->worker, 'ppe-issues', $id))->assertForbidden();
});
