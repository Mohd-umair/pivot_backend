<?php

declare(strict_types=1);

namespace App\Imports\Employees;

use App\Enums\EmployeeStatus;
use App\Exceptions\DomainRuleViolation;
use App\Models\Employee;
use App\Models\ImportBatch;
use App\Models\ImportRowError;
use App\Models\Project;
use App\Services\Employees\EmployeeTransferService;
use App\Services\Hse\HelmetTagIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Applies a previewed file: upsert by employee_no, chunk by chunk (one
 * transaction each), so re-importing an updated list is safe.
 *
 *  - new employee: record + open assignment on its project + helmet tag
 *  - known employee: filled cells are updated; a different project = transfer
 *  - ID documents and emergency contacts: see ImportedRecords
 *  - bad rows (including every row of a duplicated employee_no) are skipped; a
 *    bad optional value is left out and its row still loads. Both go to
 *    import_row_errors
 *
 * @phpstan-import-type MappedRow from RowMapper
 * @phpstan-import-type Problem from RowMapper
 *
 * @phpstan-type Result array{created: int, updated: int, unchanged: int, transferred: int, failed: int, incomplete: int}
 */
final class EmployeeImporter
{
    /** @var list<array{0: int, 1: array<int, mixed>}> */
    private array $buffer = [];

    /** @var array<string, list<int>> duplicated employee_no (upper-case) => rows */
    private array $duplicates = [];

