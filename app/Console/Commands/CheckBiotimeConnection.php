<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Employee;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only check of the BioTime attendance connection ("biotime" in
 * config/database.php). Only runs SELECTs, and shows no employee names.
 *
 *   php artisan biotime:check           connection, where iclock_transaction is,
 *                                       its columns, and a summary of the last 7 days
 *   php artisan biotime:check --days=30 the same summary for the last 30 days
 *
 * Works with an empty BIOTIME_DB_DATABASE: it looks in every database the login
 * can open and says which name to put in .env.
 */
#[Signature('biotime:check {--days=7 : Summarise the punches of the last N days (1-90)}')]
#[Description('Test the read-only BioTime attendance database connection and summarise recent punches')]
final class CheckBiotimeConnection extends Command
{
    private const string TABLE = 'iclock_transaction';

    /** Columns that say where a punch came from. BioTime versions differ, so only those present are used. */
    private const array DEVICE_COLUMNS = ['terminal_sn', 'terminal_alias', 'area_alias'];

    private const int MAX_DEVICES = 100;

    public function handle(): int
    {
        try {
            $db = DB::connection('biotime');
            $info = $db->selectOne(
                "SELECT @@SERVERNAME AS server_name, DB_NAME() AS current_db, SUSER_SNAME() AS login_name,
                        CAST(SERVERPROPERTY('ProductVersion') AS varchar(50)) AS version,
                        CAST(SERVERPROPERTY('Edition') AS varchar(100)) AS edition"
            );
        } catch (Throwable $e) {
            $this->components->error('Could not connect to the BioTime database.');
            $this->line($e->getMessage());
            $this->newLine();
            $this->line('Check: BIOTIME_DB_* in .env, `php artisan config:clear`, pdo_sqlsrv loaded (php -m),');
            $this->line('ODBC Driver 18 installed, and office network/VPN. If the message says it cannot open the');
            $this->line('database, leave BIOTIME_DB_DATABASE empty and run this again to find the right name.');

            return self::FAILURE;
        }

        $this->components->info('Connected to the BioTime database.');
        $this->table(['Server', 'Current DB', 'Login', 'Version', 'Edition'], [(array) $info]);

        // The devices write punches to this table all day; never make them wait for our reads.
        $db->statement('SET TRANSACTION ISOLATION LEVEL READ UNCOMMITTED');

        $found = $this->locate($db, (string) $info->current_db);
        if ($found === null) {
            return self::FAILURE;
        }
        [$database, $schema] = $found;

        if ($database !== config('database.connections.biotime.database')) {
            $this->components->warn("Put this line in .env, then run `php artisan config:clear`:  BIOTIME_DB_DATABASE={$database}");
        }

        $columns = $this->showColumns($db, $database, $schema);

        foreach (['emp_code', 'punch_time'] as $needed) {
            if (! in_array($needed, $columns, true)) {
                $this->components->warn("No {$needed} column, so the punches cannot be summarised. Send the column list above.");

                return self::SUCCESS;
            }
        }

        $from = $this->quote($database).'.'.$this->quote($schema).'.'.$this->quote(self::TABLE);
        $days = max(1, min(90, (int) $this->option('days')));

        $this->showDevices($db, $from, $days, $columns);
        $this->showEmployeeMatch($db, $from, $days);

        return self::SUCCESS;
    }

