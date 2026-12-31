<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\MenuItem;
use App\Models\Project;
use Database\Seeders\MenuSeeder;

beforeEach(function () {
    $this->seed(MenuSeeder::class);
});

/** @param list<array{label: string, children: list<mixed>}> $nodes */
function menuLabels(array $nodes): array
{
    return array_map(fn (array $node): string|array => $node['children'] === []
        ? $node['label']
        : [$node['label'] => menuLabels($node['children'])], $nodes);
}

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/me/menu')->assertUnauthorized();
});

it('shows the full tree, nested groups included, to a holder of every permission', function () {
    $response = $this->actingAs(superAdmin())->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        'Employees',
        ['Projects' => ['Projects', 'Staff requirement', 'Project setup']],
        ['Organisation' => ['Organisation chart', 'Standard structure']],
        ['Attendance' => ['Daily attendance', 'Supplier workers', 'Project zones', 'My team', 'Team approvals', 'Attendance issues', 'Manpower report', 'Timesheets', 'Monthly record']],
        ['Records' => ['Inductions', 'Certificates', 'Incidents', 'Medical']],
        ['PPE' => [
            'Issue PPE', 'Expiring PPE', 'Subcontractor PPE', 'PPE register', 'Monthly PPE report',
            'Project stock', 'PPE items', 'PPE reasons', 'Standard kits',
        ]],
        ['Tools' => ['QR & Stickers', 'Scan helmet', 'Import', 'Reports']],
        ['Admin' => ['Users', 'Roles', ['Settings' => ['Menu', 'Document types', 'Alert rules']], 'Audit log', 'ERP sync']],
    ]);

    $response->assertJsonPath('data.0.type', 'link')
        ->assertJsonPath('data.0.icon', 'dashboard')
        ->assertJsonPath('data.0.route', '/dashboard')
        ->assertJsonPath('data.2.type', 'group')
        ->assertJsonPath('data.8.children.2.type', 'group');
});

it('shows the hidden attendance links again when an admin switches them on', function () {
    MenuItem::query()->where('route', '/attendance/transfers')->sole()->update(['is_active' => true]);

    $labels = menuLabels($this->actingAs(userWith([...TRANSFER_REQUESTS]))->getJson('/api/v1/me/menu')->json('data'));

    expect($labels)->toBe([['Attendance' => ['Transfer requests']]]);
});

it('hides items the user lacks and drops groups left empty', function () {
    $response = $this->actingAs(userWith([...EMPLOYEES_VIEW, ...SAFETY_VIEW]))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        'Employees',
        ['Records' => ['Inductions', 'Certificates', 'Incidents']],
    ]);
});

it('shows the medical team no HSE links', function () {
    $response = $this->actingAs(userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW]))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        'Employees',
        ['Records' => ['Medical']],
    ]);
});

it('keeps only the parents a deep item needs', function () {
    $response = $this->actingAs(userWith(['admin.audit.view']))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        ['Admin' => ['Audit log']],
    ]);
});

it('counts a permission granted on one project, but admin items only company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $user = userWith([...EMPLOYEES_VIEW, ...ADMIN_USERS], $project);

    $labels = menuLabels($this->actingAs($user)->getJson('/api/v1/me/menu')->json('data'));

    // Inductions, Certificates and Incidents need their own view permission, which this user does not have.
    expect($labels)->toBe([
        'Dashboard',
        'Employees',
    ]);
});

it('hides an item whose permission key is not in the catalog', function () {
    MenuItem::query()->create(['type' => 'link', 'label' => 'Typo', 'route' => '/x', 'permission_key' => 'no.such.permission', 'sort_order' => 1]);

    $labels = menuLabels($this->actingAs(superAdmin())->getJson('/api/v1/me/menu')->json('data'));

    expect($labels)->not->toContain('Typo');
});

it('reflects menu changes at once (cache is cleared on save, delete and restore)', function () {
    $user = superAdmin();
    $this->actingAs($user)->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'Dashboard'); // warms the cache

    $dashboard = MenuItem::query()->where('label', 'Dashboard')->sole();
    $dashboard->update(['label' => 'Home']);
    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'Home');

    $dashboard->delete();
    expect($dashboard->fresh()->deleted_by)->toBe($user->id);
    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'Employees');

    $dashboard->restore();
    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'Home');

    MenuItem::query()->where('label', 'Tools')->sole()->update(['is_active' => false]);
    expect(collect($this->getJson('/api/v1/me/menu')->json('data'))->pluck('label')->all())
        ->toBe(['Home', 'Employees', 'Projects', 'Organisation', 'Attendance', 'Records', 'PPE', 'Admin']);
});

