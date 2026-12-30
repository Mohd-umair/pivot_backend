<?php

declare(strict_types=1);

use App\Models\Company;
use App\Models\MenuItem;
use App\Models\Project;
use Database\Seeders\MenuSeeder;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(MenuSeeder::class);
    $this->admin = userWith([...ADMIN_MENU]);
});

function menuId(string $label): int
{
    return MenuItem::query()->where('label', $label)->sole()->id;
}

/* ---------- access ---------- */

it('requires admin.menu.view company-wide', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);

    $this->getJson('/api/v1/admin/menu-items')->assertUnauthorized();
    $this->actingAs(userWith([...ADMIN_MENU], $project))->getJson('/api/v1/admin/menu-items')->assertForbidden();
    $this->actingAs(userWith([...ADMIN_SETTINGS]))->getJson('/api/v1/admin/menu-items')->assertForbidden();
    $this->postJson('/api/v1/admin/menu-items', ['type' => 'link', 'label' => 'X', 'route' => '/x'])->assertForbidden();
    $this->putJson('/api/v1/admin/menu-items/reorder', ['items' => []])->assertForbidden();
});

it('gives the super admin admin.menu.view', function () {
    $this->actingAs(superAdmin())->getJson('/api/v1/admin/menu-items')->assertOk();
});

/* ---------- read ---------- */

it('lists the whole tree, inactive items included', function () {
    MenuItem::query()->where('label', 'Tools')->sole()->update(['is_active' => false]);

    $response = $this->actingAs($this->admin)->getJson('/api/v1/admin/menu-items')->assertOk();

    expect(collect($response->json('data'))->pluck('label')->all())->toBe(['Dashboard', 'Employees', 'Projects', 'Organisation', 'Attendance', 'Records', 'PPE', 'Tools', 'Admin'])
        ->and($response->json('data.7.is_active'))->toBeFalse()
        ->and($response->json('data.7.children'))->toHaveCount(4)
        ->and($response->json('data.8.children.2.children.0.label'))->toBe('Menu')
        ->and($response->json('data.8.children.2.children.0.permission_key'))->toBe('admin.menu.view');
});

it('offers the form pick-lists', function () {
    $response = $this->actingAs($this->admin)->getJson('/api/v1/admin/menu-items/options')->assertOk();

    expect(collect($response->json('data.types'))->pluck('value')->all())->toBe(['section', 'group', 'link'])
        ->and(collect($response->json('data.permissions'))->flatMap(fn ($m) => collect($m['permissions'])->pluck('key'))->all())->toContain('admin.menu.view', 'employees.list.view')
        ->and(collect($response->json('data.routes'))->pluck('path')->all())->toContain('/dashboard', '/admin/settings/menu')
        ->and($response->json('data.icons'))->toContain('dashboard');
});

/* ---------- create / edit ---------- */

it('adds a link inside a group at the end, logs it and shows it in the sidebar at once', function () {
    $user = superAdmin();
    $this->actingAs($user)->getJson('/api/v1/me/menu'); // warms the cache

    $response = $this->postJson('/api/v1/admin/menu-items', [
        'type' => 'link', 'label' => 'Lookups', 'icon' => 'list', 'route' => '/admin/lookups',
        'permission_key' => 'admin.settings.view', 'parent_id' => menuId('Settings'),
    ])->assertCreated()
        ->assertJsonPath('data.label', 'Lookups')
        ->assertJsonPath('data.sort_order', 40)
        ->assertJsonPath('data.is_active', true);

    $item = MenuItem::query()->findOrFail($response->json('data.id'));
    expect($item->created_by)->toBe($user->id)
        ->and($item->company_id)->toBe($user->company_id)
        ->and(Activity::query()->where('log_name', 'settings')->where('subject_id', $item->id)->where('event', 'created')->exists())->toBeTrue();

    $this->getJson('/api/v1/me/menu')->assertJsonPath('data.8.children.2.children.3.label', 'Lookups');
});

it('validates fields', function (array $payload, string $field) {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/menu-items', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown permission' => [['type' => 'link', 'label' => 'X', 'route' => '/x', 'permission_key' => 'no.such'], 'permission_key'],
    'link without target' => [['type' => 'link', 'label' => 'X'], 'route'],
    'route without slash' => [['type' => 'link', 'label' => 'X', 'route' => 'employees'], 'route'],
    'bad url' => [['type' => 'link', 'label' => 'X', 'external_url' => 'javascript:alert(1)'], 'external_url'],
    'bad icon' => [['type' => 'link', 'label' => 'X', 'route' => '/x', 'icon' => 'Bad Icon'], 'icon'],
    'unknown type' => [['type' => 'page', 'label' => 'X'], 'type'],
    'no label' => [['type' => 'group', 'label' => ''], 'label'],
]);

it('keeps sections at the top level and parents to sections and groups', function () {
    $this->actingAs($this->admin);

    $this->postJson('/api/v1/admin/menu-items', ['type' => 'section', 'label' => 'S', 'parent_id' => menuId('Tools')])
        ->assertUnprocessable()->assertJsonValidationErrors('parent_id');

    $this->postJson('/api/v1/admin/menu-items', ['type' => 'link', 'label' => 'X', 'route' => '/x', 'parent_id' => menuId('Employees')])
        ->assertUnprocessable()->assertJsonPath('message', '"Employees" is a link, so it cannot hold other items. Choose a section or a group.');

    // A group with children cannot become a link.
    $this->putJson('/api/v1/admin/menu-items/'.menuId('Settings'), ['type' => 'link', 'label' => 'Settings', 'route' => '/admin/settings', 'parent_id' => menuId('Admin')])
        ->assertUnprocessable();
});

