<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\AttendanceDevice;
use App\Models\LabourSupplier;
use App\Models\Project;
use App\Models\ProjectZone;
use App\Models\SupplierWorker;
use App\Models\TeamDay;

/*
| One permission per action on the attendance and manpower API: with only that
| permission the action is not refused; with every other permission of the
| catalog it is. Only 403 counts as refused, except where a record or a project
| that is not yours reads as unknown.
*/

beforeEach(function () {
    $company = pivotCompany()->id;
    $this->site = Project::factory()->create(['company_id' => $company]);
    $supplier = LabourSupplier::query()->create(['company_id' => $company, 'name' => 'Demo Supplier']);
    $this->ids = [
        '{p}' => $this->site->public_id,
        '{zone}' => ProjectZone::query()->create(['project_id' => $this->site->id, 'name' => 'Zone A'])->public_id,
        '{worker}' => SupplierWorker::query()->create([
            'company_id' => $company, 'labour_supplier_id' => $supplier->id, 'project_id' => $this->site->id, 'punch_no' => '285001', 'name' => 'Hired One',
        ])->public_id,
        '{day}' => TeamDay::query()->create([
            'project_id' => $this->site->id, 'foreman_id' => superAdmin()->id, 'work_date' => now()->subDay()->toDateString(), 'status' => 'sent', 'sent_at' => now(),
        ])->public_id,
        '{device}' => AttendanceDevice::query()->create(['company_id' => $company, 'serial' => 'A', 'name' => 'P-165 - Face'])->public_id,
        '{date}' => now()->subDay()->toDateString(),
    ];
});

