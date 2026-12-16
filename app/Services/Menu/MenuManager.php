<?php

declare(strict_types=1);

namespace App\Services\Menu;

use App\Enums\MenuItemType;
use App\Exceptions\DomainRuleViolation;
use App\Models\MenuItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Admin side of the sidebar menu (Admin > Settings > Menu): create, edit,
 * move, delete and restore menu_items rows. GET me/menu (MenuService) still
 * decides per user what is shown, by permission.
 *
 * An admin works on the rows their company can see: the shared rows
 * (company_id NULL) and their own company's rows. Another company's row
 * answers 404.
 *
 * Tree rules, checked on every create, edit and reorder:
 *   - a section is a top-level heading only (no parent);
 *   - a parent is a section or a group, never a link;
 *   - no item is moved under itself or one of its own children (no loops).
 *
 * Every change goes through Eloquent, so TracksAuthor fills the *_by columns,
 * AuditsChanges writes the audit log and MenuItem clears the menu cache.
 *
 * @phpstan-type AdminNode array{item: MenuItem, children: list<mixed>}
 */
final class MenuManager
{
    private const int SORT_STEP = 10;

    /** Same guard as MenuService: deeper than this is almost surely a mistake. */
    private const int MAX_DEPTH = 10;

    /**
     * Every live row the admin can edit, inactive ones included, as a tree.
     *
     * @return list<AdminNode>
     */
    public function tree(User $actor): array
    {
        $byParent = [];
        foreach ($this->scope($actor)->orderBy('sort_order')->orderBy('id')->get() as $item) {
            $byParent[$item->parent_id ?? 0][] = $item;
        }

        return $this->branch($byParent, 0, 0);
    }

    /** @return Collection<int, MenuItem> deleted rows, newest first */
    public function trashed(User $actor): Collection
    {
        return $this->scope($actor)->onlyTrashed()->with(['parent' => fn ($q) => $q->withTrashed()->select(['id', 'label'])])->orderByDesc('deleted_at')->orderBy('id')->get();
    }

    /** The row, if this admin may edit it; 404 otherwise. */
    public function find(User $actor, int $id, bool $withTrashed = false): MenuItem
    {
        $query = $this->scope($actor);
        if ($withTrashed) {
            $query->withTrashed();
        }

        return $query->findOrFail($id);
    }

    /** @param array<string, mixed> $attributes validated by MenuItemRequest */
    public function create(User $actor, array $attributes): MenuItem
    {
        $parentId = isset($attributes['parent_id']) ? (int) $attributes['parent_id'] : null;
        $type = MenuItemType::from((string) $attributes['type']);
        $this->assertPlacement($actor, null, $type, $parentId);

        $attributes = $this->normalise($type, $attributes);
        $attributes['sort_order'] ??= $this->nextSortOrder($actor, $parentId);
        $attributes['company_id'] = $actor->company_id;

        return MenuItem::query()->create($attributes);
    }

    /** @param array<string, mixed> $attributes validated by MenuItemRequest (PUT: every field) */
    public function update(User $actor, MenuItem $item, array $attributes): MenuItem
    {
        $type = MenuItemType::from((string) ($attributes['type'] ?? $item->type->value));
        $parentId = array_key_exists('parent_id', $attributes)
            ? ($attributes['parent_id'] === null ? null : (int) $attributes['parent_id'])
            : $item->parent_id;

        $this->assertPlacement($actor, $item, $type, $parentId);

        if ($type === MenuItemType::Link && $item->type !== MenuItemType::Link && $this->scope($actor)->where('parent_id', $item->id)->exists()) {
            throw new DomainRuleViolation('This item has children, so it cannot become a link. Move or delete its children first.');
        }

        if ($parentId !== $item->parent_id && ! array_key_exists('sort_order', $attributes)) {
            $attributes['sort_order'] = $this->nextSortOrder($actor, $parentId);
        }

        $item->update($this->normalise($type, $attributes));

        return $item;
    }

