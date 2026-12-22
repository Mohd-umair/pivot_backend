<?php

declare(strict_types=1);

use App\Models\Employee;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Stands in for the BioTime SQL Server: iclock_transaction is only in "zkbiotime".
 *
 * @param  list<string>  $columns  columns of iclock_transaction
 */
function fakeBiotime(array $columns, bool $withTable = true): object
{
    $log = new class
    {
        /** @var list<string> */
        public array $sql = [];
    };

    DB::purge('biotime');
    DB::extend('biotime', fn () => new class($log, $columns, $withTable) extends SQLiteConnection
    {
        /** @param list<string> $columns */
        public function __construct(private readonly object $log, private readonly array $columns, private readonly bool $withTable)
        {
            parent::__construct(new PDO('sqlite::memory:'));
        }

        public function statement($query, $bindings = [])
        {
            $this->log->sql[] = $query;

            return true;
        }

        public function select($query, $bindings = [], $useReadPdo = true, array $fetchUsing = [])
        {
            $this->log->sql[] = $query;

            return match (true) {
                str_contains($query, '@@SERVERNAME') => [(object) ['server_name' => 'BIO', 'current_db' => 'master', 'login_name' => 'reader', 'version' => '15', 'edition' => 'Standard']],
                str_contains($query, 'sys.databases') => [(object) ['name' => 'closed'], (object) ['name' => 'master'], (object) ['name' => 'zkbiotime']],
                str_contains($query, '[closed]') => throw new RuntimeException('no access'),
                str_contains($query, 'INFORMATION_SCHEMA.TABLES') => $this->withTable && str_contains($query, '[zkbiotime]') ? [(object) ['schema' => 'dbo']] : [],
                str_contains($query, 'INFORMATION_SCHEMA.COLUMNS') => array_map(fn (string $c) => (object) ['column' => $c, 'type' => 'nvarchar', 'length' => 50, 'nullable' => 'YES'], $this->columns),
                str_contains($query, 'DISTINCT [emp_code] AS [code]') => [(object) ['code' => '70001 '], (object) ['code' => '99999']],
                default => [(object) ['terminal_sn' => 'SN1', 'punches' => 3, 'people' => 2, 'last_punch' => '2026-12-22 07:00:00']],
            };
        }
    });

    return $log;
}

it('finds the punch table in another database and says which name to put in .env', function (): void {
    $log = fakeBiotime(['emp_code', 'punch_time', 'terminal_sn']);
    Employee::factory()->create(['employee_no' => '70001']);

    expect(Artisan::call('biotime:check'))->toBe(0);

    expect(Artisan::output())
        ->toContain('BIOTIME_DB_DATABASE=zkbiotime')
        ->toContain('SN1')
        ->toContain('2 different emp_code')
        ->toContain('1 of them are an employee number')
        ->toContain('Examples not in this app: 99999');

    foreach ($log->sql as $sql) {
        expect($sql)->toMatch('/^(SELECT|SET TRANSACTION ISOLATION LEVEL)\b/');
    }
});

it('says so when no database has a readable punch table', function (): void {
    fakeBiotime([], withTable: false);

    $this->artisan('biotime:check')->expectsOutputToContain('Ask IT')->assertFailed();
});

it('still shows the columns when the table is laid out differently', function (): void {
    fakeBiotime(['badge', 'checktime']);

    $this->artisan('biotime:check')->expectsOutputToContain('No emp_code column')->assertSuccessful();
});

it('explains what to check when it cannot connect', function (): void {
    DB::purge('biotime');
    DB::extend('biotime', fn () => throw new RuntimeException('Login failed'));

    $this->artisan('biotime:check')->assertFailed();
});
