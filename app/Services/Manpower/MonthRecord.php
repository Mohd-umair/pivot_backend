<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\CorrectionKind;
use App\Enums\TeamDayStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\AttendanceCorrection;
use App\Models\ManpowerMonth;
use App\Models\Project;
use App\Models\TeamDay;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The manpower record of a month: man-days and hours of every worker, what is
 * still open, and the confirmation by the site. The final report is made from
 * the record as it was confirmed, so it never changes afterwards.
 *
 * @phpstan-import-type Sum from ManpowerReport
 * @phpstan-import-type Day from ManpowerReport
 * @phpstan-import-type Summary from SupplierTimesheets
 *
 * @phpstan-type Person array{punch_no: string, name: string, trade: string|null, supplier: string|null, days: array<int, int|null>}
 * @phpstan-type Open array{teams_sent: int, teams_returned: int, teams_not_sent: int, no_hours: int, no_team: int, no_timesheet: list<string>, differences: int}
 * @phpstan-type Record array{own: Sum, supplier: Sum, days: list<Day>, people: list<Person>, suppliers: list<Summary>, open: Open}
 */
final readonly class MonthRecord
{
    public function __construct(private SupplierTimesheets $timesheets, private ClosedMonths $closed) {}

    /** @return Record */
    public function build(Project $project, string $month): array
    {
        [$from, $to] = SupplierTimesheets::range($month);
        $chosen = DB::table('manpower_allocations')->whereNull('deleted_at')->where('project_id', $project->id)->whereBetween('work_date', [$from, $to]);
        $inTeam = [];
        foreach ((clone $chosen)->select(['punch_no', 'work_date'])->cursor() as $a) {
            $inTeam["{$a->punch_no}|".substr((string) $a->work_date, 0, 10)] = true;
        }
        foreach (AttendanceCorrection::query()->where('project_id', $project->id)->where('kind', CorrectionKind::NoTeam)->whereBetween('work_date', [$from, $to])->get() as $c) {
            $inTeam["{$c->punch_no}|{$c->work_date->toDateString()}"] = true;
        }

        $none = ['people' => 0, 'minutes' => 0];
        /** @var array<string, Day> $days */
        $days = [];
        /** @var array<string, Person> $people */
        $people = [];
        $noHours = $noTeam = 0;
        foreach (ManpowerReport::labour($project, $from, $to)->with(['correction', 'employee.position', 'supplierWorker.supplier'])->lazyById(2000) as $d) {
            $date = $d->work_date->toDateString();
            $minutes = $d->countedMinutes();
            $side = $d->supplier_worker_id === null ? 'own' : 'supplier';
            $days[$date] ??= ['date' => $date, 'own' => $none, 'supplier' => $none];
            $days[$date][$side]['people']++;
            $days[$date][$side]['minutes'] += $minutes ?? 0;
            $people['#'.$d->punch_no] ??= [...WorkerInfo::of($d->punch_no, $d->employee, $d->supplierWorker), 'days' => []];
            $people['#'.$d->punch_no]['days'][$d->work_date->day] = $minutes;
            $noHours += $minutes === null ? 1 : 0;
            $noTeam += isset($inTeam["{$d->punch_no}|{$date}"]) ? 0 : 1;
        }
        ksort($days);
        usort($people, static fn (array $a, array $b): int => [$a['supplier'] !== null, $a['supplier'], $a['punch_no']] <=> [$b['supplier'] !== null, $b['supplier'], $b['punch_no']]);
        $list = [];
        foreach ($days as $day) {
            $list[] = $day;
        }

        $suppliers = $this->timesheets->month($project, $month);
        $statuses = TeamDay::query()->where('project_id', $project->id)->whereBetween('work_date', [$from, $to])->get()
            ->mapWithKeys(static fn (TeamDay $t): array => ["{$t->foreman_id}|{$t->work_date->toDateString()}" => $t->status->value])->all();
        $teams = [TeamDayStatus::Sent->value => 0, TeamDayStatus::Returned->value => 0, TeamDayStatus::Approved->value => 0, 'not_sent' => 0];
        foreach ($chosen->select(['foreman_id', 'work_date'])->distinct()->get() as $t) {
            $teams[$statuses["{$t->foreman_id}|".substr((string) $t->work_date, 0, 10)] ?? 'not_sent']++;
        }

        return [
            'own' => ManpowerReport::total(array_column($list, 'own')),
            'supplier' => ManpowerReport::total(array_column($list, 'supplier')),
            'days' => $list,
            'people' => $people,
            'suppliers' => $suppliers,
            'open' => [
                'teams_sent' => $teams[TeamDayStatus::Sent->value], 'teams_returned' => $teams[TeamDayStatus::Returned->value], 'teams_not_sent' => $teams['not_sent'],
                'no_hours' => $noHours, 'no_team' => $noTeam,
                'no_timesheet' => array_values(array_map(static fn (array $s): string => $s['supplier'], array_filter($suppliers, static fn (array $s): bool => $s['timesheet'] === null))),
                'differences' => array_sum(array_column($suppliers, 'open')),
            ],
        ];
    }

    /** The confirmation that holds now; null = the month is open. */
    public function confirmed(Project $project, string $month): ?ManpowerMonth
    {
        return ManpowerMonth::query()->where('project_id', $project->id)->where('month', $month)->whereNull('reopened_at')->with('author')->latest('id')->first();
    }

    /**
     * Closes the month with the record as it is now. Differences with a
     * supplier must be settled first; anything else open needs a note.
     *
     * @param  array{int, int}  $seen  man-days and minutes on the user's screen
     * @return bool false = the numbers are not the ones the user saw
     */
    public function confirm(Project $project, string $month, array $seen, ?string $note): bool
    {
        return DB::transaction(function () use ($project, $month, $seen, $note): bool {
            $this->closed->check($project->id, $month);
            $record = $this->build($project, $month);
            $all = ManpowerReport::total([$record['own'], $record['supplier']]);
            if ([$all['people'], $all['minutes']] !== $seen) {
                return false;
            }
            if ($all['people'] === 0) {
                throw new DomainRuleViolation('Nobody worked at this project in this month, so there is nothing to confirm.');
            }
            if ($record['open']['differences'] > 0) {
                throw new DomainRuleViolation('Settle the differences with the suppliers\' timesheets first.');
            }
            if ($note === null && self::isOpen($record['open'])) {
                throw new DomainRuleViolation('Some things are still open. Write why the month can be confirmed anyway.');
            }
            ManpowerMonth::query()->create(['project_id' => $project->id, 'month' => $month, 'record' => $record, 'note' => $note]);

            return true;
        });
    }

    /** Opens the month again. The confirmation stays on record. */
    public function reopen(ManpowerMonth $confirmed, User $by, string $reason): void
    {
        $confirmed->forceFill(['reopened_at' => now(), 'reopened_by' => $by->id, 'reopen_reason' => $reason])->save();
    }

    /** @param Open $open */
    private static function isOpen(array $open): bool
    {
        return array_filter($open) !== [];
    }
}
