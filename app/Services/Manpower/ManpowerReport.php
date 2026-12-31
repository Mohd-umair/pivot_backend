<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Enums\ContractType;
use App\Enums\LabourCategory;
use App\Enums\LabourTrade;
use App\Models\AttendanceWorkDay;
use App\Models\ManpowerAllocation;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectZone;
use App\Models\TeamDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Daily Manpower Report of a project: the labour who punched, our own and
 * the suppliers' apart, by foreman, work area (zone), category and trade, with
 * the totals of the month so far. When work areas of the project are part of a
 * package, the people are added up by package too.
 *
 * Only attendance counts. Someone a foreman chose who did not punch is not in
 * it, and someone who punched without a foreman is, under "no team".
 *
 * @phpstan-type Sum array{people: int, minutes: int}
 * @phpstan-type Row array{foreman: string|null, status: string|null, supplier: string|null, zone: string|null, category: string|null, trades: array<string, Sum>, total: Sum}
 * @phpstan-type Day array{date: string, own: Sum, supplier: Sum}
 * @phpstan-type Person array{punch_no: string, name: string, trade: string|null, supplier: string|null, group: string, foreman: string|null, zone: string|null, category: string|null, in_at: string, out_at: string|null, minutes: int|null}
 * @phpstan-type Report array{
 *   rows: list<Row>, own: Sum, supplier: Sum,
 *   categories: list<array{category: string|null, own: Sum, supplier: Sum}>,
 *   packages: list<array{package: string|null, own: Sum, supplier: Sum}>,
 *   trades: array<string, Sum>, people: list<Person>,
 *   teams: array{approved: int, sent: int, returned: int, not_sent: int},
 *   left_out: array{staff: int, unknown: int, no_punch: int, no_project: int}, no_hours: int
 * }
 */
