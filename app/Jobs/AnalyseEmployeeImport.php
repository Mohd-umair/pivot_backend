<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\ImportStatus;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Employees\ImportAnalyzer;
use App\Models\ImportBatch;
use App\Services\Imports\ImportFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Preview step of an import: reads the file, writes nothing but the batch summary. */
final class AnalyseEmployeeImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    /**
     * @param  array<string, int|null>|null  $mapping
     * @param  array<string, array<string, string|null>>|null  $choices
     */
    public function __construct(
        public readonly int $batchId,
        public readonly ?array $mapping = null,
        public readonly ?string $sheet = null,
        public readonly ?int $headerRow = null,
        public readonly ?array $choices = null,
    ) {}

    public function handle(ImportAnalyzer $analyzer, ImportFiles $files): void
    {
        $batch = ImportBatch::query()->findOrFail($this->batchId);

        try {
            $summary = $analyzer->analyse($batch, $files->absolutePath($batch), $this->mapping, $this->sheet, $this->headerRow, $this->choices);
            $batch->forceFill([
                'status' => ImportStatus::Previewed,
                'summary' => $summary,
                'total_rows' => (int) $summary['total_rows'],
            ])->save();
        } catch (Throwable $e) {
            $this->fail($batch, $e);
        }
    }

    private function fail(ImportBatch $batch, Throwable $e): void
    {
        Log::warning('Import analysis failed', ['batch' => $batch->public_id, 'error' => $e->getMessage()]);
        $batch->forceFill([
            'status' => ImportStatus::Failed,
            'summary' => [...($batch->summary ?? []), 'error' => $e instanceof DomainRuleViolation
                ? $e->getMessage()
                : 'The file could not be read. Is it the HR .xlsx list?'],
        ])->save();
    }
}