it('edits an item and clears the fields its type does not use', function () {
    $this->actingAs($this->admin)->putJson('/api/v1/admin/menu-items/'.menuId('Reports'), [
        'type' => 'link', 'label' => 'Reports (Excel)', 'icon' => 'analytics', 'route' => '/reports',
        'external_url' => 'https://example.com/reports', 'open_in_new_tab' => true,
        'permission_key' => 'employees.list.export', 'parent_id' => menuId('Tools'), 'is_active' => false,
    ])->assertOk()
        ->assertJsonPath('data.label', 'Reports (Excel)')
        ->assertJsonPath('data.route', null)
        ->assertJsonPath('data.external_url', 'https://example.com/reports')
        ->assertJsonPath('data.is_active', false);

    $this->putJson('/api/v1/admin/menu-items/'.menuId('Tools'), ['type' => 'group', 'label' => 'Tools', 'route' => '/x'])
        ->assertOk()->assertJsonPath('data.route', null);
});

it('moves an item to another parent with the edit form, but never under itself', function () {
    $this->actingAs($this->admin);

    $this->putJson('/api/v1/admin/menu-items/'.menuId('Settings'), ['type' => 'group', 'label' => 'Settings', 'icon' => 'settings', 'parent_id' => menuId('Tools')])
        ->assertOk()->assertJsonPath('data.parent_id', menuId('Tools'))->assertJsonPath('data.sort_order', 50);

    $this->putJson('/api/v1/admin/menu-items/'.menuId('Admin'), ['type' => 'group', 'label' => 'Admin', 'parent_id' => menuId('Admin')])
        ->assertUnprocessable();
});

/* ---------- reorder ---------- */

it('saves a drag and drop in one call', function () {
    $tools = menuId('Tools');
    $settings = menuId('Settings');

    $response = $this->actingAs($this->admin)->putJson('/api/v1/admin/menu-items/reorder', ['items' => [
        ['id' => $settings, 'parent_id' => $tools, 'sort_order' => 0],
        ['id' => menuId('Reports'), 'parent_id' => $tools, 'sort_order' => 10],
        ['id' => menuId('Admin'), 'parent_id' => null, 'sort_order' => 15],
    ]])->assertOk();

    expect(collect($response->json('data'))->pluck('label')->all())->toBe(['Dashboard', 'Admin', 'Employees', 'Projects', 'Organisation', 'Attendance', 'Records', 'PPE', 'Tools'])
        ->and(MenuItem::query()->findOrFail($settings)->parent_id)->toBe($tools)
        ->and(collect($response->json('data.8.children'))->pluck('label')->first())->toBe('Settings');
});

it('rejects a reorder that makes a loop, nests a section or uses a link as parent', function (string $moved, ?string $newParent) {
    MenuItem::query()->create(['type' => 'section', 'label' => 'HEADING', 'sort_order' => 90]);

    $this->actingAs($this->admin)->putJson('/api/v1/admin/menu-items/reorder', ['items' => [
        ['id' => menuId($moved), 'parent_id' => $newParent === null ? null : menuId($newParent), 'sort_order' => 0],
    ]])->assertUnprocessable();

    expect(MenuItem::query()->findOrFail(menuId($moved))->sort_order)->not->toBe(0);
})->with([
    'group under its own child' => ['Admin', 'Settings'],
    'section under a group' => ['HEADING', 'Tools'],
    'under a link' => ['Reports', 'Employees'],
]);

it('rejects ids of another company', function () {
    $other = Company::query()->create(['code' => 'OTHER', 'name' => 'Other Co']);
    $foreign = MenuItem::query()->create(['type' => 'link', 'label' => 'Theirs', 'route' => '/t', 'company_id' => $other->id]);

    $this->actingAs($this->admin);
    $this->putJson('/api/v1/admin/menu-items/reorder', ['items' => [['id' => $foreign->id, 'parent_id' => null, 'sort_order' => 0]]])->assertUnprocessable();
    $this->putJson("/api/v1/admin/menu-items/{$foreign->id}", ['type' => 'link', 'label' => 'Mine', 'route' => '/m'])->assertNotFound();
    $this->deleteJson("/api/v1/admin/menu-items/{$foreign->id}")->assertNotFound();
    expect(collect($this->getJson('/api/v1/admin/menu-items')->json('data'))->pluck('label'))->not->toContain('Theirs');
});

/* ---------- delete / restore ---------- */

it('soft-deletes a branch and restores it together', function () {
    $this->actingAs($this->admin);
    $settings = menuId('Settings');

    $this->deleteJson("/api/v1/admin/menu-items/{$settings}")->assertNoContent();

    expect(MenuItem::query()->where('parent_id', $settings)->count())->toBe(0)
        ->and(MenuItem::onlyTrashed()->count())->toBe(4)
        ->and(MenuItem::onlyTrashed()->findOrFail($settings)->deleted_by)->toBe($this->admin->id);

    $trashed = $this->getJson('/api/v1/admin/menu-items/trashed')->assertOk()->json('data');
    expect(collect($trashed)->pluck('label')->all())->toContain('Settings', 'Menu');

    // A child cannot come back while its parent is deleted.
    $this->postJson('/api/v1/admin/menu-items/'.MenuItem::onlyTrashed()->where('label', 'Menu')->sole()->id.'/restore')->assertUnprocessable();

    $this->postJson("/api/v1/admin/menu-items/{$settings}/restore")->assertOk()->assertJsonPath('data.deleted_at', null);
    expect(MenuItem::onlyTrashed()->count())->toBe(0)
        ->and(MenuItem::query()->where('parent_id', $settings)->count())->toBe(3);
});
