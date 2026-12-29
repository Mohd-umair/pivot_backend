<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\Employee;
use App\Models\PpeAllotment;
use App\Models\PpeIssue;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\PpeKit;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\SensitiveAccessLog;

/*
| One permission per action on the PPE API (see Auth/ActionPermissionTest):
| with only that permission (and the employee list) the action is not refused;
| with every other permission of the catalog it is. Only 403 counts as refused.
*/

beforeEach(function () {
    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->p2 = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $this->worker = Employee::factory()->onProject($this->p1)->create();
    $this->item = PpeItem::query()->create(['name' => 'Test gloves', 'unit' => 'PAIR', 'validity_days' => 30]);
    $this->admin = superAdmin();

    $this->give = fn (Employee $worker): string => (string) $this->actingAs($this->admin)->postJson("/api/v1/employees/{$worker->public_id}/ppe-issues", [
        'issue_type' => 'new', 'issued_on' => now()->subDay()->toDateString(), 'reason' => ppeReasonId(), 'items' => [['item' => $this->item->public_id, 'qty' => 1]],
    ])->assertCreated()->json('data.id');
});

function ppeIds(): array
{
    $t = test();
    $issue = ($t->give)($t->worker);
    $t->postJson('/api/v1/ppe/subcontractor-issues', [
        'project' => $t->p1->public_id, 'subcontractor' => 'Test Sub', 'worker_name' => 'A Man', 'issued_on' => now()->subDay()->toDateString(),
        'reason' => ppeReasonId(), 'items' => [['item' => $t->item->public_id, 'qty' => 1]],
    ])->assertCreated();
    $line = [['item' => $t->item->public_id, 'qty' => 1]];
    $t->postJson('/api/v1/ppe/allotments', ['project' => $t->p1->public_id, 'allotted_on' => now()->subDay()->toDateString(), 'items' => $line])->assertCreated();
    $t->postJson('/api/v1/ppe/kits', ['name' => 'Test kit', 'items' => $line])->assertCreated();
    $t->postJson("/api/v1/ppe/items/{$t->item->public_id}/variants", ['size' => 'L'])->assertCreated();

    return [
        '{e}' => $t->worker->public_id, '{p}' => $t->p1->public_id, '{issue}' => $issue, '{item}' => $t->item->public_id,
        '{variant}' => PpeItemVariant::query()->where('ppe_item_id', $t->item->id)->value('public_id'),
        '{sub}' => PpeIssue::query()->whereNull('employee_id')->value('public_id'),
        '{allotment}' => PpeAllotment::query()->value('public_id'),
        '{kit}' => PpeKit::query()->value('public_id'),
        '{reason}' => PpeReason::query()->value('public_id'),
    ];
}

