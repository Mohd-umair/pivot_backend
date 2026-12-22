<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Exceptions\DomainRuleViolation;
use App\Jobs\AnalyseEmployeeImport;
use App\Jobs\RunEmployeeImport;
use App\Models\ImportBatch;
use App\Models\User;
use Illuminate\Http\UploadedFile;

/**
 * The import workflow: upload -> analyse (preview, repeatable with another
 * column mapping) -> confirm -> run. Heavy work happens in queued jobs; this
 * class only moves the batch through its states and guards the transitions.
 */
final readonly class EmployeeImportService
{
    public function __construct(private ImportFiles $files) {}

    public function upload(User $user, UploadedFile $upload): ImportBatch
    {
        $file = $this->files->store($upload, $user);

        $batch = ImportBatch::query()->create([
            'company_id' => $user->company_id,
            'file_id' => $file->id,
            'type' => ImportType::Employees,
            'status' => ImportStatus::Analysing,
        ]);

        AnalyseEmployeeImport::dispatch($batch->id);

        return $batch->refresh();
    }

    /** @param array<string, int|null> $mapping */
    public function analyse(ImportBatch $batch, array $mapping): ImportBatch
    {
        if (! in_array($batch->status, [ImportStatus::Uploaded, ImportStatus::Previewed, ImportStatus::Failed], true)) {
            throw new DomainRuleViolation('This import can no longer be changed.');
        }
        if ($batch->started_at !== null) {
            throw new DomainRuleViolation('This import already ran. Upload the file again to re-import it.');
        }

        $batch->forceFill(['status' => ImportStatus::Analysing])->save();
        AnalyseEmployeeImport::dispatch($batch->id, $mapping);

        return $batch->refresh();
    }

    public function confirm(ImportBatch $batch, User $user, bool $createProjects, bool $createPositions, bool $createDepartments): ImportBatch
    {
        $summary = $batch->summary ?? [];
        if ($batch->status !== ImportStatus::Previewed || ($summary['ready'] ?? false) !== true) {
            throw new DomainRuleViolation('Only a previewed file with all required columns mapped and at least one valid row can be imported.');
        }
        $running = ImportBatch::query()
            ->where('company_id', $batch->company_id)
            ->where('status', ImportStatus::Processing->value)
            ->whereKeyNot($batch->id)
            ->exists();
        if ($running) {
            throw new DomainRuleViolation('Another import is running. Wait for it to finish.');
        }

        $batch->forceFill([
            'status' => ImportStatus::Processing,
            'started_at' => now(),
            'ok_rows' => 0,
            'failed_rows' => 0,
            'summary' => [...$summary, 'options' => ['create_projects' => $createProjects, 'create_positions' => $createPositions, 'create_departments' => $createDepartments], 'confirmed_by' => $user->id],
        ])->save();
        $batch->rowErrors()->delete();

        RunEmployeeImport::dispatch($batch->id, $user->id);

        return $batch->refresh();
    }
}
