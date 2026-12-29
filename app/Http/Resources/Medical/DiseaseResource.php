<?php

declare(strict_types=1);

namespace App\Http\Resources\Medical;

use App\Models\EmployeeDisease;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A chronic or occupational disease with its decrypted notes (medical.diseases.view only).
 *
 * @property EmployeeDisease $resource
 */
final class DiseaseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource;
        $type = $d->diseaseType;

        return [
            'id' => $d->public_id,
            'disease_type' => ['id' => $type->public_id, 'name' => $type->name, 'category' => $type->category->value],
            'diagnosed_on' => $d->diagnosed_on?->toDateString(),
            'is_active' => $d->is_active,
            'notes' => $d->notes,
            'updated_at' => $d->updated_at?->toIso8601String(),
        ];
    }
}
