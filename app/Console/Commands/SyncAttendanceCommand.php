<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\AttendanceSyncStatus;
use App\Exceptions\DomainRuleViolation;
use App\Services\Attendance\AttendanceSyncRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Copies the latest punches from BioTime. The scheduler runs it every
 * ATTENDANCE_SYNC_EVERY_MINUTES when ATTENDANCE_SYNC_ENABLED=true.
 */
#[Signature('attendance:sync')]
#[Description('Copy the latest punches from the BioTime attendance database (read-only) into the app')]
final class SyncAttendanceCommand extends Command
{
    public function handle(AttendanceSyncRunner $runner): int
    {
        try {
            $sync = $runner->runNow();
        } catch (DomainRuleViolation $e) {
            $this->components->warn($e->getMessage());

            return self::FAILURE;
        }

        if ($sync->status === AttendanceSyncStatus::Failed) {
            $this->components->error((string) $sync->message);
            $this->line('Details are in storage/logs.');

            return self::FAILURE;
        }

        $this->table(['What', 'Count'], array_map(
            static fn (string $k, int $v): array => [str_replace('_', ' ', $k), $v],
            array_keys($sync->counts ?? []),
            $sync->counts ?? [],
        ));
        $this->components->info('Attendance is up to date.');

        return self::SUCCESS;
    }
}
