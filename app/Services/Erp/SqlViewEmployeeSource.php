<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Contracts\Erp\EmployeeSource;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;
use InvalidArgumentException;

/**
 * Reads ERP employees from SQL Server views over the read-only `erp`
 * connection (AXOLON: dbo.HSE_EMP_MASTER and dbo.HSE_EMP_TRANSFER). Only the
 * columns named in config/erp.php are selected, so bank or salary columns in
 * a view are never read. Every statement is a SELECT.
 *
 * @phpstan-import-type ErpRow from EmployeeSource
 * @phpstan-import-type ErpTransfer from EmployeeSource
 */
final readonly class SqlViewEmployeeSource implements EmployeeSource
{
    /**
     * @param  array<string, string>  $columns  app field => ERP column
     * @param  array<string, string>  $transferColumns  employee_no, to_project_code, date, order => ERP column
     */
    public function __construct(
        private DatabaseManager $db,
        private string $connection,
        private string $view,
        private array $columns,
        private ?string $transferView,
        private array $transferColumns,
    ) {
        if (! isset($columns['employee_no'])) {
            throw new InvalidArgumentException('config/erp.php employees.columns must map employee_no.');
        }
    }

    public function ping(): void
    {
        $this->conn()->selectOne('SELECT TOP (1) '.$this->q($this->columns['employee_no']).' FROM '.$this->object($this->view));
    }

    public function chunks(int $size): iterable
    {
        $key = $this->q($this->columns['employee_no']);
        $select = implode(', ', array_map(
            fn (string $field, string $column): string => $this->q($column).' AS '.$this->q($field),
            array_keys($this->columns),
            $this->columns,
        ));
        $from = $this->object($this->view);

        // Keyset paging on the employee number: no OFFSET scan, stable order.
        $after = null;
        do {
            $rows = $this->conn()->select(
                "SELECT TOP ({$size}) {$select} FROM {$from}"
                .($after === null ? " WHERE {$key} IS NOT NULL" : " WHERE {$key} > ?")
                ." ORDER BY {$key}",
                $after === null ? [] : [$after],
            );
            if ($rows === []) {
                return;
            }
            $after = (string) end($rows)->employee_no;

            yield array_map(fn (object $row): array => $this->clean((array) $row), $rows);
        } while (count($rows) === $size);
    }

    public function duplicateEmployeeNumbers(): array
    {
        $key = $this->q($this->columns['employee_no']);
        $rows = $this->conn()->select(
            "SELECT UPPER(LTRIM(RTRIM({$key}))) AS no FROM {$this->object($this->view)}
              WHERE {$key} IS NOT NULL GROUP BY UPPER(LTRIM(RTRIM({$key}))) HAVING COUNT(*) > 1"
        );

        return array_values(array_map(static fn (object $r): string => (string) $r->no, $rows));
    }

    public function latestTransfers(): array
    {
        $c = $this->transferColumns;
        if ($this->transferView === null || $this->transferView === '' || ! isset($c['employee_no'], $c['to_project_code'], $c['date'])) {
            return [];
        }
        $emp = $this->q($c['employee_no']);
        $date = $this->q($c['date']);
        $order = isset($c['order']) ? ', '.$this->q($c['order']).' DESC' : '';

        $rows = $this->conn()->select(
            "SELECT employee_no, to_project_code, moved_on FROM (
                SELECT UPPER(LTRIM(RTRIM({$emp}))) AS employee_no, {$this->q($c['to_project_code'])} AS to_project_code, {$date} AS moved_on,
                       ROW_NUMBER() OVER (PARTITION BY UPPER(LTRIM(RTRIM({$emp}))) ORDER BY {$date} DESC{$order}) AS n
                  FROM {$this->object($this->transferView)}
                 WHERE {$emp} IS NOT NULL AND {$date} IS NOT NULL
             ) latest WHERE n = 1"
        );

        $out = [];
        foreach ($rows as $r) {
            $day = self::day($r->moved_on);
            $code = trim((string) $r->to_project_code);
            if ($day !== null && $code !== '') {
                $out[(string) $r->employee_no] = ['to_project_code' => $code, 'date' => $day];
            }
        }

        return $out;
    }

    /**
     * Dates become Y-m-d (the driver gives "2024-03-01 00:00:00.000"),
     * everything else trimmed text or null.
     *
     * @param  array<string, mixed>  $row
     * @return ErpRow
     */
    private function clean(array $row): array
    {
        foreach ($row as $field => $value) {
            $row[$field] = match (true) {
                $value === null => null,
                $value instanceof DateTimeInterface => $value->format('Y-m-d'),
                str_ends_with($field, '_date') || str_ends_with($field, '_expiry') || $field === 'date_of_birth' => self::day($value) ?? (is_scalar($value) ? trim((string) $value) : null),
                is_scalar($value) => trim((string) $value) === '' ? null : trim((string) $value),
                default => null,
            };
        }

        return $row;
    }

    private static function day(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && preg_match('/^(\d{4}-\d{2}-\d{2})/', trim($value), $m) === 1 ? $m[1] : null;
    }

    private function conn(): ConnectionInterface
    {
        return $this->db->connection($this->connection);
    }

    /** "dbo.HSE_EMP_MASTER" => [dbo].[HSE_EMP_MASTER] */
    private function object(string $name): string
    {
        return implode('.', array_map(fn (string $part): string => $this->q($part), explode('.', $name)));
    }

    /** SQL Server identifier quoting; names come from config, never from users. */
    private function q(string $name): string
    {
        return '['.str_replace(']', ']]', $name).']';
    }
}
