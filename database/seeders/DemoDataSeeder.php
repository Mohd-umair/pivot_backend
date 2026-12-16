<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Employee;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * FAKE data for local development and demos only.
 *   php artisan db:seed --class=DemoDataSeeder
 * Refuses to run in production. Demo users share the password below and
 * are scoped to one project, to show project-level access working; the head
 * office demo user holds its role on ALL projects (all-projects alert digest).
 */
class DemoDataSeeder extends Seeder
{
    public const string DEMO_PASSWORD = 'Demo-Pass-2026!';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoDataSeeder must never run in production.');
        }

        $company = Company::query()->where('code', 'PIVOT')->firstOrFail();

        $projects = collect(['P172C' => 'Saadiyat Villas', 'P180A' => 'Yas Logistics Hub', 'P191' => 'Al Reem Tower', 'P203B' => 'Mussafah Plant'])
            ->map(fn (string $name, string $code) => Project::withTrashed()->firstOrCreate(
                ['code' => $code],
                ['company_id' => $company->id, 'name' => $name, 'location_city' => 'Abu Dhabi'],
            ));

        if (Employee::query()->count() === 0) {
            foreach ($projects as $project) {
                Employee::factory()->count(random_int(40, 120))->onProject($project)->create();
            }
        }

        $first = $projects->first();
        // login => [role, company-wide?]
        $demoUsers = [
            'hse.admin' => ['HSE Admin', false],
            'hse.manager' => ['HSE Manager', false],
            'hr' => ['HR', false],
            'nurse' => ['Nurse', false],
            'viewer' => ['Viewer', false],
            'ho.manager' => ['HO Database Manager', true],
        ];
        foreach ($demoUsers as $login => [$roleName, $companyWide]) {
            $role = Role::query()->where('name', $roleName)->first();
            if ($role === null || $first === null) {
                continue;
            }

            $user = User::withTrashed()->firstOrCreate(
                ['email' => "{$login}@demo.local"],
                ['company_id' => $company->id, 'name' => "Demo {$roleName}", 'password' => self::DEMO_PASSWORD],
            );

            UserRoleAssignment::withTrashed()->firstOrCreate([
                'user_id' => $user->id,
                'role_id' => $role->id,
                'project_id' => $companyWide ? null : $first->id,
            ]);
        }

        $this->command?->info('Demo data ready. Demo users: hse.admin|hse.manager|hr|nurse|viewer@demo.local / '.self::DEMO_PASSWORD." (project {$first?->code} only), ho.manager@demo.local (all projects)");
    }
}
