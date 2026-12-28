<?php

declare(strict_types=1);

use App\Models\Employee;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/** Stands in for the BioTime SQL Server and keeps every query with its bindings. */
function fakeBiotimeHours(bool $withState = true): object
{
    $log = new class
    {
        /** @var list<array{string, array<int, mixed>}> */
        public array $queries = [];
    };

    DB::purge('biotime');
    DB::extend('biotime', fn () => new class($log, $withState) extends SQLiteConnection
    {
        public function __construct(private readonly object $log, private readonly bool $withState)
        {
            parent::__construct(new PDO('sqlite::memory:'));
        }

        public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
        {
            $this->log->queries[] = [$query, $bindings];

            return match (true) {
                str_contains($query, 'SYSDATETIME') => [(object) ['t' => '2026-12-28 14:20:00']],
                str_contains($query, 'punch_state') => $this->withState
                    ? [(object) ['state' => '0', 'punches' => 41]]
                    : throw new RuntimeException('Invalid column name'),
                str_contains($query, 'AS label') => [(object) ['label' => '2 punches', 'days' => 12, 'hours' => '10.5']],
                str_contains($query, 'AS first_punch') => [(object) ['hour' => '06:00', 'first_punch' => 9, 'last_punch' => 0]],
                str_contains($query, 'LEAD(') => [(object) ['people' => 8]],
                default => [
                    (object) ['emp' => '70001', 'device' => 'P-165 - Face L1', 'days' => 6],
                    (object) ['emp' => '285056', 'device' => 'P-171 - Face L2', 'days' => 6],
                    (object) ['emp' => 'SUP-1', 'device' => 'P-171 - Face L2', 'days' => 5],
                ],
            };
        }
    });

    return $log;
}

it('shows how people punch and which numbers are not our employees', function (): void {
    $log = fakeBiotimeHours();
    Employee::factory()->create(['employee_no' => '70001']);

    expect(Artisan::call('biotime:hours', ['--days' => 3]))->toBe(0);

    expect(Artisan::output())
        ->toContain('10.5')
        ->toContain('At least 8 people')
        ->toContain('2 of 3 numbers')
        ->toContain('999999')
        ->toContain('AAA-9')
        ->not->toContain('70001');

    foreach ($log->queries as [$sql, $bindings]) {
        expect($sql)->toMatch('/^(SELECT|WITH)\b/');
        if ($bindings !== []) {
            // Three full days; today is not finished, so it is left out.
            expect($bindings)->toBe(['2026-12-25T00:00:00', '2026-12-28T00:00:00']);
        }
    }
});

it('carries on when BioTime has no in/out column', function (): void {
    fakeBiotimeHours(withState: false);

    $this->artisan('biotime:hours')->expectsOutputToContain('no punch_state column')->assertSuccessful();
});

it('says what to run when it cannot connect', function (): void {
    DB::purge('biotime');
    DB::extend('biotime', fn () => throw new RuntimeException('Login failed'));

    $this->artisan('biotime:hours')->expectsOutputToContain('biotime:check')->assertFailed();
});