it('needs exactly its own permission', function (string $permission, string $method, string $url, array $body = []) {
    $ids = ppeIds();
    $url = '/api/v1/'.strtr($url, $ids);
    $body = array_map(fn (mixed $v): mixed => is_string($v) ? strtr($v, $ids) : array_map(fn (string $x): string => strtr($x, $ids), $v), $body);
    // The lists every project shares, and what the store sends, count company-wide only.
    $on = app(PermissionCatalog::class)->requiresCompanyWide($permission) ? null : $this->p1;

    $catalog = app(PermissionCatalog::class);
    $others = array_values(array_filter($catalog->keys(), fn (string $key): bool => ! in_array($permission, $catalog->expand($key), true)
        && ! ($permission === 'ppe.given.view' && $key === 'safety.worker-ppe.view'))); // that one opens the PPE of a worker too
    $this->actingAs(userWith($others, $on))->json($method, $url, $body)->assertForbidden();

    $status = $this->actingAs(userWith(['employees.list.view', $permission], $on))->json($method, $url, $body)->baseResponse->getStatusCode();
    expect($status)->toBeIn([200, 201, 204, 422]);
})->with([
    ['ppe.given.view', 'GET', 'ppe/register'],
    ['ppe.given.view', 'GET', 'employees/{e}/ppe-issues'],
    ['ppe.given.view', 'GET', 'employees/{e}/ppe-status'],
    ['ppe.given.add', 'GET', 'ppe/workers'],
    ['ppe.given.add', 'GET', 'ppe/workers/ids'],
    ['ppe.given.add', 'GET', 'ppe/workers/filters'],
    ['ppe.given.add', 'POST', 'ppe/workers/held', ['employees' => ['{e}']]],
    ['ppe.given.add', 'POST', 'ppe/workers/sizes', ['employees' => ['{e}'], 'item' => '{item}']],
    ['ppe.given.add', 'POST', 'ppe/bulk-issues'],
    ['ppe.given.add', 'POST', 'employees/{e}/ppe-issues'],
    ['ppe.given.edit', 'PATCH', 'employees/{e}/ppe-issues/{issue}'],
    ['ppe.given.delete', 'DELETE', 'employees/{e}/ppe-issues/{issue}'],
    ['ppe.given.import', 'POST', 'ppe/register-imports'],
    ['ppe.given.export', 'GET', 'ppe/register.xlsx'],
    ['ppe.given.export', 'POST', 'ppe/bulk-issues.xlsx', ['issues' => ['{issue}']]],
    ['ppe.reports.view', 'GET', 'ppe/expiring'],
    ['ppe.reports.view', 'GET', 'ppe/monthly'],
    ['ppe.reports.view', 'GET', 'ppe/monthly/deductions'],
    ['ppe.reports.export', 'GET', 'ppe/expiring.xlsx'],
    ['ppe.reports.export', 'GET', 'ppe/monthly.xlsx'],
    ['ppe.subcontractors.view', 'GET', 'ppe/subcontractor-issues'],
    ['ppe.subcontractors.view', 'GET', 'ppe/subcontractors'],
    ['ppe.subcontractors.add', 'POST', 'ppe/subcontractor-issues'],
    ['ppe.subcontractors.edit', 'PATCH', 'ppe/subcontractor-issues/{sub}'],
    ['ppe.subcontractors.delete', 'DELETE', 'ppe/subcontractor-issues/{sub}'],
    ['ppe.stock.view', 'GET', 'ppe/allotments'],
    ['ppe.stock.view', 'GET', 'ppe/stock?project={p}'],
    ['ppe.stock.add', 'POST', 'ppe/allotments'],
    ['ppe.stock.edit', 'PATCH', 'ppe/allotments/{allotment}'],
    ['ppe.stock.delete', 'DELETE', 'ppe/allotments/{allotment}'],
    ['ppe.items.view', 'GET', 'ppe/items'],
    ['ppe.items.add', 'POST', 'ppe/items'],
    ['ppe.items.add', 'POST', 'ppe/items/{item}/variants'],
    ['ppe.items.edit', 'PATCH', 'ppe/items/{item}'],
    ['ppe.items.edit', 'PATCH', 'ppe/items/{item}/variants/{variant}'],
    ['ppe.items.delete', 'DELETE', 'ppe/items/{item}'],
    ['ppe.items.delete', 'DELETE', 'ppe/items/{item}/variants/{variant}'],
    ['ppe.items.import', 'POST', 'ppe/imports'],
    ['ppe.reasons.view', 'GET', 'ppe/reasons'],
    ['ppe.reasons.add', 'POST', 'ppe/reasons'],
    ['ppe.reasons.edit', 'PATCH', 'ppe/reasons/{reason}'],
    ['ppe.reasons.delete', 'DELETE', 'ppe/reasons/{reason}'],
    ['ppe.kits.view', 'GET', 'ppe/kits'],
    ['ppe.kits.add', 'POST', 'ppe/kits'],
    ['ppe.kits.edit', 'PATCH', 'ppe/kits/{kit}'],
    ['ppe.kits.delete', 'DELETE', 'ppe/kits/{kit}'],
]);

it('puts only the projects where the user may export in the Excel file', function (string $list, string $view, string $export) {
    ($this->give)($this->worker);
    ($this->give)(Employee::factory()->onProject($this->p2)->create());

    $user = userWith(['employees.list.view', $view]); // sees every project
    assignRole($user, makeRole([$export], 'Export one'), $this->p1);

    $this->actingAs($user)->getJson("/api/v1/ppe/{$list}")->assertOk()->assertJsonCount(2, 'data');
    $this->get("/api/v1/ppe/{$list}.xlsx?project={$this->p2->public_id}")->assertForbidden();
    $this->get("/api/v1/ppe/{$list}.xlsx")->assertOk();
    expect(SensitiveAccessLog::query()->latest('id')->first()->context['rows'])->toBe(1);
})->with([
    ['register', 'ppe.given.view', 'ppe.given.export'],
    ['expiring', 'ppe.reports.view', 'ppe.reports.export'],
]);
