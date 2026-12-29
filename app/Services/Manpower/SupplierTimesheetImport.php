<?php

declare(strict_types=1);

namespace App\Services\Manpower;

use App\Exceptions\DomainRuleViolation;
use App\Imports\Ppe\PpeWorkbook;
use App\Models\LabourSupplier;
use App\Models\Project;
use App\Models\SupplierWorker;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * A supplier's monthly timesheet from Excel: the first sheet, one worker per
 * row, one column per day (1 to 31) with the hours. A file with a problem is
 * not saved at all: half a timesheet would show differences that are not there.
 *
 * @phpstan-import-type Row from SupplierTimesheets
 *
 * @phpstan-type Result array{
 *   saved: bool, workers: int, man_days: int, minutes: int, differences: int, replaces: bool,
 *   problems: list<array{row: int, message: string}>, problem_count: int
 * }
 */
final readonly class SupplierTimesheetImport
{
    private const array PUNCH_NO = ['punch number', 'punch no', 'punch no.', 'biotime number', 'biotime no'];

    private const array NAME = ['name', 'worker name', 'full name'];

    private const int MAX_PROBLEMS = 200;

    public function __construct(private SupplierTimesheets $timesheets) {}

    /** @return list<string> */
    public static function headings(string $month): array
    {
        return ['Punch number', 'Name', ...array_map(strval(...), range(1, CarbonImmutable::parse("{$month}-01")->daysInMonth))];
    }

    /** @return Result */
    public function run(Project $project, LabourSupplier $supplier, string $month, string $path, string $fileName, bool $save): array
    {
        [$rows, $problems] = $this->read($path, $month);
        $result = [
            'saved' => false,
            'workers' => count($rows),
            'man_days' => array_sum(array_map(static fn (array $r): int => count($r['days']), $rows)),
            'minutes' => array_sum(array_map(static fn (array $r): int => array_sum($r['days']), $rows)),
            'differences' => $problems !== [] ? 0 : SupplierTimesheets::openCount($this->timesheets->compare($project, $supplier, $month, $rows)),
            'replaces' => $this->timesheets->find($project, $supplier, $month) !== null,
            'problems' => array_slice($problems, 0, self::MAX_PROBLEMS),
            'problem_count' => count($problems),
        ];
        if ($save && $problems === []) {
            $this->timesheets->save($project, $supplier, $month, $fileName, $rows);
            $result['saved'] = true;
        }

        return $result;
    }

    /** @return array{list<Row>, list<array{row: int, message: string}>} */
    private function read(string $path, string $month): array
    {
        $book = new PpeWorkbook($path);
        $rows = $book->rows($book->sheetNames()[0]);

        // The heading row: the first one with a punch number column and at least one day.
        $headerRow = $punchNo = $name = null;
        $dayColumns = [];
        foreach ($rows as $no => $cells) {
            $text = array_map(mb_strtolower(...), $cells);
            $found = array_find_key($text, static fn (string $t): bool => in_array($t, self::PUNCH_NO, true));
            $days = $this->days($cells, $month);
            if ($found !== null && $days !== []) {
                [$headerRow, $punchNo, $dayColumns] = [$no, $found, $days];
                $name = array_find_key($text, static fn (string $t): bool => in_array($t, self::NAME, true));
                break;
            }
        }
        if ($headerRow === null) {
            throw new DomainRuleViolation('The first sheet needs a heading row with Punch number and the days 1, 2, 3 and so on. Download the empty file and use its headings.');
        }

        $today = BusinessDate::today();
        $list = $problems = $seen = [];
        foreach ($rows as $no => $cells) {
            if ($no <= $headerRow) {
                continue;
            }
            $number = mb_strtoupper($cells[$punchNo] ?? '');
            $days = $wrong = [];
            foreach ($dayColumns as $day => $column) {
                $cell = $cells[$column] ?? '';
                if ($cell === '' || (is_numeric($cell) && (float) $cell === 0.0)) {
                    continue; // did not work
                }
                if (! is_numeric($cell) || $cell < 0 || $cell > 24) {
                    $wrong[] = "\"{$cell}\" on day {$day} is not a number of hours. Leave the box empty when they did not work.";
                } elseif ($month.'-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT) > $today) {
                    $wrong[] = "Day {$day} has not come yet, but it has hours.";
                } else {
                    $days[$day] = (int) round((float) $cell * 60);
                }
            }
            if ($number === '' && $days === [] && $wrong === []) {
                continue; // a line of text under the table
            }
            $wrong = [...match (true) {
                $number === '' => ['The punch number is missing. A total row must be taken out of the file.'],
                preg_match(SupplierWorker::PUNCH_NO, $number) !== 1 => ["\"{$number}\" is not a punch number."],
                isset($seen['#'.$number]) => ["The punch number {$number} is already in row {$seen['#'.$number]}."],
                default => [],
            }, ...$wrong];
            $seen['#'.$number] ??= $no;
            foreach ($wrong as $message) {
                $problems[] = ['row' => $no, 'message' => $message];
            }
            $list[] = ['punch_no' => $number, 'name' => $name === null ? '' : mb_substr($cells[$name] ?? '', 0, 150), 'days' => $days];
        }
        if ($list === []) {
            throw new DomainRuleViolation('The first sheet has no workers under the headings.');
        }

        return [$list, $problems];
    }

    /**
     * @param  list<string>  $cells
     * @return array<int, int> day of the month => 0-based column
     */
    private function days(array $cells, string $month): array
    {
        $last = CarbonImmutable::parse("{$month}-01")->daysInMonth;
        $days = [];
        foreach ($cells as $i => $cell) {
            if (ctype_digit($cell) && (int) $cell >= 1 && (int) $cell <= $last) {
                $days[(int) $cell] ??= $i;
            }
        }

        return $days;
    }
}
