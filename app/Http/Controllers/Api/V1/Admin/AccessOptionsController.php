<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Pick-lists for the user admin screens (role and project selectors), so
 * someone with users.manage does not also need roles.manage to assign roles.
 */
final class AccessOptionsController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $roles = Role::query()
            ->where(fn ($q) => $q->whereNull('company_id')->orWhere('company_id', $actor->company_id))
            ->withCount('permissions')
            ->orderByDesc('is_system')->orderBy('name')
            ->get()
            ->map(fn (Role $r): array => [
                'id' => $r->public_id,
                'name' => $r->name,
                'colour' => $r->colour,
                'is_system' => $r->is_system,
                'is_active' => $r->is_active,
                'permissions_count' => (int) $r->getAttribute('permissions_count'),
            ]);

            

        $projects = Project::query()
            ->where('company_id', $actor->company_id)
            ->orderByDesc('is_head_office')->orderBy('code')
            ->get(['id', 'public_id', 'code', 'name'])
            ->map(fn (Project $p): array => ['id' => $p->public_id, 'code' => $p->code, 'name' => $p->name]);

        return response()->json(['data' => ['roles' => $roles, 'projects' => $projects]]);
    }
}
