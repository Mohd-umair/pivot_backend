<?php

declare(strict_types=1);

/*
| Production gate (app:check-production) and the hardening that is always on:
| JSON-only errors, security headers, rate limits on exports.
*/

function productionLikeConfig(): void
{
    config([
        'app.env' => 'production',
        'app.debug' => false,
        'app.url' => 'https://induction.example.test',
        'induction.frontend_url' => 'https://induction.example.test',
        'induction.qr_base_url' => 'https://induction.example.test/s',
        'induction.security.blind_index_key' => base64_encode(random_bytes(32)),
        'induction.security.hsts' => true,
        'session.secure' => true,
        'session.encrypt' => true,
        'queue.default' => 'redis',
        'cache.default' => 'redis',
        'mail.default' => 'smtp',
        'logging.default' => 'stack',
        'logging.channels.stack.channels' => ['daily'],
        'logging.channels.daily.level' => 'warning',
    ]);
}

it('passes the production check with a production configuration', function () {
    productionLikeConfig();

    $this->artisan('app:check-production')
        ->expectsOutputToContain('Configuration is ready for production.')
        ->assertSuccessful();
});

it('fails the production check on debug, plain http, a log mailer or a public attachments disk', function (string $key, mixed $value) {
    productionLikeConfig();
    config([$key => $value]);

    $this->artisan('app:check-production')->assertFailed();
})->with([
    'debug on' => ['app.debug', true],
    'http frontend' => ['induction.frontend_url', 'http://induction.example.test'],
    'no blind index key' => ['induction.security.blind_index_key', null],
    'sync queue' => ['queue.default', 'sync'],
    'log mailer' => ['mail.default', 'log'],
    'public disk' => ['induction.files.disk', 'public'],
    'debug logging' => ['logging.channels.daily.level', 'debug'],
]);

it('answers every error as JSON, never as an HTML page', function () {
    $this->get('/no-such-page', ['Accept' => 'text/html'])
        ->assertNotFound()
        ->assertHeader('content-type', 'application/json')
        ->assertJsonStructure(['message']);
});

it('hides internals of unexpected errors when debug is off', function () {
    config(['app.debug' => false]);
    Route::get('/boom-test', static fn () => throw new RuntimeException('SQLSTATE secret detail'));

    $this->getJson('/boom-test')
        ->assertStatus(500)
        ->assertExactJson(['message' => 'Server Error']);
});

it('sends the security headers on every response', function () {
    $this->getJson('/api/v1/health')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Cache-Control', 'no-store, private');
});

it('rate-limits Excel exports per user', function () {
    config(['induction.rate_limits.exports_per_minute' => 2]);
    $user = userWith([...EMPLOYEES_VIEW, 'employees.list.export', 'safety.compliance.export']);
    Maatwebsite\Excel\Facades\Excel::fake();

    $this->actingAs($user);
    $this->get('/api/v1/exports/employees.xlsx')->assertOk();
    $this->get('/api/v1/exports/employees.xlsx')->assertOk();
    $this->get('/api/v1/exports/employees.xlsx')->assertTooManyRequests();
});

it('trusts X-Forwarded-Proto only from the configured proxies', function () {
    config(['induction.security.hsts' => true, 'induction.security.trusted_proxies' => '10.0.0.5']);
    (new App\Providers\AppServiceProvider(app()))->boot();

    try {
        $forwarded = ['HTTP_X_FORWARDED_PROTO' => 'https', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9'];

        // From anyone else: the header is ignored. (Runs first: after an HTTPS request the
        // test URL generator would build the next request as https:// itself.)
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'] + $forwarded)
            ->getJson('/api/v1/health')
            ->assertHeaderMissing('Strict-Transport-Security');

        // From the proxy: the request counts as HTTPS, so HSTS is sent.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.5'] + $forwarded)
            ->getJson('/api/v1/health')
            ->assertHeader('Strict-Transport-Security');
    } finally {
        Illuminate\Http\Middleware\TrustProxies::flushState();
    }
});
