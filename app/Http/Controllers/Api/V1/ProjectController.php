<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Contracts\Auth\PermissionResolver;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Projects the user may see (feeds the project switcher).
 */
final class ProjectController extends Controller
{
    public function __construct(private readonly PermissionResolver $permissions) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var User $user */
        $user = $request->user();

        $projects = Project::query()
            ->accessible($this->permissions->for($user)->projectIdsWith('employees.list.view'))
            ->orderByDesc('is_head_office')
            ->orderBy('code')
            ->get();

        return ProjectResource::collection($projects);
    }
}