it('adds a company\'s own items to the shared menu, and only for that company', function () {
    $other = Company::query()->create(['code' => 'OTHER', 'name' => 'Other Co']);
    MenuItem::query()->create(['type' => 'link', 'label' => 'Pivot only', 'route' => '/pivot', 'company_id' => pivotCompany()->id, 'sort_order' => 1]);
    MenuItem::query()->create(['type' => 'link', 'label' => 'Other only', 'route' => '/other', 'company_id' => $other->id, 'sort_order' => 1]);

    $labels = collect($this->actingAs(superAdmin())->getJson('/api/v1/me/menu')->json('data'))->pluck('label')->all();

    expect($labels)->toContain('Pivot only')->not->toContain('Other only');
});

it('fills the user stamps', function () {
    $user = superAdmin();
    $this->actingAs($user);

    $item = MenuItem::query()->create(['type' => 'link', 'label' => 'New', 'route' => '/new']);
    expect($item->created_by)->toBe($user->id)->and($item->updated_by)->toBe($user->id);
});

it('seeds idempotently and keeps admin edits', function () {
    MenuItem::query()->where('label', 'Employees')->sole()->update(['icon' => 'person']);

    $this->seed(MenuSeeder::class);

    expect(MenuItem::query()->count())->toBe(51)
        ->and(MenuItem::query()->where('label', 'Employees')->sole()->icon)->toBe('person');
});

it('moves an older menu to the Projects group, and back', function () {
    $migration = require database_path('migrations/2026_12_30_150000_add_projects_menu.php');
    $groups = function (): array {
        $tree = menuLabels($this->actingAs(superAdmin())->getJson('/api/v1/me/menu')->json('data'));

        return collect($tree)->filter(fn (mixed $node): bool => is_array($node))->collapseWithKeys()->only(['Projects', 'Organisation', 'Admin'])->all();
    };
    $now = $groups();

    // The menu as it was before: Projects under Admin, the rest under Organisation.
    $migration->down();
    expect($groups())->toBe([
        'Organisation' => ['Organisation chart', 'Staff requirement', 'Chart setup'],
        'Admin' => ['Users', 'Roles', 'Projects', ['Settings' => ['Menu', 'Document types', 'Alert rules']], 'Audit log', 'ERP sync'],
    ])->and(MenuItem::query()->whereIn('route', ['/admin/projects', '/chart-setup'])->count())->toBe(2);

    // An admin hid one link and deleted another: the first stays hidden, the second is not made again.
    MenuItem::query()->where('route', '/staff-requirement')->sole()->update(['is_active' => false]);
    MenuItem::query()->where('route', '/chart-setup')->sole()->delete();
    $migration->up();
    $migration->up(); // a second run changes nothing
    expect($groups())->toBe([
        'Projects' => ['Projects'],
        'Organisation' => ['Organisation chart', 'Standard structure'],
        'Admin' => ['Users', 'Roles', ['Settings' => ['Menu', 'Document types', 'Alert rules']], 'Audit log', 'ERP sync'],
    ])->and(MenuItem::query()->where('route', '/projects')->sole()->permission_key)->toBe('admin.projects.view')
        ->and(MenuItem::query()->where('label', 'Projects')->where('type', 'group')->count())->toBe(1);

    MenuItem::query()->where('route', '/staff-requirement')->sole()->update(['is_active' => true]);
    MenuItem::withTrashed()->where('route', '/chart-setup')->sole()->restore();
    $migration->down();
    $migration->up();
    // The link was called Towers & sections then; two later migrations give it the name of today.
    $rename = require database_path('migrations/2026_12_31_090000_rename_towers_and_sections_menu_link.php');
    $again = require database_path('migrations/2026_12_31_130100_rename_towers_and_departments_menu_link.php');
    expect($groups()['Projects'])->toBe(['Projects', 'Staff requirement', 'Towers & sections']);
    $rename->up();
    expect($groups()['Projects'])->toBe(['Projects', 'Staff requirement', 'Towers & departments']);
    $again->up();
    expect($groups())->toBe($now);
    $again->down();
    expect($groups()['Projects'])->toBe(['Projects', 'Staff requirement', 'Towers & departments']);

    // A name an admin gave the link stays.
    MenuItem::query()->where('route', '/towers')->sole()->update(['label' => 'Blocks']);
    $rename->up();
    $rename->down();
    $again->up();
    $again->down();
    expect($groups()['Projects'])->toBe(['Projects', 'Staff requirement', 'Blocks']);
});
