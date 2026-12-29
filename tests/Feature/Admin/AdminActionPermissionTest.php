<?php

declare(strict_types=1);

use App\Contracts\Auth\PermissionCatalog;
use App\Models\AlertRule;
use App\Models\ErpSyncRun;
use App\Models\MenuItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\UserRoleAssignment;
use Database\Seeders\MenuSeeder;

/*
| One permission per action on the admin API: with only that permission the
| action is not refused; with every other permission of the catalog it is.
| Only 403 counts as refused.
*/

beforeEach(function () {
    $company = pivotCompany()->id;
    $this->seed(MenuSeeder::class);
    superAdmin();
    $user = userWith(['qr.tags.scan']);
    $deleted = makeRole(['qr.tags.scan'], 'Gone');
    $deleted->delete();
    $this->ids = [
        '{user}' => $user->public_id,
        '{assignment}' => UserRoleAssignment::query()->where('user_id', $user->id)->first()->getRouteKey(),
        '{role}' => makeRole(['qr.tags.scan'], 'Free')->public_id,
        '{deleted}' => Role::onlyTrashed()->value('public_id'),
        '{project}' => Project::factory()->create(['company_id' => $company])->public_id,
        '{rule}' => AlertRule::query()->create(['company_id' => $company, 'event' => 'ppe_expiry', 'recipient_role_ids' => [1]])->public_id,
        '{menu}' => (string) MenuItem::query()->where('route', '/admin/audit')->value('id'),
        '{run}' => ErpSyncRun::query()->create(['company_id' => $company, 'status' => 'completed', 'trigger' => 'manual', 'dry_run' => false])->public_id,
    ];
});

it('needs exactly its own permission', function (string $permission, string $method, string $url) {
    $url = '/api/v1/admin/'.strtr($url, $this->ids);
    $catalog = app(PermissionCatalog::class);
    $others = array_values(array_filter($catalog->keys(), fn (string $key): bool => ! in_array($permission, $catalog->expand($key), true)));
    $this->actingAs(userWith($others))->json($method, $url)->assertForbidden();
    // A grant on one project does not open an admin page.
    $this->actingAs(userWith([$permission], Project::query()->first()))->json($method, $url)->assertForbidden();

    $status = $this->actingAs(userWith([$permission]))->json($method, $url)->baseResponse->getStatusCode();
    expect($status)->toBeIn($method === 'GET' ? [200] : [200, 201, 202, 204, 422, 503]);
})->with([
    ['admin.users.view', 'GET', 'users'],
    ['admin.users.view', 'GET', 'users/{user}'],
    ['admin.users.view', 'GET', 'access-options'],
    ['admin.users.add', 'POST', 'users'],
    ['admin.users.edit', 'PATCH', 'users/{user}'],
    ['admin.users.status', 'POST', 'users/{user}/status'],
    ['admin.users.reset-password', 'POST', 'users/{user}/password-reset'],
    ['admin.users.unlock', 'POST', 'users/{user}/unlock'],
    ['admin.users.assign', 'POST', 'users/{user}/assignments'],
    ['admin.users.assign', 'PATCH', 'users/{user}/assignments/{assignment}'],
    ['admin.users.assign', 'DELETE', 'users/{user}/assignments/{assignment}'],
    ['admin.roles.view', 'GET', 'permissions'],
    ['admin.roles.view', 'GET', 'roles'],
    ['admin.roles.view', 'GET', 'roles/{role}'],
    ['admin.roles.add', 'POST', 'roles'],
    ['admin.roles.add', 'POST', 'roles/{role}/clone'],
    ['admin.roles.edit', 'PATCH', 'roles/{role}'],
    ['admin.roles.delete', 'DELETE', 'roles/{role}'],
    ['admin.projects.view', 'GET', 'projects'],
    ['admin.projects.add', 'POST', 'projects'],
    ['admin.projects.edit', 'PATCH', 'projects/{project}'],
    ['admin.settings.view', 'GET', 'settings'],
    ['admin.settings.edit', 'PUT', 'settings'],
    ['admin.alert-rules.view', 'GET', 'alert-rules'],
    ['admin.alert-rules.view', 'GET', 'alert-rules/preview'],
    ['admin.alert-rules.add', 'POST', 'alert-rules'],
    ['admin.alert-rules.edit', 'PATCH', 'alert-rules/{rule}'],
    ['admin.alert-rules.delete', 'DELETE', 'alert-rules/{rule}'],
    ['admin.menu.view', 'GET', 'menu-items'],
    ['admin.menu.view', 'GET', 'menu-items/options'],
    ['admin.menu.view', 'GET', 'menu-items/trashed'],
    ['admin.menu.add', 'POST', 'menu-items'],
    ['admin.menu.add', 'POST', 'menu-items/{menu}/restore'],
    ['admin.menu.edit', 'PUT', 'menu-items/{menu}'],
    ['admin.menu.edit', 'PUT', 'menu-items/reorder'],
    ['admin.menu.delete', 'DELETE', 'menu-items/{menu}'],
    ['admin.audit.view', 'GET', 'audit-logs/options'],
    ['admin.audit.view', 'GET', 'audit-logs/activity'],
    ['admin.audit.view', 'GET', 'audit-logs/access'],
    ['admin.erp.view', 'GET', 'erp-sync/runs'],
    ['admin.erp.view', 'GET', 'erp-sync/runs/{run}'],
    ['admin.erp.view', 'GET', 'erp-sync/runs/{run}/errors'],
    ['admin.erp.export', 'GET', 'erp-sync/runs/{run}/errors.xlsx'],
    ['admin.erp.sync', 'POST', 'erp-sync/runs'],
]);

it('restores a deleted role only with "add"', function () {
    $url = "/api/v1/admin/roles/{$this->ids['{deleted}']}/restore";
    $this->actingAs(userWith(['admin.roles.edit', 'admin.roles.delete']))->postJson($url)->assertForbidden();
    $this->actingAs(userWith(['admin.roles.add', 'qr.tags.scan']))->postJson($url)->assertOk();
});
