<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Models\Employee;
use App\Models\ImportBatch;

/**
 * The preview step: reads the whole file WITHOUT writing anything and reports
 * what an import would do: rows, errors, duplicates, how many employees are
 * new or updated, and which projects / positions / departments would have to be created.
 */
final class ImportAnalyzer
{
    private const int SAMPLE_ERRORS = 50;

    private const int PREVIEW_ROWS = 10;

    /**
     * @param  array<string, int|null>|null  $mapping  null = suggest from the headers
     * @return array<string, mixed> the batch summary
     */
    public function analyse(ImportBatch $batch, string $absolutePath, ?array $mapping = null): array
    {
        $workbook = new HrWorkbook($absolutePath);
        $headers = $workbook->headers();
        $mapping = $this->cleanMapping($mapping ?? ImportField::suggest($headers), $headers);

        $summary = [
            'sheet' => $workbook->sheetName(),
            'header_row' => $workbook->headerRow(),
            'headers' => array_map(fn (int $i, string $label): array => ['index' => $i, 'label' => $label], array_keys($headers), $headers),
            'fields' => array_map(fn (ImportField $f): array => ['key' => $f->value, 'label' => $f->label(), 'required' => $f->required()], ImportField::cases()),
            'mapping' => $mapping,
            'missing_required' => array_values(array_map(
                fn (ImportField $f): string => $f->value,
                array_filter(ImportField::cases(), fn (ImportField $f): bool => $f->required() && $mapping[$f->value] === null),
            )),
        ];

        if ($summary['missing_required'] !== []) {
            return [...$summary, 'ready' => false, 'total_rows' => 0];
        }

        $lookups = new LookupIndex($batch->company_id);
        $mapper = new RowMapper($mapping, $lookups);

        $total = 0;
        $invalid = [];
        $errors = [];
        $preview = [];
        $rowsByNumber = [];
        $newProjects = [];
        $newPositions = [];
        $newDepartments = [];

        $workbook->eachRow(function (int $rowNo, array $cells) use (&$total, &$invalid, &$errors, &$preview, &$rowsByNumber, &$newProjects, &$newPositions, &$newDepartments, $mapper, $lookups): void {
            $total++;
            [$row, $problems] = $mapper->map($cells);

            foreach ($problems as $problem) {
                if (count($errors) < self::SAMPLE_ERRORS) {
                    $errors[] = ['row' => $rowNo, ...$problem];
                }
            }
            if ($row === null) {
                $invalid[$rowNo] = true;

                return;
            }

            $rowsByNumber[mb_strtoupper($row['employee_no'])][] = $rowNo;
            if ($lookups->project($row['project']) === null) {
                $key = LookupIndex::key($row['project']);
                $newProjects[$key] ??= ['text' => $row['project'], ...LookupIndex::proposeProject($row['project']), 'rows' => 0];
                $newProjects[$key]['rows']++;
            }
            if ($row['position'] !== null && $lookups->position($row['position']) === null) {
                $key = LookupIndex::key($row['position']);
                $newPositions[$key] ??= ['title' => $row['position'], 'rows' => 0];
                $newPositions[$key]['rows']++;
            }
            if ($row['department'] !== null && $lookups->department($row['department']) === null) {
                $key = LookupIndex::key($row['department']);
                $newDepartments[$key] ??= ['name' => $row['department'], 'rows' => 0];
                $newDepartments[$key]['rows']++;
            }
            if (count($preview) < self::PREVIEW_ROWS) {
                $preview[] = ['row' => $rowNo, 'employee_no' => $row['employee_no'], 'full_name' => $row['full_name'],
                    'contract_type' => $row['contract_type']->value, 'position' => $row['position'], 'project' => $row['project']];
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

        $validNumbers = array_keys(array_filter($rowsByNumber, fn (array $rows): bool => count($rows) === 1));
        $existing = 0;
        foreach (array_chunk($validNumbers, 1000) as $chunk) {
            $existing += Employee::query()->withoutGlobalScopes()->where('company_id', $batch->company_id)
                ->whereIn('employee_no', array_map('strval', $chunk))->count();
        }

        usort($newProjects, fn (array $a, array $b): int => $b['rows'] <=> $a['rows']);
        usort($newPositions, fn (array $a, array $b): int => $b['rows'] <=> $a['rows']);
        usort($newDepartments, fn (array $a, array $b): int => $b['rows'] <=> $a['rows']);
        $validRows = $total - count($invalid);

        return [
            ...$summary,
            'ready' => $validRows > 0, // a run where every row fails helps nobody
            'total_rows' => $total,
            'valid_rows' => $validRows,
            'invalid_rows' => count($invalid),
            'new_employees' => $validRows - $existing,
            'existing_employees' => $existing,
            'duplicates' => $duplicates,
            'new_projects' => $newProjects,
            'new_positions' => $newPositions,
            'new_departments' => $newDepartments,
            'errors_sample' => $errors,
            'preview' => $preview,
        ];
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
