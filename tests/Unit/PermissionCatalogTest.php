<?php

declare(strict_types=1);

use App\Services\Auth\ConfigPermissionCatalog;

/** @param array<string, mixed> $module */
function catalogOf(array $module): ConfigPermissionCatalog
{
    return new ConfigPermissionCatalog(['modules' => ['m' => ['label' => 'M', ...$module]]]);
}

function realCatalog(): ConfigPermissionCatalog
{
    return new ConfigPermissionCatalog(require __DIR__.'/../../config/permissions.php');
}

it('expands a permission with what it includes, transitively and without loops', function () {
    $catalog = catalogOf(['permissions' => [
        'a.view' => ['label' => 'A', 'description' => ''],
        'a.edit' => ['label' => 'A', 'description' => '', 'includes' => ['a.view']],
        'a.admin' => ['label' => 'A', 'description' => '', 'includes' => ['a.edit', 'a.admin']],
    ]]);

    expect($catalog->expand('a.view'))->toBe(['a.view'])
        ->and($catalog->expand('a.edit'))->toBe(['a.edit', 'a.view'])
        ->and($catalog->expand('a.admin'))->toEqualCanonicalizing(['a.admin', 'a.edit', 'a.view'])
        ->and($catalog->expand('unknown'))->toBe(['unknown']);
});

it('makes safety.inductions.edit include safety.inductions.view in the real catalog', function () {
    expect(realCatalog()->expand('safety.inductions.edit'))->toContain('safety.inductions.view')
        ->and(realCatalog()->expand('medical.screenings.view'))->not->toContain('safety.inductions.view');
});

it('builds module.feature.action keys and names', function () {
    $catalog = catalogOf(['features' => ['tags' => ['label' => 'Tags', 'actions' => [
        'view' => ['description' => 'See'],
        'reset-code' => ['description' => 'Reset'],
        'sync' => ['description' => 'Sync', 'label' => 'Sync now'],
    ]]]]);
    $module = $catalog->grouped()[0];

    expect($catalog->keys())->toBe(['m.tags.view', 'm.tags.reset-code', 'm.tags.sync'])
        ->and($module['features'])->toBe([['key' => 'tags', 'label' => 'Tags']])
        ->and(array_column($module['permissions'], 'label'))->toBe(['Tags: View', 'Tags: Reset code', 'Tags: Sync now'])
        ->and(array_column($module['permissions'], 'action_label'))->toBe(['View', 'Reset code', 'Sync now']);
});

it('brings the view of the feature with every action, unless the action stands alone', function () {
    $catalog = catalogOf(['features' => [
        'tags' => ['label' => 'Tags', 'actions' => [
            'view' => ['description' => ''],
            'add' => ['description' => ''],
            'scan' => ['description' => '', 'standalone' => true],
        ]],
        'report' => ['label' => 'Report', 'actions' => ['export' => ['description' => '', 'includes' => ['m.tags.add']]]],
    ]]);

    expect($catalog->expand('m.tags.add'))->toBe(['m.tags.add', 'm.tags.view'])
        ->and($catalog->expand('m.tags.view'))->toBe(['m.tags.view'])
        ->and($catalog->expand('m.tags.scan'))->toBe(['m.tags.scan'])
        ->and($catalog->expand('m.report.export'))->toBe(['m.report.export', 'm.tags.add', 'm.tags.view']);
});

it('takes the company-wide flag from the action, else the feature, else the module', function () {
    $catalog = catalogOf(['company_wide_only' => true, 'features' => [
        'a' => ['label' => 'A', 'actions' => ['view' => ['description' => '', 'company_wide_only' => false], 'add' => ['description' => '']]],
        'b' => ['label' => 'B', 'company_wide_only' => false, 'actions' => ['view' => ['description' => ''], 'import' => ['description' => '', 'company_wide_only' => true]]],
    ]]);

    expect($catalog->requiresCompanyWide('m.a.view'))->toBeFalse()
        ->and($catalog->requiresCompanyWide('m.a.add'))->toBeTrue()
        ->and($catalog->requiresCompanyWide('m.b.view'))->toBeFalse()
        ->and($catalog->requiresCompanyWide('m.b.import'))->toBeTrue()
        ->and($catalog->requiresCompanyWide('unknown'))->toBeFalse();
});

it('names only known permissions in includes and needs, and keeps keys short enough to store', function () {
    $catalog = realCatalog();
    foreach ($catalog->grouped() as $module) {
        foreach ($module['permissions'] as $permission) {
            expect(strlen($permission['key']))->toBeLessThanOrEqual(60); // menu_items.permission_key
            foreach ([...$permission['includes'], ...$permission['needs']] as $other) {
                expect($catalog->has($other))->toBeTrue("{$permission['key']} names {$other}");
            }
        }
    }
});

it('writes every feature key as lower case words', function () {
    foreach (realCatalog()->grouped() as $module) {
        foreach ($module['permissions'] as $permission) {
            if ($permission['feature'] !== null) {
                expect($permission['key'])->toMatch('/^[a-z-]+\.[a-z-]+\.[a-z-]+$/');
            }
        }
    }
});
