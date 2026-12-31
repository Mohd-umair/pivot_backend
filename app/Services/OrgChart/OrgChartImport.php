<?php

declare(strict_types=1);

namespace App\Services\OrgChart;

use App\Enums\WorkShift;
use App\Exceptions\DomainRuleViolation;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\Employee;
use App\Models\OrgChartMember;
use App\Models\Project;
use App\Models\ProjectPackage;
use App\Models\ProjectTower;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills a chart from Excel: the first sheet, one person per row. The same code
 * checks the file and saves it, so the check shows exactly what will happen.
 * A row with a problem is left out and listed; the others are saved. A person
 * without a manager in the file stays as they are.
 *
 * @phpstan-type Problem array{row: int, message: string}
 * @phpstan-type Result array{saved: bool, new: int, changed: int, same: int, empty: int, problems: list<Problem>, problem_count: int}
 * @phpstan-type Row array{employee_no: string, reports_to: string, package: string|null, tower: string|null, section: string|null, shift: string|null}
 */
final readonly class OrgChartImport
{
    /** Written under "Reports to" for the head of the chart. */
    public const string TOP = 'TOP';

    /** Heading in the file => other names it is accepted under. */
    public const array COLUMNS = [
        'Employee no' => ['employee no.', 'employee number', 'emp no', 'emp no.', 'tally no', 'tally no.'],
        'Name' => ['employee name', 'full name'],
        'Designation' => ['position'],
        'Reports to' => ['reports to (employee no)', 'manager', 'manager no'],
        'Package' => [],
        'Tower' => ['building'],
        'Department' => ['section'], // its name until 31 Dec 2026; old files still work
        'Shift' => [],
    ];

    private const int MAX_PROBLEMS = 200;

    public function __construct(private OrgChart $charts, private ChartPeople $people, private ChartPlacement $placement) {}

    /** @return Result */
    public function run(Project $project, string $path, bool $save): array
    {
        $rows = $this->read($path);

        return DB::transaction(function () use ($project, $rows, $save): array {
            Project::query()->whereKey($project->id)->lockForUpdate()->first();

            return $this->apply($project, $rows, $save);
        });
    }

    /**
     * @param  array<int, Row>  $rows
     * @return Result
     */
    private function apply(Project $project, array $rows, bool $save): array
    {
        $state = $this->charts->state($project);
        $known = $state->people->reject->isVacant()->keyBy('employee_id');
        $employees = $this->employees($project, $rows);
        $chartable = $this->people->of($project)->pluck('id')->flip();
        $packages = $this->charts->packages($project)->where('is_active', true)->keyBy(static fn ($p): string => mb_strtolower($p->name));
        $towers = $this->charts->towers($project)->where('is_active', true)->keyBy(static fn ($t): string => mb_strtolower($t->name));
        $sections = $this->charts->sections($project)->keyBy(static fn ($s): string => mb_strtolower($s->name));

        /** @var array<int, string> $problems */
        $problems = [];
        /** @var array<int, array{row: int, employee: Employee, manager: string, values: array<string, mixed>}> $good by employee id */
        $good = [];
        $seen = [];
        $empty = 0;
        foreach ($rows as $no => $row) {
            $number = $row['employee_no'];
            $employee = $employees->get('#'.$number);
            $member = $employee === null ? null : $known->get($employee->id);
            $problem = match (true) {
                $number === '' => 'The employee number is missing.',
                isset($seen['#'.$number]) => "The employee number {$number} is already in row {$seen['#'.$number]}.",
                $row['reports_to'] === '' => null, // not filled in yet
                $employee === null => "There is no employee {$number}, or they have left.",
                $member === null && $employee->current_project_id !== $project->id => "{$number} is not on this project. If they work here too, add them on the chart page.",
                $member === null && ! $chartable->has($employee->id) => "The designation of {$number} is not shown on charts.",
                ($row['package'] ?? '') !== '' && ! $packages->has(mb_strtolower((string) $row['package'])) => "This project has no package called \"{$row['package']}\". Add it on Project setup first.",
                ($row['tower'] ?? '') !== '' && ! $towers->has(mb_strtolower((string) $row['tower'])) => "This project has no tower called \"{$row['tower']}\". Add it on Project setup first.",
                ($row['section'] ?? '') !== '' && ! $sections->has(mb_strtolower((string) $row['section'])) => "This project has no department called \"{$row['section']}\". Add it on Project setup first.",
                ($clash = $this->otherPackage($row, $packages, $towers)) !== null => $clash,
                ($row['shift'] ?? '') !== '' && WorkShift::tryFrom(mb_strtolower((string) $row['shift'])) === null => "The shift is \"{$row['shift']}\". Write Day or Night.",
                default => null,
            };
            $seen['#'.$number] ??= $no;
            if ($problem !== null) {
                $problems[$no] = $problem;
            } elseif ($row['reports_to'] === '' || $employee === null) {
                $empty++;
            } else {
                // A column that is not in the file changes nothing.
                $values = [];
                if ($row['tower'] !== null) {
                    $values['tower_id'] = $towers->get(mb_strtolower($row['tower']))?->id;
                }
                // In a tower: the package of that tower. Without one: the package the file names.
                $tower = array_key_exists('tower_id', $values) ? $towers->firstWhere('id', $values['tower_id']) : $member?->tower;
                if ($tower !== null) {
                    $values['package_id'] = $tower->package_id;
                } elseif ($row['package'] !== null) {
                    $values['package_id'] = $packages->get(mb_strtolower($row['package']))?->id;
                }
                if ($row['section'] !== null) {
                    $values['section_id'] = $sections->get(mb_strtolower($row['section']))?->id;
                }
                if (($row['shift'] ?? '') !== '') {
                    $values['shift'] = WorkShift::from(mb_strtolower((string) $row['shift']));
                }
                $good[$employee->id] = ['row' => $no, 'employee' => $employee, 'manager' => $row['reports_to'], 'values' => $values];
            }
        }

        $managers = $this->keepWhatReachesTheTop($good, $problems, $employees, $state);

        $result = ['saved' => $save, 'new' => 0, 'changed' => 0, 'same' => 0, 'empty' => $empty, 'problems' => [], 'problem_count' => count($problems)];
        /** @var array<int, OrgChartMember> $saved by employee id */
        $saved = $known->all();
        $todo = [];
        foreach ($good as $id => $item) {
            $member = $known->get($id);
            $managerNow = $member?->reports_to_id === null ? null : $state->people->get($member->reports_to_id)?->holder()?->id;
            $same = $member !== null && $state->isPlaced($member) && $managerNow === $managers[$id]
                && (clone $member)->fill($item['values'])->isClean();
            $result[$member === null ? 'new' : ($same ? 'same' : 'changed')]++;
            if (! $same) {
                $todo[$id] = $item;
            }
        }
        if ($save) {
            // First everybody gets a row, then the lines between them.
            foreach ($todo as $id => $item) {
                $saved[$id] = $this->placement->save($project, $item['employee'], $item['values']);
            }
            foreach ($todo as $id => $item) {
                $manager = $managers[$id];
                $saved[$id]->update(['reports_to_id' => $manager === null ? null : $saved[$manager]->id]);
            }
            $this->placement->tidy($project->id);
        }

        ksort($problems);
        foreach (array_slice($problems, 0, self::MAX_PROBLEMS, true) as $no => $message) {
            $result['problems'][] = ['row' => $no, 'message' => $message];
        }

        return $result;
    }

    /**
     * A tower is part of one package: the file cannot put somebody in that tower and in another package.
     *
     * @param  Row  $row
     * @param  Collection<string, ProjectPackage>  $packages
     * @param  Collection<string, ProjectTower>  $towers
     */
    private function otherPackage(array $row, Collection $packages, Collection $towers): ?string
    {
        $tower = $towers->get(mb_strtolower((string) ($row['tower'] ?? '')));
        $package = $packages->get(mb_strtolower((string) ($row['package'] ?? '')));
        if ($tower === null || $package === null || $tower->package_id === $package->id) {
            return null;
        }

        return $tower->package === null
            ? "{$tower->name} is in no package, so the package cannot be {$package->name}. Leave Package empty, or put the tower in the package on Project setup."
            : "{$tower->name} is part of the package {$tower->package->name}, not {$package->name}.";
    }

    /**
     * Every line of the file, followed upwards, must end at the top of the chart.
     * Rows that do not are taken out one round after the other, because a row
     * can hang on another one that is taken out.
     *
     * @param  array<int, array{row: int, employee: Employee, manager: string, values: array<string, mixed>}>  $good
     * @param  array<int, string>  $problems
     * @param  Collection<string, Employee>  $employees
     * @return array<int, int|null> employee id => employee id of the manager
     */
    private function keepWhatReachesTheTop(array &$good, array &$problems, Collection $employees, ChartState $state): array
    {
        // The chart as it is, by employee id: the next person above, past vacant posts; false = the manager is gone.
        $above = static function (OrgChartMember $member) use ($state): int|false|null {
            for ($seen = []; $member->reports_to_id !== null; $seen[$member->id] = true) {
                $member = $state->people->get($member->reports_to_id);
                if ($member === null || isset($seen[$member->id])) {
                    return false;
                }
                if (($holder = $member->holder()) !== null) {
                    return $holder->id;
                }
            }

            return null;
        };
        $now = $state->people->reject->isVacant()->mapWithKeys(static fn (OrgChartMember $m): array => [$m->employee_id => $above($m)])->all();

        do {
            $file = [];
            foreach ($good as $id => $item) {
                $file[$id] = mb_strtoupper($item['manager']) === self::TOP ? null : ($employees->get('#'.$item['manager'])->id ?? false);
            }
            $up = $file + $now;

            $bad = [];
            foreach ($good as $id => $item) {
                $at = $id;
                $blamed = $id; // the last row of the file on the way up
                $seen = [];
                while (true) {
                    if (isset($seen[$at])) {
                        // A circle: every row in it is wrong. Rows that only hang on it wait for the next round.
                        if ($at === $id) {
                            $bad[$id] = $file[$id] === $id ? 'Nobody can work under themselves.' : "{$item['employee']->employee_no} and {$item['manager']} work under each other in a circle.";
                        }
                        break;
                    }
                    $seen[$at] = true;
                    if (array_key_exists($at, $file)) {
                        $blamed = $at;
                    }
                    $next = array_key_exists($at, $up) ? $up[$at] : false;
                    if ($next === null) {
                        break;
                    }
                    if ($next === false) {
                        if ($blamed === $id) {
                            $bad[$id] = "The manager {$item['manager']} is not on the chart. Give them a row in the file, or put them on the chart first.";
                        }
                        break;
                    }
                    $at = $next;
                }
            }
            foreach ($bad as $id => $message) {
                $problems[$good[$id]['row']] = $message;
                unset($good[$id]);
            }
        } while ($bad !== []);

        return array_map(static fn (int|false|null $manager): ?int => $manager === false ? null : $manager, $file);
    }

    /**
     * @param  array<int, Row>  $rows
     * @return Collection<string, Employee> by "#number"
     */
    private function employees(Project $project, array $rows): Collection
    {
        $numbers = array_values(array_unique(array_filter([...array_column($rows, 'employee_no'), ...array_column($rows, 'reports_to')], static fn (string $n): bool => $n !== '')));
        $found = new Collection;
        foreach (array_chunk($numbers, 500) as $chunk) {
            foreach ($this->people->working($project->company_id)->whereIn('employee_no', $chunk)->get() as $employee) {
                $found->put('#'.mb_strtoupper($employee->employee_no), $employee);
            }
        }

        return $found;
    }

    /** @return array<int, Row> by row number in the file */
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
        $missing = array_diff(['Employee no', 'Reports to'], array_keys($columns));
        if ($missing !== []) {
            throw new DomainRuleViolation('The first sheet has no column called '.implode(', ', $missing).'. Download the list of people and use its headings.');
        }

        $out = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }
            $value = static fn (string $column): string => isset($columns[$column]) ? $cells[$columns[$column]] ?? '' : '';
            $optional = static fn (string $column): ?string => isset($columns[$column]) ? $value($column) : null;
            $out[$no] = [
                'employee_no' => mb_strtoupper($value('Employee no')), 'reports_to' => mb_strtoupper($value('Reports to')),
                'package' => $optional('Package'), 'tower' => $optional('Tower'), 'section' => $optional('Department'), 'shift' => $optional('Shift'),
            ];
        }
        if ($out === []) {
            throw new DomainRuleViolation('The first sheet has nobody under the headings.');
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
