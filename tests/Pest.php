<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\Company;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => $this->seed(PermissionSeeder::class))
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/*
| Helpers
*/

/** Headers that make Sanctum treat a test request as coming from the SPA (session + cookies). */
function spaHeaders(): array
{
    return ['Origin' => 'http://localhost:4200', 'Referer' => 'http://localhost:4200/'];
}

/** @param list<string> $permissions */
function makeRole(array $permissions, string $name = 'Test Role', bool $system = false): Role
{
    $role = new Role;
    $role->fill(['name' => $name, 'guard_name' => 'web']);
    $role->forceFill(['is_system' => $system])->save();
    $role->syncPermissions($permissions);

    return $role;
}

function assignRole(User $user, Role $role, ?Project $project = null, ?string $from = null, ?string $to = null): UserRoleAssignment
{
    return UserRoleAssignment::query()->create([
        'user_id' => $user->id,
        'role_id' => $role->id,
        'project_id' => $project?->id,
        'valid_from' => $from,
        'valid_to' => $to,
    ]);
}

function pivotCompany(): Company
{
    return Company::query()->firstOrCreate(['code' => 'PIVOT'], ['name' => 'Pivot']);
}

/** A user who already changed their initial password. */
function activeUser(array $attributes = []): User
{
    return User::factory()->create(['company_id' => pivotCompany()->id, ...$attributes])->fresh();
}

/** A company-wide holder of the system role (every catalog permission). */
function superAdmin(array $attributes = []): User
{
    $role = Role::query()->where('is_system', true)->first()
        ?? makeRole(app(PermissionCatalog::class)->keys(), 'Super Admin', system: true);
    $user = activeUser($attributes);
    assignRole($user, $role);

    return $user;
}

/** A user holding $permissions on one project (or company-wide when $project is null). */
function userWith(array $permissions, ?Project $project = null): User
{
    $user = activeUser();
    assignRole($user, makeRole($permissions, 'Role '.uniqid()), $project);

    return $user;
}

/** Public id of a seeded PPE reason (the migration seeds them). */
function ppeReasonId(string $name = 'First issue'): string
{
    return (string) PpeReason::query()->where('name', $name)->value('public_id');
}