    /**
     * Soft-deletes the row and everything under it (the database cascade only
     * fires on a hard delete). Restore brings the whole branch back.
     */
    public function delete(User $actor, MenuItem $item): void
    {
        DB::transaction(function () use ($actor, $item): void {
            $ids = $this->descendantIds($actor, $item->id, false);
            foreach (MenuItem::query()->whereIn('id', $ids)->get() as $child) {
                $child->delete();
            }
            $item->delete();
        });
    }

    /** Restores the row and the children that were deleted together with it. */
    public function restore(User $actor, MenuItem $item): MenuItem
    {
        if (! $item->trashed()) {
            return $item;
        }
        if ($item->parent_id !== null && ! $this->scope($actor)->whereKey($item->parent_id)->exists()) {
            throw new DomainRuleViolation('Its parent item is deleted. Restore the parent first, or restore this item and then move it.');
        }

        DB::transaction(function () use ($actor, $item): void {
            $deletedAt = $item->deleted_at;
            $ids = $this->descendantIds($actor, $item->id, true);
            $item->restore();

            if ($deletedAt === null || $ids === []) {
                return;
            }
            // Children deleted in the same delete (same second) come back with it;
            // ones deleted earlier on their own stay deleted.
            $children = MenuItem::onlyTrashed()->whereIn('id', $ids)
                ->whereBetween('deleted_at', [$deletedAt->copy()->subSecond(), $deletedAt->copy()->addSecond()])
                ->get();
            foreach ($children as $child) {
                $child->restore();
            }
        });

        return $item->refresh();
    }

    /**
     * Saves a drag-and-drop result: each row's new parent and position.
     * Rows not in the list keep their place. The whole new tree is checked
     * before anything is written, and only rows that really moved are saved
     * (so the audit log shows real moves only).
     *
     * @param  list<array{id: int, parent_id: int|null, sort_order: int}>  $moves
     */
    public function reorder(User $actor, array $moves): void
    {
        /** @var array<int, MenuItem> $items */
        $items = $this->scope($actor)->get()->keyBy('id')->all();

        $parentOf = [];
        foreach ($items as $id => $item) {
            $parentOf[$id] = $item->parent_id;
        }
        foreach ($moves as $move) {
            if (! isset($items[$move['id']])) {
                throw new DomainRuleViolation('A menu item in the list no longer exists. Reload the page and try again.');
            }
            $parentOf[$move['id']] = $move['parent_id'];
        }

        foreach ($moves as $move) {
            $item = $items[$move['id']];
            $parentId = $move['parent_id'];
            $parent = $parentId === null ? null : ($items[$parentId] ?? null);
            if ($parentId !== null && $parent === null) {
                throw new DomainRuleViolation("\"{$item->label}\" was moved under an item that no longer exists. Reload the page and try again.");
            }
            $this->assertTypeFits($item->type, $item->label, $parent);
            $this->assertNoLoop($item->id, $item->label, $parentOf);
        }

        DB::transaction(function () use ($items, $moves): void {
            foreach ($moves as $move) {
                $item = $items[$move['id']];
                $item->fill(['parent_id' => $move['parent_id'], 'sort_order' => $move['sort_order']]);
                if ($item->isDirty()) {
                    $item->save();
                }
            }
        });
    }

    /** @return Builder<MenuItem> rows this admin may see and edit */
    private function scope(User $actor): Builder
    {
        return MenuItem::query()->visibleToCompany($actor->company_id);
    }

