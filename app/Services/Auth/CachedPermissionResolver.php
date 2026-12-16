<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionResolver;
use App\Models\User;
use App\Support\Auth\EffectivePermissions;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * Decorator: caches the inner resolver's result per user (Redis-ready via
 * CACHE_STORE). A global version number lets one role change invalidate
 * every user at once without scanning keys. Also memoises per request.
 */
final class CachedPermissionResolver implements PermissionResolver
{
    private const string VERSION_KEY = 'perm:version';

    /** @var array<int, EffectivePermissions> */
    private array $memo = [];

    public function __construct(
        private readonly PermissionResolver $inner,
        private readonly Cache $cache,
        private readonly int $ttlSeconds,
    ) {}

    public function for(User $user): EffectivePermissions
    {
        if (isset($this->memo[$user->id])) {
            return $this->memo[$user->id];
        }

        /** @var array{company_wide: list<string>, by_project: array<int, list<string>>, projects: array<int, array{id: int, public_id: string, code: string, name: string}>} $snapshot */
        $snapshot = $this->cache->remember(
            $this->key($user->id),
            $this->ttlSeconds,
            fn (): array => $this->inner->for($user)->toArray(),
        );

        return $this->memo[$user->id] = EffectivePermissions::fromArray($snapshot);
    }

    public function forget(User|int $user): void
    {
        $id = $user instanceof User ? $user->id : $user;
        unset($this->memo[$id]);
        $this->cache->forget($this->key($id));
    }

    public function forgetAll(): void
    {
        $this->memo = [];
        $this->cache->forever(self::VERSION_KEY, $this->version() + 1);
    }

    private function key(int $userId): string
    {
        return sprintf('perm:v%d:user:%d', $this->version(), $userId);
    }

    private function version(): int
    {
        $version = $this->cache->get(self::VERSION_KEY, 1);

        return is_numeric($version) ? (int) $version : 1;
    }
}
