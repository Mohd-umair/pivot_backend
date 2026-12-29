<?php

declare(strict_types=1);

use App\Contracts\Settings\SettingsRepository;
use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Database\Seeders\SettingsSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00', 'Asia/Dubai'));
    $this->seed(SettingsSeeder::class);
    $this->admin = userWith([...ADMIN_SETTINGS]);
    $this->hseRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW], 'HSE Admin');
    $this->officeRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW], 'HO Database Manager');
});

/* ---------- access ---------- */

it('requires admin.settings.view company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    // Admin permissions granted on one project only are ignored.
    $this->actingAs(userWith([...ADMIN_SETTINGS], $project))->getJson('/api/v1/admin/settings')->assertForbidden();
    $this->getJson('/api/v1/admin/alert-rules')->assertForbidden();

    $this->actingAs(userWith([...ADMIN_USERS]))->putJson('/api/v1/admin/settings', ['due_soon_days' => 10])->assertForbidden();
    $this->postJson('/api/v1/admin/alert-rules', [])->assertForbidden();
});

/* ---------- settings ---------- */

it('lists the editable settings with their current value and default', function () {
    app(SettingsRepository::class)->set('due_soon_days', 21);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/settings')
        ->assertOk()
        ->assertJsonPath('data.0.key', 'refresher_months')
        ->assertJsonPath('data.0.value', 6)
        ->assertJsonPath('data.1.key', 'due_soon_days')
        ->assertJsonPath('data.1.value', 21)
        ->assertJsonPath('data.1.default', 30)
        ->assertJsonPath('data.1.type', 'integer');
});

it('updates settings within their limits and logs the change', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['due_soon_days' => 45])
        ->assertOk()
        ->assertJsonPath('data.1.value', 45);

    expect(app(SettingsRepository::class)->integer('due_soon_days', 0))->toBe(45);
    $log = Activity::query()->where('log_name', 'settings')->sole();
    expect($log->causer_id)->toBe($this->admin->id)
        ->and($log->properties->all())->toBe(['setting' => 'due_soon_days', 'old' => 30, 'new' => 45]);

    $this->putJson('/api/v1/admin/settings', ['refresher_months' => 0, 'due_soon_days' => 'soon'])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['refresher_months', 'due_soon_days']);
});

it('ignores keys that are not editable settings', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/admin/settings', ['app_key' => 'x'])->assertOk();

    expect(app(SettingsRepository::class)->get('app_key'))->toBeNull();
});

/* ---------- alert rules ---------- */

it('creates an alert rule with recipient roles by public id', function () {
    $id = $this->actingAs($this->admin)->postJson('/api/v1/admin/alert-rules', [
        'event' => 'certificate_expiry',
        'days_before' => 14,
        'channel' => 'mail',
        'recipient_roles' => [$this->hseRole->public_id, $this->officeRole->public_id],
    ])
        ->assertCreated()
        ->assertJsonPath('data.event_label', 'Certificates expiring or expired')
        ->assertJsonPath('data.days_before', 14)
        ->assertJsonPath('data.recipients.0.name', 'HSE Admin')
        ->assertJsonPath('data.is_active', true)
        ->json('data.id');

    $rule = AlertRule::query()->where('public_id', $id)->sole();
    expect($rule->recipient_role_ids)->toBe([$this->hseRole->id, $this->officeRole->id])
        ->and($rule->company_id)->toBe($this->admin->company_id)
        ->and(Activity::query()->where('log_name', 'settings')->where('subject_id', $rule->id)->exists())->toBeTrue();
});

it('validates alert rules', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/alert-rules', [
        'event' => 'birthday',
        'days_before' => 999,
        'channel' => 'pigeon',
        'recipient_roles' => [],
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['event', 'days_before', 'channel', 'recipient_roles']);

    $this->postJson('/api/v1/admin/alert-rules', [
        'event' => 'id_expiry', 'days_before' => 10, 'channel' => 'mail', 'recipient_roles' => ['01NOTAROLE'],
    ])->assertJsonValidationErrors('recipient_roles.0');
});

it('lists, updates and deletes alert rules with the options the editor needs', function () {
    $rule = AlertRule::query()->create([
        'company_id' => pivotCompany()->id, 'event' => AlertEvent::IdExpiry, 'days_before' => 30,
        'channel' => 'mail', 'recipient_role_ids' => [$this->hseRole->id],
    ]);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/alert-rules')
        ->assertOk()
        ->assertJsonPath('data.0.id', $rule->public_id)
        ->assertJsonPath('meta.events.1.value', 'refresher_overdue')
        ->assertJsonPath('meta.events.1.uses_days_before', false)
        ->assertJsonPath('meta.channels.0.value', 'mail')
        ->assertJsonFragment(['name' => 'HO Database Manager']);

    $this->patchJson("/api/v1/admin/alert-rules/{$rule->public_id}", ['is_active' => false, 'recipient_roles' => [$this->officeRole->public_id]])
        ->assertOk()
        ->assertJsonPath('data.is_active', false)
        ->assertJsonPath('data.recipients.0.name', 'HO Database Manager')
        ->assertJsonPath('data.event', 'id_expiry'); // untouched

    $this->deleteJson("/api/v1/admin/alert-rules/{$rule->public_id}")->assertNoContent();
    expect(AlertRule::query()->count())->toBe(0)
        ->and(AlertRule::withTrashed()->count())->toBe(1);
});

it('hides another company\'s rules', function () {
    $other = Company::factory()->create();
    $rule = AlertRule::query()->create([
        'company_id' => $other->id, 'event' => AlertEvent::IdExpiry, 'days_before' => 30,
        'channel' => 'mail', 'recipient_role_ids' => [$this->hseRole->id],
    ]);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/alert-rules')->assertJsonCount(0, 'data');
    $this->patchJson("/api/v1/admin/alert-rules/{$rule->public_id}", ['is_active' => false])->assertNotFound();
    $this->deleteJson("/api/v1/admin/alert-rules/{$rule->public_id}")->assertNotFound();
});

it('previews who would receive which digest today, with counts only', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C']);
    $worker = Employee::factory()->onProject($project)->create();
    Induction::factory()->create(['employee_id' => $worker->id, 'project_id' => $project->id, 'next_refresher_due' => '2026-12-20']);
    $recipient = activeUser(['name' => 'Site Admin']);
    assignRole($recipient, $this->hseRole, $project);
    AlertRule::query()->create([
        'company_id' => pivotCompany()->id, 'event' => AlertEvent::RefresherDue, 'days_before' => 30,
        'channel' => 'mail', 'recipient_role_ids' => [$this->hseRole->id],
    ]);

    $this->actingAs($this->admin)->getJson('/api/v1/admin/alert-rules/preview')
        ->assertOk()
        ->assertJsonPath('meta.date', '2026-12-15')
        ->assertJsonPath('data.0.recipient.name', 'Site Admin')
        ->assertJsonPath('data.0.scope', 'P172C · '.$project->name)
        ->assertJsonPath('data.0.counts', ['refresher_due' => 1])
        ->assertJsonMissing(['full_name' => $worker->full_name]);
});
