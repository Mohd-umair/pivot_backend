<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Project;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only look at the time in / time out that timekeepers write in the ERP
 * (dbo.Employee_Attendance_Detail), next to the BioTime punches of the same
 * days. It decides whether the ERP can fill a missing out punch, and how long
 * the app has to wait for it. Only runs SELECTs, saves nothing, and prints
 * counts only: no names, no remarks.
 *
 *   php artisan erp:attendance            the last 7 days
 *   php artisan erp:attendance --days=14
 *
 * @phpstan-type ErpEntry array{in: int|null, out: int|null, actual_out: int|null, job: string}
 * @phpstan-type PunchEntry array{n: int, first: int, last: int}
 */
#[Signature('erp:attendance {--days=7 : How many days to look at, 1 to 31}')]
#[Description('Show what the ERP attendance holds, when it arrives, and how well it matches the BioTime punches')]
final class CheckErpAttendance extends Command
{
    private const EVENING = 15 * 60;

    private const TOP = 15;

    /** @var array<string, int> */
    private array $counts = [];

    /** @var array<string, array<string, int>> value counts by column */
    private array $values = [];

    public function handle(): int
    {
        $days = max(1, min(31, (int) $this->option('days')));

        try {
            $erp = DB::connection('erp');
            $today = CarbonImmutable::parse((string) $erp->selectOne('SELECT CONVERT(varchar(10), SYSDATETIME(), 23) AS t')->t);
        } catch (Throwable $e) {
            return $this->unreadable('ERP', 'erp:check', $e);
        }
        try {
            $biotime = DB::connection('biotime');
            $biotime->selectOne('SELECT 1 AS ok');
        } catch (Throwable $e) {
            return $this->unreadable('BioTime', 'biotime:check', $e);
        }

        $employees = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->pluck('employee_no')
            ->mapWithKeys(fn (mixed $no): array => [$this->key($no) => true])->all();

        $projects = Project::query()->withoutGlobalScopes()->pluck('code')
            ->mapWithKeys(fn (mixed $code): array => [$this->key($code) => true])->all();

        $arrivals = $yesterday = [];
        for ($day = $today->subDays($days); $day <= $today; $day = $day->addDay()) {
            // One day at a time: about 10,000 people each.
            $rows = $this->erpDay($erp, $day);
            $punches = $this->punchDay($biotime, $day);
            $arrivals[] = [...$this->arrival($day, $rows), count($punches)];
            array_walk($rows, fn (\stdClass $r) => $this->countRow($r, $projects));
            $people = $this->byPerson($rows);
            $this->compareNights($yesterday, $punches);
            if ($day < $today) {
                $this->compare($people, $punches, $employees, $day);
                $yesterday = $this->eveningStarts($people, $punches);
            }
        }

        $this->components->info('1. ERP attendance by day (today is included, to see how late it arrives)');
        $this->table(['Day', 'Lines', 'People', 'With in', 'With out', 'First entered', 'Last entered', 'People in BioTime'], $arrivals);

        $this->showColumns();
        $this->showValues('3. Shifts in the ERP', 'shift', 'Shift');
        $this->showValues('4. Most common in and out times (typed times look round)', 'pair', 'In - out');
        $this->showNight();
        $this->showComparison();
        $this->showOutDifference();
        $this->showOnlyErp();

        return self::SUCCESS;
    }

    /** @return list<\stdClass> */
    private function erpDay(ConnectionInterface $db, CarbonImmutable $day): array
    {
        return array_values($db->select(
            'SELECT d.EmployeeID AS emp, d.ShiftID AS shift, d.JobID AS job, d.CostCategoryID AS category, d.BOQFeeID AS boq, d.MachineID AS machine,
                    CONVERT(varchar(5), d.CheckIn, 108) AS check_in, CONVERT(varchar(5), d.CheckOut, 108) AS check_out,
                    CONVERT(varchar(5), d.BreakIn, 108) AS break_in, CONVERT(varchar(5), d.BreakOut, 108) AS break_out,
                    CONVERT(varchar(16), d.ActualCheckIn, 120) AS actual_in, CONVERT(varchar(16), d.ActualCheckOut, 120) AS actual_out,
                    h.ApprovalStatus AS approval, h.VerificationStatus AS verification,
                    CONVERT(varchar(16), h.DateCreated, 120) AS created
               FROM dbo.Employee_Attendance_Detail d WITH (NOLOCK)
               LEFT JOIN dbo.Employee_Attendance h WITH (NOLOCK) ON h.SysDocID = d.SysDocID AND h.VoucherID = d.VoucherID
              WHERE d.[Date] = ?',
            [$day->toDateString()],
        ));
    }

