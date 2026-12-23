<?php

declare(strict_types=1);

namespace App\Http\Resources\Attendance;

use App\Http\Resources\ProjectResource;
use App\Services\Attendance\OtherSiteReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One worker punching at another site.
 *
 * @phpstan-import-type Row from OtherSiteReport
 */
final class OtherSiteRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Row $row */
        $row = $this->resource;
        $employee = $row['employee'];

        return [
            'employee' => [
                'id' => $employee->public_id,
                'employee_no' => $employee->employee_no,
                'full_name' => $employee->full_name,
                'position' => $employee->position?->title,
            ],
            'project' => $employee->currentProject === null ? null : new ProjectResource($employee->currentProject),
            'site' => [
                'device' => $row['device']->name ?? $row['device']->serial,
                'projects' => ProjectResource::collection($row['device']->projects),
            ],
            'days' => $row['days'],
            'since' => $row['since'],
            'last_punch_at' => CarbonImmutable::parse($row['last_punch_at'], 'UTC')->toIso8601String(),
        ];
    }
}
