<?php

declare(strict_types=1);

namespace App\Services\Auth;

use App\Contracts\Auth\PermissionCatalog;

/**
 * Reads the permission catalog from config/permissions.php.
 *
 * @phpstan-type ModuleConfig array{label: string, company_wide_only?: bool, permissions: array<string, array{label: string, description: string, includes?: list<string>}>}
 */
final class ConfigPermissionCatalog implements PermissionCatalog
{
    /**
     * @param  array{guard?: string, modules?: array<string, ModuleConfig>}  $config
     */
    public function __construct(private readonly array $config) {}

    public function guard(): string
    {
        return $this->config['guard'] ?? 'web';
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->keys(), true);
    }

    public function requiresCompanyWide(string $permission): bool
    {
        foreach ($this->config['modules'] ?? [] as $module) {
            if (array_key_exists($permission, $module['permissions'])) {
                return $module['company_wide_only'] ?? false;
            }
        }

        return false;
    }

    public function keys(): array
    {
        $keys = [];
        foreach ($this->config['modules'] ?? [] as $module) {
            foreach (array_keys($module['permissions']) as $key) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    public function expand(string $permission): array
    {
        $includes = [];
        foreach ($this->config['modules'] ?? [] as $module) {
            foreach ($module['permissions'] as $key => $meta) {
                $includes[$key] = $meta['includes'] ?? [];
            }
        }

        $out = [];
        $todo = [$permission];
        while ($todo !== []) {
            $next = array_pop($todo);
            if (in_array($next, $out, true)) {
                continue; // already expanded (also stops a cycle)
            }
            $out[] = $next;
            foreach ($includes[$next] ?? [] as $included) {
                $todo[] = $included;
            }
        }

        return $out;
    }

    public function grouped(): array
    {
        $groups = [];
        foreach ($this->config['modules'] ?? [] as $moduleKey => $module) {
            $permissions = [];
            foreach ($module['permissions'] as $key => $meta) {
                $permissions[] = ['key' => $key, 'label' => $meta['label'], 'description' => $meta['description']];
            }
            $groups[] = [
                'module' => $moduleKey,
                'label' => $module['label'],
                'company_wide_only' => $module['company_wide_only'] ?? false,
                'permissions' => $permissions,
            ];
        }

        return $groups;
    }
}
