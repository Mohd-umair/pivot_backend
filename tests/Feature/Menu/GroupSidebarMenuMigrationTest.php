<?php

declare(strict_types=1);

use App\Models\MenuItem;
use Illuminate\Database\Migrations\Migration;

/** @param array<string, mixed> $more */
function oldRow(string $type, string $label, int $sort, ?MenuItem $parent = null, ?string $route = null, array $more = []): MenuItem
{
    return MenuItem::query()->create(['type' => $type, 'label' => $label, 'sort_order' => $sort, 'parent_id' => $parent?->id, 'route' => $route, ...$more]);
}

/** @return array<string, list<string>|string> label of each top-level row => labels under it */
function menuShape(): array
{
    return MenuItem::query()->whereNull('parent_id')->orderBy('sort_order')->get()
        ->mapWithKeys(fn (MenuItem $row): array => [$row->type->value.' '.$row->label => $row->children()->pluck('label')->all()])
        ->all();
}

function groupMenuMigration(): Migration
{
    return require database_path('migrations/2026_12_24_100000_group_the_sidebar_menu.php');
}

beforeEach(function () {
    MenuItem::query()->forceDelete();

    oldRow('link', 'Dashboard', 10, null, '/dashboard');
    $records = oldRow('section', 'RECORDS', 20);
    oldRow('link', 'Employees', 10, $records, '/employees', ['permission_key' => 'employees.view']);
    oldRow('link', 'At another site', 11, $records, '/attendance/other-site');
    oldRow('link', 'Transfer requests', 12, $records, '/attendance/transfers');
    oldRow('link', 'Inductions', 22, $records, '/inductions');
    $tools = oldRow('section', 'TOOLS', 30);
    oldRow('link', 'Reports', 10, $tools, '/reports');
    $ppe = oldRow('section', 'PPE', 35);
    oldRow('link', 'Issue PPE', 10, $ppe, '/ppe/issue');
    $administration = oldRow('section', 'ADMINISTRATION', 40);
    $admin = oldRow('group', 'Admin', 10, $administration);
    oldRow('link', 'Users', 10, $admin, '/admin/users');
});

it('turns the headings into groups and back again', function () {
    $before = menuShape();
    $employees = MenuItem::query()->where('route', '/employees')->sole()->id;

    groupMenuMigration()->up();

    expect(menuShape())->toBe([
        'link Dashboard' => [],
        'link Employees' => [],
        'group Attendance' => ['At another site', 'Transfer requests'],
        'group Records' => ['Inductions'],
        'group PPE' => ['Issue PPE'],
        'group Tools' => ['Reports'],
        'group Admin' => ['Users'],
    ]);
    // The same row, only moved: its permission is untouched.
    expect(MenuItem::query()->findOrFail($employees)->permission_key)->toBe('employees.view');

    groupMenuMigration()->down();

    expect(menuShape())->toEqual($before);
});

it('leaves what an admin added, moved or renamed', function () {
    oldRow('link', 'Intranet', 25, null, '/intranet');
    MenuItem::query()->where('label', 'TOOLS')->sole()->update(['label' => 'EXTRAS']);
    MenuItem::query()->where('route', '/attendance/transfers')->sole()->update(['parent_id' => MenuItem::query()->where('label', 'PPE')->sole()->id]);
    oldRow('link', 'Handbook', 20, MenuItem::query()->where('label', 'ADMINISTRATION')->sole(), '/handbook');

    groupMenuMigration()->up();

    expect(menuShape())->toBe([
        'link Dashboard' => [],
        'link Employees' => [],
        'group Attendance' => ['At another site'],
        'group Records' => ['Inductions'],
        'group PPE' => ['Issue PPE', 'Transfer requests'],
        'group Admin' => ['Users'],
        'section ADMINISTRATION' => ['Handbook'],
        'link Intranet' => [],
        'section EXTRAS' => ['Reports'],
    ]);
});
