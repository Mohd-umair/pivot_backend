<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

final class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        $production = $this->app->isProduction();

        // Catch lazy-loading (N+1), silently dropped attributes and missing
        // attributes during development; never crash production for them.
        Model::shouldBeStrict(! $production);

        // `migrate:fresh`, `db:wipe` etc. refuse to run in production.
        DB::prohibitDestructiveCommands($production);

        // Trust X-Forwarded-Proto/For only from configured proxies (IIS ARR, load balancer),
        // so HTTPS, client IPs (rate limits, audit) and secure cookies stay correct behind them.
        $proxies = trim((string) config('induction.security.trusted_proxies'));
        if ($proxies !== '') {
            TrustProxies::at($proxies === '*' ? '*' : array_map(trim(...), explode(',', $proxies)));
        }

        Password::defaults(function () use ($production): Password {
            $rule = Password::min((int) config('induction.security.password_min_length', 12))
                ->letters()->mixedCase()->numbers()->symbols();

            // Checks breached-password lists (k-anonymity API) only in production.
            return $production ? $rule->uncompromised() : $rule;
        });

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        RateLimiter::for('api', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('induction.rate_limits.api_per_minute', 120)
        )->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        // Per email+IP (slows guessing one account) and per IP (slows spraying many).
        RateLimiter::for('login', static function (Request $request): array {
            $perMinute = (int) config('induction.rate_limits.login_per_minute', 5);
            $email = Str::lower((string) $request->input('email'));

            return [
                Limit::perMinute($perMinute)->by('login:'.$email.'|'.$request->ip()),
                Limit::perMinute($perMinute * 4)->by('login-ip:'.$request->ip()),
            ];
        });

        RateLimiter::for('scan', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('induction.rate_limits.scan_per_minute', 30)
        )->by($request->user()?->getAuthIdentifier() ?? $request->ip()));

        RateLimiter::for('sensitive', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('induction.rate_limits.sensitive_per_minute', 30)
        )->by('sensitive:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('exports', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('induction.rate_limits.exports_per_minute', 6)
        )->by('exports:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        RateLimiter::for('uploads', static fn (Request $request): Limit => Limit::perMinute(
            (int) config('induction.rate_limits.uploads_per_minute', 10)
        )->by('uploads:'.($request->user()?->getAuthIdentifier() ?? $request->ip())));
    }
}
