<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only look at the punches, to decide how working hours are counted and
 * which punch numbers belong to supplier workers. Only runs SELECTs, saves
 * nothing and shows no names. Today is left out because it is not finished.
 *
 *   php artisan biotime:hours            the last 7 full days
 *   php artisan biotime:hours --days=14  the last 14 full days
 */
#[Signature('biotime:hours {--days=7 : Look at the last N full days (1-31)}')]
#[Description('Show how people punch (in/out, hours, night shift) and which punch numbers are not our employees')]
final class CheckBiotimeHours extends Command
{
    private string $since = '';

    private string $until = '';

    public function handle(): int
    {
        try {
            $db = DB::connection('biotime');
            $now = (string) $db->selectOne('SELECT CONVERT(varchar(19), SYSDATETIME(), 120) AS t')->t;
        } catch (Throwable $e) {
            $this->components->error('Could not read BioTime. Run `php artisan biotime:check` first.');
            $this->line($e->getMessage());

            return self::FAILURE;
        }

        $days = max(1, min(31, (int) $this->option('days')));
        $today = CarbonImmutable::parse($now)->startOfDay();
        $this->since = $today->subDays($days)->format('Y-m-d\TH:i:s');
        $this->until = $today->format('Y-m-d\TH:i:s');
        $this->components->info("Punches of {$days} full day(s), up to yesterday");

        $this->showInOut($db);
        $this->showPunchesPerDay($db);
        $this->showClock($db);
        $this->showNightShift($db);
        $this->showUnknownNumbers($db);

        return self::SUCCESS;
    }

    /** 1. Does the machine say whether a punch is IN or OUT? */
    private function showInOut(ConnectionInterface $db): void
    {
        $this->components->info('1. In / out mark on the punches (BioTime: 0 = in, 1 = out)');

        try {
            $rows = $db->select(
                "SELECT COALESCE(CONVERT(varchar(20), punch_state), 'empty') AS state, COUNT(*) AS punches
                   FROM {$this->from()}
                  WHERE punch_time >= ? AND punch_time < ?
                  GROUP BY punch_state ORDER BY COUNT(*) DESC",
                [$this->since, $this->until],
            );
        } catch (Throwable) {
            $this->components->warn('This BioTime has no punch_state column.');

            return;
        }

        $this->print(['Mark', 'Punches'], $rows);
    }

