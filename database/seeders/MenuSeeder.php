<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\MenuItem;
use Illuminate\Database\Seeder;

/**
 * Starting sidebar menu (shared by every company: company_id NULL).
 * Idempotent: a row is found by its parent + label, so re-running adds only
 * what is missing and never overwrites what admins changed in the database.
 *
 * @phpstan-type MenuSeed array{type: string, label: string, icon?: string|null, route?: string|null, permission?: string|null, active?: bool, sort?: int, children?: list<array<string, mixed>>}
 */
class MenuSeeder extends Seeder
{
    public function run(): void
    {
        /** @var list<MenuSeed> $menu */
        $menu = require __DIR__.'/data/menu.php';

        $this->seedLevel($menu, null);
    }

    /** @param list<MenuSeed> $items */
    private function seedLevel(array $items, ?int $parentId): void
    {
        $order = 0;
        foreach ($items as $item) {
            // An entry with a place of its own is not counted, so the ones after it keep theirs.
            $sort = $item['sort'] ?? ($order += 10); // gaps leave room to insert items later
            $row = MenuItem::withTrashed()->firstOrCreate(
                ['parent_id' => $parentId, 'label' => $item['label'], 'company_id' => null],
                [
                    'type' => $item['type'],
                    'icon' => $item['icon'] ?? null,
                    'route' => $item['route'] ?? null,
                    'permission_key' => $item['permission'] ?? null,
                    'is_active' => $item['active'] ?? true,
                    'sort_order' => $sort,
                ],
            );

            /** @var list<MenuSeed> $children */
            $children = $item['children'] ?? [];
            $this->seedLevel($children, $row->id);
        }
    }
}