    /**
     * @param  array<int, list<MenuItem>>  $byParent
     * @return list<AdminNode>
     */
    private function branch(array $byParent, int $parentId, int $depth): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return [];
        }

        return array_map(fn (MenuItem $item): array => [
            'item' => $item,
            'children' => $this->branch($byParent, $item->id, $depth + 1),
        ], $byParent[$parentId] ?? []);
    }

    private function assertPlacement(User $actor, ?MenuItem $item, MenuItemType $type, ?int $parentId): void
    {
        $parent = $parentId === null ? null : $this->scope($actor)->find($parentId);
        if ($parentId !== null && $parent === null) {
            throw new DomainRuleViolation('The chosen parent item does not exist.');
        }

        $this->assertTypeFits($type, $item?->label, $parent);

        if ($item !== null && $parentId !== null) {
            $parentOf = $this->scope($actor)->pluck('parent_id', 'id')->map(fn ($p) => $p === null ? null : (int) $p)->all();
            $parentOf[$item->id] = $parentId;
            $this->assertNoLoop($item->id, $item->label, $parentOf);
        }
    }

    private function assertTypeFits(MenuItemType $type, ?string $label, ?MenuItem $parent): void
    {
        $label = $label === null ? 'This item' : "\"{$label}\"";

        if ($type === MenuItemType::Section && $parent !== null) {
            throw new DomainRuleViolation("{$label} is a section, and a section can only be at the top level.");
        }
        if ($parent !== null && ! $parent->type->isContainer()) {
            throw new DomainRuleViolation("\"{$parent->label}\" is a link, so it cannot hold other items. Choose a section or a group.");
        }
    }

    /** @param array<int, int|null> $parentOf every row's parent after the change */
    private function assertNoLoop(int $id, string $label, array $parentOf): void
    {
        $seen = [$id => true];
        $current = $parentOf[$id] ?? null;
        $depth = 0;
        while ($current !== null) {
            if (isset($seen[$current])) {
                throw new DomainRuleViolation("\"{$label}\" cannot be moved inside itself or one of its own children.");
            }
            if (++$depth >= self::MAX_DEPTH) {
                throw new DomainRuleViolation('The menu can be at most '.self::MAX_DEPTH.' levels deep.');
            }
            $seen[$current] = true;
            $current = $parentOf[$current] ?? null;
        }
    }

    /** @return list<int> ids of every row under $id (any depth) */
    private function descendantIds(User $actor, int $id, bool $trashed): array
    {
        $query = $this->scope($actor);
        if ($trashed) {
            $query->withTrashed();
        }
        $byParent = [];
        foreach ($query->get(['id', 'parent_id']) as $row) {
            $byParent[$row->parent_id ?? 0][] = $row->id;
        }

        $ids = [];
        $queue = $byParent[$id] ?? [];
        while ($queue !== [] && count($ids) < 10000) {
            $next = array_shift($queue);
            if (in_array($next, $ids, true) || $next === $id) {
                continue;
            }
            $ids[] = $next;
            array_push($queue, ...($byParent[$next] ?? []));
        }

        return $ids;
    }

    /**
     * Sections and groups are not clickable, so they keep no route, URL or
     * new-tab flag. A link keeps one target: route or external URL.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalise(MenuItemType $type, array $attributes): array
    {
        if ($type->isContainer()) {
            $attributes['route'] = null;
            $attributes['external_url'] = null;
            $attributes['open_in_new_tab'] = false;
        } elseif (! empty($attributes['external_url'])) {
            $attributes['route'] = null;
        }
        if ($type === MenuItemType::Section) {
            $attributes['parent_id'] = null;
        }
        foreach (['icon', 'route', 'external_url', 'permission_key', 'badge_source'] as $key) {
            if (array_key_exists($key, $attributes) && $attributes[$key] === '') {
                $attributes[$key] = null;
            }
        }

        return $attributes;
    }

    private function nextSortOrder(User $actor, ?int $parentId): int
    {
        $max = $this->scope($actor)
            ->when($parentId === null, fn (Builder $q) => $q->whereNull('parent_id'), fn (Builder $q) => $q->where('parent_id', $parentId))
            ->max('sort_order');

        return min(65000, (int) $max + self::SORT_STEP);
    }
}
