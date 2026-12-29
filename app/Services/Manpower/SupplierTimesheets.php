<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\DifferenceKind;
use App\Models\AttendanceWorkDay;
use App\Models\LabourSupplier;
use App\Models\Project;
use App\Models\SupplierTimesheet;
use App\Models\SupplierWorker;
use App\Models\TimesheetSettlement;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Compares the monthly timesheet of a labour supplier with our attendance,
 * worker by worker and day by day. Our attendance always counts; the timesheet
 * only shows where the two differ.
 *
 * @phpstan-type Row array{punch_no: string, name: string, days: array<int, int>}
 * @phpstan-type Difference array{day: int, kind: string, theirs: int|null, ours: int|null, elsewhere: string|null}
 * @phpstan-type Side array{days: int, minutes: int}
 * @phpstan-type Worker array{
 *   punch_no: string, name: string, trade: string|null, note: string|null, theirs: Side, ours: Side,
 *   differences: list<Difference>, settled: array{reason: string, by: string|null, at: string}|null
 * }
 * @phpstan-type Summary array{
 *   id: string, supplier: string, timesheet: array{file: string, by: string|null, at: string}|null,
 *   workers: int, theirs: Side, ours: Side, open: int, settled: int, people: list<Worker>
 * }
 */
final readonly class SupplierTimesheets
{
    /** Hours above our attendance by up to this many minutes are not a difference. */
    public const int TOLERANCE = 30;

    public function __construct(private ClosedMonths $closed) {}

    /** @return list<Summary> every supplier with attendance or a timesheet in this month, by name */
    public function month(Project $project, string $month): array
    {
        [$from, $to] = self::range($month);
        $sheets = SupplierTimesheet::query()->where('project_id', $project->id)->where('month', $month)->with('author')->get()->keyBy('labour_supplier_id');
        $worked = SupplierWorker::query()->withTrashed()
            ->whereIn('id', ManpowerReport::at($project, $from, $to)->whereNotNull('supplier_worker_id')->select('supplier_worker_id'))
            ->distinct()->pluck('labour_supplier_id');

        $list = [];
        foreach (LabourSupplier::query()->withTrashed()->whereIn('id', $worked->merge($sheets->keys()))->orderBy('name')->get() as $supplier) {
            $sheet = $sheets->get($supplier->id);
            $people = $this->compare($project, $supplier, $month, $sheet?->workers);
            $list[] = [
                'id' => $supplier->public_id,
                'supplier' => $supplier->name,
                'timesheet' => $sheet === null ? null : ['file' => $sheet->file_name, 'by' => $sheet->author?->name, 'at' => $sheet->created_at->toIso8601String()],
                'workers' => count($people),
                'theirs' => self::sum(array_column($people, 'theirs')),
                'ours' => self::sum(array_column($people, 'ours')),
                'open' => self::openCount($people),
                'settled' => count(array_filter($people, static fn (array $p): bool => $p['settled'] !== null)),
                'people' => $people,
            ];
        }

        return $list;
    }

    /**
     * @param  list<Row>|null  $rows  the timesheet; null = none yet, so nothing can differ
     * @return list<Worker> those with an open difference first
     */
    public function compare(Project $project, LabourSupplier $supplier, string $month, ?array $rows): array
    {
        [$from, $to] = self::range($month);
        $today = BusinessDate::today();
        $theirs = [];
        foreach ($rows ?? [] as $row) {
            $theirs['#'.$row['punch_no']] = $row;
        }
        $numbers = array_map(strval(...), array_column($rows ?? [], 'punch_no'));

        /** @var array<string, array<int, int|null>> $ours by punch number and day */
        $ours = [];
        $people = [];
        foreach (ManpowerReport::at($project, $from, $to)
            ->where(static fn (Builder $q) => $q->whereIn('punch_no', $numbers)
                ->orWhereIn('supplier_worker_id', SupplierWorker::query()->withTrashed()->where('labour_supplier_id', $supplier->id)->select('id')))
            ->with(['correction', 'employee.position', 'supplierWorker.supplier'])->get() as $d) {
            $ours['#'.$d->punch_no][$d->work_date->day] = $d->countedMinutes();
            $people['#'.$d->punch_no] = WorkerInfo::of($d->punch_no, $d->employee, $d->supplierWorker);
        }
        $known = SupplierWorker::query()->where('company_id', $project->company_id)->whereIn('punch_no', $numbers)->with('supplier')->get()
            ->mapWithKeys(static fn (SupplierWorker $w): array => ['#'.$w->punch_no => $w])->all();
        $employees = DB::table('employees')->whereNull('deleted_at')->where('company_id', $project->company_id)->whereIn('employee_no', $numbers)->pluck('employee_no')
            ->mapWithKeys(static fn (mixed $no): array => ['#'.mb_strtoupper((string) $no) => true])->all();
        $elsewhere = AttendanceWorkDay::query()->where('company_id', $project->company_id)->whereBetween('work_date', [$from, $to])->whereIn('punch_no', $numbers)
            ->with('project')->get()
            ->mapWithKeys(static fn (AttendanceWorkDay $d): array => ["#{$d->punch_no}|{$d->work_date->day}" => $d->project->code ?? 'another site'])->all();
        $settled = TimesheetSettlement::query()->where('project_id', $project->id)->where('labour_supplier_id', $supplier->id)->where('month', $month)
            ->with('author')->orderBy('id')->get()->mapWithKeys(static fn (TimesheetSettlement $s): array => ['#'.$s->punch_no => $s])->all();

        $list = [];
        foreach (array_keys($theirs + $ours) as $key) {
            $a = $theirs[$key]['days'] ?? [];
            $b = $ours[$key] ?? [];
            $differences = [];
            for ($day = 1; $rows !== null && $day <= 31; $day++) {
                $kind = match (true) {
                    // Today is not over: our side can still change.
                    $month.'-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT) >= $today => null,
                    isset($a[$day]) && ! array_key_exists($day, $b) => DifferenceKind::NoPunch,
                    ! isset($a[$day]) && array_key_exists($day, $b) => DifferenceKind::NotInTimesheet,
                    isset($a[$day]) && $b[$day] === null => DifferenceKind::NoOut,
                    isset($a[$day]) && $a[$day] > $b[$day] + self::TOLERANCE => DifferenceKind::MoreHours,
                    default => null,
                };
                if ($kind !== null) {
                    $differences[] = [
                        'day' => $day, 'kind' => $kind->value, 'theirs' => $a[$day] ?? null, 'ours' => $b[$day] ?? null,
                        'elsewhere' => $kind === DifferenceKind::NoPunch ? $elsewhere["{$key}|{$day}"] ?? null : null,
                    ];
                }
            }
            $punchNo = substr($key, 1);
            $worker = $known[$key] ?? null;
            $who = $people[$key] ?? WorkerInfo::of($punchNo, null, $worker);
            if ($who['name'] === $punchNo && ($theirs[$key]['name'] ?? '') !== '') {
                $who['name'] = $theirs[$key]['name'];
            }
            $s = $settled[$key] ?? null;
            $list[] = [
                'punch_no' => $punchNo, 'name' => $who['name'], 'trade' => $who['trade'],
                'note' => match (true) {
                    ! isset($theirs[$key]) || $worker?->labour_supplier_id === $supplier->id => null,
                    isset($employees[$key]) => 'This is the number of a Pivot employee.',
                    $worker !== null => "In our list this worker belongs to {$worker->supplier->name}.",
                    default => 'This number is not in the list of supplier workers.',
                },
                'theirs' => ['days' => count($a), 'minutes' => array_sum($a)],
                'ours' => ['days' => count($b), 'minutes' => (int) array_sum($b)],
                'differences' => $differences,
                'settled' => $s === null || $differences === [] || $s->differences !== self::signature($differences) ? null
                    : ['reason' => $s->reason, 'by' => $s->author?->name, 'at' => $s->created_at->toIso8601String()],
            ];
        }
        usort($list, static fn (array $x, array $y): int => [self::isOpen($y), $y['settled'] !== null, $x['punch_no']] <=> [self::isOpen($x), $x['settled'] !== null, $y['punch_no']]);

        return $list;
    }

    /** @param list<Row> $rows */
    public function save(Project $project, LabourSupplier $supplier, string $month, string $fileName, array $rows): void
    {
        DB::transaction(function () use ($project, $supplier, $month, $fileName, $rows): void {
            $this->closed->check($project->id, $month);
            $of = ['project_id' => $project->id, 'labour_supplier_id' => $supplier->id, 'month' => $month];
            SupplierTimesheet::query()->where($of)->get()->each->delete();
            SupplierTimesheet::query()->create([...$of, 'file_name' => mb_substr($fileName, 0, 255), 'workers' => $rows]);
        });
    }

    public function find(Project $project, LabourSupplier $supplier, string $month): ?SupplierTimesheet
    {
        return SupplierTimesheet::query()->where('project_id', $project->id)->where('labour_supplier_id', $supplier->id)->where('month', $month)->with('author')->first();
    }

    /**
     * Our attendance stays as it is and the reason is kept.
     *
     * @param  int  $seen  how many differences the user saw
     * @return bool false = the differences are other ones now
     */
    public function settle(Project $project, LabourSupplier $supplier, string $month, string $punchNo, int $seen, string $reason): bool
    {
        return DB::transaction(function () use ($project, $supplier, $month, $punchNo, $seen, $reason): bool {
            $this->closed->check($project->id, $month);
            foreach ($this->compare($project, $supplier, $month, $this->find($project, $supplier, $month)?->workers) as $p) {
                if ($p['punch_no'] === $punchNo && self::isOpen($p) && count($p['differences']) === $seen) {
                    TimesheetSettlement::query()->create([
                        'project_id' => $project->id, 'labour_supplier_id' => $supplier->id, 'month' => $month, 'punch_no' => $punchNo,
                        'differences' => self::signature($p['differences']), 'reason' => $reason,
                    ]);

                    return true;
                }
            }

            return false;
        });
    }

    /** @param list<Worker> $people */
    public static function openCount(array $people): int
    {
        return count(array_filter($people, self::isOpen(...)));
    }

    /** @return array{string, string} first and last day */
    public static function range(string $month): array
    {
        $first = CarbonImmutable::parse("{$month}-01");

        return [$first->toDateString(), $first->endOfMonth()->toDateString()];
    }

    /** @param Worker $worker */
    private static function isOpen(array $worker): bool
    {
        return $worker['differences'] !== [] && $worker['settled'] === null;
    }

    /**
     * @param  list<Difference>  $differences
     * @return list<array{int, string, int|null, int|null}>
     */
    private static function signature(array $differences): array
    {
        return array_map(static fn (array $d): array => [$d['day'], $d['kind'], $d['theirs'], $d['ours']], $differences);
    }

    /**
     * @param  list<Side>  $sides
     * @return Side
     */
    private static function sum(array $sides): array
    {
        return ['days' => array_sum(array_column($sides, 'days')), 'minutes' => array_sum(array_column($sides, 'minutes'))];
    }
}
