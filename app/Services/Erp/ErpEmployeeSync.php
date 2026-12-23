<?php

declare(strict_types=1);

namespace App\Services\Erp;

use App\Contracts\Erp\EmployeeSource;
use App\Enums\EmployeeStatus;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Employees\ImportedRecords;
use App\Imports\Employees\ImportField;
use App\Imports\Employees\LookupIndex;
use App\Imports\Employees\RowMapper;
use App\Models\Employee;
use App\Models\Project;
use App\Services\Employees\EmployeeTransferService;
use App\Services\Hse\HelmetTagIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Brings the ERP's employees into the app, matched on employee number.
 *
 * "ERP wins": every field the ERP sends overwrites the app's value; an EMPTY
 * ERP value never wipes one. Fields the ERP does not send stay the app's.
 *
 *  - new in the ERP: employee + assignment on their project + helmet tag
 *    (someone already "left" in the ERP is not added, unless configured)
 *  - changed in the ERP: fields updated; another project = a transfer dated
 *    from the ERP's transfer list; "left" closes the helmet tag (configurable)
 *  - unchanged since the last sync (same row fingerprint): skipped
 *  - a row that cannot be saved is logged and retried on the next run
 *
 * The row checks reuse the Excel import's RowMapper and LookupIndex, so ERP
 * and Excel data are cleaned and matched the same way.
 *
 * @phpstan-import-type MappedRow from RowMapper
 * @phpstan-import-type Problem from RowMapper
 * @phpstan-import-type ErpRow from EmployeeSource
 * @phpstan-import-type ErpTransfer from EmployeeSource
 *
 * @phpstan-type Counts array{read: int, created: int, updated: int, unchanged: int, transferred: int, left: int, not_added_left: int, failed: int, incomplete: int}
 * @phpstan-type SyncError array{employee_no: string|null, field: string|null, message: string, row_skipped: bool}
 */
final class ErpEmployeeSync
{
    /** App fields that go through the Excel import's RowMapper, in cell order. */
    private const array MAPPED_FIELDS = [
        ImportField::EmployeeNo, ImportField::FullName, ImportField::ContractType, ImportField::Position,
        ImportField::Department, ImportField::Nationality, ImportField::DateOfBirth, ImportField::JoiningDate,
        ImportField::PassportNo, ImportField::PassportExpiry, ImportField::EmiratesIdNo, ImportField::EmiratesIdExpiry,
        ImportField::VisaNo, ImportField::VisaExpiry,
    ];

    /** Most errors kept per run; the rest are only counted. */
    private const int MAX_ERRORS = 2000;

    /** @var Counts */
    private array $counts;

    /** @var list<SyncError> */
    private array $errors = [];

    private int $errorsDropped = 0;

    private int $companyId;

    private LookupIndex $lookups;

    private RowMapper $mapper;

    private CarbonImmutable $today;

    /** @var array<string, true> upper-case employee numbers on more than one ERP row */
    private array $duplicates = [];

    /** @var array<string, ErpTransfer> */
    private array $transfers = [];

    /** @var array<int, Project> */
    private array $projectCache = [];

    private string $configPrint;

    public function __construct(
        private readonly EmployeeSource $source,
        private readonly EmployeeTransferService $assignments,
        private readonly HelmetTagIssuer $tags,
        private readonly ImportedRecords $records,
        private readonly ApprovedTransferHold $hold,
    ) {}

