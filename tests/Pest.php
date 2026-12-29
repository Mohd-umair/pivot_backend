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

/*
| Groups of permissions for tests that are about something else than the
| permission itself. A test of one permission names that key.
*/
const EMPLOYEES_VIEW = [
    'dashboard.overview.view',
    'employees.list.view',
    'employees.documents.view',
    'employees.contacts.view',
    'employees.transfers.view',
];
const EMPLOYEES_EDIT = [
    'employees.list.add', 'employees.list.edit', 'employees.list.delete',
    'employees.documents.add', 'employees.documents.edit', 'employees.documents.delete',
    'employees.contacts.add', 'employees.contacts.edit', 'employees.contacts.delete',
    'employees.transfers.add',
];
const SAFETY_VIEW = [
    'safety.inductions.view',
    'safety.certificates.view',
    'safety.violations.view',
    'safety.incidents.view',
    'safety.worker-ppe.view',
];
const SAFETY_EDIT = [
    'safety.worker-ppe.view',
    'safety.inductions.add', 'safety.inductions.edit', 'safety.inductions.delete',
    'safety.certificates.add', 'safety.certificates.edit', 'safety.certificates.delete',
    'safety.violations.add', 'safety.violations.edit', 'safety.violations.delete',
    'safety.incidents.add', 'safety.incidents.edit', 'safety.incidents.delete',
];
const MEDICAL_VIEW = [
    'medical.screenings.view',
    'medical.diseases.view',
    'medical.register.view',
    'medical.summary.view',
];
const MEDICAL_EDIT = [
    'medical.screenings.add', 'medical.screenings.edit', 'medical.screenings.delete',
    'medical.diseases.add', 'medical.diseases.edit', 'medical.diseases.delete',
    'medical.register.edit',
];

const PPE_VIEW = [
    'ppe.given.view', 'ppe.given.export',
    'ppe.reports.view', 'ppe.reports.export',
    'ppe.subcontractors.view',
    'ppe.stock.view',
];
const PPE_GIVE = [
    ...PPE_VIEW,
    'ppe.given.add', 'ppe.given.edit', 'ppe.given.delete', 'ppe.given.import',
    'ppe.subcontractors.add', 'ppe.subcontractors.edit', 'ppe.subcontractors.delete',
];
const PPE_STORE = [
    ...PPE_VIEW,
    'ppe.stock.add', 'ppe.stock.edit', 'ppe.stock.delete',
];
const PPE_SETUP = [
    'ppe.items.view', 'ppe.items.add', 'ppe.items.edit', 'ppe.items.delete', 'ppe.items.import',
    'ppe.reasons.view', 'ppe.reasons.add', 'ppe.reasons.edit', 'ppe.reasons.delete',
    'ppe.kits.view', 'ppe.kits.add', 'ppe.kits.edit', 'ppe.kits.delete',
];

const MANPOWER_VIEW = [
    'attendance.daily.view',
    'manpower.report.view', 'manpower.report.export',
    'manpower.absent.view',
    'manpower.timesheets.view',
    'manpower.month.view', 'manpower.month.export',
];
const MANPOWER_SETUP = [
    ...MANPOWER_VIEW,
    'manpower.zones.view', 'manpower.zones.add', 'manpower.zones.edit', 'manpower.zones.delete',
    'manpower.supplier-workers.view', 'manpower.supplier-workers.add', 'manpower.supplier-workers.edit', 'manpower.supplier-workers.delete',
    'manpower.supplier-workers.import',
];
const MANPOWER_APPROVE = ['manpower.approvals.view', 'manpower.approvals.approve'];
const MANPOWER_CORRECT = [
    ...MANPOWER_VIEW,
    'manpower.issues.view', 'manpower.issues.add', 'manpower.issues.delete',
    'manpower.timesheets.import', 'manpower.timesheets.settle',
];
const MANPOWER_ABSENT = [...MANPOWER_VIEW, 'manpower.absent.confirm'];
const MANPOWER_MONTH = [...MANPOWER_VIEW, 'manpower.month.confirm', 'manpower.month.reopen'];
const MANPOWER_TEAM = ['manpower.team.view', 'manpower.team.edit', 'manpower.team.send'];
const OTHER_SITE = ['attendance.other-site.view', 'attendance.other-site.export'];
const PUNCH_DEVICES = [...OTHER_SITE, 'attendance.devices.view', 'attendance.devices.edit', 'attendance.devices.sync'];
const TRANSFER_REQUESTS = ['attendance.transfer-requests.view', 'attendance.transfer-requests.approve'];

const ORG_CHART = [
    'employees.list.view',
    'org-chart.chart.view', 'org-chart.chart.edit', 'org-chart.chart.import',
    'org-chart.towers.view', 'org-chart.towers.add', 'org-chart.towers.edit', 'org-chart.towers.delete',
];

const ADMIN_USERS = [
    'admin.users.view', 'admin.users.add', 'admin.users.edit',
    'admin.users.status', 'admin.users.reset-password', 'admin.users.unlock', 'admin.users.assign',
];
const ADMIN_ROLES = ['admin.roles.view', 'admin.roles.add', 'admin.roles.edit', 'admin.roles.delete'];
const ADMIN_SETTINGS = [
    'admin.projects.view', 'admin.projects.add', 'admin.projects.edit',
    'admin.settings.view', 'admin.settings.edit',
    'admin.alert-rules.view', 'admin.alert-rules.add', 'admin.alert-rules.edit', 'admin.alert-rules.delete',
];
const ADMIN_MENU = ['admin.menu.view', 'admin.menu.add', 'admin.menu.edit', 'admin.menu.delete'];
const ADMIN_ERP = ['admin.erp.view', 'admin.erp.export', 'admin.erp.sync'];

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
