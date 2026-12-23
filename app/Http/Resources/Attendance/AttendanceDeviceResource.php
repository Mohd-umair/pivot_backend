<?php

declare(strict_types=1);

namespace App\Http\Resources\Attendance;

use App\Http\Resources\ProjectResource;
use App\Models\AttendanceDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property AttendanceDevice $resource */
final class AttendanceDeviceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource;

        return [
            'id' => $d->public_id,
            'serial' => $d->serial,
            'name' => $d->name,
            'area' => $d->area,
            'counted' => $d->is_counted,
            'projects' => ProjectResource::collection($d->projects),
            'name_changed' => $d->nameChanged(),
            'clock_wrong' => $d->clock_wrong,
            'last_punch_at' => $d->last_punch_at?->toIso8601String(),
        ];
    }
}