    /**
     * Runs a full sync for one company. With $dryRun nothing is saved: the
     * work is done in a transaction that is rolled back, so the counts and
     * errors show exactly what a real run would do.
     *
     * @return array{counts: Counts, errors: list<SyncError>, errors_dropped: int}
     */
    public function sync(int $companyId, bool $dryRun = false): array
    {
        $this->companyId = $companyId;
        $this->counts = ['read' => 0, 'created' => 0, 'updated' => 0, 'unchanged' => 0, 'transferred' => 0, 'left' => 0, 'not_added_left' => 0, 'failed' => 0, 'incomplete' => 0];
        $this->errors = [];
        $this->errorsDropped = 0;
        $this->projectCache = [];
        $this->today = CarbonImmutable::now((string) config('induction.timezone'))->startOfDay();
        $this->configPrint = sha1((string) json_encode([
            config('erp.employees.columns'), config('erp.status_map'), config('erp.contract_map'), config('erp.nationality_map'),
        ]));

        $this->source->ping();
        $this->duplicates = array_fill_keys($this->source->duplicateEmployeeNumbers(), true);
        $this->transfers = $this->source->latestTransfers();
        $this->lookups = new LookupIndex($companyId);
        $this->hold->load($companyId);
        $this->mapper = new RowMapper($this->cellMapping(), $this->lookups);

        $work = function (): void {
            foreach ($this->source->chunks(max(1, (int) config('erp.chunk', 500))) as $rows) {
                $this->chunk($rows);
            }
        };

        if ($dryRun) {
            DB::beginTransaction();
            try {
                $work();
            } finally {
                DB::rollBack();
            }
        } else {
            $work();
        }

        return ['counts' => $this->counts, 'errors' => $this->errors, 'errors_dropped' => $this->errorsDropped];
    }

    /** @param list<ErpRow> $rows */
    private function chunk(array $rows): void
    {
        $this->counts['read'] += count($rows);

        $numbers = [];
        foreach ($rows as $row) {
            $no = trim((string) ($row['employee_no'] ?? ''));
            if ($no !== '') {
                $numbers[] = $no;
            }
        }
        $existing = Employee::query()->withoutGlobalScopes()->withTrashed()
            ->where('company_id', $this->companyId)
            ->whereIn('employee_no', $numbers)
            ->get()
            ->keyBy(fn (Employee $e): string => mb_strtoupper($e->employee_no));

        DB::transaction(function () use ($rows, $existing): void {
            /** @var list<array{row_no: int, employee_id: int, documents: list<array<string, mixed>>, phones: list<string>, contact_name: string|null}> $items */
            $items = [];
            /** @var array<int, array{employee_id: int, employee_no: string, hash: string, clean: bool}> $saved */
            $saved = [];

            foreach ($rows as $i => $erp) {
                $result = $this->row($erp, $existing);
                if ($result === null) {
                    continue;
                }
                [$employee, $row, $hash, $clean] = $result;
                $items[] = ['row_no' => $i, 'employee_id' => $employee->id, 'documents' => $row['documents'], 'phones' => [], 'contact_name' => null];
                $saved[$i] = ['employee_id' => $employee->id, 'employee_no' => $employee->employee_no, 'hash' => $hash, 'clean' => $clean];
            }

            /** @phpstan-ignore argument.type (documents are RowMapper Documents) */
            foreach ($this->records->save($items) as $i => $problems) {
                if ($problems === [] || ! isset($saved[$i])) {
                    continue;
                }
                $saved[$i]['clean'] = false;
                $this->problems($saved[$i]['employee_no'], $problems, skipped: false);
            }

            // Fingerprint only rows saved without a problem: the others are
            // tried (and reported) again on the next run.
            $now = now();
            foreach ($saved as $s) {
                Employee::query()->withoutGlobalScopes()->whereKey($s['employee_id'])->update([
                    'erp_row_hash' => $s['clean'] ? $s['hash'] : null,
                    'erp_synced_at' => $now,
                ]);
            }
        });
    }

