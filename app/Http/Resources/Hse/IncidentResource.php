<?php

declare(strict_types=1);

namespace App\Http\Resources\Hse;

use App\Models\Incident;
use App\Models\IncidentEmployee;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An incident with the workers involved. occurred_at is ISO 8601 in UTC;
 * the UI shows it in Asia/Dubai. Workers the user cannot see (other
 * projects) are counted but not named.
 *
 * @property Incident $resource
 */
final class IncidentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $i = $this->resource;
        $user = $request->user();

        $involved = $i->relationLoaded('involvements') ? $i->involvements : null;
        $visible = $involved?->filter(static fn (IncidentEmployee $line): bool => $line->employee !== null);

        return [
            'id' => $i->public_id,
            'report_no' => $i->report_no,
            'occurred_at' => $i->occurred_at->toIso8601ZuluString(),
            'incident_type' => HseRefs::lookup($i->incidentType),
            'description' => $i->description,
            'project' => HseRefs::project($i->project),
            'workers_count' => $involved?->count(),
            'lost_days' => $involved?->sum('lost_days'),
            'employees' => $visible === null ? null : array_values($visible->map(static fn (IncidentEmployee $line): array => [
                ...(HseRefs::employee($line->employee) ?? []),
                'injury_type' => HseRefs::lookup($line->injuryType),
                'lost_days' => $line->lost_days,
            ])->all()),
            'abilities' => [
                'update' => $user?->can('safety.incidents.edit', $i) ?? false,
                'delete' => $user?->can('safety.incidents.delete', $i) ?? false,
            ],
        ];
    }
}
