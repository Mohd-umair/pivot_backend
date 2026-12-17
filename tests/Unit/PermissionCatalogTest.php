<?php

declare(strict_types=1);

use App\Services\Auth\ConfigPermissionCatalog;

it('expands a permission with what it includes, transitively and without loops', function () {
    $catalog = new ConfigPermissionCatalog(['modules' => ['m' => ['label' => 'M', 'permissions' => [
        'a.view' => ['label' => 'A', 'description' => ''],
        'a.edit' => ['label' => 'A', 'description' => '', 'includes' => ['a.view']],
        'a.admin' => ['label' => 'A', 'description' => '', 'includes' => ['a.edit', 'a.admin']],
    ]]]]);

    expect($catalog->expand('a.view'))->toBe(['a.view'])
        ->and($catalog->expand('a.edit'))->toBe(['a.edit', 'a.view'])
        ->and($catalog->expand('a.admin'))->toEqualCanonicalizing(['a.admin', 'a.edit', 'a.view'])
        ->and($catalog->expand('unknown'))->toBe(['unknown']);
});

it('makes hse.edit include hse.view in the real catalog', function () {
    $catalog = new ConfigPermissionCatalog(require __DIR__.'/../../config/permissions.php');

    expect($catalog->expand('hse.edit'))->toContain('hse.view')
        ->and($catalog->expand('medical.view'))->not->toContain('hse.view');
});