    /**
     * @param  ErpRow  $erp
     * @param  \Illuminate\Support\Collection<string, Employee>  $existing
     * @return array{0: Employee, 1: MappedRow, 2: string, 3: bool}|null saved employee, its row, fingerprint, saved without problems
     */
    private function row(array $erp, $existing): ?array
    {
        $no = trim((string) ($erp['employee_no'] ?? ''));
        if (isset($this->duplicates[mb_strtoupper($no)])) {
            $this->fail($no, ImportField::EmployeeNo->label(), "Employee number {$no} is on more than one row in the ERP. Fix it in the ERP; it is synced once it appears only once.");

            return null;
        }

        [$row, $problems] = $this->mapper->map($this->cells($erp));
        if ($row === null) {
            $this->problems($no !== '' ? $no : null, $problems, skipped: true);

            return null;
        }
        $no = $row['employee_no'];
        $employee = $existing->get(mb_strtoupper($no));
        // Keyed hash: the row holds ID numbers, so a plain hash could be guessed back.
        $hash = hash_hmac('sha1', $this->configPrint.'|'.json_encode($erp), (string) config('app.key'));

        if ($employee !== null && ! $employee->trashed() && $employee->erp_row_hash === $hash) {
            $this->counts['unchanged']++;

            return null;
        }

        [$status, $statusProblem] = $this->status($erp['status'] ?? null);
        if ($statusProblem !== null) {
            // A new employee is not added with a status we can't read (they
            // could be a leaver); an existing one keeps their current status.
            $problems[] = $employee === null ? ['column' => 'Status', 'message' => str_replace('; the status was left as it is.', '; a new employee is not added until it is mapped.', $statusProblem['message']), 'skips' => true] : $statusProblem;
        }

        if ($employee === null && $status === EmployeeStatus::Left && ! config('erp.add_new_left_employees')) {
            $this->counts['not_added_left']++;

            return null;
        }

        [$ids, $lookupProblems] = $this->resolve($row, $erp, isNew: $employee === null);
        $problems = [...$problems, ...$lookupProblems];
        if ($employee === null) {
            foreach ([ImportField::FullName, ImportField::ContractType] as $field) {
                if ($row[$field->value] === null) {
                    $problems[] = RowMapper::problem($field, "{$field->label()} is empty in the ERP. A new employee needs it.");
                }
            }
        }

        if (RowMapper::skips($problems)) {
            $this->problems($no, $problems, skipped: true);

            return null;
        }

        try {
            // Savepoint per row: a row that breaks a business rule is rolled back alone.
            $saved = DB::transaction(fn (): Employee => $employee === null
                ? $this->create($row, $ids, $status)
                : $this->update($employee, $row, $ids, $status, $erp));
        } catch (DomainRuleViolation $e) {
            $this->fail($no, null, $e->getMessage());

            return null;
        }

        if ($problems !== []) {
            $this->problems($no, $problems, skipped: false);
        }

        return [$saved, $row, $hash, $problems === []];
    }

    /**
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     */
    private function create(array $row, array $ids, ?EmployeeStatus $status): Employee
    {
        $employee = Employee::query()->create([
            ...$this->columns($row, $ids),
            'company_id' => $this->companyId,
            'status' => $status ?? EmployeeStatus::Active,
        ]);
        if ($ids['project'] !== null) {
            $start = $row['joining_date'] !== null ? CarbonImmutable::parse($row['joining_date']) : $this->today;
            $this->assignments->start($employee, $this->project($ids['project']), $start);
        }
        if ($employee->status !== EmployeeStatus::Left) {
            $this->tags->ensureActiveTag($employee);
        }
        $this->counts['created']++;

        return $employee;
    }

    /**
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     * @param  ErpRow  $erp
     */
    private function update(Employee $employee, array $row, array $ids, ?EmployeeStatus $status, array $erp): Employee
    {
        if ($employee->trashed()) {
            $employee->restore(); // back in the ERP: the record returns with its history
        }

        $was = $employee->status;
        $employee->fill($this->columns($row, $ids));
        if ($status !== null) {
            $employee->status = $status;
        }
        if ($employee->isDirty()) {
            $employee->save();
        }

        $held = $ids['project'] !== null && $this->hold->keeps($employee, $ids['project']);
        if ($ids['project'] !== null && $employee->current_project_id === null) {
            $this->assignments->start($employee, $this->project($ids['project']), $this->today);
        } elseif ($ids['project'] !== null && ! $held && $employee->current_project_id !== $ids['project']) {
            $this->assignments->transfer($employee, $this->project($ids['project']), $this->transferDate($employee, $erp), 'ERP transfer');
            $this->counts['transferred']++;
        }

        if ($employee->status === EmployeeStatus::Left) {
            if ($was !== EmployeeStatus::Left) {
                $this->counts['left']++;
                if (config('erp.revoke_helmet_tag_on_left')) {
                    $this->tags->revoke($employee);
                }
            }
        } else {
            $this->tags->ensureActiveTag($employee);
        }

        $this->counts['updated']++;

        return $employee;
    }

