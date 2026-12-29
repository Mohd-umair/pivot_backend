<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\TeamDayStatus;
use App\Models\AttendanceWorkDay;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\TeamDay;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** What the engineer sees: the teams of a day, sent or not, and the people in one. */
final readonly class TeamApprovals
{
    /**
     * Every foreman with a team on this day. One who has not sent it is there too.
     *
     * @param  list<int>  $projectIds
     * @return list<array<string, mixed>>
     */
    public function teams(array $projectIds, string $date): array
    {
        $counts = DB::table('manpower_allocations AS a')->whereNull('a.deleted_at')->whereIn('a.project_id', $projectIds)->where('a.work_date', $date)
            ->leftJoin('attendance_work_days AS d', static fn ($j) => $j->on('d.company_id', 'a.company_id')->on('d.punch_no', 'a.punch_no')
                ->on('d.work_date', 'a.work_date')->where(static fn ($w) => $w->whereColumn('d.project_id', 'a.project_id')->orWhereNull('d.project_id')))
            ->groupBy('a.project_id', 'a.foreman_id')
            ->selectRaw('a.project_id, a.foreman_id, COUNT(*) AS people, SUM(CASE WHEN d.id IS NULL THEN 1 ELSE 0 END) AS no_punch')->get();
        $projects = Project::query()->withTrashed()->whereIn('id', $counts->pluck('project_id'))->get()->keyBy('id');
        $foremen = User::query()->withTrashed()->whereIn('id', $counts->pluck('foreman_id'))->pluck('name', 'id');
        $days = TeamDay::query()->whereIn('project_id', $projectIds)->where('work_date', $date)->with('reviewer')->get()
            ->keyBy(static fn (TeamDay $d): string => "{$d->project_id}|{$d->foreman_id}");

        $rows = [];
        foreach ($counts as $c) {
            $day = $days->get("{$c->project_id}|{$c->foreman_id}");
            $rows[] = [
                'id' => $day?->public_id, // null = not sent yet, nothing to open
                'project' => $projects[$c->project_id]->code ?? '',
                'foreman' => (string) ($foremen[$c->foreman_id] ?? ''),
                'people' => (int) $c->people,
                'no_punch' => (int) $c->no_punch,
                'status' => $day?->status->value,
                'sent_at' => $day?->sent_at->toIso8601String(),
                'reviewed_at' => $day?->reviewed_at?->toIso8601String(),
                'reviewed_by' => $day?->reviewer?->name,
                'note' => $day?->note,
            ];
        }
        // Those waiting for the engineer first, the last sent on top.
        usort($rows, static fn (array $a, array $b): int => [$b['status'] === 'sent', $b['sent_at'], $a['foreman']] <=> [$a['status'] === 'sent', $a['sent_at'], $b['foreman']]);

        return $rows;
    }

    /**
     * @param  list<int>  $projectIds
     * @return list<array{date: string, teams: int}> days with teams waiting, newest first
     */
    public function waiting(array $projectIds): array
    {
        return array_values(TeamDay::query()->toBase()->whereNull('deleted_at')->whereIn('project_id', $projectIds)->where('status', TeamDayStatus::Sent->value)
            ->groupBy('work_date')->orderByDesc('work_date')->selectRaw('work_date, COUNT(*) AS teams')->get()
            ->map(static fn (\stdClass $r): array => ['date' => substr((string) $r->work_date, 0, 10), 'teams' => (int) $r->teams])->all());
    }

    /** @return list<array<string, mixed>> the people of one team with their hours */
    public function people(TeamDay $day): array
    {
        $date = $day->work_date->toDateString();
        /** @var Collection<int, ManpowerAllocation> $team */
        $team = ManpowerAllocation::query()->where('project_id', $day->project_id)->where('foreman_id', $day->foreman_id)->where('work_date', $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'zone'])->orderBy('punch_no')->get();
        $worked = AttendanceWorkDay::query()->where('company_id', $day->project->company_id)->where('work_date', $date)
            ->onProjects([$day->project_id])->whereIn('punch_no', $team->pluck('punch_no'))->with('correction.author')->get()
            ->mapWithKeys(static fn (AttendanceWorkDay $d): array => ['#'.$d->punch_no => $d]);

        return array_values($team->map(static function (ManpowerAllocation $a) use ($worked): array {
            $d = $worked->get('#'.$a->punch_no);

            return [
                ...WorkerInfo::of($a->punch_no, $a->employee, $a->supplierWorker),
                'zone' => $a->zone?->name,
                'category' => $a->category->label(),
                'in_at' => $d?->countedIn()->toIso8601String(), // null = no punch here
                'out_at' => $d?->countedOut()?->toIso8601String(),
                'minutes' => $d?->countedMinutes(),
                'missing_out' => $d !== null && $d->isMissingOut(),
                'correction' => $d?->correction === null ? null : ['reason' => $d->correction->reason, 'by' => $d->correction->author?->name],
            ];
        })->all());
    }
}
