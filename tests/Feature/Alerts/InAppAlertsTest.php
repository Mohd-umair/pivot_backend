<?php

declare(strict_types=1);

use App\Enums\AlertChannel;
use App\Enums\AlertEvent;
use App\Models\AlertRule;
use App\Models\Employee;
use App\Models\Induction;
use App\Models\Project;
use App\Notifications\AlertDigestNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\Mail;

/*
| Today is 15-Dec-2026 in Dubai. The same refresher alert goes by email to one
| role and in the app to another.
*/
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 06:00', 'Asia/Dubai'));
    $this->seed(LookupSeeder::class);
    Mail::fake();
    config(['induction.frontend_url' => 'https://app.example.test']);

    $this->p1 = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'P172C', 'name' => 'Airport']);
    $this->worker = Employee::factory()->onProject($this->p1)->create(['employee_no' => 'E001', 'full_name' => 'Ravi Kumar']);
    Induction::factory()->create(['employee_id' => $this->worker->id, 'project_id' => $this->p1->id, 'next_refresher_due' => '2026-12-25']);

    $this->bellRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], 'Site bell');
    $this->mailRole = makeRole([...EMPLOYEES_VIEW, ...SAFETY_VIEW, 'employees.documents.reveal'], 'Site mail');
    $this->bellUser = activeUser(['email' => 'bell@example.test']);
    assignRole($this->bellUser, $this->bellRole, $this->p1);
    $this->mailUser = activeUser(['email' => 'mail@example.test']);
    assignRole($this->mailUser, $this->mailRole, $this->p1);

    foreach ([[AlertChannel::InApp, $this->bellRole], [AlertChannel::Mail, $this->mailRole]] as [$channel, $role]) {
        AlertRule::query()->create([
            'company_id' => pivotCompany()->id, 'event' => AlertEvent::RefresherDue, 'days_before' => 30,
            'channel' => $channel, 'recipient_role_ids' => [$role->id],
        ]);
    }
});

it('saves the digest in the app for in-app rules and emails the others', function () {
    $this->artisan('alerts:daily')->assertSuccessful();

    expect($this->mailUser->notifications()->count())->toBe(0);
    Mail::assertQueuedCount(1);

    $notes = $this->bellUser->notifications()->get();
    expect($notes)->toHaveCount(1)
        ->and($notes[0]->type)->toBe(AlertDigestNotification::TYPE)
        ->and($notes[0]->read_at)->toBeNull();

    $data = $notes[0]->data;
    expect($data['title'])->toBe('Alerts for P172C · Airport')
        ->and($data['date'])->toBe('2026-12-15')
        ->and($data['total'])->toBe(1)
        ->and($data['all_projects'])->toBeFalse()
        ->and($data['sections'][0]['event'])->toBe('refresher_due')
        ->and($data['sections'][0]['items'][0])->toMatchArray([
            'employee_no' => 'E001',
            'full_name' => 'Ravi Kumar',
            'label' => 'Induction refresher',
            'due_on' => '2026-12-25',
            'status' => 'Due soon',
            'path' => '/employees/'.$this->worker->public_id,
        ]);
});

it('keeps only the first rows of a long section', function () {
    foreach (range(2, 14) as $n) {
        $e = Employee::factory()->onProject($this->p1)->create(['employee_no' => sprintf('E%03d', $n)]);
        Induction::factory()->create(['employee_id' => $e->id, 'project_id' => $this->p1->id, 'next_refresher_due' => '2026-12-26']);
    }

    $this->artisan('alerts:daily')->assertSuccessful();

    $section = $this->bellUser->notifications()->firstOrFail()->data['sections'][0];
    expect($section['total'])->toBe(14)
        ->and($section['items'])->toHaveCount(AlertDigestNotification::ITEMS_PER_SECTION);
});

it('offers both channels to the rule editor and shows them by name', function () {
    $this->actingAs(superAdmin())->getJson('/api/v1/admin/alert-rules')
        ->assertOk()
        ->assertJsonPath('meta.channels', [['value' => 'mail', 'label' => 'Email'], ['value' => 'in_app', 'label' => 'In the app']])
        ->assertJsonFragment(['channel' => 'in_app', 'channel_label' => 'In the app']);

    $this->getJson('/api/v1/admin/alert-rules/preview')
        ->assertOk()
        ->assertJsonFragment(['channel' => 'in_app', 'channel_label' => 'In the app']);
});