    /**
     * The day of the ERP's latest transfer to this project; the sync date when
     * the ERP has none, or it would fall before the current assignment.
     *
     * @param  ErpRow  $erp
     */
    private function transferDate(Employee $employee, array $erp): CarbonImmutable
    {
        $latest = $this->transfers[mb_strtoupper($employee->employee_no)] ?? null;
        $code = trim((string) ($erp['project_code'] ?? ''));
        if ($latest === null || $code === '' || strcasecmp($latest['to_project_code'], $code) !== 0) {
            return $this->today;
        }

        $day = CarbonImmutable::parse($latest['date'])->startOfDay();
        $open = $this->assignments->openAssignment($employee);
        if ($day->greaterThan($this->today) || ($open !== null && $day->toDateString() < $open->start_date->toDateString())) {
            return $this->today;
        }

        return $day;
    }

    /**
     * ERP status word => app status, from config/erp.php status_map.
     *
     * @return array{0: EmployeeStatus|null, 1: Problem|null}
     */
    private function status(mixed $text): array
    {
        $text = trim((string) $text);
        if ($text === '' || ! array_key_exists('status', (array) config('erp.employees.columns'))) {
            return [null, null];
        }
        /** @var array<string, string> $map */
        $map = array_change_key_case((array) config('erp.status_map'), CASE_LOWER);
        $status = EmployeeStatus::tryFrom($map[mb_strtolower($text)] ?? '');

        return $status !== null
            ? [$status, null]
            : [null, ['column' => 'Status', 'message' => "ERP status \"{$text}\" is not in config/erp.php status_map; the status was left as it is.", 'skips' => false]];
    }

    /**
     * Project (ERP code first, then name), position and department => ids,
     * creating missing ones when config/erp.php allows it.
     *
     * @param  MappedRow  $row
     * @param  ErpRow  $erp
     * @return array{0: array{project: int|null, position: int|null, department: int|null}, 1: list<Problem>}
     */
    private function resolve(array $row, array $erp, bool $isNew): array
    {
        $ids = ['project' => null, 'position' => null, 'department' => null];
        $problems = [];

        $code = trim((string) ($erp['project_code'] ?? ''));
        $name = trim((string) ($erp['project_name'] ?? ''));
        $project = ($code !== '' ? $this->lookups->resolve(ImportField::Project, $code) : null)
            ?? ($name !== '' ? $this->lookups->resolve(ImportField::Project, $name) : null);
        if (! is_int($project) && ($code !== '' || $name !== '') && config('erp.create_missing.projects')) {
            $project = $code !== '' ? $this->lookups->createProjectWithCode($code, $name) : $this->lookups->createProject($name);
        }
        if (is_int($project)) {
            $ids['project'] = $project;
        } elseif ($isNew && $code === '' && $name === '' && config('erp.add_without_project')) {
            // Added with no project; the next sync places them once the ERP has one.
        } elseif ($isNew) {
            $label = trim($code.' '.$name);
            $problems[] = RowMapper::problem(ImportField::Project, $label === '' ? 'Project (work location) is empty in the ERP. A new employee needs it.' : "Unknown project \"{$label}\".");
        } elseif ($code !== '' || $name !== '') {
            $problems[] = RowMapper::problem(ImportField::Project, 'Unknown project "'.trim($code.' '.$name).'"; the current project was kept.', skips: false);
        }

        foreach ([[ImportField::Position, 'positions'], [ImportField::Department, 'departments']] as [$field, $setting]) {
            $text = $row[$field->value];
            if ($text === null) {
                continue;
            }
            $id = $this->lookups->resolve($field, $text);
            if (! is_int($id) && config("erp.create_missing.{$setting}")) {
                $id = $field === ImportField::Position ? $this->lookups->createPosition($text) : $this->lookups->createDepartment($text);
            }
            if (is_int($id)) {
                $ids[$field->value] = $id;
            } else {
                $problems[] = RowMapper::problem($field, "Unknown {$field->value} \"{$text}\".", skips: false);
            }
        }

        return [$ids, $problems];
    }

