<?php

declare(strict_types=1);

namespace App\Http\Resources\Attendance;

use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\SiteTransferRequest;
use App\Models\User;
use App\Services\Attendance\SiteTransferService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SiteTransferRequest */
final class SiteTransferRequestResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $allowed = app(SiteTransferService::class)->projectIds($user);
        $employee = $this->employee;

        return [
            'id' => $this->public_id,
            'status' => $this->status->value,
            'employee' => [
                'id' => $employee->public_id,
                'employee_no' => $employee->employee_no,
                'full_name' => $employee->full_name,
                'contract_type' => $employee->contract_type,
                'position' => $employee->position === null ? null : ['title' => $employee->position->title],
                'status' => $employee->status,
                'project' => $employee->currentProject === null ? null : new ProjectResource($employee->currentProject),
                // The profile opens only for people who may see the worker's current project.
                'can_open' => $user->can('employees.list.view', $employee),
            ],
            'from_project' => $this->fromProject === null ? null : new ProjectResource($this->fromProject),
            'to_project' => $this->toProject === null ? null : new ProjectResource($this->toProject),
            'site' => ['device' => $this->device_name, 'projects' => ProjectResource::collection($this->projects)],
            // Where this user may send the worker; more than one means they choose.
            'choices' => ProjectResource::collection($this->projects->filter(
                static fn (Project $p): bool => $allowed === null || in_array($p->id, $allowed, true),
            )->values()),
            'days' => $this->days,
            'since' => $this->since->toDateString(),
            'last_punch_at' => $this->last_punch_at->toIso8601String(),
            'decided_at' => $this->decided_at?->toIso8601String(),
            'decided_by' => $this->decidedBy?->name,
            'note' => $this->note,
        ];
    }
}
