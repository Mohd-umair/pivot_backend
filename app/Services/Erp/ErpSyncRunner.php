<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Enums\ErpSyncStatus;
use App\Enums\ErpSyncTrigger;
use App\Exceptions\DomainRuleViolation;
use App\Jobs\SyncErpEmployees;
use App\Models\Company;
use App\Models\ErpSyncError;
use App\Models\ErpSyncRun;
use App\Models\User;
use App\Support\Audit\ActingUser;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Starts ERP sync runs and records their outcome. Only one run at a time:
 * a second "Sync now" while one is queued or running is refused.
 */
final readonly class ErpSyncRunner
{
    /** Errors of runs older than this are deleted (the runs themselves stay). */
    private const int KEEP_ERRORS_DAYS = 30;

    public function __construct(private ErpEmployeeSync $sync) {}

    /** Queues a run ("Sync now" in the app). */
    public function queue(?User $user, bool $dryRun = false): ErpSyncRun
    {
        $run = ActingUser::run($user, fn (): ErpSyncRun => $this->open(ErpSyncTrigger::Manual, $dryRun));
        SyncErpEmployees::dispatch($run->id, $user?->id);

        return $run;
    }

    /** Opens a run and does it now (console and schedule). */
    public function runNow(ErpSyncTrigger $trigger, bool $dryRun = false): ErpSyncRun
    {
        return $this->execute($this->open($trigger, $dryRun));
    }

    public function execute(ErpSyncRun $run): ErpSyncRun
    {
        $run->forceFill(['status' => ErpSyncStatus::Running, 'started_at' => now()])->save();

        try {
            $result = $this->sync->sync($run->company_id, $run->dry_run);

            foreach (array_chunk($result['errors'], 500) as $chunk) {
                $now = now();
                ErpSyncError::query()->insert(array_map(fn (array $e): array => [
                    ...$e, 'erp_sync_run_id' => $run->id, 'created_at' => $now, 'updated_at' => $now,
                ], $chunk));
            }

            $run->forceFill([
                'status' => ErpSyncStatus::Completed,
                'counts' => $result['counts'],
                'message' => $result['errors_dropped'] > 0 ? "{$result['errors_dropped']} more problems were not listed." : null,
                'finished_at' => now(),
            ])->save();
        } catch (Throwable $e) {
            Log::error('ERP sync failed', ['run' => $run->public_id, 'error' => $e->getMessage()]);
            $run->forceFill([
                'status' => ErpSyncStatus::Failed,
                'message' => 'The sync stopped: '.mb_substr($e->getMessage(), 0, 600).' Employees saved before this are kept; the next sync carries on safely.',
                'finished_at' => now(),
            ])->save();
        }

        $this->prune();

        return $run;
    }

    /** The newest run, for the status line. */
    public function latest(int $companyId): ?ErpSyncRun
    {
        return ErpSyncRun::query()->where('company_id', $companyId)->latest('id')->first();
    }

    public function companyId(): int
    {
        $id = Company::query()->where('code', (string) config('erp.company_code'))->value('id');
        if ($id === null) {
            throw new DomainRuleViolation('No company with code "'.config('erp.company_code').'" (ERP_SYNC_COMPANY_CODE).');
        }

        return (int) $id;
    }

    private function open(ErpSyncTrigger $trigger, bool $dryRun): ErpSyncRun
    {
        $companyId = $this->companyId();

        // The lock makes "is one running?" and "start one" a single step.
        return Cache::lock("erp-sync:open:{$companyId}", 10)->block(5, function () use ($companyId, $trigger, $dryRun): ErpSyncRun {
            $this->closeStale($companyId);
            if (ErpSyncRun::query()->where('company_id', $companyId)->whereIn('status', [ErpSyncStatus::Queued, ErpSyncStatus::Running])->exists()) {
                throw new DomainRuleViolation('An ERP sync is already running. Wait for it to finish.');
            }

            return ErpSyncRun::query()->create([
                'company_id' => $companyId,
                'trigger' => $trigger,
                'status' => ErpSyncStatus::Queued,
                'dry_run' => $dryRun,
            ]);
        });
    }

    /** A run left open by a crashed worker would block every next one. */
    private function closeStale(int $companyId): void
    {
        $before = now()->subMinutes(max(5, (int) config('erp.stale_after_minutes', 120)));
        ErpSyncRun::query()->where('company_id', $companyId)
            ->whereIn('status', [ErpSyncStatus::Queued, ErpSyncStatus::Running])
            ->where('updated_at', '<', $before)
            ->update([
                'status' => ErpSyncStatus::Failed,
                'message' => 'The sync did not finish (the server or worker stopped). The next sync carries on safely.',
                'finished_at' => now(),
            ]);
    }

    private function prune(): void
    {
        $old = ErpSyncRun::query()->where('created_at', '<', now()->subDays(self::KEEP_ERRORS_DAYS))->pluck('id');
        foreach ($old->chunk(500) as $ids) {
            ErpSyncError::query()->whereIn('erp_sync_run_id', $ids->all())->delete();
        }
    }
}
