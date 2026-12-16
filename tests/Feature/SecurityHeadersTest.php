<?php

declare(strict_types=1);

it('reports health without leaking version details', function () {
    $this->getJson('/api/v1/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'database' => 'ok']);
});

it('sends defensive security headers on API responses', function () {
    $response = $this->getJson('/api/v1/health');

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeaderMissing('X-Powered-By');

    expect($response->headers->get('Content-Security-Policy'))->toContain("default-src 'none'")
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('returns JSON errors even when the client asks for HTML', function () {
    $this->get('/api/v1/auth/me', ['Accept' => 'text/html'])
        ->assertUnauthorized()
        ->assertJson(['message' => 'Unauthenticated.']);
});

it('only allows the configured frontend origin with credentials', function () {
    $allowed = $this->call('OPTIONS', '/api/v1/auth/login', server: [
        'HTTP_ORIGIN' => 'http://localhost:4200',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);
    $evil = $this->call('OPTIONS', '/api/v1/auth/login', server: [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
    ]);

    expect($allowed->headers->get('Access-Control-Allow-Origin'))->toBe('http://localhost:4200')
        ->and($allowed->headers->get('Access-Control-Allow-Credentials'))->toBe('true')
        ->and($evil->headers->get('Access-Control-Allow-Origin'))->not->toBe('https://evil.example');
});
