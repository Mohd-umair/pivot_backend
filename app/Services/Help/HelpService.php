<?php

declare(strict_types=1);

namespace App\Services\Help;

use App\Contracts\Auth\PermissionCatalog;
use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Menu\MenuService;
use App\Support\Auth\EffectivePermissions;

/**
 * Builds the in-app help for one user from config/help.php.
 *
 * - Which actions show: the user's effective permissions (the same
 *   PermissionResolver as routes and policies), so help never promises
 *   more than the API allows. Actions the user cannot do are left out.
 * - Which roles grant each action: the user's current role assignments.
 *   With several roles the actions are merged (each shown once) and every
 *   role that grants it is listed. Roles are read from the database, never
 *   named in code, so a new role gets correct help as soon as it is assigned.
 * - Project scoping: with a project, only what the user may do on that
 *   project (company-wide grants count everywhere; admin permissions only
 *   count company-wide, as in the resolver).
 *
 * @phpstan-import-type HelpAction from HelpCatalog
 * @phpstan-import-type HelpPage from HelpCatalog
 *
 * @phpstan-type ProjectRef array{id: string, code: string, name: string}
 * @phpstan-type Grant array{role_id: string, name: string, description: string|null, colour: string, project_id: int|null, project: ProjectRef|null, permissions: list<string>}
 * @phpstan-type RoleOut array{id: string, name: string, description: string|null, colour: string, all_projects: bool, projects: list<ProjectRef>}
 */
