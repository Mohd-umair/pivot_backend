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
            // Both null = nobody in the app has this punch number.
            'employee' => $employee === null ? null : [
                'id' => $employee->public_id,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
                'contract_type' => $employee->contract_type,
                'can_open' => $user->can('employees.list.view', $employee),
            ],
            'supplier_worker' => $this->supplierWorker === null ? null : [
                'name' => $this->supplierWorker->name,
                'supplier' => $this->supplierWorker->supplier->name,
                'trade' => $this->supplierWorker->trade,
            ],
            'project' => $this->project === null ? null : new ProjectResource($this->project),
            // Set only when they worked somewhere else than their own project.
            'own_project' => $own === null || $own->id === $this->project_id ? null : new ProjectResource($own),
            'work_date' => $this->work_date->toDateString(),
            'shift' => $this->shift->value,
            'in_at' => $this->countedIn()->toIso8601String(),
            'out_at' => $this->countedOut()?->toIso8601String(),
            'minutes' => $this->countedMinutes(),
            'from_erp' => match (true) {
                $this->correction !== null => null,
                $this->erp_in_at !== null => 'in',
                $this->erp_out_at !== null, $this->countsErpOut() => 'out',
                default => null,
            },
            // The out that does not count, when the last punch and the ERP are far apart.
            'other_out' => match (true) {
                $this->correction !== null, $this->erp_other_out_at === null => null,
                $this->countsErpOut() => ['from' => 'punch', 'out_at' => $this->out_at?->toIso8601String(), 'minutes' => $this->minutes],
                default => [
                    'from' => 'erp',
                    'out_at' => $this->erp_other_out_at->toIso8601String(),
                    'minutes' => (int) $this->in_at->diffInMinutes($this->erp_other_out_at),
                ],
            },
            'punches' => $this->punches,
            'in_device' => $this->deviceName($this->inDevice),
            'out_device' => $this->deviceName($this->outDevice),
            // The timekeeper entered the times by hand.
            'correction' => $this->correction === null ? null : ['reason' => $this->correction->reason, 'by' => $this->correction->author?->name],
            'incomplete' => $this->isMissingOut(),
            'waiting_for_erp' => $this->isWaitingForErp(),
        ];
    }

    private function deviceName(?AttendanceDevice $device): ?string
    {
        return $device === null ? null : ($device->name ?? $device->serial);
    }
}
