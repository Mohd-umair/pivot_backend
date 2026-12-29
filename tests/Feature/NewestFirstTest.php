<?php

declare(strict_types=1);

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\AttendanceDevice;
use App\Models\CertificateType;
use App\Models\Employee;
use App\Models\EmployeeCertificate;
use App\Models\LabourSupplier;
use App\Models\PpeItem;
use App\Models\PpeKit;
use App\Models\Project;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use Database\Seeders\LookupSeeder;

/*
| Every list page shows the latest record first. The names below run A to Z
| against the order they were added, so a list sorted by name fails.
*/

beforeEach(function () {
    $this->company = pivotCompany();
    $this->project = Project::factory()->create(['company_id' => $this->company->id, 'code' => 'P900']);
    $this->actingAs(superAdmin(['name' => 'Aaa First']));
});

it('lists the latest joiners first, whatever order they were added in', function () {
    $make = fn (string $no, ?string $joined) => Employee::factory()->onProject($this->project)
        ->create(['employee_no' => $no, 'joining_date' => $joined])->public_id;
    $latest = $make('10001', '2026-12-01');
    $old = $make('10002', '2024-02-27');
    $none = $make('10003', null);

    foreach (['employees', 'helmet-tags', 'ppe/workers'] as $url) {
        $this->getJson("/api/v1/{$url}")->assertOk()->assertJsonPath('data.*.id', [$latest, $old, $none]);
    }
    $this->getJson('/api/v1/inductions/register')->assertOk()->assertJsonPath('data.*.employee.id', [$latest, $old, $none]);
});

it('lists employees newest first until a column is picked', function () {
    $older = Employee::factory()->onProject($this->project)->create(['employee_no' => '10001', 'full_name' => 'Aaa', 'joining_date' => '2026-12-01']);
    $newer = Employee::factory()->onProject($this->project)->create(['employee_no' => '10002', 'full_name' => 'Bbb', 'joining_date' => '2026-12-01']);

    $this->getJson('/api/v1/employees')->assertOk()->assertJsonPath('data.*.id', [$newer->public_id, $older->public_id]);
    $this->getJson('/api/v1/helmet-tags')->assertOk()->assertJsonPath('data.*.id', [$newer->public_id, $older->public_id]);
    $this->getJson('/api/v1/employees?sort=employee_no&direction=asc')
        ->assertOk()->assertJsonPath('data.*.id', [$older->public_id, $newer->public_id]);
    $this->getJson('/api/v1/employees?sort=employee_no&direction=desc')
        ->assertOk()->assertJsonPath('data.*.id', [$newer->public_id, $older->public_id]);
});

it('lists certificates newest first, whatever their expiry', function () {
    $employee = Employee::factory()->onProject($this->project)->create();
    $this->seed(LookupSeeder::class);
    $types = CertificateType::query()->limit(3)->get();
    foreach (['2026-01-01', null, '2030-01-01'] as $i => $expires) {
        EmployeeCertificate::factory()->create(['employee_id' => $employee->id, 'certificate_type_id' => $types[$i]->id, 'expires_on' => $expires]);
    }

    expect($this->getJson('/api/v1/certificates')->assertOk()->json('data.*.expires_on'))->toBe(['2030-01-01', null, '2026-01-01']);
});

it('lists what the admin adds newest first', function (string $url, Closure $add, string $field) {
    $add($this, 'Aaa');
    $add($this, 'Bbb');

    expect(array_slice($this->getJson("/api/v1/{$url}")->assertOk()->json("data.*.{$field}"), 0, 2))->toBe(['Bbb', 'Aaa']);
})->with([
    'users' => ['admin/users', fn ($t, $n) => activeUser(['name' => $n]), 'name'],
    'roles' => ['admin/roles', fn ($t, $n) => makeRole([], $n), 'name'],
    'projects' => ['admin/projects', fn ($t, $n) => Project::factory()->create(['company_id' => $t->company->id, 'name' => $n, 'code' => $n]), 'name'],
    'PPE items' => ['ppe/items', fn ($t, $n) => PpeItem::query()->create(['name' => $n, 'unit' => 'NOS']), 'name'],
    'PPE kits' => ['ppe/kits', fn ($t, $n) => PpeKit::query()->create(['name' => $n]), 'name'],
    'zones' => ['manpower/zones', fn ($t, $n) => ProjectZone::query()->create(['project_id' => $t->project->id, 'name' => $n]), 'name'],
    'supplier workers' => ['manpower/supplier-workers', fn ($t, $n) => SupplierWorker::query()->create([
        'company_id' => $t->company->id, 'project_id' => $t->project->id, 'punch_no' => $n, 'name' => $n,
        'labour_supplier_id' => LabourSupplier::query()->firstOrCreate(['company_id' => $t->company->id, 'name' => 'Al Noor'])->id,
    ]), 'name'],
    'punch devices' => ['admin/attendance/devices', fn ($t, $n) => AttendanceDevice::query()->create(['company_id' => $t->company->id, 'serial' => $n, 'name' => $n]), 'serial'],
]);

it('lists alert rules newest first', function () {
    $make = fn (AlertEvent $e) => AlertRule::query()->create([
        'company_id' => $this->company->id, 'event' => $e, 'channel' => AlertChannel::cases()[0], 'recipient_role_ids' => [], 'is_active' => true,
    ])->public_id;
    $ids = array_map($make, AlertEvent::cases());

    expect(array_slice($this->getJson('/api/v1/admin/alert-rules')->assertOk()->json('data.*.id'), 0, count($ids)))->toBe(array_reverse($ids));
});
