<?php

declare(strict_types=1);

namespace App\Http\Resources\Employees;

use App\Models\EmployeeEmergencyContact;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property EmployeeEmergencyContact $resource */
final class EmergencyContactResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;

        return [
            'id' => $c->public_id,
            'contact_name' => $c->contact_name,
            'relationship' => $c->relationship,
            'phone' => $c->phone,
            'alt_phone' => $c->alt_phone,
            'is_primary' => $c->is_primary,
        ];
    }
}
