<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Employee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Just enough of an employee to fill in the "Add user" form and to check
 * it is the right person. No personal, HSE or medical data.
 *
 * @property Employee $resource
 */
final class UserEmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;

        return [
            'employee_no' => $e->employee_no,
            'full_name' => $e->full_name,
            'contract_type' => $e->contract_type->value,
            'status' => $e->status->value,
            'position' => $e->position === null ? null : ['title' => $e->position->title],
            'project' => $e->currentProject === null ? null : [
                'code' => $e->currentProject->code,
                'name' => $e->currentProject->name,
            ],
        ];
    }
}
