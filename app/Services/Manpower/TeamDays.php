<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\TeamDayStatus;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\TeamDay;
use App\Models\TeamDayStep;
use App\Models\User;
use App\Notifications\TeamDayReturnedNotification;
use App\Support\BusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The way of a foreman's day: not sent, sent to the engineer, then approved or
 * sent back with a reason. Every step is kept with who and when.
 */
final readonly class TeamDays
{
    public function __construct(private ClosedMonths $closed) {}

    public function find(User $foreman, Project $project, string $date): ?TeamDay
    {
        return $this->of($foreman, $project)->where('work_date', $date)->with('reviewer')->first();
    }

    /** Why the foreman cannot change this day, or null when they can. */
    public function closedBecause(User $foreman, Project $project, string $date): ?string
    {
        $status = $this->of($foreman, $project)->where('work_date', $date)->first()?->status;

        return match (true) {
            $this->closed->has($project->id, $date) => ClosedMonths::MESSAGE,
            $status === TeamDayStatus::Sent => 'This day is with the engineer. It can be changed only if the engineer sends it back.',
            $status === TeamDayStatus::Approved => 'This day is approved. It can be changed only if the engineer sends it back.',
            $status === TeamDayStatus::Returned, $date >= ForemanTeam::firstOpenDay() && $date <= BusinessDate::today() => null,
            default => 'Only today and yesterday can be changed.',
        };
    }

    /** @return list<string> days from this one on that the foreman cannot change */
    public function lockedDates(User $foreman, Project $project, string $from): array
    {
        return array_values(array_unique([
            ...$this->of($foreman, $project)->where('work_date', '>=', $from)
                ->whereIn('status', array_filter(TeamDayStatus::cases(), static fn (TeamDayStatus $s): bool => $s->isLocked()))
                ->get(['id', 'work_date'])->map(static fn (TeamDay $d): string => $d->work_date->toDateString())->all(),
            ...$this->closed->dates($project->id, $from),
        ]));
    }

    /** @return list<string> newest first */
    public function returnedDates(User $foreman, Project $project): array
    {
        return array_values($this->of($foreman, $project)->where('status', TeamDayStatus::Returned)->orderByDesc('work_date')
            ->get(['id', 'work_date'])->map(static fn (TeamDay $d): string => $d->work_date->toDateString())->all());
    }

    /** @return bool false = nobody is in the team that day */
    public function send(User $foreman, Project $project, string $date): bool
    {
        return DB::transaction(function () use ($foreman, $project, $date): bool {
            $this->closed->check($project->id, $date);
            $people = $this->people($foreman->id, $project->id, $date);
            if ($people === 0) {
                return false;
            }
            $day = $this->of($foreman, $project)->where('work_date', $date)->lockForUpdate()->first()
                ?? new TeamDay(['project_id' => $project->id, 'foreman_id' => $foreman->id, 'work_date' => $date]);
            $day->fill(['status' => TeamDayStatus::Sent, 'sent_at' => now(), 'reviewed_by' => null, 'reviewed_at' => null, 'note' => null])->save();
            $this->log($day, $foreman, $people);

            return true;
        });
    }

    /**
     * The engineer approves the day, or sends it back with a reason. An
     * approved day can still be sent back.
     *
     * @return bool false = the day is not in a state for this any more
     */
    public function decide(TeamDay $day, User $engineer, bool $approve, ?string $note): bool
    {
        $done = DB::transaction(function () use ($day, $engineer, $approve, $note): bool {
            $this->closed->check($day->project_id, $day->work_date->toDateString());
            $day = TeamDay::query()->lockForUpdate()->findOrFail($day->id);
            if ($day->status !== TeamDayStatus::Sent && ($approve || $day->status !== TeamDayStatus::Approved)) {
                return false;
            }
            $day->update([
                'status' => $approve ? TeamDayStatus::Approved : TeamDayStatus::Returned,
                'reviewed_by' => $engineer->id, 'reviewed_at' => now(), 'note' => $note,
            ]);
            $this->log($day, $engineer);

            return true;
        });
        if ($done && ! $approve) {
            $day->refresh()->load(['project', 'foreman', 'reviewer']);
            $day->foreman->notify(new TeamDayReturnedNotification($day));
        }

        return $done;
    }

    /** The timekeeper changed someone's hours after the approval: the engineer checks the day again. */
    public function reopen(int $projectId, string $punchNo, string $date, User $timekeeper, string $note): void
    {
        $foreman = ManpowerAllocation::query()->where('project_id', $projectId)->where('punch_no', $punchNo)->where('work_date', $date)->value('foreman_id');
        $day = $foreman === null ? null : TeamDay::query()->where('project_id', $projectId)->where('foreman_id', $foreman)
            ->where('work_date', $date)->where('status', TeamDayStatus::Approved)->lockForUpdate()->first();
        if ($day !== null) {
            $day->update(['status' => TeamDayStatus::Sent, 'reviewed_by' => null, 'reviewed_at' => null, 'note' => $note]);
            $this->log($day, $timekeeper);
        }
    }

    private function log(TeamDay $day, User $by, ?int $people = null): void
    {
        TeamDayStep::query()->create([
            'team_day_id' => $day->id, 'step' => $day->status, 'note' => $day->note, 'user_id' => $by->id, 'created_at' => now(),
            'people' => $people ?? $this->people($day->foreman_id, $day->project_id, $day->work_date->toDateString()),
        ]);
    }

    private function people(int $foremanId, int $projectId, string $date): int
    {
        return ManpowerAllocation::query()->where('foreman_id', $foremanId)->where('project_id', $projectId)->where('work_date', $date)->count();
    }

    /** @return Builder<TeamDay> */
    private function of(User $foreman, Project $project): Builder
    {
        return TeamDay::query()->where('foreman_id', $foreman->id)->where('project_id', $project->id);
    }
}
