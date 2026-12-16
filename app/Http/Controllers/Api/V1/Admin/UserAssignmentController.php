<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAssignmentRequest;
use App\Http\Requests\Admin\UpdateAssignmentRequest;
use App\Http\Resources\RoleAssignmentResource;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Models\UserRoleAssignment;
use App\Services\Admin\UserAdministrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * Grant / re-date / revoke a user's role assignments. Routes use scoped
 * bindings, so an assignment id only resolves under the user it belongs to.
 */
final class UserAssignmentController extends Controller
{
    public function __construct(private readonly UserAdministrationService $users) {}

    public function store(StoreAssignmentRequest $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);

        $role = Role::query()->where('public_id', $request->string('role')->toString())->firstOrFail();
        $projectId = $request->input('project');
        $project = is_string($projectId) ? Project::query()->where('public_id', $projectId)->firstOrFail() : null;

        $assignment = $this->users->grant(
            $this->actor($request),
            $user,
            $role,
            $project,
            $this->date($request, 'valid_from'),
            $this->date($request, 'valid_to'),
        );

        return (new RoleAssignmentResource($assignment->load(['role', 'project'])))->response()->setStatusCode(201);
    }

    public function update(UpdateAssignmentRequest $request, User $user, UserRoleAssignment $roleAssignment): RoleAssignmentResource
    {
        Gate::authorize('manage', $user);

        $assignment = $this->users->changeDates(
            $this->actor($request),
            $user,
            $roleAssignment,
            $this->date($request, 'valid_from'),
            $this->date($request, 'valid_to'),
        );

        return new RoleAssignmentResource($assignment->load(['role', 'project']));
    }

    public function destroy(Request $request, User $user, UserRoleAssignment $roleAssignment): Response
    {
        Gate::authorize('manage', $user);
        $this->users->revoke($this->actor($request), $user, $roleAssignment);

        return response()->noContent();
    }

    private function date(Request $request, string $key): ?string
    {
        $value = $request->input($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
