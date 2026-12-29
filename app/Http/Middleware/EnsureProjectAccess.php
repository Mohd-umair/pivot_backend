<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Project;
use App\Models\Scopes\ProjectScope;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes with a {project} parameter: the user must hold the given
 * permission (default employees.list.view) on that project or company-wide.
 * Returns 404, not 403, so project existence is not leaked.
 *
 * Usage: ->middleware('project.access') or ->middleware('project.access:safety.incidents.add')
 */
final readonly class EnsureProjectAccess
{
    public function __construct(private PermissionResolver $resolver) {}

    public function handle(Request $request, Closure $next, string $permission = ProjectScope::PERMISSION): Response
    {
        $project = $request->route('project');
        $user = $request->user();

        if ($project instanceof Project) {
            if (! $user instanceof User || ! $this->resolver->for($user)->has($permission, $project->id)) {
                abort(404);
            }
        }

        return $next($request);
    }
}
