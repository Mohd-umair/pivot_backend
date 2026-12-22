<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ErpSyncStatus;
use App\Enums\ErpSyncTrigger;
use App\Exceptions\DomainRuleViolation;
use App\Services\Erp\ErpSyncRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Syncs employees from the ERP now. The scheduler runs it every
 * ERP_SYNC_EVERY_MINUTES when ERP_SYNC_ENABLED=true (routes/console.php).
 *
 *   php artisan erp:sync --dry-run   what would change, nothing saved
 *   php artisan erp:sync             sync for real
 */
#[Signature('erp:sync {--dry-run : Show what would change without saving anything} {--scheduled : Started by the scheduler}')]
#[Description('Sync employees from the ERP (read-only) into the app')]
final class SyncErpEmployeesCommand extends Command
{
    public function handle(ErpSyncRunner $runner): int
    {
        $dry = (bool) $this->option('dry-run');
        $this->components->info($dry ? 'Dry run: nothing will be saved.' : 'Syncing employees from the ERP...');

        try {
            $run = $runner->runNow($this->option('scheduled') ? ErpSyncTrigger::Schedule : ErpSyncTrigger::Console, $dry);
        } catch (DomainRuleViolation $e) {
            $this->components->warn($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['What', 'Employees'], array_map(
            static fn (string $k, int $v): array => [str_replace('_', ' ', $k), $v],
            array_keys($run->counts ?? []),
            $run->counts ?? [],
        ));

        $errors = $run->errors()->limit(20)->get();
        if ($errors->isNotEmpty()) {
            $this->table(['Employee no', 'Field', 'Problem', 'Skipped'], $errors->map(fn ($e): array => [
                $e->employee_no, $e->field, $e->message, $e->row_skipped ? 'yes' : 'no',
            ])->all());
            $this->line('First 20 problems shown; all of them are on Admin > ERP sync.');
        }

        if ($run->status === ErpSyncStatus::Failed) {
            $this->components->error((string) $run->message);

            return self::FAILURE;
        }
        $this->components->info($dry ? 'Dry run finished. Nothing was saved.' : 'Sync finished.');

        return self::SUCCESS;
    }
}
