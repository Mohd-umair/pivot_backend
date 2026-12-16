<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data needed in EVERY environment. Idempotent: safe to re-run.
 * Demo data is separate (DemoDataSeeder) and refuses to run in production.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            CompanySeeder::class,
            PermissionSeeder::class,
            RoleSeeder::class,
            SettingsSeeder::class,
            LookupSeeder::class,
            AlertRuleSeeder::class,
            MenuSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
