<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Read-only check of the AXOLON ERP connection ("erp" in config/database.php).
 * Only runs SELECTs against SQL Server system views, so it is safe on production.
 *
 *   php artisan erp:check                          connection + databases
 *   php artisan erp:check --tables                 tables/views in ERP_DB_DATABASE
 *   php artisan erp:check --tables --search=emp    only names containing "emp"
 *   php artisan erp:check --columns=dbo.Employee   columns of one table/view
 */
#[Signature('erp:check {--tables : List tables and views} {--search= : Filter table names (contains)} {--columns= : Show the columns of one table or view, e.g. dbo.Employee}')]
#[Description('Test the read-only AXOLON ERP database connection and explore its tables')]
final class CheckErpConnection extends Command
{
    public function handle(): int
    {
        $db = DB::connection('erp');

        try {
            $info = $db->selectOne(
                "SELECT @@SERVERNAME AS server_name, DB_NAME() AS current_db, SUSER_SNAME() AS login_name,
                        CAST(SERVERPROPERTY('ProductVersion') AS varchar(50)) AS version,
                        CAST(SERVERPROPERTY('Edition') AS varchar(100)) AS edition"
            );
        } catch (Throwable $e) {
            $this->components->error('Could not connect to the ERP database.');
            $this->line($e->getMessage());
            $this->newLine();
            $this->line('Check: ERP_DB_* in .env, `php artisan config:clear`, pdo_sqlsrv loaded (php -m),');
            $this->line('ODBC Driver 18 installed, office network/VPN, and ERP_DB_TRUST_SERVER_CERTIFICATE for self-signed certs.');

            return self::FAILURE;
        }

        $this->components->info('Connected to the ERP database.');
        $this->table(['Server', 'Current DB', 'Login', 'Version', 'Edition'], [(array) $info]);

        if ($this->option('columns')) {
            return $this->showColumns((string) $this->option('columns'));
        }

        if ($this->option('tables')) {
            return $this->showTables((string) ($this->option('search') ?? ''));
        }

        $databases = $db->select('SELECT name FROM sys.databases WHERE HAS_DBACCESS(name) = 1 ORDER BY name');
        $this->table(['Databases this login can open'], array_map(static fn (object $r): array => [$r->name], $databases));
        $this->line('Put the AXOLON database name in ERP_DB_DATABASE, run `php artisan config:clear`, then `php artisan erp:check --tables`.');

        return self::SUCCESS;
    }

    private function showTables(string $search): int
    {
        $rows = DB::connection('erp')->select(
            "SELECT TABLE_SCHEMA AS [schema], TABLE_NAME AS [name], TABLE_TYPE AS [type]
               FROM INFORMATION_SCHEMA.TABLES
              WHERE TABLE_NAME LIKE ?
              ORDER BY TABLE_SCHEMA, TABLE_NAME",
            ['%'.addcslashes($search, '%_[').'%'],
        );

        $this->table(['Schema', 'Name', 'Type'], array_map(static fn (object $r): array => (array) $r, $rows));
        $this->line(count($rows).' table(s)/view(s) you can read.');

        return self::SUCCESS;
    }

    private function showColumns(string $qualified): int
    {
        [$schema, $table] = str_contains($qualified, '.') ? explode('.', $qualified, 2) : ['dbo', $qualified];

        $rows = DB::connection('erp')->select(
            'SELECT COLUMN_NAME AS [column], DATA_TYPE AS [type], CHARACTER_MAXIMUM_LENGTH AS [length], IS_NULLABLE AS [nullable]
               FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
              ORDER BY ORDINAL_POSITION',
            [$schema, $table],
        );

        if ($rows === []) {
            $this->components->warn("No columns found for {$schema}.{$table} (wrong name, or no read access).");

            return self::FAILURE;
        }

        $this->table(['Column', 'Type', 'Length', 'Nullable'], array_map(static fn (object $r): array => (array) $r, $rows));

        return self::SUCCESS;
    }
}
