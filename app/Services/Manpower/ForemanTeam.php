<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\ContractType;
use App\Models\AttendanceWorkDay;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\User;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A foreman's own team: who works with them on a day, in which zone and
 * category. They choose from the workers who punched at the project that day,
 * for that day or for the days up to a date. A worker who is with another
 * foreman on a day stays there. Days that are with the engineer or approved
 * stay as they are.
 *
 * Staff are left out, and so are punch numbers nobody knows the name of.
 *
 * @phpstan-type Taken array{punch_no: string, name: string, foreman: string, project: string, days: int}
 */
final readonly class ForemanTeam
{
    /** The daily report is due the next morning (LPR procedure, section 6), so yesterday can still be filled. */
    public const int DAYS_BACK = 1;

    /** The longest period one choice can cover, the first day included. */
    public const int MAX_DAYS = 31;

    public static function firstOpenDay(): string
    {
        return BusinessDate::now()->subDays(self::DAYS_BACK)->toDateString();
    }

    public function __construct(private TeamDays $days) {}

    /** @return Collection<int, AttendanceWorkDay> labour who punched at the project, by punch number */
    public function present(Project $project, string $date): Collection
    {
        return $this->workDays($project, $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'correction'])->orderBy('punch_no')->get();
    }

    /** Punch numbers at the project that belong to nobody in the app. */
    public function unknown(Project $project, string $date): int
    {
        return AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)
            ->onProjects([$project->id])->whereNull('employee_id')->whereNull('supplier_worker_id')->count();
    }

    /** @return Collection<int, ManpowerAllocation> the foreman's own people on this project */
    public function mine(User $foreman, Project $project, string $date): Collection
    {
        return $this->own($foreman, $project)->where('work_date', $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'zone'])->orderBy('punch_no')->get();
    }

    /**
     * Everyone of these punch numbers who is with a foreman on this day.
     *
     * @param  list<string>  $punchNos
     * @return Collection<int, ManpowerAllocation>
     */
    public function allocated(int $companyId, string $date, array $punchNos): Collection
    {
        $found = new Collection;
        foreach (array_chunk($punchNos, 500) as $chunk) {
            $found = $found->concat(ManpowerAllocation::query()->where('company_id', $companyId)->where('work_date', $date)
                ->whereIn('punch_no', $chunk)->with(['foreman', 'project'])->get());
        }

        return $found;
    }

    /**
     * The last day each person was chosen for by this foreman.
     *
     * @return array<string, string> '#'.punch number => yyyy-mm-dd
     */
    public function lastDays(User $foreman, Project $project, string $date): array
    {
        return $this->own($foreman, $project)->where('work_date', '>=', $date)->toBase()
            ->groupBy('punch_no')->selectRaw('punch_no, MAX(work_date) AS last_day')->get()
            ->mapWithKeys(static fn (\stdClass $r): array => ['#'.$r->punch_no => substr((string) $r->last_day, 0, 10)])->all();
    }

    /**
     * Takes these people into the team, or changes the zone and category of
     * those already in it.
     *
     * @param  list<string>  $punchNos
     * @return array{saved: int, taken: list<Taken>}|null null = someone did not punch here and is not in the team
     */
    public function choose(User $foreman, Project $project, string $date, string $until, array $punchNos, ?int $zoneId, string $category): ?array
    {
        $people = $this->workDays($project, $date)->whereIn('punch_no', $punchNos)
            ->toBase()->get(['punch_no', 'employee_id', 'supplier_worker_id'])
            ->concat($this->own($foreman, $project)->where('work_date', $date)->whereIn('punch_no', $punchNos)
                ->toBase()->get(['punch_no', 'employee_id', 'supplier_worker_id']))
            ->unique('punch_no')->values();
        if ($people->count() !== count(array_unique($punchNos))) {
            return null;
        }

        $dates = [];
        for ($d = CarbonImmutable::parse($date); $d->toDateString() <= $until; $d = $d->addDay()) {
            $dates[] = $d->toDateString();
        }
        $dates = array_values(array_diff($dates, $this->days->lockedDates($foreman, $project, $date)));

        return DB::transaction(function () use ($foreman, $project, $dates, $people, $zoneId, $category): array {
            $now = now()->format('Y-m-d H:i:s');
            $choice = [
                'foreman_id' => $foreman->id, 'project_id' => $project->id, 'project_zone_id' => $zoneId, 'category' => $category,
                'updated_by' => $foreman->id, 'updated_at' => $now,
            ];
            $rows = static fn (): \Illuminate\Database\Query\Builder => DB::table('manpower_allocations')
                ->where('company_id', $project->company_id)->whereIn('punch_no', $people->pluck('punch_no')->map(strval(...)))
                ->whereIn('work_date', $dates);

            // Free days: a new row. The unique key keeps out a second foreman who saves at the same moment.
            $new = [];
            foreach ($people as $p) {
                foreach ($dates as $day) {
                    $new[] = [
                        ...$choice, 'public_id' => (string) Str::ulid(), 'company_id' => $project->company_id, 'punch_no' => (string) $p->punch_no,
                        'employee_id' => $p->employee_id, 'supplier_worker_id' => $p->supplier_worker_id, 'work_date' => $day,
                        'created_by' => $foreman->id, 'created_at' => $now,
                    ];
                }
            }
            foreach (array_chunk($new, 500) as $chunk) {
                DB::table('manpower_allocations')->insertOrIgnore($chunk);
            }

            // Days already in this team, and days someone was taken out of a team.
            $rows()->where(static fn ($q) => $q->whereNotNull('deleted_at')
                ->orWhere(static fn ($own) => $own->where('foreman_id', $foreman->id)->where('project_id', $project->id)))
                ->update([...$choice, 'deleted_at' => null, 'deleted_by' => null]);

            $taken = $this->taken(ManpowerAllocation::query()->where('company_id', $project->company_id)
                ->whereIn('punch_no', $people->pluck('punch_no')->map(strval(...)))
                ->whereIn('work_date', $dates)
                ->where(static fn (Builder $q) => $q->where('foreman_id', '<>', $foreman->id)->orWhere('project_id', '<>', $project->id))
                ->with(['employee', 'supplierWorker', 'foreman', 'project'])->orderBy('work_date')->get());
            $fullyTaken = count(array_filter($taken, static fn (array $t): bool => $t['days'] === count($dates)));

            return ['saved' => $people->count() - $fullyTaken, 'taken' => $taken];
        }, 3);
    }

    /**
     * Takes people out of the team, on this day or from this day on.
     *
     * @param  list<string>  $punchNos
     */
    public function release(User $foreman, Project $project, string $date, array $punchNos, bool $laterToo): int
    {
        return $this->own($foreman, $project)->whereIn('punch_no', $punchNos)
            ->where('work_date', $laterToo ? '>=' : '=', $date)
            ->whereNotIn('work_date', $this->days->lockedDates($foreman, $project, $date))->toBase()
            ->update(['deleted_at' => now(), 'deleted_by' => $foreman->id, 'updated_by' => $foreman->id, 'updated_at' => now()]);
    }

    /**
     * @param  Collection<int, ManpowerAllocation>  $rows
     * @return list<Taken> one line per person
     */
    private function taken(Collection $rows): array
    {
        $out = [];
        foreach ($rows as $r) {
            $key = '#'.$r->punch_no;
            $out[$key] ??= [
                'punch_no' => $r->punch_no,
                'name' => $r->employee->full_name ?? $r->supplierWorker->name ?? $r->punch_no,
                'foreman' => $r->foreman->name, 'project' => $r->project->code, 'days' => 0,
            ];
            $out[$key]['days']++;
        }

        return array_values($out);
    }

    /** @return Builder<ManpowerAllocation> */
    private function own(User $foreman, Project $project): Builder
    {
        return ManpowerAllocation::query()->where('foreman_id', $foreman->id)->where('project_id', $project->id);
    }

    /** @return Builder<AttendanceWorkDay> */
    private function workDays(Project $project, string $date): Builder
    {
        return AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)
            ->onProjects([$project->id])
            ->where(static fn (Builder $q) => $q->whereNotNull('supplier_worker_id')
                ->orWhereHas('employee', static fn (Builder $e) => $e->where('contract_type', ContractType::Labour)));
    }
}
