<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route as Router;

/*
| A permission that no code checks is a tick that does nothing, and a check on
| a name that is not in the catalog lets nobody in. Both fail here.
*/

/** @return list<string> permission keys named by `can:` on any route */
function routePermissions(): array
{
    return collect(Router::getRoutes()->getRoutes())
        ->flatMap(fn (Route $route): array => $route->gatherMiddleware())
        ->filter(fn (mixed $m): bool => is_string($m) && str_starts_with($m, 'can:'))
        ->map(fn (string $m): string => explode(',', substr($m, 4))[0])
        ->filter(fn (string $ability): bool => str_contains($ability, '.'))
        ->unique()->values()->all();
}

/** All PHP under app/, as one text. */
function appSource(): string
{
    return collect(File::allFiles(app_path()))->map(fn (SplFileInfo $f): string => (string) file_get_contents($f->getPathname()))->implode("\n");
}

it('guards routes only with permissions of the catalog', function () {
    expect(routePermissions())->not->toBe([])
        ->and(array_values(array_diff(routePermissions(), app(PermissionCatalog::class)->keys())))->toBe([]);
});

it('checks only permissions of the catalog in code', function () {
    preg_match_all(
        '/(?:holds\(\$\w+, |hasCompanyWide\(|projectIdsWith(?:Any)?\(|->has\(|->can\(|canAny\(\[|const string \w+ = )\'([a-z_-]+(?:\.[a-z_-]+){1,2})\'/',
        appSource(),
        $found,
    );
    $modules = array_unique(array_map(fn (string $key): string => explode('.', $key)[0], app(PermissionCatalog::class)->keys()));
    $named = array_filter(array_unique($found[1]), fn (string $key): bool => in_array(explode('.', $key)[0], $modules, true));

    expect($named)->not->toBe([])
        ->and(array_values(array_diff($named, app(PermissionCatalog::class)->keys())))->toBe([]);
});

it('uses every permission of the catalog on a route or in code', function () {
    $source = appSource();
    $routes = routePermissions();
    $unused = array_values(array_filter(
        app(PermissionCatalog::class)->keys(),
        fn (string $key): bool => ! in_array($key, $routes, true) && ! str_contains($source, "'{$key}'"),
    ));

    expect($unused)->toBe([]);
});

it('gives the role editor the features, actions, what they bring and what they need', function () {
    $modules = $this->actingAs(superAdmin())->getJson('/api/v1/admin/permissions')->assertOk()->json('data');
    $qr = collect($modules)->firstWhere('module', 'qr');
    $add = collect($qr['permissions'])->firstWhere('key', 'qr.tags.add');
    $scan = collect($qr['permissions'])->firstWhere('key', 'qr.tags.scan');

    expect($qr['features'])->toBe([['key' => 'tags', 'label' => 'Helmet tags', 'description' => 'QR stickers on helmets and the emergency card behind them']])
        ->and($add)->toMatchArray(['label' => 'Helmet tags: Add', 'feature' => 'tags', 'action' => 'add', 'action_label' => 'Add',
            'includes' => ['qr.tags.view'], 'needs' => ['employees.list.view'], 'company_wide_only' => false])
        ->and($scan)->toMatchArray(['includes' => [], 'needs' => []]);
});

it('writes the permission list for the frontend', function () {
    $file = tempnam(sys_get_temp_dir(), 'perm');
    Artisan::call('permissions:typescript', ['file' => $file]);
    $text = (string) file_get_contents($file);
    unlink($file);

    expect($text)->toStartWith('// Made by')
        ->and(substr_count($text, "\n  | '"))->toBe(count(app(PermissionCatalog::class)->keys()))
        ->and($text)->toContain("  | 'qr.tags.print'\n")->toEndWith(";\n");
});
