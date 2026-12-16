<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Contracts\Auth\PermissionCatalog;
use App\Models\Company;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Creates the starting roles once. Existing roles are never overwritten,
 * because admins may have edited them in the UI.
 */
class RoleSeeder extends Seeder
{
    public function run(PermissionCatalog $catalog): void
    {
        $companyId = Company::query()->where('code', 'PIVOT')->value('id');

        /** @var list<array{name: string, description: string, colour: string, is_system?: bool, permissions: list<string>|'*'}> $roles */
        $roles = require __DIR__.'/data/default_roles.php';

        foreach ($roles as $definition) {
            if (Role::query()->where('name', $definition['name'])->exists()) {
                continue;
            }

            $role = new Role;
            $role->fill([
                'name' => $definition['name'],
                'guard_name' => $catalog->guard(),
                'company_id' => $companyId,
                'description' => $definition['description'],
                'colour' => $definition['colour'],
            ]);
            $role->forceFill(['is_system' => $definition['is_system'] ?? false])->save();

            $role->syncPermissions($definition['permissions'] === '*' ? $catalog->keys() : $definition['permissions']);
        }
    }
}
