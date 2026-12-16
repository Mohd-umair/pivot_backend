<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\MenuItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One menu row for the Menu Manager (admin view: inactive rows, permission
 * key and sort order included). `children` is set only in the tree.
 *
 * Menu rows keep their numeric id (as GET me/menu does): they are menu
 * configuration, not personal records.
 *
 * @property MenuItem $resource
 */
final class MenuItemResource extends JsonResource
{
    /** @var list<mixed>|null */
    private ?array $childNodes = null;

    /** @param list<array{item: MenuItem, children: list<mixed>}> $nodes */
    public static function tree(array $nodes): array
    {
        return array_map(static function (array $node): array {
            $resource = new self($node['item']);
            /** @var list<array{item: MenuItem, children: list<mixed>}> $children */
            $children = $node['children'];
            $resource->childNodes = self::tree($children);

            return $resource->resolve();
        }, $nodes);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $item = $this->resource;

        $data = [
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
            'sort_order' => $item->sort_order,
            'is_active' => $item->is_active,
            'is_shared' => $item->company_id === null,
            'updated_at' => $item->updated_at?->toIso8601String(),
            'deleted_at' => $item->deleted_at?->toIso8601String(),
        ];

        if ($item->relationLoaded('parent')) {
            $data['parent_label'] = $item->parent?->label;
        }
        if ($this->childNodes !== null) {
            $data['children'] = $this->childNodes;
        }

        return $data;
    }
}
