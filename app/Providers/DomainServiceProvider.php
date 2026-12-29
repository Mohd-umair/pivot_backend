<?php

declare(strict_types=1);

namespace App\Providers;

use App\Contracts\Alerts\DigestChannel;
use App\Contracts\Attendance\PunchSource;
use App\Contracts\Attendance\TimekeeperTimes;
use App\Contracts\Audit\SensitiveAccessLogger;
use App\Contracts\Auth\OwnedByProject;
use App\Contracts\Auth\PermissionCatalog;
use App\Contracts\Auth\PermissionResolver;
use App\Contracts\Dashboard\DashboardSummaryProvider;
use App\Contracts\Erp\EmployeeSource;
use App\Contracts\Qr\QrCodeGenerator;
use App\Contracts\Security\BlindIndexer;
use App\Contracts\Settings\SettingsRepository;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Policies\EmployeePolicy;
use App\Policies\ImportBatchPolicy;
use App\Policies\UserPolicy;
use App\Services\Alerts\DigestChannels;
use App\Services\Alerts\InAppDigestChannel;
use App\Services\Alerts\MailDigestChannel;
use App\Services\Attendance\BiotimePunchSource;
use App\Services\Attendance\ErpTimekeeperTimes;
use App\Services\Audit\DatabaseSensitiveAccessLogger;
use App\Services\Auth\CachedPermissionResolver;
use App\Services\Auth\ConfigPermissionCatalog;
use App\Services\Auth\DatabasePermissionResolver;
use App\Services\Auth\LoginService;
use App\Services\Dashboard\EmployeeDashboardSummaryProvider;
use App\Services\Erp\SqlViewEmployeeSource;
use App\Services\Help\HelpCatalog;
use App\Services\Qr\EndroidQrCodeGenerator;
use App\Services\Security\HmacBlindIndexer;
use App\Services\Settings\CachedDatabaseSettingsRepository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use RuntimeException;

/**
 * Composition root for the domain: every interface in app/Contracts is
 * bound here (Dependency Inversion). Swapping an implementation (e.g. an
 * LDAP permission source, Redis settings) is a one-line change here.
 */
final class DomainServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionCatalog::class, static function (): ConfigPermissionCatalog {
            /** @var array{guard?: string, modules?: array<string, array{label: string, company_wide_only?: bool, permissions: array<string, array{label: string, description: string}>}>} $config */
            $config = config('permissions', []);

