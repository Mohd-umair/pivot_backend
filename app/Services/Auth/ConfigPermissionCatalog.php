<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;

/**
 * Reads the permission catalog from config/permissions.php.
 *
 * A module lists its permissions as features with actions (the key becomes
 * module.feature.action), or, until it is converted, as a flat `permissions`
 * list with full keys. Both end up as the same flat entries here, so nothing
 * outside this class knows which way a module is written.
 *
 * @phpstan-import-type PermissionEntry from PermissionCatalog
 * @phpstan-import-type FeatureEntry from PermissionCatalog
 *
 * @phpstan-type ActionConfig array{description: string, label?: string, standalone?: bool, includes?: list<string>, needs?: list<string>, company_wide_only?: bool}
 * @phpstan-type FeatureConfig array{label: string, needs?: list<string>, company_wide_only?: bool, actions: array<string, ActionConfig>}
 * @phpstan-type PermissionConfig array{label: string, description: string, includes?: list<string>}
 * @phpstan-type ModuleConfig array{label: string, company_wide_only?: bool, permissions?: array<string, PermissionConfig>, features?: array<string, FeatureConfig>}
 * @phpstan-type ModuleEntry array{module: string, label: string, company_wide_only: bool, features: list<FeatureEntry>, permissions: list<PermissionEntry>}
 */
final class ConfigPermissionCatalog implements PermissionCatalog
{
    private const string VIEW = 'view';

    private readonly string $guard;

    /** @var list<ModuleEntry> */
    private readonly array $modules;

    /** @var array<string, PermissionEntry> */
    private readonly array $entries;

    /**
     * @param  array{guard?: string, modules?: array<string, ModuleConfig>}  $config
     */
    public function __construct(array $config)
    {
        $modules = [];
        $entries = [];
        foreach ($config['modules'] ?? [] as $key => $module) {
            $entry = self::module($key, $module);
            $modules[] = $entry;
            foreach ($entry['permissions'] as $permission) {
                $entries[$permission['key']] = $permission;
            }
        }

        $this->guard = $config['guard'] ?? 'web';
        $this->modules = $modules;
        $this->entries = $entries;
    }

    public function guard(): string
    {
        return $this->guard;
    }

    public function has(string $permission): bool
    {
        return isset($this->entries[$permission]);
    }

    public function requiresCompanyWide(string $permission): bool
    {
        return $this->entries[$permission]['company_wide_only'] ?? false;
    }

    public function keys(): array
    {
        return array_keys($this->entries);
    }

    public function expand(string $permission): array
    {
        $out = [];
        $todo = [$permission];
        while ($todo !== []) {
            $next = array_pop($todo);
            if (in_array($next, $out, true)) {
                continue; // already expanded (also stops a cycle)
            }
            $out[] = $next;
            foreach ($this->entries[$next]['includes'] ?? [] as $included) {
                $todo[] = $included;
            }
        }

        return $out;
    }

    public function grouped(): array
    {
        return $this->modules;
    }

    /**
     * @param  ModuleConfig  $module
     * @return ModuleEntry
     */
    private static function module(string $key, array $module): array
    {
        $companyWide = $module['company_wide_only'] ?? false;
        $features = [];
        $permissions = [];

        foreach ($module['permissions'] ?? [] as $permission => $meta) {
            $permissions[] = [
                'key' => $permission,
                'label' => $meta['label'],
                'description' => $meta['description'],
                'feature' => null,
                'action' => null,
                'action_label' => null,
                'includes' => $meta['includes'] ?? [],
                'needs' => [],
                'company_wide_only' => $companyWide,
            ];
        }

        foreach ($module['features'] ?? [] as $featureKey => $feature) {
            $features[] = ['key' => $featureKey, 'label' => $feature['label']];
            foreach ($feature['actions'] as $action => $meta) {
                $permissions[] = self::action($key, $featureKey, $feature, $action, $meta, $companyWide);
            }
        }

        return [
            'module' => $key,
            'label' => $module['label'],
            'company_wide_only' => $companyWide,
            'features' => $features,
            'permissions' => $permissions,
        ];
    }

    /**
     * @param  FeatureConfig  $feature
     * @param  ActionConfig  $meta
     * @return PermissionEntry
     */
    private static function action(string $module, string $featureKey, array $feature, string $action, array $meta, bool $companyWide): array
    {
        $includes = $meta['includes'] ?? [];
        $bringsView = $action !== self::VIEW
            && isset($feature['actions'][self::VIEW])
            && ! ($meta['standalone'] ?? false);
        if ($bringsView) {
            array_unshift($includes, "{$module}.{$featureKey}.".self::VIEW);
        }
        $actionLabel = $meta['label'] ?? ucfirst(str_replace('-', ' ', $action));

        return [
            'key' => "{$module}.{$featureKey}.{$action}",
            'label' => "{$feature['label']}: {$actionLabel}",
            'description' => $meta['description'],
            'feature' => $featureKey,
            'action' => $action,
            'action_label' => $actionLabel,
            'includes' => array_values(array_unique($includes)),
            'needs' => $meta['needs'] ?? $feature['needs'] ?? [],
            'company_wide_only' => $meta['company_wide_only'] ?? $feature['company_wide_only'] ?? $companyWide,
        ];
    }
}