final readonly class HelpService
{
    public function __construct(
        private HelpCatalog $help,
        private PermissionCatalog $catalog,
        private PermissionResolver $resolver,
        private MenuService $menu,
    ) {}

    /**
     * Global help: every page with at least one action the user can do,
     * except pages hidden from the sidebar (the help would send people to a missing link).
     *
     * @return array{roles: list<RoleOut>, pages: list<array<string, mixed>>}
     */
    public function everything(User $user): array
    {
        $effective = $this->resolver->for($user);
        $grants = $this->grants($user);

        $pages = [];
        $hidden = $this->menu->hiddenRoutes($user);
        foreach ($this->help->pages() as $page) {
            if (in_array($page['route'], $hidden, true)) {
                continue;
            }
            $built = $this->buildPage($page, $effective, $grants, null);
            if ($built['actions'] !== []) {
                $pages[] = $built;
            }
        }

        return ['roles' => $this->roles($grants, null), 'pages' => $pages];
    }

    /**
     * Help for one page, optionally on one project. Null when the key is unknown.
     *
     * @return array{roles: list<RoleOut>, page: array<string, mixed>}|null
     */
    public function forPage(User $user, string $key, ?Project $project = null): ?array
    {
        $page = $this->help->page($key);
        if ($page === null) {
            return null;
        }

        $grants = $this->grants($user);
        $projectId = $project?->id;

        return [
            'roles' => $this->roles($grants, $projectId),
            'page' => $this->buildPage($page, $this->resolver->for($user), $grants, $projectId),
        ];
    }

    /**
     * @param  HelpPage  $page
     * @param  list<Grant>  $grants
     * @return array{key: string, title: string, route: string|null, intro: string, actions: list<array<string, mixed>>}
     */
    private function buildPage(array $page, EffectivePermissions $effective, array $grants, ?int $projectId): array
    {
        $actions = [];
        foreach ($page['actions'] as $action) {
            if (! $this->allows($action, $effective, $projectId)) {
                continue;
            }

            $roles = $this->collapse($this->grantsFor($action, $grants, $projectId));
            $everyone = $action['permissions'] === [];
            $allProjects = $everyone || in_array(true, array_column($roles, 'all_projects'), true);

            $actions[] = [
                'text' => $action['text'],
                'steps' => $action['steps'],
                'result' => $action['result'],
                'roles' => array_map(static fn (array $r): array => [
                    'id' => $r['id'],
                    'name' => $r['name'],
                    'colour' => $r['colour'],
                ], $roles),
                'everyone' => $everyone,
                'all_projects' => $allProjects,
                'projects' => $allProjects ? [] : self::uniqueProjects(array_merge(...array_column($roles, 'projects'))),
            ];
        }

        return [
            'key' => $page['key'],
            'title' => $page['title'],
            'route' => $page['route'],
            'intro' => $page['intro'],
            'actions' => $actions,
        ];
    }

    /** @param HelpAction $action */
    private function allows(array $action, EffectivePermissions $effective, ?int $projectId): bool
    {
        if ($action['permissions'] === []) {
            return true;
        }

        foreach ($action['permissions'] as $permission) {
            $granted = $this->companyWideOnly($action, $permission)
                ? $effective->hasCompanyWide($permission)
                : $effective->has($permission, $projectId);

            if ($granted) {
                return true;
            }
        }

        return false;
    }

    /**
     * The grants (role on all projects / on one project) that give this action.
     *
     * @param  HelpAction  $action
     * @param  list<Grant>  $grants
     * @return list<Grant>
     */
    private function grantsFor(array $action, array $grants, ?int $projectId): array
    {
        return array_values(array_filter($grants, function (array $grant) use ($action, $projectId): bool {
            foreach (array_intersect($action['permissions'], $grant['permissions']) as $permission) {
                if ($this->companyWideOnly($action, $permission)) {
                    if ($grant['project_id'] === null) {
                        return true;
                    }

                    continue;
                }

                if ($projectId === null || $grant['project_id'] === null || $grant['project_id'] === $projectId) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** @param HelpAction $action */
    private function companyWideOnly(array $action, string $permission): bool
    {
        return $action['company_wide'] || $this->catalog->requiresCompanyWide($permission);
    }

    /**
     * The user's roles for the header (only those that apply to the project, if one is given).
     *
     * @param  list<Grant>  $grants
     * @return list<RoleOut>
     */
    private function roles(array $grants, ?int $projectId): array
    {
        if ($projectId !== null) {
            $grants = array_values(array_filter(
                $grants,
                static fn (array $g): bool => $g['project_id'] === null || $g['project_id'] === $projectId,
            ));
        }

        return $this->collapse($grants);
    }

    /**
     * One entry per role (a role held on two projects is one entry with both).
     *
     * @param  list<Grant>  $grants
     * @return list<RoleOut>
     */
    private function collapse(array $grants): array
    {
        $roles = [];
        foreach ($grants as $grant) {
            $id = $grant['role_id'];
            $roles[$id] ??= [
                'id' => $id,
                'name' => $grant['name'],
                'description' => $grant['description'],
                'colour' => $grant['colour'],
                'all_projects' => false,
                'projects' => [],
            ];

            if ($grant['project'] === null) {
                $roles[$id]['all_projects'] = true;
            } else {
                $roles[$id]['projects'][] = $grant['project'];
            }
        }

        $out = [];
        foreach ($roles as $role) {
            $role['projects'] = $role['all_projects'] ? [] : self::uniqueProjects($role['projects']);
            $out[] = $role;
        }

        usort($out, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return $out;
    }

    /**
     * The user's current role assignments with the permissions each one gives,
     * by the same rules as DatabasePermissionResolver (deleted or inactive
     * roles and expired assignments give nothing; `includes` expanded; admin
     * permissions dropped at project level).
     *
     * @return list<Grant>
     */
    private function grants(User $user): array
    {
        if (! $user->is_active) {
            return [];
        }

        $assignments = UserRoleAssignment::query()
            ->current()
            ->where('user_id', $user->id)
            ->with(['role.permissions:id,name', 'project:id,public_id,code,name'])
            ->get();

        $grants = [];
        foreach ($assignments as $assignment) {
            $role = $assignment->role;
            if ($role->trashed()) {
                continue;
            }

            $names = [];
            foreach ($role->permissions->pluck('name') as $name) {
                foreach ($this->catalog->expand((string) $name) as $included) {
                    $names[] = $included;
                }
            }

            $project = null;
            if ($assignment->project_id !== null) {
                $names = array_filter($names, fn (string $n): bool => ! $this->catalog->requiresCompanyWide($n));
                $p = $assignment->project;
                if ($p === null) {
                    continue; // project deleted: the assignment gives nothing visible
                }
                $project = ['id' => $p->public_id, 'code' => $p->code, 'name' => $p->name];
            }

            $grants[] = [
                'role_id' => $role->public_id,
                'name' => $role->name,
                'description' => $role->description,
                'colour' => $role->colour,
                'project_id' => $assignment->project_id,
                'project' => $project,
                'permissions' => array_values(array_unique($names)),
            ];
        }

        return $grants;
    }

    /**
     * @param  list<ProjectRef>  $projects
     * @return list<ProjectRef>
     */
    private static function uniqueProjects(array $projects): array
    {
        $unique = [];
        foreach ($projects as $p) {
            $unique[$p['id']] = $p;
        }
        usort($unique, static fn (array $a, array $b): int => strcmp($a['code'], $b['code']));

        return array_values($unique);
    }
}