    /** @return array<string, PunchEntry> first and last punch in minutes of the day, by punch number */
    private function punchDay(ConnectionInterface $db, CarbonImmutable $day): array
    {
        $table = implode('.', array_map(
            static fn (string $part): string => '['.str_replace(']', ']]', $part).']',
            explode('.', (string) config('attendance.table')),
        ));
        $people = [];
        foreach ($db->select(
            "SELECT emp_code AS emp, COUNT(*) AS n, CONVERT(varchar(5), MIN(punch_time), 108) AS first_at, CONVERT(varchar(5), MAX(punch_time), 108) AS last_at
               FROM {$table} WITH (NOLOCK) WHERE punch_time >= ? AND punch_time < ? GROUP BY emp_code",
            [$day->format('Y-m-d\TH:i:s'), $day->addDay()->format('Y-m-d\TH:i:s')],
        ) as $r) {
            $people[$this->key($r->emp)] = ['n' => (int) $r->n, 'first' => $this->minutes($r->first_at), 'last' => $this->minutes($r->last_at)];
        }

        return $people;
    }

    /**
     * @param  list<\stdClass>  $rows
     * @return list<string|int>
     */
    private function arrival(CarbonImmutable $day, array $rows): array
    {
        $created = array_filter(array_map(static fn (\stdClass $r): string => (string) $r->created, $rows));

        return [
            $day->format('D Y-m-d'),
            count($rows),
            count(array_unique(array_map(fn (\stdClass $r): string => $this->key($r->emp), $rows))),
            count(array_filter($rows, fn (\stdClass $r): bool => $this->isTime($r->check_in))),
            count(array_filter($rows, fn (\stdClass $r): bool => $this->isTime($r->check_out))),
            $created === [] ? '-' : min($created),
            $created === [] ? '-' : max($created),
        ];
    }

    /** @param array<string, bool> $projects */
    private function countRow(\stdClass $r, array $projects): void
    {
        $this->add('lines');
        $job = trim((string) $r->job);
        if ($job !== '') {
            isset($projects[$this->key($job)]) ? $this->add('job_known') : $this->addValue('job_unknown', $job);
        }
        foreach (['check_in', 'check_out', 'break_in', 'break_out', 'actual_in', 'actual_out', 'shift', 'job', 'category', 'boq', 'machine'] as $column) {
            $value = trim((string) $r->{$column});
            if ($value !== '') {
                $this->add($value === '00:00' ? "{$column}:zero" : $column);
            }
        }
        foreach (['in', 'out'] as $side) {
            if ($this->isTime($r->{"check_{$side}"}) && substr((string) $r->{"actual_{$side}"}, 11, 5) === $r->{"check_{$side}"}) {
                $this->add("same_{$side}");
            }
        }

        $this->addValue('shift', trim((string) $r->shift) ?: '(empty)');
        $this->addValue('category', trim((string) $r->category) ?: '(empty)');
        $this->addValue('approval', 'approval '.($r->approval ?? '(empty)').', verification '.($r->verification ?? '(empty)'));

        if ($this->isTime($r->check_in) && $this->isTime($r->check_out)) {
            $this->addValue('pair', "{$r->check_in} - {$r->check_out}");
            if ($this->minutes($r->check_in) >= self::EVENING || $this->minutes($r->check_out) < $this->minutes($r->check_in)) {
                $this->add('night');
                $this->addValue('night_job', trim((string) $r->job) ?: '(no project)');
                $this->addValue('night_pair', "{$r->check_in} - {$r->check_out}");
            }
        }
    }

    /**
     * One entry per person; a line with both times wins over one without.
     *
     * @param  list<\stdClass>  $rows
     * @return array<string, ErpEntry>
     */
    private function byPerson(array $rows): array
    {
        $people = [];
        foreach ($rows as $r) {
            $key = $this->key($r->emp);
            $entry = [
                'in' => $this->isTime($r->check_in) ? $this->minutes($r->check_in) : null,
                'out' => $this->isTime($r->check_out) ? $this->minutes($r->check_out) : null,
                'actual_out' => (string) $r->actual_out === '' ? null : $this->minutes(substr((string) $r->actual_out, 11, 5)),
                'job' => trim((string) $r->job) ?: '(no project)',
            ];
            if (isset($people[$key])) {
                $this->add('extra_lines');
                if ($people[$key]['in'] !== null && $people[$key]['out'] !== null) {
                    continue;
                }
            }
            $people[$key] = $entry;
        }

        return $people;
    }

