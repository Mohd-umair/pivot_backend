<?php

declare(strict_types=1);

namespace App\Http\Resources\Attendance;

use App\Http\Resources\ProjectResource;
use App\Models\AttendanceDevice;
use App\Models\AttendanceWorkDay;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AttendanceWorkDay */
final class WorkDayResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $employee = $this->employee;
        $own = $employee?->currentProject;

        return [
            'id' => $this->public_id,
            'punch_no' => $this->punch_no,
            // null = this punch number is not in the employee list.
            'employee' => $employee === null ? null : [
                'id' => $employee->public_id,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
                'contract_type' => $employee->contract_type,
                'can_open' => $user->can('view', $employee),
            ],
            'project' => $this->project === null ? null : new ProjectResource($this->project),
            // Set only when they worked somewhere else than their own project.
            'own_project' => $own === null || $own->id === $this->project_id ? null : new ProjectResource($own),
            'work_date' => $this->work_date->toDateString(),
            'shift' => $this->shift->value,
            'in_at' => $this->in_at->toIso8601String(),
            'out_at' => $this->out_at?->toIso8601String(),
            'minutes' => $this->minutes,
            'punches' => $this->punches,
            'in_device' => $this->deviceName($this->inDevice),
            'out_device' => $this->deviceName($this->outDevice),
            'incomplete' => $this->is_incomplete,
        ];
    }

    private function deviceName(?AttendanceDevice $device): ?string
    {
        return $device === null ? null : ($device->name ?? $device->serial);
    }
}
