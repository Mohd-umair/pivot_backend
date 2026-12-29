<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Employees;

use App\Contracts\Auth\PermissionResolver;
use App\Enums\BloodGroup;
use App\Enums\ContractType;
use App\Enums\EmployeeStatus;
use App\Enums\IdentityDocumentType;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Nationality;
use App\Models\Position;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Everything the employee filters and forms need in one call: fixed lists,
 * admin-editable lookups and the projects the user may see / edit.
 */
final class EmployeeOptionsController extends Controller
{
    public function __invoke(Request $request, PermissionResolver $resolver): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $permissions = $resolver->for($user);

        $projects = Project::query()
            ->accessible($permissions->projectIdsWith('employees.list.view'))
            ->orderByDesc('is_head_office')->orderBy('code')
            ->get(['id', 'public_id', 'code', 'name'])
            ->map(fn (Project $p): array => [
                'id' => $p->public_id,
                'code' => $p->code,
                'name' => $p->name,
                'can_add' => $permissions->has('employees.list.add', $p->id),
                'can_transfer_to' => $permissions->has('employees.transfers.add', $p->id),
            ]);

        return response()->json(['data' => [
            'contract_types' => ContractType::values(),
            'statuses' => EmployeeStatus::values(),
            'blood_groups' => BloodGroup::values(),
            'document_types' => IdentityDocumentType::values(),
            'projects' => $projects,
            'positions' => Position::query()->where('is_active', true)->orderBy('title')->get(['public_id', 'title'])
                ->map(fn (Position $p): array => ['id' => $p->public_id, 'title' => $p->title]),
            'departments' => Department::query()->where('is_active', true)->orderBy('name')->get(['public_id', 'name'])
                ->map(fn (Department $d): array => ['id' => $d->public_id, 'name' => $d->name]),
            'nationalities' => Nationality::query()->orderBy('name')->get(['iso2', 'name'])
                ->map(fn (Nationality $n): array => ['code' => $n->iso2, 'name' => $n->name]),
        ]]);
    }
}