    /** @var Result */
    private array $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'transferred' => 0, 'failed' => 0, 'incomplete' => 0];

    private LookupIndex $lookups;

    private RowMapper $mapper;

    private ImportBatch $batch;

    private bool $createProjects = false;

    private bool $createPositions = false;

    private bool $createDepartments = false;

    private CarbonImmutable $today;

    /** @var array<int, Project> */
    private array $projectCache = [];

    public function __construct(
        private readonly EmployeeTransferService $assignments,
        private readonly HelmetTagIssuer $tags,
        private readonly ImportedRecords $records,
    ) {}

    /**
     * @param  array<string, int|null>  $mapping
     * @return Result
     */
    public function run(ImportBatch $batch, string $absolutePath, array $mapping, bool $createProjects, bool $createPositions, bool $createDepartments): array
    {
        $this->batch = $batch;
        $this->createProjects = $createProjects;
        $this->createPositions = $createPositions;
        $this->createDepartments = $createDepartments;
        $this->lookups = new LookupIndex($batch->company_id, ($batch->summary ?? [])['choices'] ?? []);
        $this->mapper = new RowMapper($mapping, $this->lookups);
        $this->today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();

        /** @var list<array{employee_no: string, rows: list<int>}> $dups */
        $dups = ($batch->summary ?? [])['duplicates'] ?? [];
        foreach ($dups as $dup) {
            $this->duplicates[mb_strtoupper($dup['employee_no'])] = $dup['rows'];
        }

        $summary = $batch->summary ?? [];
        (new HrWorkbook($absolutePath, $summary['sheet'] ?? null, $summary['header_row'] ?? null))->eachRow(
            function (int $rowNo, array $cells): void {
                $this->buffer[] = [$rowNo, $cells];
            },
            fn () => $this->flush(),
        );

        return $this->result;
    }

    private function flush(): void
    {
        if ($this->buffer === []) {
            return;
        }
        $rows = $this->buffer;
        $this->buffer = [];

        /** @var array<int, array{problems: list<Problem>, data: array<string, string|null>}> $report */
        $report = [];
        $before = $this->result;

        DB::transaction(function () use ($rows, &$report): void {
            $mapped = [];
            $originals = [];
            foreach ($rows as [$rowNo, $cells]) {
                [$row, $problems] = $this->mapper->map($cells);
                $originals[$rowNo] = $cells;
                $report[$rowNo] = ['problems' => $problems, 'data' => []];
                if ($row !== null) {
                    $mapped[$rowNo] = $row;
                }
            }

            $existing = Employee::query()->withoutGlobalScopes()->withTrashed()
                ->where('company_id', $this->batch->company_id)
                ->whereIn('employee_no', array_map(fn (array $r): string => $r['employee_no'], array_values($mapped)))
                ->get()
                ->keyBy(fn (Employee $e): string => mb_strtoupper($e->employee_no));

            $items = [];
            foreach ($mapped as $rowNo => $row) {
                $employee = $existing->get(mb_strtoupper($row['employee_no']));
                $problems = [...($employee === null ? RowMapper::missingForNew($row) : []), ...$this->duplicateProblem($row)];
                [$ids, $unknown] = $this->resolve($row, create: $problems === []);
                $problems = [...$problems, ...$unknown];
                $report[$rowNo]['problems'] = [...$report[$rowNo]['problems'], ...$problems];
                if (RowMapper::skips($problems)) {
                    continue;
                }

                try {
                    // Savepoint per row: a row that breaks a business rule is rolled back alone.
                    $saved = DB::transaction(fn (): Employee => $employee === null ? $this->create($row, $ids) : $this->update($employee, $row, $ids));
                } catch (DomainRuleViolation $e) {
                    $report[$rowNo]['problems'][] = ['column' => '', 'message' => $e->getMessage(), 'skips' => true];

                    continue;
                }
                $items[] = ['row_no' => $rowNo, 'employee_id' => $saved->id, 'documents' => $row['documents'], 'phones' => $row['phones'], 'contact_name' => $row['contact_name']];
            }

            foreach ($this->records->save($items) as $rowNo => $problems) {
                $report[$rowNo]['problems'] = [...$report[$rowNo]['problems'], ...$problems];
            }

            $report = array_filter($report, fn (array $r): bool => $r['problems'] !== []);
            foreach (array_keys($report) as $rowNo) {
                $report[$rowNo]['data'] = $this->mapper->original($originals[$rowNo]);
            }
        });

        $errors = [];
        $now = now();
        foreach ($report as $rowNo => ['problems' => $problems, 'data' => $data]) {
            $skipped = RowMapper::skips($problems);
            $this->result[$skipped ? 'failed' : 'incomplete']++;
            foreach ($problems as $p) {
                $errors[] = [
                    'import_batch_id' => $this->batch->id,
                    'row_no' => $rowNo,
                    'column' => $p['column'] === '' ? null : $p['column'],
                    'message' => mb_substr($p['message'], 0, 500),
                    'row_skipped' => $skipped,
                    'row_data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE),
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        foreach (array_chunk($errors, 200) as $chunk) {
            ImportRowError::query()->insert($chunk);
        }

        $ok = ($this->result['created'] - $before['created']) + ($this->result['updated'] - $before['updated']) + ($this->result['unchanged'] - $before['unchanged']);
        $this->batch->forceFill([
            'ok_rows' => $this->batch->ok_rows + $ok,
            'failed_rows' => $this->batch->failed_rows + ($this->result['failed'] - $before['failed']),
        ])->save();
    }

    /**
     * Project / position / department text => id, creating them only if the user
     * said so. An unknown project skips the row; the others are left out.
     *
     * @param  MappedRow  $row
     * @return array{0: array{project: int|null, position: int|null, department: int|null}, 1: list<Problem>}
     */
    private function resolve(array $row, bool $create): array
    {
        $ids = ['project' => null, 'position' => null, 'department' => null];
        $problems = [];

        foreach ([ImportField::Project, ImportField::Position, ImportField::Department] as $field) {
            $text = $row[$field->value];
            if ($text === null) {
                continue;
            }
            $id = $this->lookups->resolve($field, $text);
            if ($id === null && $create && $this->mayCreate($field) && ! RowMapper::skips($problems)) {
                $id = match ($field) {
                    ImportField::Project => $this->lookups->createProject($text),
                    ImportField::Position => $this->lookups->createPosition($text),
                    ImportField::Department => $this->lookups->createDepartment($text),
                };
            }
            if (is_int($id)) {
                $ids[$field->value] = $id;
            } elseif ($create && ! ($this->mayCreate($field) && RowMapper::skips($problems))) {
                $problems[] = RowMapper::problem($field, "Unknown {$field->value} \"{$text}\".", skips: $field === ImportField::Project);
            }
        }

        return [$ids, $problems];
    }

    private function mayCreate(ImportField $field): bool
    {
        return match ($field) {
            ImportField::Project => $this->createProjects,
            ImportField::Position => $this->createPositions,
            ImportField::Department => $this->createDepartments,
            default => false,
        };
    }

    /**
     * @param  MappedRow  $row
     * @return list<Problem>
     */
    private function duplicateProblem(array $row): array
    {
        $rows = $this->duplicates[mb_strtoupper($row['employee_no'])] ?? null;

        return $rows === null ? [] : [RowMapper::problem(ImportField::EmployeeNo, "Employee number {$row['employee_no']} appears ".count($rows).' times in the file (rows '.implode(', ', $rows).'). Fix the file and import again.')];
    }

    /**
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     */
    private function create(array $row, array $ids): Employee
    {
        $employee = Employee::query()->create([...$this->columns($row, $ids), 'company_id' => $this->batch->company_id]);
        $start = $row['joining_date'] !== null ? CarbonImmutable::parse($row['joining_date']) : $this->today;
        $this->assignments->start($employee, $this->project((int) $ids['project']), $start);
        $this->tags->ensureActiveTag($employee);
        $this->result['created']++;

        return $employee;
    }

    /**
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     */
    private function update(Employee $employee, array $row, array $ids): Employee
    {
        $changed = false;
        if ($employee->trashed()) {
            $employee->restore(); // back on the HR list: the record comes back with its history
            $changed = true;
        }

        $employee->fill($this->columns($row, $ids));
        if ($employee->isDirty()) {
            $employee->save();
            $changed = true;
        }

        if ($ids['project'] !== null && $employee->current_project_id === null) {
            $this->assignments->start($employee, $this->project($ids['project']), $this->today);
            $changed = true;
        } elseif ($ids['project'] !== null && $employee->current_project_id !== $ids['project']) {
            $this->assignments->transfer($employee, $this->project($ids['project']), $this->today, 'HR import '.$this->today->toDateString());
            $this->result['transferred']++;
            $changed = true;
        }

        if ($employee->status === EmployeeStatus::Active) {
            $this->tags->ensureActiveTag($employee);
        }

        $this->result[$changed ? 'updated' : 'unchanged']++;

        return $employee;
    }

    /**
     * Only filled cells: an empty one never wipes a value entered in the app.
     *
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     * @return array<string, mixed>
     */
    private function columns(array $row, array $ids): array
    {
        $columns = ['employee_no' => $row['employee_no'], 'position_id' => $ids['position'], 'department_id' => $ids['department']];
        foreach (['full_name', 'contract_type', 'nationality_id', 'blood_group', 'date_of_birth', 'joining_date', 'previous_engagement_note', 'other_info'] as $key) {
            $columns[$key] = $row[$key];
        }

        return array_filter($columns, fn (mixed $value): bool => $value !== null);
    }

    private function project(int $id): Project
    {
        return $this->projectCache[$id] ??= Project::query()->findOrFail($id);
    }
}
