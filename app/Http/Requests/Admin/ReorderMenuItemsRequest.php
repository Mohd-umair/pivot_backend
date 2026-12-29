<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/**
 * PUT admin/menu-items/reorder after a drag and drop:
 * { items: [{ id, parent_id, sort_order }, ...] }. MenuManager checks the
 * resulting tree (no loops, sections only at the top) before saving.
 */
final class ReorderMenuItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('admin.menu.edit') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*.id' => ['required', 'integer', 'distinct'],
            'items.*.parent_id' => ['present', 'nullable', 'integer'],
            'items.*.sort_order' => ['required', 'integer', 'min:0', 'max:65000'],
        ];
    }

    /** @return list<array{id: int, parent_id: int|null, sort_order: int}> */
    public function moves(): array
    {
        /** @var list<array{id: int|string, parent_id: int|string|null, sort_order: int|string}> $items */
        $items = $this->validated('items');

        return array_values(array_map(static fn (array $row): array => [
            'id' => (int) $row['id'],
            'parent_id' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
            'sort_order' => (int) $row['sort_order'],
        ], $items));
    }
}
