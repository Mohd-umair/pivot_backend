<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Contracts\Auth\PermissionCatalog;
use App\Enums\MenuItemType;
use App\Models\MenuItem;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Builds the sidebar menu for one user from the menu_items table.
 *
 * 1. Load every active row of the user's company (plus the shared rows with
 *    company_id NULL) in ONE query. The rows are cached per company, so most
 *    requests do no query at all.
 * 2. Build the tree in memory (parent_id -> children), any depth.
 * 3. Drop rows whose permission_key the user lacks ($user->can(), the same
 *    Gate as routes and policies), and drop a section or group left with no
 *    visible child.
 *
 * Only the rows are cached, never a user's filtered menu: a role change is
 * seen on the next request because permissions are checked every time
 * (they come from the already-cached PermissionResolver).
 *
 * @phpstan-type MenuRow array{id: int, parent_id: int|null, type: string, label: string, icon: string|null, route: string|null, external_url: string|null, open_in_new_tab: bool, permission_key: string|null, badge_source: string|null}
 * @phpstan-type MenuNode array{id: int, type: string, label: string, icon: string|null, route: string|null, external_url: string|null, open_in_new_tab: bool, badge_source: string|null, children: list<mixed>}
 */
final class MenuService
{
    private const string VERSION_KEY = 'menu:version';

    private const int TTL_SECONDS = 86400;

    /** Guards against a bad parent_id loop (A -> B -> A) in hand-edited data. */
    private const int MAX_DEPTH = 10;

    public function __construct(private readonly PermissionCatalog $catalog) {}

    /** @return list<MenuNode> */
    public function forUser(User $user): array
    {
        $unknown = [];

        $tree = self::buildTree(
            $this->rows($user->company_id),
            function (string $permission) use ($user, &$unknown): bool {
                // A key missing from config/permissions.php can never be granted, so the
                // row stays hidden for everyone, Super Admin included (fails closed).
                if (! $this->catalog->has($permission)) {
                    $unknown[$permission] = true;

                    return false;
                }

                return $user->can($permission);
            },
        );

        if ($unknown !== []) {
            Log::warning('Menu items hidden: permission_key not in config/permissions.php', [
                'keys' => array_keys($unknown),
            ]);
        }

        return $tree;
    }

    /**
     * Pure tree builder (no database), so it is easy to test.
     *
     * @param  list<MenuRow>  $rows  already sorted by sort_order, id
     * @param  Closure(string): bool  $can
     * @return list<MenuNode>
     */
    public static function buildTree(array $rows, Closure $can): array
    {
        $byParent = [];
        foreach ($rows as $row) {
            $byParent[$row['parent_id'] ?? 0][] = $row;
        }

        return self::branch($byParent, 0, $can, 0);
    }

    /** Call after any menu change (MenuItem does this itself on save/delete/restore). */
    public static function clearCache(): void
    {
        Cache::forever(self::VERSION_KEY, self::version() + 1);
    }

    /**
     * @param  array<int, list<MenuRow>>  $byParent
     * @param  Closure(string): bool  $can
     * @return list<MenuNode>
     */
    private static function branch(array $byParent, int $parentId, Closure $can, int $depth): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return [];
        }

        $nodes = [];
        foreach ($byParent[$parentId] ?? [] as $row) {
            $type = MenuItemType::tryFrom($row['type']);
            if ($type === null) {
                continue;
            }
            if ($row['permission_key'] !== null && $row['permission_key'] !== '' && ! $can($row['permission_key'])) {
                continue;
            }

            $children = self::branch($byParent, $row['id'], $can, $depth + 1);

            // Empty heading or group: nothing to show under it.
            if ($type->isContainer() && $children === []) {
                continue;
            }
            // A link that goes nowhere and opens nothing.
            if ($type === MenuItemType::Link && $children === [] && $row['route'] === null && $row['external_url'] === null) {
                continue;
            }

            $nodes[] = [
                'id' => $row['id'],
                'type' => $type->value,
                'label' => $row['label'],
                'icon' => $row['icon'],
                'route' => $row['route'],
                'external_url' => $row['external_url'],
                'open_in_new_tab' => $row['open_in_new_tab'],
                'badge_source' => $row['badge_source'],
                'children' => $children,
            ];
        }

        return $nodes;
    }

    /** @return list<MenuRow> */
    private function rows(?int $companyId): array
    {
        $key = sprintf('menu:v%d:company:%d', self::version(), $companyId ?? 0);

        /** @var list<MenuRow> */
        return Cache::remember($key, self::TTL_SECONDS, static fn (): array => MenuItem::query()
            ->active()
            ->visibleToCompany($companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(static fn (MenuItem $item): array => [
                'id' => $item->id,
                'parent_id' => $item->parent_id,
                'type' => $item->type->value,
                'label' => $item->label,
                'icon' => $item->icon,
                'route' => $item->route,
                'external_url' => $item->external_url,
                'open_in_new_tab' => $item->open_in_new_tab,
                'permission_key' => $item->permission_key,
                'badge_source' => $item->badge_source,
            ])
            ->values()
            ->all());
    }

    private static function version(): int
    {
        $version = Cache::get(self::VERSION_KEY, 1);

        return is_numeric($version) ? (int) $version : 1;
    }
}
