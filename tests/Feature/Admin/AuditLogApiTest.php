<?php

declare(strict_types=1);

use App\Enums\SensitiveAction;
use App\Models\Employee;
use App\Models\MedicalScreening;
use App\Models\Project;
use App\Models\SensitiveAccessLog;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\Auth;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    $this->project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $this->auditor = userWith(['admin.audit.view']);
    $this->hr = activeUser(['name' => 'Hana HR']);

    // A change made by HR: created, then renamed.
    Auth::login($this->hr);
    $this->worker = Employee::factory()->onProject($this->project)->create(['employee_no' => 'E001', 'full_name' => 'Ravi Kumar']);
    $this->worker->update(['full_name' => 'Ravi K. Kumar']);
    Auth::logout();
});

it('requires admin.audit.view company-wide', function () {
    $this->actingAs(userWith(['admin.audit.view'], $this->project))->getJson('/api/v1/admin/audit-logs/activity')->assertForbidden();
    $this->actingAs(userWith([...ADMIN_SETTINGS]))->getJson('/api/v1/admin/audit-logs/access')->assertForbidden();
    $this->getJson('/api/v1/admin/audit-logs/options')->assertForbidden();
});

it('lists changes newest first with who, what and readable values', function () {
    $row = $this->actingAs($this->auditor)->getJson('/api/v1/admin/audit-logs/activity?log=employees&event=updated')
        ->assertOk()
        ->assertJsonPath('meta.total', 1)
        ->json('data.0');

    expect($row['by']['name'])->toBe('Hana HR')
        ->and($row['subject'])->toBe(['type' => 'Employee', 'label' => 'E001 · Ravi K. Kumar', 'employee_id' => $this->worker->public_id])
        ->and($row['changes'])->toBe([['field' => 'full_name', 'old' => 'Ravi Kumar', 'new' => 'Ravi K. Kumar']])
        ->and($row)->not->toHaveKey('id');
});

it('filters changes by user and date range (Dubai days)', function () {
    $this->actingAs($this->auditor);

    $this->getJson("/api/v1/admin/audit-logs/activity?user={$this->hr->public_id}&log=employees")
        ->assertJsonPath('meta.total', 2); // employee created, then renamed
    $this->getJson("/api/v1/admin/audit-logs/activity?user={$this->auditor->public_id}&log=employees")
        ->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/audit-logs/activity?user=01UNKNOWN&log=employees')
        ->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/audit-logs/activity?log=employees&from=2026-12-16')
        ->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/audit-logs/activity?log=employees&from=2026-12-15&to=2026-12-15')
        ->assertJsonPath('meta.total', 2);
    $this->getJson('/api/v1/admin/audit-logs/activity?from=2026-12-15&to=2026-12-01')
        ->assertUnprocessable()->assertJsonValidationErrors('to');
});

it('shows which medical fields changed but never their values', function () {
    MedicalScreening::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->project->id]);

    $row = $this->actingAs($this->auditor)->getJson('/api/v1/admin/audit-logs/activity?log=medical')
        ->assertOk()
        ->json('data.0');

    expect($row['values_hidden'])->toBeTrue()
        ->and($row['changes'])->not->toBeEmpty()
        ->and(collect($row['changes'])->every(fn (array $c) => $c['old'] === null && $c['new'] === null))->toBeTrue();
});

it('lists sensitive access with filters by action, user and employee', function () {
    SensitiveAccessLog::query()->create(['user_id' => $this->hr->id, 'employee_id' => $this->worker->id, 'action' => SensitiveAction::ViewSensitive, 'ip_address' => '10.0.0.1', 'context' => ['doc_type' => 'passport']]);
    SensitiveAccessLog::query()->create(['user_id' => $this->hr->id, 'action' => SensitiveAction::Export, 'context' => ['export' => 'employees', 'rows' => 12]]);

    $this->actingAs($this->auditor);
    $this->getJson('/api/v1/admin/audit-logs/access')
        ->assertOk()
        ->assertJsonPath('meta.total', 2)
        ->assertJsonPath('data.0.action', 'export')
        ->assertJsonPath('data.0.action_label', 'Exported data')
        ->assertJsonPath('data.0.context.rows', 12)
        ->assertJsonPath('data.1.employee.employee_no', 'E001')
        ->assertJsonPath('data.1.user.name', 'Hana HR')
        ->assertJsonPath('data.1.ip_address', '10.0.0.1');

    $this->getJson('/api/v1/admin/audit-logs/access?action=view_sensitive')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/admin/audit-logs/access?search=Ravi')->assertJsonPath('meta.total', 1);
    $this->getJson('/api/v1/admin/audit-logs/access?search=E00')->assertJsonPath('meta.total', 1);
    $this->getJson("/api/v1/admin/audit-logs/access?user={$this->auditor->public_id}")->assertJsonPath('meta.total', 0);
    $this->getJson('/api/v1/admin/audit-logs/access?action=delete_everything')->assertUnprocessable();
});

it('offers the filter options', function () {
    $this->actingAs($this->auditor)->getJson('/api/v1/admin/audit-logs/options')
        ->assertOk()
        ->assertJsonFragment(['employees'])
        ->assertJsonPath('data.actions.0', ['value' => 'view_sensitive', 'label' => 'Viewed ID number'])
        ->assertJsonFragment(['name' => 'Hana HR']);
});

it('keeps showing the history of a deleted employee', function () {
    $this->worker->delete();

    $this->actingAs($this->auditor)->getJson('/api/v1/admin/audit-logs/activity?log=employees&event=deleted')
        ->assertOk()
        ->assertJsonPath('data.0.subject.label', 'E001 · Ravi K. Kumar');
});

it('still records activity for the History tab in the same readable form', function () {
    expect(Activity::query()->where('log_name', 'employees')->count())->toBe(2);

    $this->actingAs(superAdmin())->getJson("/api/v1/employees/{$this->worker->public_id}/history")
        ->assertOk()
        ->assertJsonPath('data.0.changes.0', ['field' => 'full_name', 'old' => 'Ravi Kumar', 'new' => 'Ravi K. Kumar']);
});
