<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Contracts\Auth\PermissionResolver;
use App\Models\Employee;
use App\Models\User;
use App\Support\Auth\ComplianceVisibility;
use App\Support\Auth\EffectivePermissions;
use App\Support\ProjectGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the employee grid. Deliberately small (12k rows are paged
 * through it): no sensitive data, no child records.
 *
 * @property Employee $resource
 */
final class EmployeeListResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;
        /** @var User|null $user */
        $user = $request->user();
        $permissions = $user === null ? EffectivePermissions::none() : app(PermissionResolver::class)->for($user);

        return [
            'id' => $e->public_id,
            'employee_no' => $e->employee_no,
            'full_name' => $e->full_name,
            'contract_type' => $e->contract_type->value,
            'status' => $e->status->value,
            'has_photo' => $e->getAttribute('photo_file_id') !== null, // the photo itself: employees/photos
            'blood_group' => $e->blood_group?->value,
            'joining_date' => $e->joining_date?->toDateString(),
            'position' => $e->position === null ? null : ['id' => $e->position->public_id, 'title' => $e->position->title],
            'project' => $e->currentProject === null ? null : [
                'id' => $e->currentProject->public_id,
                'code' => $e->currentProject->code,
                'name' => $e->currentProject->name,
                // A department or a site: decides the default drawing of staff (suit and tie, or helmet).
                'group' => ProjectGroup::of($e->currentProject),
            ],
            'compliance' => ComplianceSummary::of($e->compliance, ComplianceVisibility::for($permissions)),
            'helmet_tag' => $this->when($e->relationLoaded('activeHelmetTag'), fn (): ?array => $e->activeHelmetTag === null ? null : [
                'issued_at' => $e->activeHelmetTag->issued_at?->toIso8601String(),
                'printed_at' => $e->activeHelmetTag->printed_at?->toIso8601String(),
            ]),
            // Row action buttons. The policy reads the cached effective permissions, so 50 rows cost no queries.
            'abilities' => [
                'update' => $user?->can('employees.list.edit', $e) ?? false,
                'delete' => $user?->can('employees.list.delete', $e) ?? false,
            ],
        ];
    }
}