    /**
     * The database and schema that hold the punches: the current database first,
     * then any other this login can open.
     *
     * @return array{string, string}|null
     */
    private function locate(ConnectionInterface $db, string $current): ?array
    {
        $names = array_map(
            static fn (object $r): string => (string) $r->name,
            $db->select('SELECT name FROM sys.databases WHERE HAS_DBACCESS(name) = 1 ORDER BY name'),
        );

        foreach (array_unique([$current, ...$names]) as $name) {
            try {
                $row = $db->selectOne(
                    "SELECT TABLE_SCHEMA AS [schema] FROM {$this->quote($name)}.INFORMATION_SCHEMA.TABLES WHERE TABLE_NAME = ?",
                    [self::TABLE],
                );
            } catch (Throwable $e) {
                $this->components->warn("Could not look in database {$name}: {$e->getMessage()}");

                continue;
            }

            if ($row !== null) {
                $this->components->info('Found '.self::TABLE." in database {$name}, schema {$row->schema}.");

                return [$name, (string) $row->schema];
            }
        }

        $this->table(['Databases this login can open'], array_map(static fn (string $n): array => [$n], $names));
        $this->components->error('None of them has an '.self::TABLE.' table this login can read. Ask IT for the database name and SELECT access.');

        return null;
    }

    /** @return list<string> */
    private function showColumns(ConnectionInterface $db, string $database, string $schema): array
    {
        $rows = $db->select(
            "SELECT COLUMN_NAME AS [column], DATA_TYPE AS [type], CHARACTER_MAXIMUM_LENGTH AS [length], IS_NULLABLE AS [nullable]
               FROM {$this->quote($database)}.INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
              ORDER BY ORDINAL_POSITION",
            [$schema, self::TABLE],
        );

        $this->table(['Column', 'Type', 'Length', 'Nullable'], array_map(static fn (object $r): array => (array) $r, $rows));

        return array_map(static fn (object $r): string => (string) $r->column, $rows);
    }

    /** @param list<string> $columns */
    private function showDevices(ConnectionInterface $db, string $from, int $days, array $columns): void
    {
        $device = array_values(array_intersect(self::DEVICE_COLUMNS, $columns));
        $select = implode(', ', array_map($this->quote(...), $device));

        $rows = $db->select(
            'SELECT TOP ('.self::MAX_DEVICES.') '.($select === '' ? '' : "{$select}, ")."COUNT(*) AS [punches],
                    COUNT(DISTINCT [emp_code]) AS [people],
                    CONVERT(varchar(19), MAX([punch_time]), 120) AS [last_punch]
               FROM {$from}
              WHERE [punch_time] >= DATEADD(day, -{$days}, SYSDATETIME())"
            .($select === '' ? '' : " GROUP BY {$select}")
            .' ORDER BY COUNT(*) DESC'
        );

        $this->components->info("Punches per device, last {$days} day(s)");
        $this->table([...$device, 'Punches', 'People', 'Last punch'], array_map(static fn (object $r): array => array_values((array) $r), $rows));
        if (count($rows) === self::MAX_DEVICES) {
            $this->line('Only the '.self::MAX_DEVICES.' busiest devices are shown.');
        }
    }

    /** Does emp_code hold the same number as our employee number? Decides how punches can be linked to people. */
    private function showEmployeeMatch(ConnectionInterface $db, string $from, int $days): void
    {
        $codes = array_map(
            static fn (object $r): string => trim((string) $r->code),
            $db->select("SELECT DISTINCT [emp_code] AS [code] FROM {$from} WHERE [punch_time] >= DATEADD(day, -{$days}, SYSDATETIME())"),
        );

        try {
            $ours = Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->pluck('employee_no')
                ->mapWithKeys(static fn (mixed $no): array => [trim((string) $no) => true]);
        } catch (Throwable $e) {
            $this->components->warn('Could not read the app\'s own employees, so the numbers were not compared: '.$e->getMessage());

            return;
        }

        $unknown = array_values(array_filter($codes, static fn (string $code): bool => ! $ours->has($code)));

        $this->components->info('Employee numbers');
        $this->line(count($codes)." different emp_code value(s) punched in the last {$days} day(s).");
        $this->line((count($codes) - count($unknown)).' of them are an employee number in this app.');
        if ($unknown !== []) {
            $this->line('Examples not in this app: '.implode(', ', array_slice($unknown, 0, 10)));
        }
    }

    private function quote(string $name): string
    {
        return '['.str_replace(']', ']]', $name).']';
    }
}
