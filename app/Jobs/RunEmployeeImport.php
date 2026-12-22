<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Imports\Employees\EmployeeImporter;
use App\Models\ImportBatch;
use App\Models\User;
use App\Services\Imports\ImportFiles;
use App\Support\Audit\ActingUser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Applies a confirmed import. Chunks are committed one by one, so a crash
 * half-way leaves a consistent database; re-running is safe (upsert).
 * Changes are attributed to the user who confirmed (created_by, activity log).
 */
final class RunEmployeeImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public readonly int $batchId, public readonly int $userId) {}

    public function handle(EmployeeImporter $importer, ImportFiles $files): void
    {
        $batch = ImportBatch::query()->findOrFail($this->batchId);
        $summary = $batch->summary ?? [];
        /** @var array<string, int|null> $mapping */
        $mapping = $summary['mapping'] ?? [];
        /** @var array{create_projects?: bool, create_positions?: bool, create_departments?: bool} $options */
        $options = $summary['options'] ?? [];

        try {
            $result = ActingUser::run(User::query()->find($this->userId), fn () => $importer->run(
                $batch,
                $files->absolutePath($batch),
                $mapping,
                (bool) ($options['create_projects'] ?? false),
                (bool) ($options['create_positions'] ?? false),
                (bool) ($options['create_departments'] ?? false),
            ));

            $batch->forceFill([
                'status' => ImportStatus::Completed,
                'finished_at' => now(),
                'summary' => [...$summary, 'result' => $result],
            ])->save();
        } catch (Throwable $e) {
            Log::error('Import failed', ['batch' => $batch->public_id, 'error' => $e->getMessage()]);
            $batch->forceFill([
                'status' => ImportStatus::Failed,
                'finished_at' => now(),
                'summary' => [...$summary, 'error' => 'The import stopped part-way: '.mb_substr($e->getMessage(), 0, 300).' Rows already imported are kept; you can import the file again safely.'],
            ])->save();
        }
    }
}
