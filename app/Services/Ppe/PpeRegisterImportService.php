<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Enums\PpeIssueType;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Ppe\PpeRegisterAnalyzer;
use App\Imports\Ppe\PpeRegisterField;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use App\Models\PpeIssue;
use App\Models\PpeItem;
use App\Models\PpeReason;
use App\Models\Project;
use App\Models\User;
use App\Services\Imports\ImportFiles;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Import of old site PPE registers (Excel, one row per item given):
 * upload -> choose project, sheet, header row and columns, then match the
 * file's PPE descriptions and reasons (preview, as often as needed) -> confirm.
 *
 * Runs in the request: a register of 10,000 rows is read and checked in a few
 * seconds, and saved with bulk inserts (one audit entry for the whole file).
 * Rows of the same worker, date and reason become one issue, like giving them
 * together. Rows that cannot be used are kept for the error report.
 *
 * @phpstan-import-type Line from PpeRegisterAnalyzer
 * @phpstan-import-type Choices from PpeRegisterAnalyzer
 * @phpstan-import-type Result from PpeRegisterAnalyzer
 *
 * @phpstan-type Options array{project_id: int, sheet: string, header_row: int, mapping: array<string, int|null>, choices: Choices}
 */
final readonly class PpeRegisterImportService
{
    public const int MAX_ROWS = 20000;

    private const int PREVIEW_ROWS = 50;

    private const int MAX_ERRORS_SHOWN = 100;

    public function __construct(
        private ImportFiles $files,
        private PpeRegisterAnalyzer $analyzer,
    ) {}

    /** Store the file and suggest a sheet, header row and columns. */
    public function upload(User $user, UploadedFile $upload): ImportBatch
    {
        $file = $this->files->store($upload, $user);
        $batch = ImportBatch::query()->create([
            'company_id' => $user->company_id,
            'file_id' => $file->id,
            'type' => ImportType::PpeRegister,
            'status' => ImportStatus::Uploaded,
        ]);

        $workbook = $this->workbook($batch);
        $sheets = $workbook->sheetNames();
        $rows = $workbook->rows($sheets[0]);
        $headerRow = self::guessHeaderRow($rows);
        $headers = PpeWorkbook::headers($rows, $headerRow);

        $batch->update(['summary' => [
            'sheets' => $sheets,
            'sheet' => $sheets[0],
            'header_row' => $headerRow,
            'headers' => self::headerList($headers),
            'mapping' => PpeRegisterField::suggest($headers),
            'fields' => self::fieldList(),
        ]]);

        return $batch;
    }

    /**
     * Check the file with the chosen options and show what Confirm would do.
     * Choosing another sheet or header row reads the columns again.
     *
     * @param  array<string, int|null>|null  $mapping  null = suggest from the headers
     * @param  Choices  $choices
     */
    public function analyse(ImportBatch $batch, Project $project, string $sheet, int $headerRow, ?array $mapping, array $choices): ImportBatch
    {
        $this->assertOpen($batch);
        $rows = $this->workbook($batch)->rows($sheet);
        $headers = PpeWorkbook::headers($rows, $headerRow);
        if ($headers === []) {
            throw new DomainRuleViolation("Row {$headerRow} of \"{$sheet}\" is empty. Choose the row that has the column names.");
        }
        $mapping ??= PpeRegisterField::suggest($headers);
        $missing = array_values(array_filter(PpeRegisterField::cases(), fn (PpeRegisterField $f): bool => $f->required() && ($mapping[$f->value] ?? null) === null));

        $result = $this->analyzer->analyse($rows, $headerRow, $mapping, (int) $batch->company_id, $choices, $this->today());
        $this->keepErrors($batch, $result['errors']);

        $batch->update([
            'status' => ImportStatus::Previewed,
            'total_rows' => count($result['lines']) + count($result['errors']) + $result['already_in_app'],
            'ok_rows' => count($result['lines']),
            'failed_rows' => count($result['errors']),
            'summary' => [
                ...($batch->summary ?? []),
                'project' => ['id' => $project->public_id, 'code' => $project->code, 'name' => $project->name],
                'sheet' => $sheet,
                'header_row' => $headerRow,
                'headers' => self::headerList($headers),
                'mapping' => $mapping,
                'missing' => array_map(fn (PpeRegisterField $f): string => $f->label(), $missing),
                'descriptions' => $this->descriptionList($result),
                'reason_texts' => $this->reasonTextList($result),
                'first_reason' => $this->reasonRef($result['first_reason_id']),
                'again_reason' => $this->reasonRef($result['again_reason_id']),
                'default_deduction' => $choices['default_deduction'] ?? null,
                'counts' => $this->counts($result),
                'preview' => $this->preview(array_slice($result['lines'], 0, self::PREVIEW_ROWS)),
                'errors' => array_map(fn (array $e): array => ['row' => $e['row'], 'message' => $e['message']], array_slice($result['errors'], 0, self::MAX_ERRORS_SHOWN)),
                'ready' => $missing === [] && $result['lines'] !== [],
                // What Confirm uses (internal ids; the screen reads the lists above).
                'options' => ['project_id' => $project->id, 'choices' => $choices],
            ],
        ]);

        return $batch;
    }

    /** Save what the last preview showed. Rows with errors, and rows the app already has, are skipped. */
    public function confirm(ImportBatch $batch, User $user): ImportBatch
    {
        $this->assertOpen($batch);
        /** @var array{sheet: string, header_row: int, mapping: array<string, int|null>, ready?: bool, options?: array{project_id: int, choices: Choices}} $summary */
        $summary = $batch->summary ?? [];
        if ($batch->status !== ImportStatus::Previewed || ($summary['ready'] ?? false) !== true || ! isset($summary['options'])) {
            throw new DomainRuleViolation('Check the preview first: match the columns, and fix the file if no row can be used.');
        }

        $rows = $this->workbook($batch)->rows($summary['sheet']);
        $result = $this->analyzer->analyse($rows, $summary['header_row'], $summary['mapping'], (int) $batch->company_id, $summary['options']['choices'], $this->today());

        $batch->update(['status' => ImportStatus::Processing, 'started_at' => now()]);
        $saved = DB::transaction(fn (): array => $this->save($result['lines'], $summary['options']['project_id'], $user, $batch));
        $this->keepErrors($batch, $result['errors']);

        $counts = [...$this->counts($result), 'issues' => $saved['issues'], 'lines' => $saved['lines']];
        $batch->update([
            'status' => ImportStatus::Completed,
            'finished_at' => now(),
            'ok_rows' => count($result['lines']),
            'failed_rows' => count($result['errors']),
            'summary' => [...$summary, 'counts' => $counts],
        ]);

        activity('hse')
            ->performedOn($batch)
            ->withProperties(['project_id' => $summary['options']['project_id'], ...$counts])
            ->event('imported')
            ->log('Old PPE register imported from Excel');

        return $batch;
    }

    /** The project a previewed batch is for (for the permission check on confirm). */
    public function projectOf(ImportBatch $batch): ?Project
    {
        $id = $batch->summary['options']['project_id'] ?? null;

        return is_int($id) ? Project::query()->find($id) : null;
    }

    /**
     * Insert the issues and their lines. Rows of the same worker, date and
     * reason are one issue; the same item, colour and size in it is one line.
     *
     * @param  list<Line>  $lines
     * @return array{issues: int, lines: int}
     */
    private function save(array $lines, int $projectId, User $user, ImportBatch $batch): array
    {
        $validity = PpeItem::withTrashed()->pluck('validity_days', 'id')->all();
        $model = new PpeIssue;
        $date = fn (string $day): string => $model->fromDateTime(CarbonImmutable::parse($day));
        $now = now();

        /** @var array<string, array{issue: array<string, mixed>, lines: array<string, array<string, mixed>>}> $issues */
        $issues = [];
        foreach ($lines as $line) {
            $key = $line['employee_id'].'|'.$line['issued_on'].'|'.$line['reason_id'];
            $issues[$key] ??= ['issue' => [
                'public_id' => (string) Str::ulid(),
                'employee_id' => $line['employee_id'],
                'project_id' => $projectId,
                'issue_type' => PpeIssueType::New->value,
                'issued_on' => $date($line['issued_on']),
                'ppe_reason_id' => $line['reason_id'],
                'deduction_amount' => null,
                'remarks' => null,
                'created_by' => $user->id,
                'updated_by' => $user->id,
                'created_at' => $now,
                'updated_at' => $now,
            ], 'lines' => []];
            $issue = &$issues[$key];
            if ($line['deduction'] !== null) {
                $issue['issue']['deduction_amount'] = round((float) ($issue['issue']['deduction_amount'] ?? 0) + $line['deduction'], 2);
            }
            if ($line['remarks'] !== null) {
                $issue['issue']['remarks'] = mb_substr(implode('; ', array_unique(array_filter([$issue['issue']['remarks'], $line['remarks']]))), 0, 255);
            }

            $lineKey = $line['item_id'].'|'.($line['variant_id'] ?? '').'|'.($line['size'] ?? '');
            $days = $validity[$line['item_id']] ?? null;
            $issue['lines'][$lineKey] ??= [
                'ppe_item_id' => $line['item_id'],
                'ppe_item_variant_id' => $line['variant_id'],
                'size' => $line['size'],
                'qty' => 0,
                'expires_on' => $days === null ? null : $date(CarbonImmutable::parse($line['issued_on'])->addDays((int) $days)->toDateString()),
                'created_at' => $now,
                'updated_at' => $now,
            ];
            $issue['lines'][$lineKey]['qty'] += $line['qty'];
            unset($issue);
        }

        $lineCount = 0;
        foreach (array_chunk($issues, 500) as $chunk) {
            DB::table('ppe_issues')->insert(array_column($chunk, 'issue'));
            $ids = DB::table('ppe_issues')->whereIn('public_id', array_map(fn (array $i): string => $i['issue']['public_id'], $chunk))->pluck('id', 'public_id');

            $rows = [];
            foreach ($chunk as $i) {
                foreach ($i['lines'] as $l) {
                    $rows[] = [...$l, 'ppe_issue_id' => $ids[$i['issue']['public_id']]];
                }
            }
            foreach (array_chunk($rows, 500) as $part) {
                DB::table('ppe_issue_items')->insert($part);
            }
            $lineCount += count($rows);
        }

        return ['issues' => count($issues), 'lines' => $lineCount];
    }

    /**
     * Keep every problem row for the error report (the screen shows the first ones).
     *
     * @param  list<array{row: int, column: string|null, message: string, data: array<string, string>}>  $errors
     */
    private function keepErrors(ImportBatch $batch, array $errors): void
    {
        ImportRowError::query()->where('import_batch_id', $batch->id)->delete();
        $now = now();
        foreach (array_chunk($errors, 500) as $chunk) {
            ImportRowError::query()->insert(array_map(fn (array $e): array => [
                'import_batch_id' => $batch->id,
                'row_no' => $e['row'],
                'column' => $e['column'],
                'message' => mb_substr($e['message'], 0, 255),
                'row_data' => json_encode($e['data'], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    /**
     * @param  Result  $result
     * @return array<string, int>
     */
    private function counts(array $result): array
    {
        $issues = [];
        $workers = [];
        foreach ($result['lines'] as $l) {
            $issues[$l['employee_id'].'|'.$l['issued_on'].'|'.$l['reason_id']] = true;
            $workers[$l['employee_id']] = true;
        }

        return [
            'rows' => count($result['lines']),
            'issues' => count($issues),
            'workers' => count($workers),
            'pieces' => array_sum(array_column($result['lines'], 'qty')),
            'deductions' => count(array_filter($result['lines'], fn (array $l): bool => $l['deduction'] !== null)),
            'already_in_app' => $result['already_in_app'],
            'errors' => count($result['errors']),
        ];
    }

    /**
     * Each different PPE description with what it was matched to, and the item's colours to choose from.
     *
     * @param  Result  $result
     * @return list<array<string, mixed>>
     */
    private function descriptionList(array $result): array
    {
        $items = $this->analyzer->items();

        return array_map(function (array $d) use ($items): array {
            $item = $d['item_id'] === null ? null : $items->get($d['item_id']);

            return [
                'key' => $d['key'],
                'text' => $d['text'],
                'rows' => $d['rows'],
                'item' => $item === null ? null : ['id' => $item->public_id, 'name' => $item->name],
                'colour' => $item === null ? null : $d['colour'],
                'colours' => $this->analyzer->colours($item),
            ];
        }, $result['descriptions']);
    }

    /**
     * @param  Result  $result
     * @return list<array<string, mixed>>
     */
    private function reasonTextList(array $result): array
    {
        return array_map(fn (array $r): array => [
            'key' => $r['key'],
            'text' => $r['text'],
            'rows' => $r['rows'],
            'reason' => $this->reasonRef($r['reason_id']),
        ], $result['reason_texts']);
    }

    /** @return array{id: string, name: string}|null */
    private function reasonRef(?int $id): ?array
    {
        $reason = $id === null ? null : PpeReason::query()->find($id);

        return $reason === null ? null : ['id' => $reason->public_id, 'name' => $reason->name];
    }

    /**
     * @param  list<Line>  $lines
     * @return list<array<string, mixed>>
     */
    private function preview(array $lines): array
    {
        $items = $this->analyzer->items();
        $reasons = PpeReason::withTrashed()->pluck('name', 'id');

        return array_map(function (array $l) use ($items, $reasons): array {
            $item = $items->get($l['item_id']);
            $variant = $l['variant_id'] === null ? null : $item?->variants->firstWhere('id', $l['variant_id']);

            return [
                'row' => $l['row'],
                'employee_no' => $l['employee_no'],
                'name' => $l['name'],
                'issued_on' => $l['issued_on'],
                'item' => $item?->name,
                'variant' => $variant?->label(),
                'size' => $l['size'],
                'qty' => $l['qty'],
                'reason' => $reasons[$l['reason_id']] ?? null,
                'deduction' => $l['deduction'],
            ];
        }, $lines);
    }

    /**
     * The row (of the first 15) whose cells look most like register columns.
     *
     * @param  array<int, list<string>>  $rows
     */
    private static function guessHeaderRow(array $rows): int
    {
        $best = null;
        $bestCount = 1; // at least two known columns
        foreach (array_slice($rows, 0, 15, true) as $no => $cells) {
            $count = count(array_filter(PpeRegisterField::suggest(array_filter($cells, fn (string $c): bool => $c !== '')), fn (?int $c): bool => $c !== null));
            if ($count > $bestCount) {
                $best = $no;
                $bestCount = $count;
            }
        }

        return $best ?? PpeWorkbook::guessHeaderRow($rows);
    }

    private function workbook(ImportBatch $batch): PpeWorkbook
    {
        return new PpeWorkbook($this->files->absolutePath($batch), self::MAX_ROWS);
    }

    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
    }

    private function assertOpen(ImportBatch $batch): void
    {
        if ($batch->started_at !== null) {
            throw new DomainRuleViolation('This file was already imported. Upload it again to import it again.');
        }
    }

    /**
     * @param  array<int, string>  $headers
     * @return list<array{index: int, name: string}>
     */
    private static function headerList(array $headers): array
    {
        $list = [];
        foreach ($headers as $index => $name) {
            $list[] = ['index' => $index, 'name' => $name];
        }

        return $list;
    }

    /** @return list<array{key: string, label: string, required: bool}> */
    private static function fieldList(): array
    {
        return array_map(fn (PpeRegisterField $f): array => [
            'key' => $f->value, 'label' => $f->label(), 'required' => $f->required(),
        ], PpeRegisterField::cases());
    }
}
