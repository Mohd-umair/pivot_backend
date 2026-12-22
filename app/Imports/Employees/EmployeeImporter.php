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
 * Applies a previewed HR file: upsert by employee_no, chunk by chunk (500 rows
 * per transaction), so re-importing an updated HR list is safe.
 *
 *  - new employee: record + open assignment on its project + helmet tag
 *  - known employee: changed fields updated; a different project = transfer
 *  - bad rows (including every row of a duplicated employee_no) go to
 *    import_row_errors and are skipped; the rest of the file still loads
 *
 * @phpstan-import-type MappedRow from RowMapper
 * @phpstan-import-type ResolvedRow from RowMapper
 */
final class EmployeeImporter
{
    /** @var list<array{0: int, 1: array<int, mixed>}> */
    private array $buffer = [];

    /** @var array<string, list<int>> duplicated employee_no (upper-case) => rows */
    private array $duplicates = [];

    /** @var array{created: int, updated: int, unchanged: int, transferred: int, failed: int} */
    private array $result = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'transferred' => 0, 'failed' => 0];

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
    ) {}

    /**
     * @param  array<string, int|null>  $mapping
     * @return array{created: int, updated: int, unchanged: int, transferred: int, failed: int}
     */
    public function run(ImportBatch $batch, string $absolutePath, array $mapping, bool $createProjects, bool $createPositions, bool $createDepartments): array
    {
        $this->batch = $batch;
        $this->createProjects = $createProjects;
        $this->createPositions = $createPositions;
        $this->createDepartments = $createDepartments;
        $this->lookups = new LookupIndex($batch->company_id);
        $this->mapper = new RowMapper($mapping, $this->lookups);
        $this->today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();

        /** @var list<array{employee_no: string, rows: list<int>}> $dups */
        $dups = ($batch->summary ?? [])['duplicates'] ?? [];
        foreach ($dups as $dup) {
            $this->duplicates[mb_strtoupper($dup['employee_no'])] = $dup['rows'];
        }

        (new HrWorkbook($absolutePath))->eachRow(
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

        $errors = [];
        $before = $this->result;

        DB::transaction(function () use ($rows, &$errors): void {
            $mapped = [];
            foreach ($rows as [$rowNo, $cells]) {
                [$row, $problems] = $this->mapper->map($cells);
                $resolved = null;
                if ($row !== null) {
                    [$resolved, $problems] = $this->resolve($row);
                }
                if ($resolved === null || $problems !== []) {
                    foreach ($problems as $p) {
                        $errors[] = ['row_no' => $rowNo, ...$p, 'row_data' => $this->mapper->original($cells)];
                    }
                    $this->result['failed']++;

                    continue;
                }
                $mapped[$rowNo] = $resolved;
            }

            $existing = Employee::query()->withoutGlobalScopes()->withTrashed()
                ->where('company_id', $this->batch->company_id)
                ->whereIn('employee_no', array_map(fn (array $r): string => $r['employee_no'], array_values($mapped)))
                ->get()
                ->keyBy(fn (Employee $e): string => mb_strtoupper($e->employee_no));

            foreach ($mapped as $rowNo => $row) {
                $employee = $existing->get(mb_strtoupper($row['employee_no']));
                try {
                    // Savepoint per row: a row that breaks a business rule is rolled back alone.
                    DB::transaction(fn () => $employee === null ? $this->create($row) : $this->update($employee, $row));
                } catch (DomainRuleViolation $e) {
                    $errors[] = ['row_no' => $rowNo, 'column' => null, 'message' => $e->getMessage(), 'row_data' => ['employee_no' => $row['employee_no'], 'full_name' => $row['full_name']]];
                    $this->result['failed']++;
                }
            }
        });

        $now = now();
        foreach (array_chunk($errors, 200) as $chunk) {
            ImportRowError::query()->insert(array_map(fn (array $e): array => [
                'import_batch_id' => $this->batch->id,
                'row_no' => $e['row_no'],
                'column' => $e['column'],
                'message' => mb_substr($e['message'], 0, 500),
                'row_data' => json_encode($e['row_data'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }

        $ok = ($this->result['created'] - $before['created']) + ($this->result['updated'] - $before['updated']) + ($this->result['unchanged'] - $before['unchanged']);
        $this->batch->forceFill([
            'ok_rows' => $this->batch->ok_rows + $ok,
            'failed_rows' => $this->batch->failed_rows + ($this->result['failed'] - $before['failed']),
        ])->save();
    }

    /**
     * Project / position / department text => id (creating them only if the user said so),
     * plus the duplicate check. Returns the row with ids and any problems.
     *
     * @param  MappedRow  $row
     * @return array{0: ResolvedRow, 1: list<array{column: string, message: string}>}
     */
    private function resolve(array $row): array
    {
        $problems = [];

        $projectId = $this->lookups->project($row['project']);
        if ($projectId === null && $this->createProjects) {
            $projectId = $this->lookups->createProject($row['project']);
        }
        if ($projectId === null) {
            $problems[] = ['column' => ImportField::Project->label(), 'message' => "Unknown project \"{$row['project']}\"."];
        }

        $positionId = null;
        if ($row['position'] !== null) {
            $positionId = $this->lookups->position($row['position']);
            if ($positionId === null && $this->createPositions) {
                $positionId = $this->lookups->createPosition($row['position']);
            }
            if ($positionId === null) {
                $problems[] = ['column' => ImportField::Position->label(), 'message' => "Unknown position \"{$row['position']}\"."];
            }
        }

        $departmentId = null;
        if ($row['department'] !== null) {
            $departmentId = $this->lookups->department($row['department']);
            if ($departmentId === null && $this->createDepartments) {
                $departmentId = $this->lookups->createDepartment($row['department']);
            }
            if ($departmentId === null) {
                $problems[] = ['column' => ImportField::Department->label(), 'message' => "Unknown department \"{$row['department']}\"."];
            }
        }

        $dupRows = $this->duplicates[mb_strtoupper($row['employee_no'])] ?? null;
        if ($dupRows !== null) {
            $problems[] = ['column' => ImportField::EmployeeNo->label(), 'message' => "Employee number {$row['employee_no']} appears ".count($dupRows).' times in the file (rows '.implode(', ', $dupRows).'). Fix the file and import again.'];
        }

        return [[...$row, 'project_id' => $projectId, 'position_id' => $positionId, 'department_id' => $departmentId], $problems];
    }

    /** @param ResolvedRow $row */
    private function create(array $row): void
    {
        $employee = Employee::query()->create([...$this->columns($row), 'company_id' => $this->batch->company_id]);
        $start = isset($row['joining_date']) ? CarbonImmutable::parse($row['joining_date']) : $this->today;
        $this->assignments->start($employee, $this->project((int) $row['project_id']), $start);
        $this->tags->ensureActiveTag($employee);
        $this->result['created']++;
    }

    /** @param ResolvedRow $row */
    private function update(Employee $employee, array $row): void
    {
        $changed = false;
        if ($employee->trashed()) {
            $employee->restore(); // back on the HR list: the record comes back with its history
            $changed = true;
        }

        $employee->fill($this->columns($row));
        if ($employee->isDirty()) {
            $employee->save();
            $changed = true;
        }

        if ($employee->current_project_id === null) {
            $this->assignments->start($employee, $this->project((int) $row['project_id']), $this->today);
            $changed = true;
        } elseif ($employee->current_project_id !== $row['project_id']) {
            $this->assignments->transfer($employee, $this->project((int) $row['project_id']), $this->today, 'HR import '.$this->today->toDateString());
            $this->result['transferred']++;
            $changed = true;
        }

        if ($employee->status === EmployeeStatus::Active) {
            $this->tags->ensureActiveTag($employee);
        }

        $this->result[$changed ? 'updated' : 'unchanged']++;
    }

    /**
     * @param  ResolvedRow  $row
     * @return array<string, mixed>
     */
    private function columns(array $row): array
    {
        $columns = [
            'employee_no' => $row['employee_no'],
            'full_name' => $row['full_name'],
            'contract_type' => $row['contract_type'],
        ];
        if ($row['position_id'] !== null) {
            $columns['position_id'] = $row['position_id'];
        }
        foreach (['department_id', 'nationality_id', 'blood_group', 'date_of_birth', 'joining_date'] as $optional) {
            if (array_key_exists($optional, $row) && $row[$optional] !== null) {
                $columns[$optional] = $row[$optional];
            }
        }

        return $columns;
    }

    private function project(int $id): Project
    {
        return $this->projectCache[$id] ??= Project::query()->findOrFail($id);
    }
}
