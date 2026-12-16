<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Models\EmployeeAssignment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** One row of the transfer history. @property EmployeeAssignment $resource */
final class AssignmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a = $this->resource;

        return [
            'id' => $a->public_id,
            'project' => $a->project === null ? null : ['id' => $a->project->public_id, 'code' => $a->project->code, 'name' => $a->project->name],
            'start_date' => $a->start_date->toDateString(),
            'end_date' => $a->end_date?->toDateString(),
            'is_current' => $a->isOpen(),
            'transfer_reason' => $a->transfer_reason,
        ];
    }
}
