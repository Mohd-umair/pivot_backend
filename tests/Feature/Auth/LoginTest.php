<?php

declare(strict_types=1);

use App\Services\Auth\LoginService;
use Laravel\Sanctum\Sanctum;

const GOOD_PASSWORD = 'Correct-Horse-9!';

it('logs in with valid credentials and returns the user without internal ids', function () {
    $user = activeUser(['email' => 'nurse@pivot.test']);
    assignRole($user, makeRole(['employees.list.view']));

    $response = $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'NURSE@pivot.test ', 'password' => GOOD_PASSWORD]);

    $response->assertOk()
        ->assertJsonPath('data.id', $user->public_id)
        ->assertJsonPath('data.permissions.all', ['employees.list.view'])
        ->assertJsonMissingPath('data.password');

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('returns the same generic error for a wrong password and an unknown email', function () {
    activeUser(['email' => 'hr@pivot.test']);

    $wrongPassword = $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'hr@pivot.test', 'password' => 'nope']);
    $unknownEmail = $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'ghost@pivot.test', 'password' => 'nope']);

    $wrongPassword->assertStatus(422)->assertJsonPath('errors.email.0', LoginService::FAILED_MESSAGE);
    $unknownEmail->assertStatus(422)->assertJsonPath('errors.email.0', LoginService::FAILED_MESSAGE);
    $this->assertGuest();
});

it('locks the account after the configured number of failed logins', function () {
    config(['induction.security.max_login_attempts' => 3, 'induction.rate_limits.login_per_minute' => 100]);
    $user = activeUser(['email' => 'hse@pivot.test']);

    foreach (range(1, 3) as $_) {
        $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', ['email' => 'hse@pivot.test', 'password' => 'wrong']);
    }

    expect($user->fresh()->isLocked())->toBeTrue();

    // Even the right password is refused while locked.
    $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'hse@pivot.test', 'password' => GOOD_PASSWORD])
        ->assertStatus(422);
    $this->assertGuest();
});

it('refuses login for a deactivated user', function () {
    $user = activeUser(['email' => 'left@pivot.test']);
    $user->forceFill(['is_active' => false])->save();

    $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'left@pivot.test', 'password' => GOOD_PASSWORD])
        ->assertStatus(422);
});

it('rate limits the login endpoint', function () {
    config(['induction.rate_limits.login_per_minute' => 2]);

    foreach (range(1, 2) as $_) {
        $this->withHeaders(spaHeaders())->postJson('/api/v1/auth/login', ['email' => 'x@pivot.test', 'password' => 'x']);
    }

    $this->withHeaders(spaHeaders())
        ->postJson('/api/v1/auth/login', ['email' => 'x@pivot.test', 'password' => 'x'])
        ->assertStatus(429);
});

it('requires authentication for protected endpoints', function (string $uri) {
    $this->getJson($uri)->assertUnauthorized();
})->with(['/api/v1/auth/me', '/api/v1/projects', '/api/v1/dashboard/summary', '/api/v1/admin/roles']);

it('kicks out a user who was deactivated during their session', function () {
    $user = activeUser();
    Sanctum::actingAs($user);
    $user->forceFill(['is_active' => false])->save();

    $this->getJson('/api/v1/auth/me')->assertUnauthorized();
});

it('blocks everything except /me, logout and password change until the password is changed', function () {
    $user = activeUser();
    $user->forceFill(['must_change_password' => true])->save();
    assignRole($user, makeRole(['employees.list.view']));
    Sanctum::actingAs($user);

    $this->getJson('/api/v1/projects')->assertForbidden()->assertJsonPath('code', 'password_change_required');
    $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.must_change_password', true);
});

it('changes the password with a strong new one and clears the flag', function () {
    $user = activeUser();
    $user->forceFill(['must_change_password' => true])->save();

    $this->actingAs($user, 'web')->withHeaders(spaHeaders())
        ->putJson('/api/v1/auth/password', [
            'current_password' => GOOD_PASSWORD,
            'password' => 'weak',
            'password_confirmation' => 'weak',
        ])->assertStatus(422)->assertJsonValidationErrors('password');

    $this->actingAs($user, 'web')->withHeaders(spaHeaders())
        ->putJson('/api/v1/auth/password', [
            'current_password' => GOOD_PASSWORD,
            'password' => 'New-Strong-Pass-42!',
            'password_confirmation' => 'New-Strong-Pass-42!',
        ])->assertOk()->assertJsonPath('data.must_change_password', false);
});
