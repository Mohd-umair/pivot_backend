<?php

declare(strict_types=1);

use App\Services\Menu\MenuService;

function menuRow(int $id, ?int $parent, string $type, string $label, ?string $permission = null, ?string $route = '/r'): array
{
    return [
        'id' => $id, 'parent_id' => $parent, 'type' => $type, 'label' => $label, 'icon' => null,
        'route' => $type === 'link' ? $route : null, 'external_url' => null, 'open_in_new_tab' => false,
        'permission_key' => $permission, 'badge_source' => null,
    ];
}

it('builds any depth and keeps the given order', function () {
    $rows = [
        menuRow(1, null, 'section', 'A'),
        menuRow(2, 1, 'group', 'B'),
        menuRow(3, 2, 'group', 'C'),
        menuRow(4, 3, 'link', 'D'),
        menuRow(5, 3, 'link', 'E'),
    ];

    $tree = MenuService::buildTree($rows, fn () => true);

    expect($tree[0]['children'][0]['children'][0]['children'])->toHaveCount(2)
        ->and($tree[0]['children'][0]['children'][0]['children'][1]['label'])->toBe('E');
});

it('drops empty containers, dead links and orphans, and survives a parent loop', function () {
    $rows = [
        menuRow(1, null, 'group', 'Empty group'),
        menuRow(2, null, 'link', 'Dead link', route: null),
        menuRow(3, 99, 'link', 'Orphan'),
        menuRow(4, 5, 'group', 'Loop A'),
        menuRow(5, 4, 'group', 'Loop B'),
        menuRow(6, null, 'section', 'Hidden only'),
        menuRow(7, 6, 'link', 'Secret', 'x.view'),
        menuRow(8, null, 'link', 'Kept'),
    ];

    $tree = MenuService::buildTree($rows, fn (string $p) => false);

    expect(array_column($tree, 'label'))->toBe(['Kept']);
});
