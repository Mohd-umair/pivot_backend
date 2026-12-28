<?php

declare(strict_types=1);

use App\Models\Employee;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Stands in for the ERP or BioTime SQL Server and keeps every query.
 *
 * @param  Closure(string, array<int, mixed>): list<object>  $answer
 */
function fakeSqlServer(string $name, Closure $answer): object
{
    $log = new class
    {
        /** @var list<string> */
        public array $queries = [];
    };
    DB::purge($name);
    DB::extend($name, fn () => new class($log, $answer) extends SQLiteConnection
    {
        public function __construct(private readonly object $log, private readonly Closure $answer)
        {
            parent::__construct(new PDO('sqlite::memory:'));
        }

        public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
        {
            $this->log->queries[] = $query;

            return ($this->answer)($query, $bindings);
        }
    });

    return $log;
}

/** @param array<string, mixed> $over */
function erpLine(string $emp, ?string $in, ?string $out, array $over = []): object
{
    return (object) [
        'emp' => $emp, 'shift' => 'DAY', 'job' => 'P164', 'category' => null, 'boq' => null, 'machine' => null,
        'check_in' => $in, 'check_out' => $out, 'break_in' => null, 'break_out' => null,
        'actual_in' => null, 'actual_out' => null, 'approval' => 10, 'verification' => null, 'created' => '2026-12-28 09:00', ...$over,
    ];
}

/** @return string the output with runs of spaces made one, so table cells can be compared */
function erpAttendanceOutput(): string
{
    return (string) preg_replace('/ +/', ' ', Artisan::output());
}

it('compares the ERP times with the punches of the same day', function (): void {
    Employee::factory()->create(['employee_no' => '70001']);
    Employee::factory()->create(['employee_no' => '70002']);
    Employee::factory()->create(['employee_no' => '70003']);
    Employee::factory()->create(['employee_no' => '70004']);

    $erp = fakeSqlServer('erp', fn (string $sql, array $b): array => match (true) {
        str_contains($sql, 'SYSDATETIME') => [(object) ['t' => '2026-12-28']],
        $b === ['2026-12-27'] => [
            erpLine('70001', '06:00', '17:00', ['actual_in' => '2026-12-27 06:00']),
            erpLine('70002', '06:00', '17:00'),
            erpLine('70003', '18:00', '05:00', ['shift' => 'NIGHT', 'job' => 'P172']),
            erpLine('70004', '06:00', '00:00'),
            erpLine('70005', '06:00', '16:00'),
        ],
        default => [],
    });
    $biotime = fakeSqlServer('biotime', fn (string $sql): array => str_contains($sql, 'emp_code') ? [
        (object) ['emp' => '70001', 'n' => 2, 'first_at' => '05:57', 'last_at' => '17:40'],
        (object) ['emp' => '70002', 'n' => 1, 'first_at' => '05:50', 'last_at' => '05:50'],
        (object) ['emp' => '70003', 'n' => 1, 'first_at' => '18:02', 'last_at' => '18:02'],
        (object) ['emp' => '70004', 'n' => 1, 'first_at' => '05:50', 'last_at' => '05:50'],
        (object) ['emp' => '285056', 'n' => 2, 'first_at' => '05:50', 'last_at' => '16:50'],
    ] : [(object) ['ok' => 1]]);

    expect(Artisan::call('erp:attendance', ['--days' => 1]))->toBe(0);

    expect(erpAttendanceOutput())
        ->toContain('| Sun 2026-12-27 | 5 | 5 | 5 | 4 | 2026-12-28 09:00 | 2026-12-28 09:00 | 5 |')
        ->toContain('| Mon 2026-12-28 | 0 | 0 | 0 | 0 | - | - | 5 |')
        ->toContain('| CheckOut | 4 | 1 |')
        ->toContain('CheckIn is the same time as ActualCheckIn on 1 line(s)')
        ->toContain('| 06:00 - 17:00 | 2 |')
        ->toContain('| P172 | 1 |')
        ->toContain('| In and out | 2 | 1 | 0 | 1 |')
        ->toContain('| Out (or in) missing | 3 | 2 | 1 | 0 |')
        ->toContain('| Number not in our employee list | 1 | 0 | 0 | 1 |')
        ->toContain('1 person-day(s) have a time in the ERP but no punch')
        ->toContain('| Within 5 minutes | 1 | 0 |')
        ->toContain('| 31 to 60 minutes | 0 | 1 |')
        ->toContain('| ERP out is later than the last punch | 0 |')
        ->toContain('| 06:00 - 16:00 | 1 |') // in the ERP only
        ->toContain('10. People who first punched after 15:00')
        ->toContain('| 18:00 - 05:00 | 1 |')
        ->not->toContain('70001');

    foreach ([...$erp->queries, ...$biotime->queries] as $sql) {
        expect($sql)->toMatch('/^SELECT\b/');
    }
});

it('says what to run when a database cannot be read', function (): void {
    fakeSqlServer('erp', fn (): array => throw new RuntimeException('Login failed'));
    $this->artisan('erp:attendance')->expectsOutputToContain('erp:check')->assertFailed();

    fakeSqlServer('erp', fn (): array => [(object) ['t' => '2026-12-28']]);
    fakeSqlServer('biotime', fn (): array => throw new RuntimeException('Login failed'));
    $this->artisan('erp:attendance')->expectsOutputToContain('biotime:check')->assertFailed();
});