    /**
     * @param  array<string, ErpEntry>  $erp
     * @param  array<string, PunchEntry>  $punches
     * @param  array<string, bool>  $employees
     */
    private function compare(array $erp, array $punches, array $employees, CarbonImmutable $day): void
    {
        foreach ($punches as $key => $p) {
            $entry = $erp[$key] ?? null;
            $has = match (true) {
                $entry === null => 'no_line',
                $entry['in'] !== null && $entry['out'] !== null => 'both',
                default => 'part',
            };
            if (! isset($employees[$key])) {
                $this->add("unknown:{$has}");
            }
            if ($p['n'] === 1 || $p['last'] - $p['first'] < 60) {
                $this->add('missing');
                $this->add("missing:{$has}");

                continue;
            }
            $this->add('full');
            $this->add("full:{$has}");
            // A night shift crosses midnight, so its punches of one calendar day are not one shift.
            if ($has === 'both' && $entry['in'] < self::EVENING && $entry['out'] > $entry['in']) {
                $this->add('compared');
                $this->add('in:'.$this->distance($entry['in'] - $p['first']));
                $this->add('out:'.$this->distance($entry['out'] - $p['last']));
                if (abs($entry['out'] - $p['last']) > 60) {
                    $this->countOutDifference($entry, $p, $day);
                }
            }
        }
        foreach (array_diff_key($erp, $punches) as $e) {
            if ($e['in'] !== null || $e['out'] !== null) {
                $this->add('only_erp');
                $this->addValue('only_erp_job', $e['job']);
                $this->addValue('only_erp_pair', $this->clock($e['in']).' - '.$this->clock($e['out']));
            }
        }
    }

    /**
     * @param  ErpEntry  $erp
     * @param  PunchEntry  $punch
     */
    private function countOutDifference(array $erp, array $punch, CarbonImmutable $day): void
    {
        $this->add('far');
        $this->add($erp['out'] > $punch['last'] ? 'far:later' : 'far:earlier');
        $this->add($punch['n'] === 2 ? 'far:two' : 'far:more');
        if ($erp['actual_out'] !== null) {
            $this->add(abs($erp['actual_out'] - $punch['last']) <= 5 ? 'far:actual_punch' : 'far:actual_other');
        }
        $this->addValue('far_hour', sprintf('%02d:00', intdiv($punch['last'], 60)));
        $this->addValue('far_out', $this->clock($erp['out']));
        $this->addValue('far_day', $day->format('D Y-m-d'));
        $this->addValue('far_job', $erp['job']);
    }

    /**
     * People whose first punch of the day was in the evening, with their ERP line.
     *
     * @param  array<string, ErpEntry>  $erp
     * @param  array<string, PunchEntry>  $punches
     * @return array<string, ErpEntry|null>
     */
    private function eveningStarts(array $erp, array $punches): array
    {
        $starts = [];
        foreach ($punches as $key => $p) {
            if ($p['first'] >= self::EVENING) {
                $starts[$key] = $erp[$key] ?? null;
            }
        }

        return $starts;
    }

    /**
     * @param  array<string, ErpEntry|null>  $yesterday  evening starts
     * @param  array<string, PunchEntry>  $punches  the next day
     */
    private function compareNights(array $yesterday, array $punches): void
    {
        foreach ($yesterday as $key => $erp) {
            if (($punches[$key]['first'] ?? self::EVENING) < 10 * 60) {
                $this->addValue('evening', $erp === null ? 'Not in ERP' : $this->clock($erp['in']).' - '.$this->clock($erp['out']));
                $this->addValue('evening_job', $erp['job'] ?? 'Not in ERP');
            }
        }
    }

    private function showColumns(): void
    {
        $this->components->info('2. Which ERP columns are filled, of '.$this->count('lines').' lines');
        $this->table(['Column', 'Filled', 'Holds 00:00'], array_map(
            fn (string $column, string $name): array => [$name, $this->count($column), $this->count("{$column}:zero")],
            ['check_in', 'check_out', 'actual_in', 'actual_out', 'break_in', 'break_out', 'shift', 'job', 'category', 'boq', 'machine'],
            ['CheckIn', 'CheckOut', 'ActualCheckIn', 'ActualCheckOut', 'BreakIn', 'BreakOut', 'ShiftID', 'JobID', 'CostCategoryID', 'BOQFeeID', 'MachineID'],
        ));
        $this->line("CheckIn is the same time as ActualCheckIn on {$this->count('same_in')} line(s), CheckOut as ActualCheckOut on {$this->count('same_out')}.");
        $this->line("Extra lines for a person who already has one on that day: {$this->count('extra_lines')} (today not counted).");
        $this->showValues('Cost categories', 'category', 'CostCategoryID');
        $this->showValues('Approval of the attendance sheets', 'approval', 'Status numbers');
    }

    private function showNight(): void
    {
        $this->components->info('5. Night shift in the ERP (in from 15:00, or out earlier than in)');
        $this->line("{$this->count('night')} line(s).");
        $this->showValues('Night shift by project', 'night_job', 'JobID');
        $this->showValues('Night shift times', 'night_pair', 'In - out');
    }

