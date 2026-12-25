<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\EmployeeStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ProjectRequest;
use App\Http\Resources\AdminProjectResource;
use App\Models\Project;
use App\Models\Scopes\ProjectScope;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Admin > Projects: every work location of the company (sites and departments).
 * Route group can:settings.manage. There is no delete: a project is closed.
 */
final class ProjectController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        return AdminProjectResource::collection(
            Project::query()
                ->where('company_id', $user->company_id)
                ->withCount(self::employeeCount())
                ->orderByDesc('is_head_office')
                ->orderBy('code')
                ->get()
        );
    }

    public function store(ProjectRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $project = Project::query()->create([...$request->attributesToSave(), 'company_id' => $user->company_id]);

        return (new AdminProjectResource($project->loadCount(self::employeeCount())))->response()->setStatusCode(201);
    }

    public function update(ProjectRequest $request, Project $project): AdminProjectResource
    {
        $project->update($request->attributesToSave());

        return new AdminProjectResource($project->loadCount(self::employeeCount()));
    }

    /**
     * Everyone working there now, whatever employees the admin may see.
     *
     * @return array<string, callable(Builder): mixed>
     */
    private static function employeeCount(): array
    {
        return ['employees' => static fn (Builder $q) => $q
            ->withoutGlobalScope(ProjectScope::class)
            ->where('status', '!=', EmployeeStatus::Left)];
    }
}
