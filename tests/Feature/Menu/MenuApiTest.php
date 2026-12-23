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
        ['RECORDS' => ['Employees', 'At another site', 'Transfer requests', 'Inductions', 'Certificates', 'Incidents', 'Medical']],
        ['TOOLS' => ['QR & Stickers', 'Scan helmet', 'Import', 'Reports']],
        ['PPE' => [
            'Issue PPE', 'Expiring PPE', 'Subcontractor PPE', 'PPE register', 'Monthly PPE report',
            'Project stock', 'PPE items', 'PPE reasons', 'Standard kits',
        ]],
        ['ADMINISTRATION' => [
            ['Admin' => ['Users', 'Roles', 'Projects', ['Settings' => ['Menu', 'Document types', 'Alert rules']], 'Audit log', 'ERP sync', 'Punch devices']],
        ]],
    ]);

    $response->assertJsonPath('data.0.type', 'link')
        ->assertJsonPath('data.0.icon', 'dashboard')
        ->assertJsonPath('data.0.route', '/dashboard')
        ->assertJsonPath('data.1.type', 'section')
        ->assertJsonPath('data.4.children.0.type', 'group');
});

it('hides items the user lacks and drops sections and groups left empty', function () {
    $response = $this->actingAs(userWith(['employees.view', 'hse.view']))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        ['RECORDS' => ['Employees', 'Inductions', 'Certificates', 'Incidents']],
    ]);
});

it('shows the medical team no HSE links', function () {
    $response = $this->actingAs(userWith(['employees.view', 'medical.view']))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        ['RECORDS' => ['Employees', 'Medical']],
    ]);
});

it('keeps only the parents a deep item needs', function () {
    $response = $this->actingAs(userWith(['audit.view']))->getJson('/api/v1/me/menu')->assertOk();

    expect(menuLabels($response->json('data')))->toBe([
        'Dashboard',
        ['ADMINISTRATION' => [['Admin' => ['Audit log']]]],
    ]);
});

it('counts a permission granted on one project, but admin items only company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $user = userWith(['employees.view', 'users.manage'], $project);

    $labels = menuLabels($this->actingAs($user)->getJson('/api/v1/me/menu')->json('data'));

    // Inductions, Certificates and Incidents need hse.view, which this user does not have.
    expect($labels)->toBe([
        'Dashboard',
        ['RECORDS' => ['Employees']],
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
    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'RECORDS');

    $dashboard->restore();
    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.0.label', 'Home');

    MenuItem::query()->where('label', 'TOOLS')->sole()->update(['is_active' => false]);
    expect(collect($this->getJson('/api/v1/me/menu')->json('data'))->pluck('label')->all())
        ->toBe(['Home', 'RECORDS', 'PPE', 'ADMINISTRATION']);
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

    expect(MenuItem::query()->count())->toBe(36)
        ->and(MenuItem::query()->where('label', 'Employees')->sole()->icon)->toBe('person');
});
