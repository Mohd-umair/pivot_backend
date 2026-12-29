<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Exceptions\DomainRuleViolation;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\Employee;
use App\Models\Project;
use App\Models\SupplierWorker;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Supplier workers from Excel: the first sheet, one worker per row. The same
 * code checks the file and saves it, so the check shows exactly what will
 * happen. A row with a problem is skipped and listed; the others are saved.
 *
 * @phpstan-type Problem array{row: int, message: string}
 * @phpstan-type Result array{saved: bool, new: int, changed: int, same: int, problems: list<Problem>, problem_count: int}
 */
final readonly class SupplierWorkerImport
{
    /** Heading in the file => other names it is accepted under. */
    public const array COLUMNS = [
        'Punch number' => ['punch no', 'punch no.', 'biotime number', 'biotime no'],
        'Name' => ['worker name', 'full name'],
        'Supplier' => ['supplier name', 'supplier company', 'company'],
        'Trade' => ['position', 'designation'],
    ];

    private const int MAX_PROBLEMS = 200;

    public function __construct(private SupplierWorkers $workers, private ManpowerAccess $access) {}

    /** @return Result */
    public function run(User $user, Project $project, string $path, bool $save): array
    {
        $rows = $this->read($path);
        $companyId = (int) $user->company_id;
        $numbers = array_values(array_unique(array_filter(array_column($rows, 'punch_no'), static fn (string $n): bool => $n !== '')));

        /** @var array<string, true> $employees */
        $employees = [];
        /** @var array<string, SupplierWorker> $known */
        $known = [];
        foreach (array_chunk($numbers, 500) as $chunk) {
            foreach (Employee::query()->withoutGlobalScopes()->whereNull('deleted_at')->where('company_id', $companyId)->whereIn('employee_no', $chunk)->pluck('employee_no') as $no) {
                $employees['#'.mb_strtoupper((string) $no)] = true;
            }
            foreach (SupplierWorker::query()->with('supplier')->where('company_id', $companyId)->whereIn('punch_no', $chunk)->get() as $worker) {
                $known['#'.$worker->punch_no] = $worker;
            }
        }

        $result = ['saved' => $save, 'new' => 0, 'changed' => 0, 'same' => 0, 'problems' => [], 'problem_count' => 0];
        $seen = $todo = [];
        foreach ($rows as $no => $row) {
            $key = '#'.$row['punch_no'];
            $worker = $known[$key] ?? null;
            $problem = match (true) {
                $row['punch_no'] === '' => 'The punch number is missing.',
                preg_match(SupplierWorker::PUNCH_NO, $row['punch_no']) !== 1 => "\"{$row['punch_no']}\" is not a punch number.",
                $row['name'] === '' => 'The name is missing.',
                $row['supplier'] === '' => 'The supplier is missing.',
                mb_strlen($row['name']) > 150 || mb_strlen($row['supplier']) > 150 || mb_strlen($row['trade']) > 100 => 'A value in this row is too long.',
                isset($seen[$key]) => "The punch number {$row['punch_no']} is already in row {$seen[$key]}.",
                isset($employees[$key]) => "The number {$row['punch_no']} is in the employee list, so this is not a supplier worker.",
                $worker !== null && ! $this->access->can($user, 'manpower.supplier-workers.import', $worker->project_id) => "The number {$row['punch_no']} is used by a supplier worker of another project.",
                default => null,
            };
            $seen[$key] ??= $no;
            if ($problem !== null) {
                $result['problem_count']++;
                if (count($result['problems']) < self::MAX_PROBLEMS) {
                    $result['problems'][] = ['row' => $no, 'message' => $problem];
                }

                continue;
            }

            $data = [
                'punch_no' => $row['punch_no'], 'name' => $row['name'], 'supplier' => $row['supplier'],
                // An empty trade never wipes one that is already there.
                'trade' => $row['trade'] !== '' ? $row['trade'] : $worker?->trade,
                'project_id' => $project->id, 'is_active' => true,
            ];
            if ($worker !== null && $this->isSame($worker, $data)) {
                $result['same']++;

                continue;
            }
            $result[$worker === null ? 'new' : 'changed']++;
            $todo[] = [$data, $worker];
        }

        if ($save) {
            DB::transaction(function () use ($companyId, $todo): void {
                foreach ($todo as [$data, $worker]) {
                    $this->workers->save($companyId, $data, $worker);
                }
            });
        }

        return $result;
    }

    /** @param array{name: string, supplier: string, trade: string|null, project_id: int, is_active: bool} $data */
    private function isSame(SupplierWorker $worker, array $data): bool
    {
        return $worker->name === $data['name'] && $worker->trade === $data['trade']
            && $worker->project_id === $data['project_id'] && $worker->is_active
            && mb_strtolower($worker->supplier->name) === mb_strtolower($data['supplier']);
    }

    /** @return array<int, array{punch_no: string, name: string, supplier: string, trade: string}> by row number in the file */
    private function read(string $path): array
    {
        $book = new PpeWorkbook($path);
        $rows = $book->rows($book->sheetNames()[0]);

        // The heading row: the first of those with the most of our headings.
        $headerRow = 0;
        $columns = [];
        foreach ($rows as $no => $cells) {
            $found = $this->columns($cells);
            if (count($found) > count($columns)) {
                [$headerRow, $columns] = [$no, $found];
            }
        }
        $missing = array_diff(['Punch number', 'Name', 'Supplier'], array_keys($columns));
        if ($missing !== []) {
            throw new DomainRuleViolation('The first sheet has no column called '.implode(', ', $missing).'. Download the empty file and use its headings.');
        }

        $out = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }
            $value = static fn (string $column): string => isset($columns[$column]) ? $cells[$columns[$column]] ?? '' : '';
            $row = ['punch_no' => mb_strtoupper($value('Punch number')), 'name' => $value('Name'), 'supplier' => $value('Supplier'), 'trade' => $value('Trade')];
            if (implode('', $row) !== '') {
                $out[$no] = $row;
            }
        }
        if ($out === []) {
            throw new DomainRuleViolation('The first sheet has no workers under the headings.');
        }

        return $out;
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, int> our heading => 0-based column
     */
    private function columns(array $cells): array
    {
        $found = [];
        foreach ($cells as $i => $cell) {
            $text = mb_strtolower($cell);
            foreach (self::COLUMNS as $heading => $others) {
                if (! isset($found[$heading]) && ($text === mb_strtolower($heading) || in_array($text, $others, true))) {
                    $found[$heading] = $i;
                }
            }
        }

        return $found;
    }
}
