<?php

declare(strict_types=1);

namespace App\Services\Imports;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Employees\HrWorkbook;
use App\Jobs\AnalyseEmployeeImport;
use App\Jobs\RunEmployeeImport;
use App\Models\ImportBatch;
use App\Models\ImportLayout;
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

    /**
     * Preview again with what the user chose; null = let the app find it.
     *
     * @param  array<string, int|null>|null  $mapping
     * @param  array<string, array<string, string|null>>|null  $choices  field => text in the file => public id / code, null = leave empty
     */
    public function analyse(ImportBatch $batch, ?array $mapping, ?string $sheet = null, ?int $headerRow = null, ?array $choices = null): ImportBatch
    {
        if (! in_array($batch->status, [ImportStatus::Uploaded, ImportStatus::Previewed, ImportStatus::Failed], true)) {
            throw new DomainRuleViolation('This import can no longer be changed.');
        }
        if ($batch->started_at !== null) {
            throw new DomainRuleViolation('This import already ran. Upload the file again to re-import it.');
        }

        $batch->forceFill(['status' => ImportStatus::Analysing])->save();
        AnalyseEmployeeImport::dispatch($batch->id, $mapping, $sheet, $headerRow, $choices);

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

        $this->rememberLayout($batch, $summary);

        RunEmployeeImport::dispatch($batch->id, $user->id);

        return $batch->refresh();
    }

    /**
     * The next file with the same headings is matched the same way.
     *
     * @param  array<string, mixed>  $summary
     */
    private function rememberLayout(ImportBatch $batch, array $summary): void
    {
        if (($summary['header_row'] ?? HrWorkbook::NO_HEADINGS) === HrWorkbook::NO_HEADINGS) {
            return; // nothing to recognise the file by
        }
        /** @var list<array{index: int, label: string}> $headers */
        $headers = $summary['headers'];

        ImportLayout::withTrashed()->updateOrCreate(
            ['company_id' => $batch->company_id, 'type' => ImportType::Employees, 'fingerprint' => ImportLayout::fingerprint(array_column($headers, 'label', 'index'))],
            ['mapping' => $summary['mapping'], 'choices' => $summary['choices'] ?? []],
        );
    }
}
