<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\MenuItem;
use App\Models\Project;
use App\Services\Help\HelpCatalog;
use Database\Seeders\MenuSeeder;

/** @return list<string> action texts of one page in a /me/help/{page} response */
function helpTexts(array $data): array
{
    return array_column($data['page']['actions'], 'text');
}

/** @return list<string> every action text of one page in config/help.php */
function configTexts(string $page): array
{
    /** @var array<string, array{actions: list<array{text: string}>}> $pages */
    $pages = config('help.pages');

    return array_column($pages[$page]['actions'], 'text');
}

it('names only permissions that exist in the catalog', function () {
    $catalog = app(PermissionCatalog::class);
    $unknown = array_values(array_filter(
        app(HelpCatalog::class)->permissionsUsed(),
        fn (string $p): bool => ! $catalog->has($p),
    ));

    expect($unknown)->toBe([]);
});

it('gives every page a title, an intro and at least one action with text', function () {
    foreach (config('help.pages') as $key => $page) {
        expect($page['title'] ?? '')->not->toBe('', "{$key}: title")
            ->and($page['intro'] ?? '')->not->toBe('', "{$key}: intro")
            ->and($page['actions'] ?? [])->not->toBe([], "{$key}: actions");
        foreach ($page['actions'] as $action) {
            expect($action['text'] ?? '')->not->toBe('', "{$key}: action text");
        }
    }
});

it('explains every action step by step', function () {
    foreach (config('help.pages') as $key => $page) {
        foreach ($page['actions'] as $action) {
            $steps = $action['steps'] ?? [];
            expect($steps)->toBeArray()->not->toBe([], "{$key}: \"{$action['text']}\" has no steps");
            foreach ($steps as $step) {
                expect($step)->toBeString()->not->toBe('', "{$key}: empty step");
            }
            if (array_key_exists('result', $action)) {
                expect($action['result'])->toBeString()->not->toBe('', "{$key}: empty result");
            }
        }
    }
});

it('returns the steps and the result of each action', function () {
    $data = $this->actingAs(userWith(EMPLOYEES_VIEW))->getJson('/api/v1/me/help/employees')->assertOk()->json('data');
    $find = $data['page']['actions'][0];

    expect($find['steps'])->toBe(config('help.pages.employees.actions.0.steps'))
        ->and($find['result'])->toBe(config('help.pages.employees.actions.0.result'))
        ->and(collect($data['page']['actions'])->firstWhere('text', 'Show or hide columns.')['result'])->toBeNull();
});

it('covers every permission in the catalog somewhere', function () {
    $used = app(HelpCatalog::class)->permissionsUsed();
    $missing = array_values(array_diff(app(PermissionCatalog::class)->keys(), $used));

    expect($missing)->toBe([]);
});

it('needs a signed-in user', function () {
    $this->getJson('/api/v1/me/help')->assertUnauthorized();
    $this->getJson('/api/v1/me/help/employees')->assertUnauthorized();
});

it('answers 404 for an unknown page', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW))->getJson('/api/v1/me/help/nope')->assertNotFound();
});

it('shows only the actions the user can do on the page', function () {
    $user = userWith(EMPLOYEES_VIEW);

    $data = $this->actingAs($user)->getJson('/api/v1/me/help/employees')->assertOk()->json('data');

    expect(helpTexts($data))->toBe([
        'Find an employee.',
        'Filter the list.',
        'Open an employee\'s profile.',
        'Save your favourite filters as a view.',
        'Show or hide columns.',
    ]);
});

it('merges two roles without duplicates and names every role that grants a line', function () {
    $user = activeUser();
    assignRole($user, makeRole([...EMPLOYEES_VIEW, ...EMPLOYEES_EDIT], 'Clerk'));
    assignRole($user, makeRole([...EMPLOYEES_VIEW, 'employees.list.export', 'safety.compliance.export'], 'Reporter'));

    $data = $this->actingAs($user)->getJson('/api/v1/me/help/employees')->assertOk()->json('data');
    $actions = collect($data['page']['actions'])->keyBy('text');

    expect(helpTexts($data))->toBe(array_values(array_unique(helpTexts($data))))
        ->and($actions['Open an employee\'s profile.']['roles'])->toHaveCount(2)
        ->and(array_column($actions['Add a new employee.']['roles'], 'name'))->toBe(['Clerk'])
        ->and(array_column($actions['Download the list as Excel.']['roles'], 'name'))->toBe(['Reporter'])
        ->and(array_column($data['roles'], 'name'))->toBe(['Clerk', 'Reporter'])
        ->and($actions->has('Import the HR Excel file.'))->toBeFalse();
});