final readonly class ManpowerReport
{
    /** @return Report */
    public function day(Project $project, string $date): array
    {
        $days = self::labour($project, $date, $date)
            ->with(['employee.position', 'supplierWorker.supplier', 'correction'])->orderBy('punch_no')->get();
        $chosen = ManpowerAllocation::query()->where('project_id', $project->id)->where('work_date', $date)->with(['foreman', 'zone.package'])->get()
            ->mapWithKeys(static fn (ManpowerAllocation $a): array => ['#'.$a->punch_no => $a]);
        $statuses = TeamDay::query()->where('project_id', $project->id)->where('work_date', $date)->get()
            ->mapWithKeys(static fn (TeamDay $d): array => [$d->foreman_id => $d->status->value])->all();

        $punchNos = $foremen = [];
        foreach ($chosen as $a) {
            $punchNos[] = $a->punch_no;
            $foremen[$a->foreman_id] = $a->foreman_id;
        }

        // Empty when no work area of the project is part of a package: then nothing is added up by package.
        $packages = [];
        foreach (ProjectPackage::query()->whereIn('id', ProjectZone::query()->where('project_id', $project->id)->whereNotNull('package_id')->select('package_id'))
            ->orderBy('sort_order')->orderBy('id')->get() as $package) {
            $packages[$package->id] = ['package' => $package->name, 'own' => self::nothing(), 'supplier' => self::nothing()];
        }
        $byPackage = $packages !== [];
        $noPackage = ['package' => null, 'own' => self::nothing(), 'supplier' => self::nothing()];

        $rows = $people = $categories = $trades = [];
        $own = $supplier = self::nothing();
        foreach (LabourTrade::cases() as $t) {
            $trades[$t->value] = self::nothing();
        }
        $noTrades = $trades;
        $noHours = 0;
        foreach ($days as $d) {
            $a = $chosen->get('#'.$d->punch_no);
            $who = WorkerInfo::of($d->punch_no, $d->employee, $d->supplierWorker);
            $trade = LabourTrade::fromTitle($who['trade'])->value;
            $minutes = $d->countedMinutes();
            $noHours += $minutes === null ? 1 : 0;
            $side = $d->supplier_worker_id === null ? 'own' : 'supplier';

            $key = implode('|', [$a?->foreman_id, $d->supplierWorker?->labour_supplier_id, $a?->project_zone_id, $a?->category->value]);
            $rows[$key] ??= [
                'foreman' => $a?->foreman->name, 'status' => $a === null ? null : $statuses[$a->foreman_id] ?? 'not_sent',
                'supplier' => $who['supplier'], 'zone' => $a?->zone?->name, 'category' => $a?->category->label(),
                'trades' => $noTrades, 'total' => self::nothing(),
            ];
            $category = $a?->category->value ?? '';
            $categories[$category] ??= ['category' => $a?->category->label(), 'own' => self::nothing(), 'supplier' => self::nothing()];

            self::add($rows[$key]['trades'][$trade], $minutes);
            self::add($rows[$key]['total'], $minutes);
            self::add($categories[$category][$side], $minutes);
            if ($byPackage) {
                $in = $a?->zone?->package_id;
                if ($in !== null && isset($packages[$in])) {
                    self::add($packages[$in][$side], $minutes);
                } else {
                    self::add($noPackage[$side], $minutes);
                }
            }
            self::add($trades[$trade], $minutes);
            $side === 'own' ? self::add($own, $minutes) : self::add($supplier, $minutes);
            $people[] = [
                ...$who, 'group' => LabourTrade::from($trade)->label(),
                'foreman' => $a?->foreman->name, 'zone' => $a?->zone?->name, 'category' => $a?->category->label(),
                'in_at' => $d->countedIn()->toIso8601String(), 'out_at' => $d->isMissingOut() ? null : $d->countedOut()?->toIso8601String(), 'minutes' => $minutes,
            ];
        }

        // Foremen by name, those without a team last; our own people before the suppliers'.
        usort($rows, static fn (array $a, array $b): int => [$a['foreman'] === null, $a['foreman'], $a['supplier'] !== null, $a['supplier'], $a['zone'], $a['category']]
            <=> [$b['foreman'] === null, $b['foreman'], $b['supplier'] !== null, $b['supplier'], $b['zone'], $b['category']]);
        $order = array_flip([...LabourCategory::values(), '']);
        uksort($categories, static fn (string $a, string $b): int => $order[$a] <=> $order[$b]);

        return [
            'rows' => $rows, 'own' => $own, 'supplier' => $supplier,
            'categories' => array_values($categories),
            // The people of an area in no package, and those in no team, come last.
            'packages' => $byPackage ? [...array_values($packages), $noPackage] : [],
            'trades' => $trades, 'people' => $people,
            'teams' => $this->teams($foremen, $statuses),
            'left_out' => $this->leftOut($project, $date, $days, $punchNos),
            'no_hours' => $noHours,
        ];
    }

    /**
     * The days of the month up to this one, for the running totals.
     *
     * @return list<Day> days without any labour are left out
     */
    public function month(Project $project, string $date): array
    {
        $first = CarbonImmutable::parse($date)->startOfMonth()->toDateString();
        /** @var array<string, Day> $days */
        $days = [];
        foreach (self::labour($project, $first, $date)->with('correction')->lazyById(2000) as $d) {
            $day = $d->work_date->toDateString();
            $days[$day] ??= ['date' => $day, 'own' => self::nothing(), 'supplier' => self::nothing()];
            self::add($days[$day][$d->supplier_worker_id === null ? 'own' : 'supplier'], $d->countedMinutes());
        }
        ksort($days);
        $list = [];
        foreach ($days as $day) {
            $list[] = $day;
        }

        return $list;
    }

    /**
     * @param  list<Sum>  $sums
     * @return Sum
     */
    public static function total(array $sums): array
    {
        return ['people' => array_sum(array_column($sums, 'people')), 'minutes' => array_sum(array_column($sums, 'minutes'))];
    }

    /**
     * Labour with attendance at the project.
     *
     * @return Builder<AttendanceWorkDay>
     */
    public static function labour(Project $project, string $from, string $to): Builder
    {
        return self::at($project, $from, $to)
            ->where(static fn (Builder $q) => $q->whereNotNull('supplier_worker_id')
                ->orWhereHas('employee', static fn (Builder $e) => $e->where('contract_type', ContractType::Labour)));
    }

    /**
     * Everyone with attendance at the project. At a gate shared by several
     * projects, someone whose project is not known counts only where a foreman
     * chose them, so that nobody is in two reports.
     *
     * @return Builder<AttendanceWorkDay>
     */
    public static function at(Project $project, string $from, string $to): Builder
    {
        return AttendanceWorkDay::query()->where('company_id', $project->company_id)->whereBetween('work_date', [$from, $to])
            ->where(static fn (Builder $q) => $q->where('project_id', $project->id)
                ->orWhere(static fn (Builder $w) => $w->whereNull('project_id')->whereExists(self::chosenHere($project))));
    }

    private static function chosenHere(Project $project): \Illuminate\Database\Query\Builder
    {
        return DB::table('manpower_allocations AS a')->selectRaw('1')->whereNull('a.deleted_at')->where('a.project_id', $project->id)
            ->whereColumn('a.company_id', 'attendance_work_days.company_id')
            ->whereColumn('a.punch_no', 'attendance_work_days.punch_no')->whereColumn('a.work_date', 'attendance_work_days.work_date');
    }

    /**
     * Who is not in the report, so that the numbers can be explained.
     *
     * @param  Collection<int, AttendanceWorkDay>  $counted
     * @param  list<string>  $chosen
     * @return array{staff: int, unknown: int, no_punch: int, no_project: int}
     */
    private function leftOut(Project $project, string $date, Collection $counted, array $chosen): array
    {
        $here = static fn (): Builder => AttendanceWorkDay::query()->where('company_id', $project->company_id)->where('work_date', $date)->onProjects([$project->id]);
        $punched = $counted->mapWithKeys(static fn (AttendanceWorkDay $d): array => ['#'.$d->punch_no => true])->all();

        return [
            'staff' => $here()->whereHas('employee', static fn (Builder $e) => $e->where('contract_type', ContractType::Staff))->count(),
            'unknown' => $here()->whereNull('employee_id')->whereNull('supplier_worker_id')->count(),
            'no_punch' => count(array_filter($chosen, static fn (string $no): bool => ! isset($punched['#'.$no]))),
            'no_project' => $here()->whereNull('project_id')->whereNotExists(self::chosenHere($project))
                ->where(static fn (Builder $q) => $q->whereNotNull('supplier_worker_id')
                    ->orWhereHas('employee', static fn (Builder $e) => $e->where('contract_type', ContractType::Labour)))->count(),
        ];
    }

    /**
     * @param  array<int, int>  $foremen
     * @param  array<int, string>  $statuses
     * @return array{approved: int, sent: int, returned: int, not_sent: int}
     */
    private function teams(array $foremen, array $statuses): array
    {
        $count = array_count_values(array_map(static fn (int $id): string => $statuses[$id] ?? 'not_sent', $foremen));

        return ['approved' => $count['approved'] ?? 0, 'sent' => $count['sent'] ?? 0, 'returned' => $count['returned'] ?? 0, 'not_sent' => $count['not_sent'] ?? 0];
    }

    /** @return Sum */
    private static function nothing(): array
    {
        return ['people' => 0, 'minutes' => 0];
    }

    /** @param Sum $sum */
    private static function add(array &$sum, ?int $minutes): void
    {
        $sum['people']++;
        $sum['minutes'] += $minutes ?? 0;
    }
}
