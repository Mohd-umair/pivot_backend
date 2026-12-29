<?php

declare(strict_types=1);

namespace App\Http\Resources\Medical;

use App\Http\Resources\Hse\HseRefs;
use App\Models\MedicalScreening;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A screening with its decrypted observations. Only served to medical.screenings.view
 * holders, and every list read is logged.
 *
 * @property MedicalScreening $resource
 */
final class ScreeningResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            'id' => $s->public_id,
            'screening_type' => $s->screening_type->value,
            'screened_on' => $s->screened_on->toDateString(),
            'result' => $s->result->value,
            'observations' => $s->observations,
            'screened_by' => $s->screened_by,
            'project' => $this->whenLoaded('project', fn () => HseRefs::project($s->project)),
            'updated_at' => $s->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Summary-only view (medical.summary.view): result and date, never observations.
     *
     * @return array{screening_type: string, screened_on: string, result: string}
     */
    public static function summary(MedicalScreening $s): array
    {
        return [
            'screening_type' => $s->screening_type->value,
            'screened_on' => $s->screened_on->toDateString(),
            'result' => $s->result->value,
        ];
    }
}