it('works for a role created at runtime with any name', function () {
    $user = activeUser();
    assignRole($user, makeRole([...EMPLOYEES_VIEW, 'qr.tags.view', 'qr.tags.add', 'qr.tags.delete', 'qr.tags.print'], 'Brand New Site Role'));

    $data = $this->actingAs($user)->getJson('/api/v1/me/help/qr')->assertOk()->json('data');

    expect(helpTexts($data))->toBe(configTexts('qr'))
        ->and($data['page']['actions'][0]['roles'][0]['name'])->toBe('Brand New Site Role')
        ->and($data['roles'][0]['all_projects'])->toBeTrue();
});

it('narrows page help to the selected project', function () {
    $a = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'AAA']);
    $b = Project::factory()->create(['company_id' => pivotCompany()->id, 'code' => 'BBB']);
    $user = activeUser();
    $viewer = makeRole(EMPLOYEES_VIEW, 'Viewer');
    assignRole($user, $viewer, $a);
    assignRole($user, $viewer, $b);
    assignRole($user, makeRole(EMPLOYEES_EDIT, 'Editor'), $a);

    $onA = $this->actingAs($user)->getJson("/api/v1/me/help/employees?project={$a->public_id}")->json('data');
    $onB = $this->actingAs($user)->getJson("/api/v1/me/help/employees?project={$b->public_id}")->json('data');
    $all = $this->actingAs($user)->getJson('/api/v1/me/help/employees')->json('data');

    expect(helpTexts($onA))->toContain('Add a new employee.')
        ->and(helpTexts($onB))->not->toContain('Add a new employee.')
        ->and(array_column($onB['roles'], 'name'))->toBe(['Viewer']);

    $add = collect($all['page']['actions'])->firstWhere('text', 'Add a new employee.');
    expect($add['all_projects'])->toBeFalse()
        ->and(array_column($add['projects'], 'code'))->toBe(['AAA']);
});

it('rejects an unknown project', function () {
    $this->actingAs(userWith(EMPLOYEES_VIEW))
        ->getJson('/api/v1/me/help/employees?project=nope')
        ->assertUnprocessable();
});

it('counts admin and import rights only when granted on all projects', function () {
    $project = Project::factory()->create(['company_id' => pivotCompany()->id]);
    $user = userWith([...EMPLOYEES_VIEW, ...ADMIN_USERS, 'employees.list.import'], $project);

    $data = $this->actingAs($user)->getJson('/api/v1/me/help')->assertOk()->json('data');
    $keys = array_column($data['pages'], 'key');

    expect($keys)->not->toContain('admin.users')
        ->and($keys)->not->toContain('import')
        ->and(helpTexts(['page' => collect($data['pages'])->firstWhere('key', 'employees')]))
        ->not->toContain('Import the HR Excel file.');
});

it('lists in the global help only pages the user can do something on, in config order', function () {
    $user = userWith([...EMPLOYEES_VIEW, ...MEDICAL_VIEW]);

    $data = $this->actingAs($user)->getJson('/api/v1/me/help')->assertOk()->json('data');

    expect(array_column($data['pages'], 'key'))->toBe(['dashboard', 'employees', 'employees.profile', 'medical', 'account']);
});

it('gives a super admin every page and every action', function () {
    $data = $this->actingAs(superAdmin())->getJson('/api/v1/me/help')->assertOk()->json('data');

    expect(array_column($data['pages'], 'key'))->toBe(array_keys(config('help.pages')));
    foreach ($data['pages'] as $page) {
        expect(array_column($page['actions'], 'text'))->toBe(configTexts($page['key']));
    }
});

it('leaves a page out of the global help while its menu link is hidden', function () {
    $this->seed(MenuSeeder::class);
    $user = userWith([...TRANSFER_REQUESTS]);
    $keys = fn (): array => array_column($this->actingAs($user)->getJson('/api/v1/me/help')->json('data.pages'), 'key');

    expect($keys())->not->toContain('attendance.transfers');

    MenuItem::query()->where('route', '/attendance/transfers')->sole()->update(['is_active' => true]);
    expect($keys())->toContain('attendance.transfers');
});

it('marks actions every signed-in user can do', function () {
    $data = $this->actingAs(activeUser())->getJson('/api/v1/me/help/account')->assertOk()->json('data');

    expect($data['page']['actions'][0])->toMatchArray(['everyone' => true, 'all_projects' => true, 'roles' => []]);
});