    /**
     * Values the ERP sent, as app columns (filled ones only: an empty ERP
     * value never wipes the app's).
     *
     * @param  MappedRow  $row
     * @param  array{project: int|null, position: int|null, department: int|null}  $ids
     * @return array<string, mixed>
     */
    private function columns(array $row, array $ids): array
    {
        $columns = ['employee_no' => $row['employee_no'], 'position_id' => $ids['position'], 'department_id' => $ids['department']];
        foreach (['full_name', 'contract_type', 'nationality_id', 'date_of_birth', 'joining_date'] as $key) {
            $columns[$key] = $row[$key];
        }

        return array_filter($columns, fn (mixed $value): bool => $value !== null);
    }

    /**
     * The ERP row as the cells RowMapper reads, after the config maps for
     * contract and nationality words.
     *
     * @param  ErpRow  $erp
     * @return array<int, mixed>
     */
    private function cells(array $erp): array
    {
        $contracts = array_change_key_case((array) config('erp.contract_map'), CASE_LOWER);
        $nationalities = array_change_key_case((array) config('erp.nationality_map'), CASE_LOWER);

        $cells = [];
        foreach (self::MAPPED_FIELDS as $i => $field) {
            $value = $erp[$field->value] ?? null;
            if (is_string($value)) {
                $lower = mb_strtolower(trim($value));
                $value = match ($field) {
                    ImportField::ContractType => $contracts[$lower] ?? $value,
                    ImportField::Nationality => $nationalities[$lower] ?? $value,
                    default => $value,
                };
            }
            $cells[$i] = $value;
        }

        return $cells;
    }

    /** @return array<string, int|null> field => cell index, for the fields config/erp.php maps */
    private function cellMapping(): array
    {
        $configured = (array) config('erp.employees.columns');
        $mapping = [];
        foreach (self::MAPPED_FIELDS as $i => $field) {
            $mapping[$field->value] = array_key_exists($field->value, $configured) ? $i : null;
        }

        return $mapping;
    }

    private function project(int $id): Project
    {
        return $this->projectCache[$id] ??= Project::query()->findOrFail($id);
    }

    /** @param list<Problem> $problems */
    private function problems(?string $employeeNo, array $problems, bool $skipped): void
    {
        if ($skipped) {
            $this->counts['failed']++;
        } else {
            $this->counts['incomplete']++;
        }
        foreach ($problems as $p) {
            $this->error($employeeNo, $p['column'] === '' ? null : $p['column'], $p['message'], $skipped);
        }
    }

    private function fail(?string $employeeNo, ?string $field, string $message): void
    {
        $this->counts['failed']++;
        $this->error($employeeNo, $field, $message, true);
    }

    private function error(?string $employeeNo, ?string $field, string $message, bool $skipped): void
    {
        if (count($this->errors) >= self::MAX_ERRORS) {
            $this->errorsDropped++;

            return;
        }
        $this->errors[] = [
            'employee_no' => $employeeNo === null ? null : mb_substr($employeeNo, 0, 64),
            'field' => $field,
            'message' => mb_substr($message, 0, 500),
            'row_skipped' => $skipped,
        ];
    }
}
