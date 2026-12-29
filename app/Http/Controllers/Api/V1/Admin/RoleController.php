<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CloneRoleRequest;
use App\Http\Requests\Admin\StoreRoleRequest;
use App\Http\Requests\Admin\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use App\Models\User;
use App\Services\Auth\RoleHistory;
use App\Services\Auth\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/**
 * Dynamic roles. Route group is protected by admin.roles.*.
 */
final class RoleController extends Controller
{
    public function __construct(private readonly RoleService $roles) {}

    public function index(): AnonymousResourceCollection
    {
        $roles = Role::query()->with('permissions:id,name')->withCount('assignments')->orderByDesc('id')->get();

        return RoleResource::collection($roles);
    }

    public function show(Role $role): RoleResource
    {
        return new RoleResource($role->load('permissions:id,name')->loadCount('assignments'));
    }

    /** The role's own change history: who changed what, when and why. Newest first. */
    public function history(Role $role, RoleHistory $history): JsonResponse
    {
        return response()->json(['data' => $history->of($role)]);
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<string> $permissions */
        $permissions = $request->validated('permissions', []);
        /** @var array{name: string, description?: string|null, colour?: string|null, is_active?: bool} $data */
        $data = $request->safe()->except('permissions');

        $role = $this->roles->create($user, $data, $permissions, $user->company_id);

        return (new RoleResource($role->load('permissions:id,name')))->response()->setStatusCode(201);
    }

    public function update(UpdateRoleRequest $request, Role $role): RoleResource
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<string>|null $permissions */
        $permissions = $request->has('permissions') ? $request->validated('permissions', []) : null;
        /** @var array{name?: string, description?: string|null, colour?: string|null, is_active?: bool} $data */
        $data = $request->safe()->except(['permissions', 'reason']);
        $reason = $request->validated('reason');

        return new RoleResource($this->roles->update($user, $role, $data, $permissions, is_string($reason) ? $reason : null)
            ->load('permissions:id,name')->loadCount('assignments'));
    }

    public function clone(CloneRoleRequest $request, Role $role): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var string $name */
        $name = $request->validated('name');

        return (new RoleResource($this->roles->clone($user, $role, $name)->load('permissions:id,name')))
            ->response()->setStatusCode(201);
    }

    public function destroy(Role $role): Response
    {
        $this->roles->delete($role);

        return response()->noContent();
    }

    public function restore(Request $request, string $deletedRole): RoleResource
    {
        /** @var User $user */
        $user = $request->user();
        $role = Role::onlyTrashed()->where('public_id', $deletedRole)->firstOrFail();

        return new RoleResource($this->roles->restore($user, $role)->load('permissions:id,name')->loadCount('assignments'));
    }
}
