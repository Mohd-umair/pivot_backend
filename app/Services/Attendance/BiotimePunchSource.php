<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Contracts\Attendance\PunchSource;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\DatabaseManager;

/**
 * Reads BioTime's iclock_transaction over the read-only `biotime` connection.
 * Every statement is a SELECT with NOLOCK, so the devices, which write to this
 * table all day, never wait for the app.
 *
 * @phpstan-import-type Device from PunchSource
 * @phpstan-import-type PunchDay from PunchSource
 * @phpstan-import-type Punch from PunchSource
 */
final class BiotimePunchSource implements PunchSource
{
    private ?CarbonImmutable $now = null;

    public function __construct(
        private readonly DatabaseManager $db,
        private readonly string $connection,
        private readonly string $table,
        private readonly int $futureMinutes,
    ) {}

    public function today(): string
    {
        return $this->now()->toDateString();
    }

    public function devices(string $since): array
    {
        $latest = $this->latestBelievable();
        $rows = $this->conn()->select(
            "SELECT serial, name, area, CONVERT(varchar(19), last_at, 120) AS last_at, future FROM (
                SELECT UPPER(LTRIM(RTRIM(terminal_sn))) AS serial, terminal_alias AS name, area_alias AS area,
                       ROW_NUMBER() OVER (PARTITION BY UPPER(LTRIM(RTRIM(terminal_sn)))
                                          ORDER BY CASE WHEN terminal_alias IS NULL OR terminal_alias = '' THEN 1 ELSE 0 END, id DESC) AS n,
                       MAX(CASE WHEN punch_time <= ? THEN punch_time END) OVER (PARTITION BY UPPER(LTRIM(RTRIM(terminal_sn)))) AS last_at,
                       MAX(CASE WHEN punch_time > ? THEN 1 ELSE 0 END) OVER (PARTITION BY UPPER(LTRIM(RTRIM(terminal_sn)))) AS future
                  FROM {$this->from()}
                 WHERE terminal_sn IS NOT NULL AND terminal_sn <> ''
                   AND punch_time >= ?
                   AND (punch_time <= ? OR COALESCE(upload_time, punch_time) >= ?)
             ) d WHERE n = 1 ORDER BY serial",
            [$latest, $latest, "{$since}T00:00:00", $latest, "{$since}T00:00:00"],
        );

        return array_map(static fn (object $r): array => [
            'serial' => (string) $r->serial,
            'name' => self::text($r->name),
            'area' => self::text($r->area),
            'last_punch_at' => self::text($r->last_at),
            'clock_wrong' => (int) $r->future === 1,
        ], $rows);
    }

    public function day(string $day): array
    {
        $next = CarbonImmutable::parse($day)->addDay()->toDateString();
        $rows = $this->conn()->select(
            "SELECT UPPER(LTRIM(RTRIM(emp_code))) AS employee_no, UPPER(LTRIM(RTRIM(terminal_sn))) AS serial,
                    COUNT(*) AS punches, CONVERT(varchar(19), MAX(punch_time), 120) AS last_at
               FROM {$this->from()}
              WHERE punch_time >= ? AND punch_time < ? AND punch_time <= ?
                AND terminal_sn IS NOT NULL AND terminal_sn <> ''
              GROUP BY UPPER(LTRIM(RTRIM(emp_code))), UPPER(LTRIM(RTRIM(terminal_sn)))",
            ["{$day}T00:00:00", "{$next}T00:00:00", $this->latestBelievable()],
        );

        return array_map(static fn (object $r): array => [
            'employee_no' => (string) $r->employee_no,
            'serial' => (string) $r->serial,
            'punches' => (int) $r->punches,
            'last_punch_at' => (string) $r->last_at,
        ], $rows);
    }

    public function punches(string $day): array
    {
        $next = CarbonImmutable::parse($day)->addDay()->toDateString();
        $rows = $this->conn()->select(
            "SELECT DISTINCT UPPER(LTRIM(RTRIM(emp_code))) AS employee_no, UPPER(LTRIM(RTRIM(terminal_sn))) AS serial,
                    CONVERT(varchar(19), punch_time, 120) AS punched_at
               FROM {$this->from()}
              WHERE punch_time >= ? AND punch_time < ? AND punch_time <= ?
                AND emp_code <> '' AND terminal_sn IS NOT NULL AND terminal_sn <> ''",
            ["{$day}T00:00:00", "{$next}T00:00:00", $this->latestBelievable()],
        );

        return array_map(static fn (object $r): array => [
            'employee_no' => (string) $r->employee_no,
            'serial' => (string) $r->serial,
            'at' => (string) $r->punched_at,
        ], $rows);
    }

    /** The BioTime server's own clock: punches are in its local time. */
    private function now(): CarbonImmutable
    {
        return $this->now ??= CarbonImmutable::parse(
            (string) $this->conn()->selectOne('SELECT CONVERT(varchar(19), SYSDATETIME(), 120) AS t')->t
        );
    }

    private function latestBelievable(): string
    {
        return $this->now()->addMinutes($this->futureMinutes)->format('Y-m-d\TH:i:s');
    }

    private static function text(mixed $value): ?string
    {
        $text = is_scalar($value) ? trim((string) $value) : '';

        return $text === '' ? null : mb_substr($text, 0, 100);
    }

    private function conn(): ConnectionInterface
    {
        return $this->db->connection($this->connection);
    }

    /** "dbo.iclock_transaction" => [dbo].[iclock_transaction] WITH (NOLOCK); the name comes from config. */
    private function from(): string
    {
        return implode('.', array_map(
            static fn (string $part): string => '['.str_replace(']', ']]', $part).']',
            explode('.', $this->table),
        )).' WITH (NOLOCK)';
    }
}
