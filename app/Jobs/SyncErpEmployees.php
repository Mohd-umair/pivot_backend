<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\ErpSyncRun;
use App\Models\User;
use App\Services\Erp\ErpSyncRunner;
use App\Support\Audit\ActingUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * A run started with "Sync now". Changes are attributed to the user who
 * started it (updated_by, activity log). Re-running is safe: it is an upsert.
 */
final class SyncErpEmployees implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $runId, public readonly ?int $userId) {}

    public function handle(ErpSyncRunner $runner): void
    {
        $run = ErpSyncRun::query()->find($this->runId);
        if ($run === null || ! $run->status->isOpen()) {
            return;
        }

        $user = $this->userId === null ? null : User::query()->find($this->userId);
        ActingUser::run($user, fn (): ErpSyncRun => $runner->execute($run));
    }
}
