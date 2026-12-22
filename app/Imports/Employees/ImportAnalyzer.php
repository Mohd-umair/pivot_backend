<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\ImportType;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\ImportLayout;

/**
 * The preview step: reads the whole file WITHOUT writing anything and reports
 * what an import would do: rows, errors, duplicates, how many employees are
 * new or updated, which projects / positions / departments would have to be
 * created, and which values the app does not know.
 */
final class ImportAnalyzer
{
    private const int SAMPLE_ERRORS = 50;

    private const int PREVIEW_ROWS = 10;

    private const int MAX_VALUES = 1000;

    /**
     * Everything left null is found by itself: sheet and heading row by their
     * headings, columns and values by the layout remembered for these headings,
     * else by the usual heading names.
     *
     * @param  array<string, int|null>|null  $mapping
     * @param  array<string, array<string, string|null>>|null  $choices  field => text => public id / code, null = leave empty
     * @return array<string, mixed> the batch summary
     */
    public function analyse(ImportBatch $batch, string $absolutePath, ?array $mapping = null, ?string $sheet = null, ?int $headerRow = null, ?array $choices = null): array
    {
        $layouts = ImportLayout::query()->where('company_id', $batch->company_id)->where('type', ImportType::Employees)->get()->keyBy('fingerprint');
        $workbook = new HrWorkbook($absolutePath, $sheet, $headerRow, array_map('strval', $layouts->keys()->all()));
        $headers = $workbook->headers();

        $remembered = $mapping === null ? $layouts->get(ImportLayout::fingerprint($headers)) : null;
        $mapping = $this->cleanMapping($mapping ?? $remembered?->mapping ?? ImportField::suggest($headers), $headers);
        $choices ??= $remembered->choices ?? [];

        $summary = [
            'sheets' => $workbook->sheetNames(),
            'sheet' => $workbook->sheetName(),
            'header_row' => $workbook->headerRow(),
            'headers' => array_map(fn (int $i, string $label): array => ['index' => $i, 'label' => $label], array_keys($headers), $headers),
            'fields' => array_map(fn (ImportField $f): array => ['key' => $f->value, 'label' => $f->label(), 'required' => $f->required(), 'needed_for_new' => $f->neededForNew()], ImportField::cases()),
            'mapping' => $mapping,
            'choices' => $choices,
            'remembered' => $remembered !== null,
            'missing_required' => array_values(array_map(
                fn (ImportField $f): string => $f->value,
                array_filter(ImportField::cases(), fn (ImportField $f): bool => $f->required() && $mapping[$f->value] === null),
            )),
        ];

        if ($summary['missing_required'] !== []) {
            return [...$summary, 'ready' => false, 'total_rows' => 0];
        }

        $lookups = new LookupIndex($batch->company_id, $choices);
        $mapper = new RowMapper($mapping, $lookups);
        $existing = $this->existingNumbers($batch->company_id);

        $total = 0;
        $invalid = [];
        $incomplete = [];
        $errors = [];
        $warnings = [];
        $preview = [];
        $rowsByNumber = [];
        $new = ['project' => [], 'position' => [], 'department' => []];
        $values = [];

        $workbook->eachRow(function (int $rowNo, array $cells) use (&$total, &$invalid, &$incomplete, &$errors, &$warnings, &$preview, &$rowsByNumber, &$new, &$values, $mapper, $lookups, $existing): void {
            $total++;

            foreach ($mapper->matchableTexts($cells) as $key => $text) {
                $field = ImportField::from($key);
                if ($lookups->match($field, $text) === null) {
                    $id = $key.'|'.LookupIndex::key($text);
                    $values[$id] ??= ['field' => $key, 'text' => $text, 'rows' => 0];
                    $values[$id]['rows']++;
                }
            }

            [$row, $problems] = $mapper->map($cells);
            if ($row !== null && ! isset($existing[mb_strtoupper($row['employee_no'])])) {
                $problems = [...$problems, ...RowMapper::missingForNew($row)];
            }

            $skipped = RowMapper::skips($problems);
            foreach ($problems as $problem) {
                if ($skipped && count($errors) < self::SAMPLE_ERRORS) {
                    $errors[] = ['row' => $rowNo, 'column' => $problem['column'], 'message' => $problem['message']];
                } elseif (! $skipped) {
                    $id = $problem['column'].'|'.$problem['message'];
                    $warnings[$id] ??= ['column' => $problem['column'], 'message' => $problem['message'], 'rows' => 0];
                    $warnings[$id]['rows']++;
                    $incomplete[$rowNo] = true;
                }
            }
            if ($row !== null) {
                $rowsByNumber[mb_strtoupper($row['employee_no'])][] = $rowNo;
            }
            if ($row === null || $skipped) {
                $invalid[$rowNo] = true;

                return;
            }

            foreach ([ImportField::Project, ImportField::Position, ImportField::Department] as $field) {
                $text = $row[$field->value];
                if ($text !== null && $lookups->resolve($field, $text) === null) {
                    $key = LookupIndex::key($text);
                    $new[$field->value][$key] ??= [...match ($field) {
                        ImportField::Project => ['text' => $text, ...LookupIndex::proposeProject($text)],
                        ImportField::Position => ['title' => $text],
                        default => ['name' => $text],
                    }, 'rows' => 0];
                    $new[$field->value][$key]['rows']++;
                }
            }
            if (count($preview) < self::PREVIEW_ROWS) {
                $preview[] = ['row' => $rowNo, 'employee_no' => $row['employee_no'], 'full_name' => $row['full_name'],
                    'contract_type' => $row['contract_type']?->value, 'position' => $row['position'], 'project' => $row['project']];
            }
        }, static function (): void {});

        $duplicates = [];
        foreach ($rowsByNumber as $number => $rows) {
            if (count($rows) > 1) {
                $duplicates[] = ['employee_no' => (string) $number, 'rows' => $rows];
                foreach ($rows as $r) {
                    $invalid[$r] = true;
                }
            }
        }

        $updates = 0;
        foreach ($rowsByNumber as $number => $rows) {
            $updates += count($rows) === 1 && ! isset($invalid[$rows[0]]) && isset($existing[$number]) ? 1 : 0;
        }
        $byRows = fn (array $a, array $b): int => $b['rows'] <=> $a['rows'];
        array_walk($new, fn (array &$list) => usort($list, $byRows));
        usort($values, $byRows);
        usort($warnings, $byRows);
        $validRows = $total - count($invalid);

        return [
            ...$summary,
            'ready' => $validRows > 0, // a run where every row fails helps nobody
            'total_rows' => $total,
            'valid_rows' => $validRows,
            'invalid_rows' => count($invalid),
            'incomplete_rows' => count(array_diff_key($incomplete, $invalid)),
            'new_employees' => $validRows - $updates,
            'existing_employees' => $updates,
            'duplicates' => $duplicates,
            'new_projects' => $new['project'],
            'new_positions' => $new['position'],
            'new_departments' => $new['department'],
            'unknown_values' => array_slice($values, 0, self::MAX_VALUES),
            'errors_sample' => $errors,
            'warnings' => array_slice($warnings, 0, self::SAMPLE_ERRORS),
            'preview' => $preview,
        ];
    }

    /** @return array<string, true> employee numbers (upper case) the app has, deleted ones included: they are restored */
    private function existingNumbers(int $companyId): array
    {
        $numbers = [];
        foreach (Employee::query()->withoutGlobalScopes()->where('company_id', $companyId)->toBase()->pluck('employee_no') as $number) {
            $numbers[mb_strtoupper((string) $number)] = true;
        }

        return $numbers;
    }

    /**
     * Keep only indexes that exist in the header row; one column per field.
     *
     * @param  array<string, mixed>  $mapping
     * @param  array<int, string>  $headers
     * @return array<string, int|null>
     */
    private function cleanMapping(array $mapping, array $headers): array
    {
        $clean = [];
        foreach (ImportField::cases() as $field) {
            $index = $mapping[$field->value] ?? null;
            $clean[$field->value] = is_int($index) && array_key_exists($index, $headers) ? $index : null;
        }

        return $clean;
    }
}
