<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\IndexUsersRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Http\Requests\Admin\UpdateUserStatusRequest;
use App\Http\Resources\AdminUserResource;
use App\Models\User;
use App\Services\Admin\UserAdministrationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * User accounts. Route group is protected by admin.users.* permissions; UserPolicy
 * keeps every lookup inside the admin's own company.
 */
final class UserController extends Controller
{
    private const array WITH = ['employee:id,employee_no', 'roleAssignments' => ['role:id,public_id,name,colour,is_system,is_active', 'project:id,public_id,code,name']];

    public function __construct(private readonly UserAdministrationService $users) {}

    public function index(IndexUsersRequest $request): AnonymousResourceCollection
    {
        $actor = $this->actor($request);
        $search = $request->string('search')->trim()->toString();
        $status = $request->string('status')->toString();
        $role = $request->string('role')->toString();
        $project = $request->string('project')->toString();

        $users = User::query()
            ->where('company_id', $actor->company_id)
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '\\%_').'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($status === 'active', fn (Builder $q) => $q->where('is_active', true))
            ->when($status === 'inactive', fn (Builder $q) => $q->where('is_active', false))
            ->when($status === 'locked', fn (Builder $q) => $q->where('locked_until', '>', now()))
            ->when($role !== '', fn (Builder $q) => $q->whereHas(
                'roleAssignments',
                fn (Builder $a) => $a->whereHas('role', fn (Builder $r) => $r->where('public_id', $role)),
            ))
            ->when($project !== '', fn (Builder $q) => $q->whereHas(
                'roleAssignments',
                fn (Builder $a) => $a->whereHas('project', fn (Builder $p) => $p->where('public_id', $project)),
            ))
            ->with(self::WITH)
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return AdminUserResource::collection($users);
    }

    public function show(User $user): AdminUserResource
    {
        Gate::authorize('manage', $user);

        return new AdminUserResource($user->load(self::WITH));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        /** @var array{name: string, email: string, designation?: string|null} $data */
        $data = $request->safe()->only(['name', 'email', 'designation']);
        $result = $this->users->create($this->actor($request), $data, $request->employee());

        return (new AdminUserResource($result['user']->load(self::WITH)))
            ->additional(['meta' => ['temporary_password' => $result['temporary_password']]])
            ->response()->setStatusCode(201);
    }

    public function update(UpdateUserRequest $request, User $user): AdminUserResource
    {
        Gate::authorize('manage', $user);
        /** @var array{name?: string, email?: string, designation?: string|null} $data */
        $data = $request->validated();

        return new AdminUserResource($this->users->update($user, $data)->load(self::WITH));
    }

    public function status(UpdateUserStatusRequest $request, User $user): AdminUserResource
    {
        Gate::authorize('manage', $user);
        $this->users->setActive($this->actor($request), $user, $request->boolean('is_active'));

        return new AdminUserResource($user->load(self::WITH));
    }

    public function resetPassword(Request $request, User $user): JsonResponse
    {
        Gate::authorize('manage', $user);

        return response()->json(['data' => [
            'temporary_password' => $this->users->resetPassword($this->actor($request), $user),
        ]]);
    }

    public function unlock(User $user): AdminUserResource
    {
        Gate::authorize('manage', $user);

        return new AdminUserResource($this->users->unlock($user)->load(self::WITH));
    }

    private function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }
}
