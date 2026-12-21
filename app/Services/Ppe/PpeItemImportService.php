<?php

declare(strict_types=1);

namespace App\Services\Ppe;

use App\Enums\ImportStatus;
use App\Enums\ImportType;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Ppe\PpeImportAnalyzer;
use App\Imports\Ppe\PpeImportField;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\ImportBatch;
use App\Models\PpeItem;
use App\Models\PpeItemVariant;
use App\Models\User;
use App\Services\Imports\ImportFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * PPE item list import: upload -> choose sheet, header row and column
 * mapping (preview, as often as needed) -> confirm. Files are small, so it
 * all runs in the request (no queue).
 *
 * The preview runs the real save inside a transaction and rolls it back, so
 * the numbers shown are exactly what Confirm will do.
 *
 * Matching: a row whose ERP item code already exists updates that variant;
 * otherwise the item is found by name (any capitals) or created, and the
 * variant by colour + size + "for" on that item.
 *
 * @phpstan-import-type PpeRow from PpeImportAnalyzer
 *
 * @phpstan-type Counts array{new_items: int, updated_items: int, new_variants: int, updated_variants: int}
 */
final readonly class PpeItemImportService
{
    private const int PREVIEW_ROWS = 50;

    private const int MAX_ERRORS = 200;

    public function __construct(
        private ImportFiles $files,
        private PpeImportAnalyzer $analyzer,
    ) {}

    /** Store the file and suggest a sheet, header row and mapping. */
    public function upload(User $user, UploadedFile $upload): ImportBatch
    {
        $file = $this->files->store($upload, $user);
        $batch = ImportBatch::query()->create([
            'company_id' => $user->company_id,
            'file_id' => $file->id,
            'type' => ImportType::PpeItems,
            'status' => ImportStatus::Uploaded,
        ]);

        $workbook = new PpeWorkbook($this->files->absolutePath($batch));
        $sheets = $workbook->sheetNames();
        $rows = $workbook->rows($sheets[0]);
        $headerRow = PpeWorkbook::guessHeaderRow($rows);
        $headers = PpeWorkbook::headers($rows, $headerRow);

        $batch->update(['summary' => [
            'sheets' => $sheets,
            'sheet' => $sheets[0],
            'header_row' => $headerRow,
            'headers' => self::headerList($headers),
            'mapping' => PpeImportField::suggest($headers),
            'fields' => self::fieldList(),
            'parse_description' => false,
        ]]);

        return $batch;
    }

    /**
     * Preview with the chosen sheet, header row and mapping. Changing the
     * sheet or header row re-reads the headers and suggests a new mapping.
     *
     * @param  array<string, int|null>|null  $mapping  null = suggest from the headers
     */
    public function analyse(ImportBatch $batch, string $sheet, int $headerRow, ?array $mapping, bool $parseDescription): ImportBatch
    {
        $this->assertOpen($batch);
        $workbook = new PpeWorkbook($this->files->absolutePath($batch));
        $rows = $workbook->rows($sheet);
        $headers = PpeWorkbook::headers($rows, $headerRow);
        if ($headers === []) {
            throw new DomainRuleViolation("Row {$headerRow} of \"{$sheet}\" is empty. Choose the row that has the column names.");
        }
        $mapping ??= PpeImportField::suggest($headers);

        $result = $this->analyzer->analyse($rows, $headerRow, $mapping, $parseDescription);
        $counts = $mapping[PpeImportField::Item->value] === null
            ? null
            : $this->dryRun($result['rows']);

        $batch->update([
            'status' => ImportStatus::Previewed,
            'total_rows' => count($result['rows']) + count($result['errors']),
            'ok_rows' => count($result['rows']),
            'failed_rows' => count($result['errors']),
            'summary' => [
                ...($batch->summary ?? []),
                'sheet' => $sheet,
                'header_row' => $headerRow,
                'headers' => self::headerList($headers),
                'mapping' => $mapping,
                'parse_description' => $parseDescription,
                'counts' => $counts,
                'preview' => array_map(self::previewRow(...), array_slice($result['rows'], 0, self::PREVIEW_ROWS)),
                'errors' => array_slice($result['errors'], 0, self::MAX_ERRORS),
                'ready' => $counts !== null && $result['rows'] !== [],
            ],
        ]);

        return $batch;
    }

    /** Save what the last preview showed. Rows with errors are skipped. */
    public function confirm(ImportBatch $batch): ImportBatch
    {
        $this->assertOpen($batch);
        /** @var array{sheet: string, header_row: int, mapping: array<string, int|null>, parse_description: bool, ready?: bool} $summary */
        $summary = $batch->summary ?? [];
        if ($batch->status !== ImportStatus::Previewed || ($summary['ready'] ?? false) !== true) {
            throw new DomainRuleViolation('Check the preview first: map at least the item name and fix the file if no row can be used.');
        }

        $rows = (new PpeWorkbook($this->files->absolutePath($batch)))->rows($summary['sheet']);
        $result = $this->analyzer->analyse($rows, $summary['header_row'], $summary['mapping'], $summary['parse_description']);

        $batch->update(['status' => ImportStatus::Processing, 'started_at' => now()]);
        $counts = DB::transaction(fn (): array => $this->save($result['rows']));

        $batch->update([
            'status' => ImportStatus::Completed,
            'finished_at' => now(),
            'summary' => [...$summary, 'counts' => $counts],
        ]);

        activity('lookups')
            ->performedOn($batch)
            ->withProperties($counts)
            ->event('imported')
            ->log('PPE items imported from Excel');

        return $batch;
    }

    /**
     * @param  list<PpeRow>  $rows
     * @return Counts
     */
    private function dryRun(array $rows): array
    {
        DB::beginTransaction();
        try {
            return $this->save($rows);
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @param  list<PpeRow>  $rows
     * @return Counts
     */
    private function save(array $rows): array
    {
        $counts = ['new_items' => 0, 'updated_items' => 0, 'new_variants' => 0, 'updated_variants' => 0];

        foreach ($rows as $row) {
            $itemValues = array_filter(['unit' => $row['unit'], 'validity_days' => $row['validity_days']], fn ($v) => $v !== null);
            $variantValues = array_filter(['colour' => $row['colour'], 'size' => $row['size'], 'category' => $row['category']], fn ($v) => $v !== null);

            // 1. Known ERP code: update that variant (and its item), wherever it lives.
            // (Deleted rows count too: the ERP code and the name are unique even after a delete.)
            $variant = $row['erp_item_code'] === null ? null
                : PpeItemVariant::withTrashed()->where('erp_item_code', $row['erp_item_code'])->first();
            if ($variant !== null) {
                $variant->fill($variantValues);
                if ($variant->trashed()) {
                    $variant->restore();
                    $counts['updated_variants']++;
                }
                if ($variant->isDirty()) {
                    $variant->save();
                    $counts['updated_variants']++;
                }
                $this->updateItem($variant->item, $itemValues, $counts);

                continue;
            }

            // 2. Item by name, or a new item.
            $item = PpeItem::withTrashed()->whereRaw('LOWER(name) = ?', [mb_strtolower($row['item'])])->first();
            if ($item?->trashed()) {
                $item->restore();
                $counts['updated_items']++;
            }
            if ($item === null) {
                $item = PpeItem::query()->create(['name' => $row['item'], 'unit' => 'NOS', ...$itemValues]);
                $counts['new_items']++;
            } else {
                $this->updateItem($item, $itemValues, $counts);
            }

            // 3. A row with only an item name adds no variant.
            if ($variantValues === [] && $row['erp_item_code'] === null) {
                continue;
            }
            $variant = $item->variants()
                ->where('colour', $row['colour'])->where('size', $row['size'])
                ->where('category', $row['category']?->value)
                ->first();
            if ($variant === null) {
                $item->variants()->create([...$variantValues, 'erp_item_code' => $row['erp_item_code']]);
                $counts['new_variants']++;
            } elseif ($row['erp_item_code'] !== null && $variant->erp_item_code === null) {
                $variant->update(['erp_item_code' => $row['erp_item_code']]);
                $counts['updated_variants']++;
            }
        }

        return $counts;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  Counts  $counts
     */
    private function updateItem(PpeItem $item, array $values, array &$counts): void
    {
        $item->fill($values);
        if ($item->isDirty()) {
            $item->save();
            $counts['updated_items']++;
        }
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
        return array_map(fn (PpeImportField $f): array => [
            'key' => $f->value, 'label' => $f->label(), 'required' => $f === PpeImportField::Item,
        ], PpeImportField::cases());
    }

    /**
     * @param  PpeRow  $row
     * @return array<string, int|string|null>
     */
    private static function previewRow(array $row): array
    {
        return [...$row, 'category' => $row['category']?->value];
    }
}
