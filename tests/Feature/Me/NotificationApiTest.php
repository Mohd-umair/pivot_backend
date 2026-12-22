<?php

declare(strict_types=1);

use App\Notifications\AlertDigestNotification;
use App\Support\Alerts\AlertDigest;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Console\Scheduling\Schedule;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-15 08:00', 'Asia/Dubai'));
    $this->user = userWith(['employees.view']);
    $this->other = userWith(['employees.view']);
});

function bellDigest(string $scope = 'P165 · Reem Hills'): AlertDigestNotification
{
    return new AlertDigestNotification(new AlertDigest('Someone', $scope, false, '2026-12-15', [[
        'event' => 'ppe_expiry', 'title' => 'PPE expiring or expired', 'days_before' => 30, 'note' => 'Expiring soon.', 'total' => 1,
        'items' => [[
            'employee_no' => '29193', 'full_name' => 'Ravi Kumar', 'project' => null, 'label' => 'Safety shoes',
            'due_on' => '2026-12-17', 'overdue' => false, 'status' => 'Due soon',
            'url' => config('induction.frontend_url').'/employees/01ABC?section=ppe',
        ]],
    ]], (string) config('induction.frontend_url')));
}

it('lists the user\'s own alerts, newest first, with the unread count', function () {
    $this->user->notify(bellDigest('P165 · Reem Hills'));
    $this->travel(1)->days();
    $this->user->notify(bellDigest('All projects'));
    $this->other->notify(bellDigest());

    $response = $this->actingAs($this->user)->getJson('/api/v1/me/notifications')->assertOk();

    expect($response->json('data.*.title'))->toBe(['Alerts for All projects', 'Alerts for P165 · Reem Hills'])
        ->and($response->json('meta.unread_count'))->toBe(2)
        ->and($response->json('data.0.type'))->toBe('alert_digest')
        ->and($response->json('data.0.read_at'))->toBeNull()
        ->and($response->json('data.0.content.sections.0.items.0.path'))->toBe('/employees/01ABC?section=ppe');

    $this->getJson('/api/v1/me/notifications/unread-count')->assertOk()->assertJsonPath('data.unread_count', 2);
});

it('marks one or all as read, only the user\'s own', function () {
    $this->user->notify(bellDigest());
    $this->user->notify(bellDigest('All projects'));
    $this->other->notify(bellDigest());
    $mine = $this->user->notifications()->firstOrFail();
    $theirs = $this->other->notifications()->firstOrFail();

    $this->actingAs($this->user)->postJson("/api/v1/me/notifications/{$mine->id}/read")
        ->assertOk()
        ->assertJsonPath('data.id', $mine->id);
    expect($mine->fresh()->read_at)->not->toBeNull();

    $this->getJson('/api/v1/me/notifications?unread=1')->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.unread_count', 1);

    // Another user's alert: not found, and left unread.
    $this->postJson("/api/v1/me/notifications/{$theirs->id}/read")->assertNotFound();

    $this->postJson('/api/v1/me/notifications/read-all')->assertOk()->assertJsonPath('data.unread_count', 0);
    expect($this->user->unreadNotifications()->count())->toBe(0)
        ->and($theirs->fresh()->read_at)->toBeNull();
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/me/notifications')->assertUnauthorized();
    $this->getJson('/api/v1/me/notifications/unread-count')->assertUnauthorized();
});

it('deletes alerts older than the keep period every night', function () {
    config(['induction.alerts.keep_in_app_days' => 60]);
    $this->user->notify(bellDigest());
    $this->travel(61)->days();
    $this->user->notify(bellDigest('All projects'));

    $this->artisan('notifications:prune')->assertSuccessful();

    expect(DatabaseNotification::query()->pluck('data')->map(fn ($d) => $d['scope'])->all())->toBe(['All projects']);

    $event = collect(app(Schedule::class)->events())->first(fn ($e) => str_contains((string) $e->command, 'notifications:prune'));
    expect($event)->not->toBeNull();
});
