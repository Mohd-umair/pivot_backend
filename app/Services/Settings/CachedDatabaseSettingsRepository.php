<?php

declare(strict_types=1);

namespace App\Services\Settings;

use App\Contracts\Settings\SettingsRepository;
use App\Models\Setting;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * All settings are loaded with one query and cached until a setting changes.
 */
final class CachedDatabaseSettingsRepository implements SettingsRepository
{
    private const string CACHE_KEY = 'settings:all';

    public function __construct(private readonly Cache $cache) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    public function integer(string $key, int $default): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function set(string $key, mixed $value, ?int $updatedBy = null): void
    {
        // withTrashed: the key column is unique, so a deleted setting is revived, not duplicated.
        $setting = Setting::withTrashed()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by' => $updatedBy]);
        if ($setting->trashed()) {
            $setting->restore();
        }
        $this->cache->forget(self::CACHE_KEY);
    }

    public function all(): array
    {
        /** @var array<string, mixed> */
        return $this->cache->rememberForever(
            self::CACHE_KEY,
            static fn (): array => Setting::query()->pluck('value', 'key')->all(),
        );
    }
}