    private function showComparison(): void
    {
        $this->components->info('6. BioTime person-days, and what the ERP has for the same person and day (today not counted)');
        $row = fn (string $label, string $key): array => [
            $label,
            $this->count("{$key}:both") + $this->count("{$key}:part") + $this->count("{$key}:no_line"),
            $this->count("{$key}:both"), $this->count("{$key}:part"), $this->count("{$key}:no_line"),
        ];
        $this->table(['BioTime', 'Person-days', 'ERP has in and out', 'ERP has only one', 'Not in ERP'], [
            $row('In and out', 'full'),
            $row('Out (or in) missing', 'missing'),
            $row('Number not in our employee list', 'unknown'),
        ]);
        $this->line("{$this->count('only_erp')} person-day(s) have a time in the ERP but no punch at all.");

        $this->components->info("7. ERP time against the punch, on {$this->count('compared')} day shift(s) where both have in and out");
        $labels = ['0-5' => 'Within 5 minutes', '6-30' => '6 to 30 minutes', '31-60' => '31 to 60 minutes', '61+' => 'More than 1 hour'];
        $this->table(['Difference', 'In', 'Out'], array_map(
            fn (string $key, string $label): array => [$label, $this->count("in:{$key}"), $this->count("out:{$key}")],
            array_keys($labels), array_values($labels),
        ));
    }

    private function showOutDifference(): void
    {
        $this->components->info("8. The {$this->count('far')} day(s) where the ERP out is more than 1 hour from the last punch");
        $this->table(['What', 'Days'], [
            ['ERP out is later than the last punch', $this->count('far:later')],
            ['ERP out is earlier than the last punch', $this->count('far:earlier')],
            ['The person punched 2 times', $this->count('far:two')],
            ['The person punched 3 times or more', $this->count('far:more')],
            ['ERP ActualCheckOut is the last punch', $this->count('far:actual_punch')],
            ['ERP ActualCheckOut is another time', $this->count('far:actual_other')],
        ]);
        $this->showValues('Hour of their last punch', 'far_hour', 'Hour');
        $this->showValues('Their out in the ERP', 'far_out', 'CheckOut');
        $this->showValues('By day', 'far_day', 'Day');
        $this->showValues('By project', 'far_job', 'JobID');
    }

    private function showOnlyErp(): void
    {
        $this->components->info("9. The {$this->count('only_erp')} person-day(s) in the ERP without any punch");
        $this->showValues('By project', 'only_erp_job', 'JobID');
        $this->showValues('Their times in the ERP', 'only_erp_pair', 'In - out');

        $this->components->info('10. People who first punched after 15:00 and again before 10:00 the next day (night shift, or a forgotten punch)');
        $this->showValues('Their times in the ERP', 'evening', 'In - out');
        $this->showValues('By project', 'evening_job', 'JobID');

        $this->components->info("11. ERP projects: {$this->count('job_known')} line(s) have a JobID that is a project code in this app");
        $this->showValues('JobIDs that are not', 'job_unknown', 'JobID');
    }

    private function showValues(string $title, string $group, string $header): void
    {
        $values = $this->values[$group] ?? [];
        arsort($values);
        $this->components->info($title.(count($values) > self::TOP ? ' (top '.self::TOP.' of '.count($values).')' : ''));
        $this->table([$header, 'Lines'], array_map(
            static fn (int|string $value, int $n): array => [(string) $value, $n],
            array_keys(array_slice($values, 0, self::TOP, true)), array_slice($values, 0, self::TOP),
        ));
    }

    private function unreadable(string $name, string $command, Throwable $e): int
    {
        $this->components->error("Could not read {$name}. Run `php artisan {$command}` first.");
        $this->line($e->getMessage());

        return self::FAILURE;
    }

    /** The "#" keeps PHP from turning "70001" into a number. */
    private function key(mixed $number): string
    {
        return '#'.mb_strtoupper(trim((string) $number));
    }

    /** 00:00 is how an empty time can be stored, so it does not count as a time. */
    private function isTime(?string $time): bool
    {
        return $time !== null && $time !== '' && $time !== '00:00';
    }

    private function clock(?int $minutes): string
    {
        return $minutes === null ? 'none' : sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function minutes(string $time): int
    {
        return (int) substr($time, 0, 2) * 60 + (int) substr($time, 3, 2);
    }

    private function distance(int $minutes): string
    {
        return match (true) {
            abs($minutes) <= 5 => '0-5',
            abs($minutes) <= 30 => '6-30',
            abs($minutes) <= 60 => '31-60',
            default => '61+',
        };
    }

    private function add(string $key, int $n = 1): void
    {
        $this->counts[$key] = $this->count($key) + $n;
    }

    private function addValue(string $group, string $value): void
    {
        $this->values[$group][$value] = ($this->values[$group][$value] ?? 0) + 1;
    }

    private function count(string $key): int
    {
        return $this->counts[$key] ?? 0;
    }
}
