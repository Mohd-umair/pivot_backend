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
            'in_at' => ($this->erp_in_at ?? $this->in_at)->toIso8601String(),
            // Filled from the ERP: the one punch was either the in or the out.
            'out_at' => ($this->isFilledFromErp() ? $this->erp_out_at ?? $this->in_at : $this->out_at)?->toIso8601String(),
            'minutes' => $this->erp_minutes ?? $this->minutes,
            'from_erp' => match (true) {
                $this->erp_in_at !== null => 'in',
                $this->erp_out_at !== null => 'out',
                default => null,
            },
            // The timekeeper's out when it is far from the last punch. Shown next to it; the hours stay by the punches.
            'erp_out_differs' => $this->erp_other_out_at === null ? null : [
                'out_at' => $this->erp_other_out_at->toIso8601String(),
                'minutes' => (int) $this->in_at->diffInMinutes($this->erp_other_out_at),
            ],
            'punches' => $this->punches,
            'in_device' => $this->deviceName($this->inDevice),
            'out_device' => $this->deviceName($this->outDevice),
            'incomplete' => $this->is_incomplete && ! $this->isFilledFromErp(),
            'waiting_for_erp' => $this->isWaitingForErp(),
        ];
    }

    private function deviceName(?AttendanceDevice $device): ?string
    {
        return $device === null ? null : ($device->name ?? $device->serial);
    }
}
