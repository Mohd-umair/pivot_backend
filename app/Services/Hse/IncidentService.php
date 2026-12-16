<?php

declare(strict_types=1);

namespace App\Services\Hse;

use App\Models\Incident;
use App\Models\IncidentEmployee;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Incidents on a project, each involving one or more workers with their own
 * injury and lost days. The involvement list is kept in step with the
 * request (removed workers soft-deleted, returning ones restored, since
 * (incident, employee) is unique).
 *
 * @phpstan-type Involvement array{employee_id: int, injury_type_id?: int|null, lost_days?: int|null}
 * @phpstan-type IncidentData array{incident_type_id: int, occurred_at: string, report_no?: string|null, description?: string|null}
 */
final readonly class IncidentService
{
    /**
     * @param  IncidentData  $data
     * @param  list<Involvement>  $involved
     */
    public function create(Project $project, array $data, array $involved): Incident
    {
        return DB::transaction(function () use ($project, $data, $involved): Incident {
            $occurredAt = CarbonImmutable::parse($data['occurred_at']);
            $reportNo = trim((string) ($data['report_no'] ?? ''));

            $incident = Incident::query()->create([
                ...$data,
                'project_id' => $project->id,
                'report_no' => $reportNo !== '' ? $reportNo : $this->nextReportNo($project, $occurredAt),
            ]);
            $this->syncInvolved($incident, $involved);

            return $incident;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<Involvement>|null  $involved  null = leave the workers as they are
     */
    public function update(Incident $incident, array $data, ?array $involved): Incident
    {
        return DB::transaction(function () use ($incident, $data, $involved): Incident {
            if (array_key_exists('report_no', $data) && trim((string) $data['report_no']) === '') {
                unset($data['report_no']); // the number is never blanked out
            }
            $incident->update($data);
            if ($involved !== null) {
                $this->syncInvolved($incident, $involved);
            }

            return $incident;
        });
    }

    public function delete(Incident $incident): void
    {
        $incident->delete();
    }

    /** INC-<project code>-<year>-0001, counting deleted reports too so numbers are never reused. */
    public function nextReportNo(Project $project, CarbonImmutable $occurredAt): string
    {
        $prefix = 'INC-'.$project->code.'-'.$occurredAt->format('Y').'-';
        $n = Incident::withTrashed()->where('report_no', 'like', $prefix.'%')->count();
        do {
            $candidate = $prefix.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT);
        } while (Incident::withTrashed()->where('report_no', $candidate)->exists());

        return $candidate;
    }

    /** @param list<Involvement> $involved */
    private function syncInvolved(Incident $incident, array $involved): void
    {
        $keep = [];
        foreach ($involved as $line) {
            $values = [
                'injury_type_id' => $line['injury_type_id'] ?? null,
                'lost_days' => $line['lost_days'] ?? 0,
            ];
            $row = IncidentEmployee::withTrashed()
                ->where('incident_id', $incident->id)
                ->where('employee_id', $line['employee_id'])
                ->first();

            if ($row === null) {
                $row = IncidentEmployee::query()->create([...$values, 'incident_id' => $incident->id, 'employee_id' => $line['employee_id']]);
            } else {
                if ($row->trashed()) {
                    $row->restore();
                }
                $row->update($values);
            }
            $keep[] = $row->id;
        }

        IncidentEmployee::query()
            ->where('incident_id', $incident->id)
            ->whereNotIn('id', $keep)
            ->get()
            ->each(fn (IncidentEmployee $row) => $row->delete());
    }
}