it('needs exactly its own permission', function (string $permission, string $method, string $url, array $body = []) {
    $url = '/api/v1/'.strtr($url, $this->ids);
    $body = array_map(fn (string $v): string => strtr($v, $this->ids), $body);
    $catalog = app(PermissionCatalog::class);
    $on = $catalog->requiresCompanyWide($permission) ? null : $this->site;

    $others = array_values(array_filter($catalog->keys(), fn (string $key): bool => ! in_array($permission, $catalog->expand($key), true)));
    $this->actingAs(userWith($others, $on))->json($method, $url, $body)->assertForbidden();

    $answer = $this->actingAs(userWith([$permission], $on))->json($method, $url, $body);
    expect($answer->baseResponse->getStatusCode())->toBeIn([200, 201, 202, 204, 404, 422]);
    if ($method === 'GET' && ! str_contains($url, 'month/export')) {
        $answer->assertOk();
    }
    // "Choose the project" would mean that the request looked for another permission than the route.
    if ($answer->baseResponse->getStatusCode() === 422) {
        expect($answer->json('errors.project'))->toBeNull();
    }
})->with([
    ['attendance.daily.view', 'GET', 'attendance/daily'],
    ['attendance.other-site.view', 'GET', 'attendance/other-site'],
    ['attendance.other-site.export', 'GET', 'attendance/other-site.xlsx'],
    ['attendance.transfer-requests.view', 'GET', 'attendance/transfer-requests'],
    ['attendance.transfer-requests.approve', 'POST', 'attendance/transfer-requests/01jh0000000000000000000000/approve'],
    ['attendance.transfer-requests.approve', 'POST', 'attendance/transfer-requests/01jh0000000000000000000000/reject'],
    ['attendance.devices.view', 'GET', 'admin/attendance/devices'],
    ['attendance.devices.edit', 'POST', 'admin/attendance/devices/suggestions'],
    ['attendance.devices.edit', 'PATCH', 'admin/attendance/devices/{device}'],
    ['attendance.devices.sync', 'POST', 'admin/attendance/sync'],
    ['manpower.team.view', 'GET', 'manpower/team/options'],
    ['manpower.team.view', 'GET', 'manpower/team?project={p}&date={date}'],
    ['manpower.team.edit', 'POST', 'manpower/team', ['project' => '{p}', 'date' => '{date}']],
    ['manpower.team.edit', 'DELETE', 'manpower/team', ['project' => '{p}', 'date' => '{date}']],
    ['manpower.team.send', 'POST', 'manpower/team/send', ['project' => '{p}', 'date' => '{date}']],
    ['manpower.approvals.view', 'GET', 'manpower/approvals/options'],
    ['manpower.approvals.view', 'GET', 'manpower/approvals?date={date}'],
    ['manpower.approvals.view', 'GET', 'manpower/approvals/{day}'],
    ['manpower.approvals.approve', 'POST', 'manpower/approvals/{day}', ['decision' => 'approve']],
    ['manpower.issues.view', 'GET', 'manpower/problems/options'],
    ['manpower.issues.view', 'GET', 'manpower/problems?project={p}&date={date}'],
    ['manpower.issues.add', 'POST', 'manpower/problems', ['project' => '{p}', 'date' => '{date}']],
    ['manpower.report.view', 'GET', 'manpower/report/options'],
    ['manpower.report.view', 'GET', 'manpower/report?project={p}&date={date}'],
    ['manpower.report.export', 'GET', 'manpower/report/export.xlsx?project={p}&date={date}'],
    ['manpower.absent.view', 'GET', 'manpower/report/absent?project={p}&date={date}'],
    ['manpower.absent.confirm', 'POST', 'manpower/report/absent', ['project' => '{p}', 'date' => '{date}']],
    ['manpower.timesheets.view', 'GET', 'manpower/timesheets/options'],
    ['manpower.timesheets.view', 'GET', 'manpower/timesheets?project={p}&month=2026-11'],
    ['manpower.timesheets.view', 'GET', 'manpower/timesheets/template.xlsx?project={p}&month=2026-11'],
    ['manpower.timesheets.import', 'POST', 'manpower/timesheets', ['project' => '{p}', 'month' => '2026-11']],
    ['manpower.timesheets.settle', 'POST', 'manpower/timesheets/settle', ['project' => '{p}', 'month' => '2026-11']],
    ['manpower.month.view', 'GET', 'manpower/month/options'],
    ['manpower.month.view', 'GET', 'manpower/month?project={p}&month=2026-11'],
    ['manpower.month.export', 'GET', 'manpower/month/export.xlsx?project={p}&month=2026-11'],
    ['manpower.month.confirm', 'POST', 'manpower/month/confirm', ['project' => '{p}', 'month' => '2026-11']],
    ['manpower.month.reopen', 'POST', 'manpower/month/reopen', ['project' => '{p}', 'month' => '2026-11']],
    ['manpower.zones.view', 'GET', 'manpower/zones'],
    ['manpower.zones.add', 'POST', 'manpower/zones', ['project' => '{p}', 'name' => 'Zone B']],
    ['manpower.zones.edit', 'PUT', 'manpower/zones/{zone}', ['name' => 'Zone C']],
    ['manpower.zones.delete', 'DELETE', 'manpower/zones/{zone}'],
    ['manpower.supplier-workers.view', 'GET', 'manpower/supplier-workers'],
    ['manpower.supplier-workers.add', 'POST', 'manpower/supplier-workers', ['project' => '{p}']],
    ['manpower.supplier-workers.edit', 'PUT', 'manpower/supplier-workers/{worker}', ['project' => '{p}']],
    ['manpower.supplier-workers.delete', 'DELETE', 'manpower/supplier-workers/{worker}'],
    ['manpower.supplier-workers.import', 'POST', 'manpower/supplier-workers/import', ['project' => '{p}']],
    ['manpower.supplier-workers.import', 'GET', 'manpower/supplier-workers/template.xlsx'],
]);

it('gives the zone and supplier worker forms their choices with either page, and nobody else', function () {
    foreach (['manpower.zones.view', 'manpower.supplier-workers.view'] as $permission) {
        $this->actingAs(userWith([$permission], $this->site))->getJson('/api/v1/manpower/options')->assertOk()->assertJsonPath('data.projects.0.id', $this->site->public_id);
    }
    $others = array_filter(app(PermissionCatalog::class)->keys(), fn (string $k): bool => ! str_starts_with($k, 'manpower.zones.') && ! str_starts_with($k, 'manpower.supplier-workers.'));
    $this->actingAs(userWith(array_values($others)))->getJson('/api/v1/manpower/options')->assertForbidden();
});