    /** 2. How many punches a person makes in a day, and the hours between the first and the last. */
    private function showPunchesPerDay(ConnectionInterface $db): void
    {
        $this->components->info('2. Punches per person per day');
        $this->print(['Punches', 'Person-days', 'Average hours, first to last'], $db->select(
            "WITH d AS ({$this->personDays()}), g AS (
                SELECT CASE WHEN n = 1 THEN '1 punch only'
                            WHEN DATEDIFF(minute, first_at, last_at) < 60 THEN '2 or more, all within 1 hour'
                            WHEN n = 2 THEN '2 punches'
                            ELSE '3 or more' END AS label,
                       DATEDIFF(minute, first_at, last_at) AS minutes
                  FROM d)
             SELECT label, COUNT(*) AS days, CAST(AVG(minutes) / 60.0 AS decimal(5, 1)) AS hours
               FROM g GROUP BY label ORDER BY label",
            [$this->since, $this->until],
        ));
    }

    /** 3. The hour of the first and of the last punch, for people with at least one hour between them. */
    private function showClock(ConnectionInterface $db): void
    {
        $this->components->info('3. Hour of the first and the last punch');
        $this->print(['Hour', 'First punch', 'Last punch'], $db->select(
            "WITH d AS ({$this->personDays()}), h AS (
                SELECT DATEPART(hour, first_at) AS hour, 1 AS f, 0 AS l FROM d WHERE DATEDIFF(minute, first_at, last_at) >= 60
                UNION ALL
                SELECT DATEPART(hour, last_at), 0, 1 FROM d WHERE DATEDIFF(minute, first_at, last_at) >= 60)
             SELECT RIGHT('0' + CONVERT(varchar(2), hour), 2) + ':00' AS hour, SUM(f) AS first_punch, SUM(l) AS last_punch
               FROM h GROUP BY hour ORDER BY hour",
            [$this->since, $this->until],
        ));
    }

    /** 4. A day that starts in the evening, with the next punch early the next morning, looks like a night shift. */
    private function showNightShift(ConnectionInterface $db): void
    {
        $row = $db->selectOne(
            "WITH d AS ({$this->personDays()}), s AS (
                SELECT emp, work_day, first_at,
                       LEAD(work_day) OVER (PARTITION BY emp ORDER BY work_day) AS next_day,
                       LEAD(first_at) OVER (PARTITION BY emp ORDER BY work_day) AS next_first
                  FROM d)
             SELECT COUNT(DISTINCT emp) AS people FROM s
              WHERE DATEPART(hour, first_at) >= 15
                AND next_day = DATEADD(day, 1, work_day) AND DATEPART(hour, next_first) < 10",
            [$this->since, $this->until],
        );

        $this->components->info('4. Night shift');
        $this->line("At least {$row->people} people started in the evening and punched again early the next morning.");
        $this->newLine();
    }

    /** 5. Punch numbers that are not in our employee list: maybe supplier workers. */
    private function showUnknownNumbers(ConnectionInterface $db): void
    {
        $ours = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->pluck('employee_no')
            ->mapWithKeys(static fn (mixed $no): array => ['#'.mb_strtoupper(trim((string) $no)) => true]);

        /** @var list<object{emp: string, device: string, days: int|string}> $rows */
        $rows = $db->select(
            "SELECT UPPER(LTRIM(RTRIM(emp_code))) AS emp, COALESCE(MAX(terminal_alias), '?') AS device,
                    COUNT(DISTINCT CONVERT(date, punch_time)) AS days
               FROM {$this->from()}
              WHERE punch_time >= ? AND punch_time < ?
              GROUP BY UPPER(LTRIM(RTRIM(emp_code)))",
            [$this->since, $this->until],
        );
        $unknown = collect($rows)->reject(static fn (object $r): bool => $ours->has('#'.$r->emp));

        $this->components->info('5. Punch numbers that are not in our employee list');
        $this->line($unknown->count().' of '.count($rows).' numbers. Grouped by how the number looks (9 = any digit, A = any letter):');

        $this->table(['Looks like', 'Numbers', 'Examples'], $unknown
            ->groupBy(static fn (object $r): string => (string) preg_replace(['/\p{L}/u', '/\d/'], ['A', '9'], (string) $r->emp))
            ->sortByDesc->count()->take(15)
            ->map(static fn ($g, int|string $shape): array => [$shape, $g->count(), $g->take(4)->pluck('emp')->implode(', ')])
            ->values()->all());

        $this->table(['Machine', 'Numbers'], $unknown->groupBy('device')->sortByDesc->count()->take(20)
            ->map(static fn ($g, int|string $device): array => [$device, $g->count()])->values()->all());
    }

    /** One row per person and day: number of punches, first and last. Needs two bindings: since, until. */
    private function personDays(): string
    {
        return "SELECT UPPER(LTRIM(RTRIM(emp_code))) AS emp, CONVERT(date, punch_time) AS work_day,
                       COUNT(*) AS n, MIN(punch_time) AS first_at, MAX(punch_time) AS last_at
                  FROM {$this->from()}
                 WHERE punch_time >= ? AND punch_time < ?
                 GROUP BY UPPER(LTRIM(RTRIM(emp_code))), CONVERT(date, punch_time)";
    }

    /**
     * @param  list<string>  $headers
     * @param  array<int, object>  $rows
     */
    private function print(array $headers, array $rows): void
    {
        $this->table($headers, array_map(static fn (object $r): array => array_values((array) $r), $rows));
    }

    /** "dbo.iclock_transaction" => [dbo].[iclock_transaction] WITH (NOLOCK), so the machines never wait for us. */
    private function from(): string
    {
        return implode('.', array_map(
            static fn (string $part): string => '['.str_replace(']', ']]', $part).']',
            explode('.', (string) config('attendance.table')),
        )).' WITH (NOLOCK)';
    }
}