            return new ConfigPermissionCatalog($config);
        });

        $this->app->singleton(HelpCatalog::class, static function (): HelpCatalog {
            /** @var array{pages?: array<string, array<string, mixed>>} $config */
            $config = config('help', []);

            return new HelpCatalog($config);
        });

        // Scoped = one instance per request (safe under Octane / queues).
        $this->app->scoped(PermissionResolver::class, static fn (Application $app): PermissionResolver => new CachedPermissionResolver(
            new DatabasePermissionResolver($app->make(PermissionCatalog::class)),
            $app->make('cache.store'),
            (int) config('induction.security.permission_cache_ttl', 3600),
        ));

        $this->app->singleton(BlindIndexer::class, static fn (Application $app): BlindIndexer => new HmacBlindIndexer(self::blindIndexKey($app)));

        $this->app->singleton(SettingsRepository::class, static fn (Application $app): SettingsRepository => new CachedDatabaseSettingsRepository($app->make('cache.store')));
        $this->app->singleton(SensitiveAccessLogger::class, DatabaseSensitiveAccessLogger::class);

        // ERP employees: SQL Server views over the read-only `erp` connection (config/erp.php).
        // Another ERP or an API = another EmployeeSource class bound here.
        $this->app->bind(EmployeeSource::class, static fn (Application $app): EmployeeSource => new SqlViewEmployeeSource(
            $app->make('db'),
            (string) config('erp.connection', 'erp'),
            (string) config('erp.employees.view'),
            (array) config('erp.employees.columns', []),
            config('erp.transfers.view') === null ? null : (string) config('erp.transfers.view'),
            (array) config('erp.transfers.columns', []),
        ));

        $this->app->bind(TimekeeperTimes::class, ErpTimekeeperTimes::class);

        // Another attendance system = another PunchSource class bound here.
        $this->app->bind(PunchSource::class, static fn (Application $app): PunchSource => new BiotimePunchSource(
            $app->make('db'),
            (string) config('attendance.connection', 'biotime'),
            (string) config('attendance.table'),
            (int) config('attendance.future_minutes'),
        ));
        $this->app->scoped(DashboardSummaryProvider::class, EmployeeDashboardSummaryProvider::class);
        $this->app->singleton(QrCodeGenerator::class, EndroidQrCodeGenerator::class);

        // Alert delivery channels. A new channel (WhatsApp, SMS, Teams) is one more
        // DigestChannel implementation tagged here, plus its AlertChannel case.
        $this->app->tag([MailDigestChannel::class, InAppDigestChannel::class], DigestChannel::class);
        $this->app->singleton(DigestChannels::class, static fn (Application $app): DigestChannels => new DigestChannels($app->tagged(DigestChannel::class)));

        $this->app->scoped(LoginService::class, static fn (Application $app): LoginService => new LoginService(
            Auth::guard('web'),
            $app->make('hash'),
            (int) config('induction.security.max_login_attempts', 5),
            (int) config('induction.security.lockout_minutes', 15),
        ));
    }

    /**
     * BLIND_INDEX_KEY (base64) is required outside local/testing. Locally a key is
     * derived from APP_KEY so a fresh checkout works; never rely on that in production,
     * because rotating APP_KEY would then silently break every index.
     */
    private static function blindIndexKey(Application $app): string
    {
        $configured = (string) config('induction.security.blind_index_key', '');
        if ($configured !== '') {
            $decoded = base64_decode(str_starts_with($configured, 'base64:') ? substr($configured, 7) : $configured, true);

            return $decoded !== false && strlen($decoded) >= 32 ? $decoded : $configured;
        }

        if (! $app->environment(['local', 'testing'])) {
            throw new RuntimeException('BLIND_INDEX_KEY must be set in this environment.');
        }

        return hash_hmac('sha256', 'blind-index', (string) config('app.key'), true);
    }

    public function boot(): void
    {
        Gate::policy(User::class, UserPolicy::class);
        Gate::policy(Employee::class, EmployeePolicy::class);
        Gate::policy(ImportBatch::class, ImportBatchPolicy::class);
        // Scramble's /docs/api is open in `local`; elsewhere only to signed-in company-wide admins.
        Gate::define('viewApiDocs', fn (User $user): bool => $user->can('settings.manage'));
        $this->registerPermissionGate();
        $this->registerCacheInvalidation();
    }

    /**
     * Every catalog permission becomes a Gate ability, so controllers, routes
     * (`can:employees.list.view`) and policies all go through the same resolver:
     *   $user->can('safety.incidents.add')             -> anywhere
     *   $user->can('safety.incidents.add', $project)   -> on that project
     *   $user->can('safety.incidents.edit', $incident) -> on the project of that record
     */
    private function registerPermissionGate(): void
    {
        Gate::before(function (mixed $user, string $ability, array $arguments): ?bool {
            $catalog = $this->app->make(PermissionCatalog::class);
            if (! $user instanceof User || ! $catalog->has($ability)) {
                return null; // not a catalog permission: let policies decide
            }

            $permissions = $this->app->make(PermissionResolver::class)->for($user);

            if ($catalog->requiresCompanyWide($ability)) {
                return $permissions->hasCompanyWide($ability);
            }

            $on = $arguments[0] ?? null;
            if ($on instanceof OwnedByProject) {
                $projectId = $on->permissionProjectId();

                return $projectId === null ? $permissions->hasCompanyWide($ability) : $permissions->has($ability, $projectId);
            }

            return $permissions->has($ability, $on instanceof Project ? $on->id : (is_int($on) ? $on : null));
        });
    }

    private function registerCacheInvalidation(): void
    {
        $forgetUser = fn (UserRoleAssignment $a) => $this->app->make(PermissionResolver::class)->forget($a->user_id);
        UserRoleAssignment::saved($forgetUser);
        UserRoleAssignment::deleted($forgetUser);

        $forgetAll = fn () => $this->app->make(PermissionResolver::class)->forgetAll();
        Role::saved($forgetAll);
        Role::deleted($forgetAll);

        User::saved(function (User $user): void {
            if ($user->wasChanged('is_active')) {
                $this->app->make(PermissionResolver::class)->forget($user);
            }
        });
    }
}
