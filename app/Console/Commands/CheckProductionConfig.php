<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Deploy gate: fails (exit 1) when the configuration is not safe for
 * production. Run after `php artisan config:cache` on every deploy.
 */
#[Signature('app:check-production')]
#[Description('Check that the configuration is safe for production (debug off, HTTPS, keys, queue, mail...)')]
final class CheckProductionConfig extends Command
{
    public function handle(): int
    {
        $checks = [
            'APP_ENV is production' => config('app.env') === 'production',
            'APP_DEBUG is off' => config('app.debug') === false,
            'APP_KEY is set' => (string) config('app.key') !== '',
            'APP_URL uses https' => $this->isHttps(config('app.url')),
            'FRONTEND_URL uses https (camera needs it)' => $this->isHttps(config('induction.frontend_url')),
            'QR_BASE_URL uses https' => $this->isHttps(config('induction.qr_base_url')),
            'BLIND_INDEX_KEY is set (32+ bytes)' => $this->blindIndexKeyOk(),
            'Session cookie is Secure' => config('session.secure') === true,
            'Session is encrypted' => config('session.encrypt') === true,
            'HSTS is on' => config('induction.security.hsts') === true,
            'Queue is not sync (mail and imports run in the worker)' => config('queue.default') !== 'sync',
            'Cache is shared (not array)' => config('cache.default') !== 'array',
            'Mail is really sent (not log / array)' => ! in_array(config('mail.default'), ['log', 'array'], true),
            'Attachments disk is private' => $this->privateDisk((string) config('induction.files.disk')),
            'Log level is not debug' => $this->logLevelOk(),
        ];

        $failed = array_keys(array_filter($checks, static fn (bool $ok): bool => ! $ok));
        $this->table(['Check', 'Result'], array_map(
            static fn (string $name, bool $ok): array => [$name, $ok ? '<fg=green>OK</>' : '<fg=red>FAIL</>'],
            array_keys($checks),
            $checks,
        ));

        if ($failed !== []) {
            $this->components->error(count($failed).' check(s) failed. Fix the .env and run `php artisan config:cache` again.');

            return self::FAILURE;
        }

        $this->components->info('Configuration is ready for production.');

        return self::SUCCESS;
    }

    private function isHttps(mixed $url): bool
    {
        return is_string($url) && str_starts_with(strtolower($url), 'https://');
    }

    private function blindIndexKeyOk(): bool
    {
        $key = (string) config('induction.security.blind_index_key', '');
        $decoded = base64_decode(str_starts_with($key, 'base64:') ? substr($key, 7) : $key, true);

        return $decoded !== false && strlen($decoded) >= 32;
    }

    private function privateDisk(string $disk): bool
    {
        /** @var array<string, mixed> $config */
        $config = (array) config("filesystems.disks.{$disk}", []);

        if ($config === [] || ($config['visibility'] ?? 'private') === 'public') {
            return false;
        }

        // A local disk must live outside public/ (storage/app/private by default).
        $root = str_replace('\\', '/', (string) ($config['root'] ?? ''));

        return ($config['driver'] ?? null) !== 'local' || ! str_contains($root, '/public');
    }

    /** The default log channel, or every channel of a stack, logs above debug. */
    private function logLevelOk(): bool
    {
        $default = (string) config('logging.default');
        /** @var list<string> $channels */
        $channels = config("logging.channels.{$default}.driver") === 'stack'
            ? (array) config("logging.channels.{$default}.channels", [])
            : [$default];

        foreach ($channels as $channel) {
            if (config("logging.channels.{$channel}.level", 'debug') === 'debug') {
                return false;
            }
        }

        return $channels !== [];
    }
}
